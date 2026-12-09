<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_clientportal\procedures;

use local_clientportal\compliance\notifier;
use local_clientportal\manager;
use local_clientportal\scope;
use moodle_url;

/**
 * Procedure review dates: tell the owner (or the client's managers) when a procedure is due for review.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review {
    /**
     * Send reminders for procedures whose review date has arrived.
     *
     * @param int|null $now
     * @return int messages sent
     */
    public static function run(?int $now = null): int {
        global $DB;
        $now = $now ?? time();
        $due = $DB->get_records_select(
            'local_clientportal_proc',
            "status = 'published' AND clientid > 0 AND reviewdate > 0 AND reviewdate <= ? AND reviewsent <> reviewdate",
            [$now]
        );
        $sent = 0;
        foreach ($due as $p) {
            $client = manager::get_client((int)$p->clientid);
            if (!$client || !$client->active || !\local_clientportal\clientsettings::procedures($client)) {
                continue;
            }
            $scope = new scope($client, manager::ROLE_MANAGER, true);
            $to = [];
            if ($p->ownerid) {
                $to[] = (int)$p->ownerid;
            } else {
                foreach (manager::get_members((int)$client->id) as $m) {
                    if ($m->role === manager::ROLE_MANAGER) {
                        $to[] = (int)$m->id;
                    }
                }
            }
            $url = new moodle_url('/local/clientportal/procedures.php', ['id' => $p->id, 'client' => $client->id,
                'action' => 'publish']);
            foreach ($to as $userid) {
                $user = \core_user::get_user($userid);
                if (!$user || $user->deleted || $user->suspended) {
                    continue;
                }
                $a = (object)['client' => format_string($client->name), 'name' => $user->firstname,
                    'title' => format_string($p->title), 'date' => userdate(
                        (int)$p->reviewdate,
                        get_string('strftimedate', 'langconfig'),
                        \core_date::get_user_timezone($user)
                    ),
                    'url' => $url->out(false)];
                $body = get_string('msg_proc_review_body', 'local_clientportal', $a);
                if (
                    notifier::send(
                        $scope,
                        $user,
                        get_string('msg_proc_review_subject', 'local_clientportal', $a),
                        $body . "\n\n" . $url->out(false),
                        \html_writer::tag('p', s($body)) .
                        \html_writer::tag('p', \html_writer::link(
                            $url,
                            get_string('msg_proc_review_button', 'local_clientportal')
                        )),
                        $url,
                        0,
                        'procedures'
                    )
                ) {
                    $sent++;
                }
            }
            $DB->set_field('local_clientportal_proc', 'reviewsent', $p->reviewdate, ['id' => $p->id]);
        }
        return $sent;
    }
}
