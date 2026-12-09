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

namespace local_clientportal\tickets;

use local_clientportal\compliance\notifier as sender;
use local_clientportal\integration\matrix;
use local_clientportal\manager;
use local_clientportal\scope;
use moodle_url;
use stdClass;

/**
 * Licence and ticket messages: checked or rejected, expiring, expired, the managers' expiry summary and the verifiers'
 * daily list. Sent from the client's name through Moodle messaging.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notifier {
    /**
     * Tell the learner their ticket was verified or rejected.
     *
     * @param stdClass $client
     * @param stdClass $ticket
     * @param string $result verified or rejected
     * @return bool
     */
    public static function result(stdClass $client, stdClass $ticket, string $result): bool {
        $a = self::learner_a($client, $ticket);
        if (!$a) {
            return false;
        }
        $a->reason = (string)($ticket->rejectreason ?? '');
        return self::to_learner($client, $ticket, 'msg_tkt_' . $result, $a);
    }

    /**
     * Remind the learner a ticket expires soon (days > 0), today (0), or has expired (negative).
     *
     * @param stdClass $client
     * @param stdClass $ticket
     * @param int $days
     * @return bool
     */
    public static function expiry(stdClass $client, stdClass $ticket, int $days): bool {
        $a = self::learner_a($client, $ticket);
        if (!$a) {
            return false;
        }
        $a->days = abs($days);
        $key = $days < 0 ? 'msg_tkt_expired' : ($days === 0 ? 'msg_tkt_expirestoday' : ($days === 1 ? 'msg_tkt_expiring1'
            : 'msg_tkt_expiring'));
        $refreshers = [];
        foreach (types::courses((int)$ticket->typeid, 'refresher') as $cid) {
            $refreshers[] = \local_clientportal\compliance\rules::course_name($cid);
        }
        $a->refresher = $refreshers ? get_string('msg_tkt_refresher', 'local_clientportal', implode(', ', $refreshers)) : '';
        return self::to_learner($client, $ticket, $key, $a);
    }

    /**
     * Tell managers which tickets have just expired, and which expire in the next 30 days.
     * Each learner's Training Matrix manager when set, otherwise the client's managers.
     *
     * @param stdClass $client
     * @param stdClass[] $expired tickets that have just expired
     * @param stdClass[] $soon tickets expiring within 30 days
     * @return int managers told
     */
    public static function managers(stdClass $client, array $expired, array $soon): int {
        $scope = new scope($client, manager::ROLE_MANAGER, true);
        $all = array_merge($expired, $soon);
        $userids = array_values(array_unique(array_map(fn($t) => (int)$t->userid, $all)));
        $staff = matrix::available() ? matrix::staff($scope, $userids) : [];
        $clientmanagers = array_values(array_map(fn($m) => (int)$m->id, array_filter(
            manager::get_members($scope->id()),
            fn($m) => $m->role === manager::ROLE_MANAGER
        )));
        $bymanager = [];
        foreach (['expired' => $expired, 'soon' => $soon] as $kind => $list) {
            foreach ($list as $t) {
                $mid = (int)($staff[(int)$t->userid]->managerid ?? 0);
                foreach ($mid ? [$mid] : $clientmanagers as $m) {
                    $bymanager[$m][$kind][] = $t;
                }
            }
        }
        $url = new moodle_url('/local/clientportal/tickets.php', ['client' => $client->id, 'state' => 'expired']);
        $told = 0;
        foreach ($bymanager as $managerid => $lists) {
            if (empty($lists['expired'])) {
                continue;
            }
            $to = \core_user::get_user($managerid);
            if (!$to || $to->deleted || $to->suspended) {
                continue;
            }
            $line = function (stdClass $t) use ($to): string {
                $u = \core_user::get_user((int)$t->userid);
                return get_string('msg_tkt_mgr_line', 'local_clientportal', (object)[
                    'name' => $u ? fullname($u) : '',
                    'type' => types::name((int)$t->typeid),
                    'date' => userdate(
                        (int)$t->expirydate,
                        get_string('strftimedate', 'langconfig'),
                        \core_date::get_user_timezone($to)
                    ),
                ]);
            };
            $exp = array_map($line, $lists['expired']);
            $soonlines = array_map($line, $lists['soon'] ?? []);
            $a = (object)['client' => format_string($client->name), 'name' => $to->firstname, 'count' => count($exp),
                'url' => $url->out(false)];
            $subject = get_string('msg_tkt_mgr_subject', 'local_clientportal', $a);
            $text = get_string('msg_tkt_mgr_body', 'local_clientportal', $a) . "\n\n- " . implode("\n- ", $exp);
            $html = \html_writer::tag('p', s(get_string('msg_tkt_mgr_body', 'local_clientportal', $a))) .
                \html_writer::alist(array_map('s', $exp));
            if ($soonlines) {
                $text .= "\n\n" . get_string('msg_tkt_mgr_soon', 'local_clientportal') . "\n- " . implode("\n- ", $soonlines);
                $html .= \html_writer::tag('p', s(get_string('msg_tkt_mgr_soon', 'local_clientportal'))) .
                    \html_writer::alist(array_map('s', $soonlines));
            }
            $text .= "\n\n" . get_string('msg_tkt_mgr_open', 'local_clientportal', $a);
            $html .= \html_writer::tag('p', \html_writer::link($url, get_string('msg_tkt_mgr_button', 'local_clientportal')));
            if (sender::send($scope, $to, $subject, $text, $html, $url, 0, 'tickets')) {
                $told++;
            }
        }
        return $told;
    }

    /**
     * The verifiers' daily list of tickets waiting to be checked.
     *
     * @param stdClass $client
     * @param stdClass[] $pending
     * @return int verifiers told
     */
    public static function verifiers(stdClass $client, array $pending): int {
        global $DB;
        if (!$pending) {
            return 0;
        }
        $scope = new scope($client, manager::ROLE_MANAGER, true);
        $repsverify = (bool)\local_clientportal\clientsettings::get($client, 'repscanverify');
        $members = $DB->get_records('local_clientportal_member', ['clientid' => $client->id]);
        $url = new moodle_url('/local/clientportal/tickets.php', ['client' => $client->id, 'view' => 'verify']);
        $told = 0;
        foreach ($members as $m) {
            if (!($m->role === manager::ROLE_MANAGER || $m->verifier || ($repsverify && $m->role === manager::ROLE_REP))) {
                continue;
            }
            $to = \core_user::get_user((int)$m->userid);
            if (!$to || $to->deleted || $to->suspended) {
                continue;
            }
            $mine = array_filter($pending, fn($t) => (int)$t->userid !== (int)$to->id);
            if (!$mine) {
                continue;
            }
            $lines = [];
            foreach ($mine as $t) {
                $u = \core_user::get_user((int)$t->userid);
                $lines[] = ($u ? fullname($u) : '') . ': ' . types::name((int)$t->typeid);
            }
            $a = (object)['client' => format_string($client->name), 'name' => $to->firstname, 'count' => count($lines),
                'url' => $url->out(false)];
            $one = count($lines) === 1 ? '1' : '';
            $subject = get_string('msg_tkt_verify_subject' . $one, 'local_clientportal', $a);
            $body = get_string('msg_tkt_verify_body' . $one, 'local_clientportal', $a);
            $text = $body . "\n\n- " . implode("\n- ", $lines) . "\n\n" .
                get_string('msg_tkt_verify_open', 'local_clientportal', $a);
            $html = \html_writer::tag('p', s($body)) . \html_writer::alist(array_map('s', $lines)) .
                \html_writer::tag('p', \html_writer::link($url, get_string('msg_tkt_verify_button', 'local_clientportal')));
            if (sender::send($scope, $to, $subject, $text, $html, $url, 0, 'ticketverify')) {
                $told++;
            }
        }
        return $told;
    }

    /**
     * Placeholders for a learner message, or null when the learner can't be messaged.
     *
     * @param stdClass $client
     * @param stdClass $ticket
     * @return stdClass|null
     */
    protected static function learner_a(stdClass $client, stdClass $ticket): ?stdClass {
        $user = \core_user::get_user((int)$ticket->userid);
        if (!$user || $user->deleted || $user->suspended) {
            return null;
        }
        $url = new moodle_url('/local/clientportal/mytickets.php', ['type' => $ticket->typeid, 'client' => $client->id]);
        return (object)[
            'client' => format_string($client->name),
            'name' => $user->firstname,
            'type' => types::name((int)$ticket->typeid),
            'date' => $ticket->expirydate ? userdate(
                (int)$ticket->expirydate,
                get_string('strftimedate', 'langconfig'),
                \core_date::get_user_timezone($user)
            ) : '',
            'url' => $url->out(false),
        ];
    }

    /**
     * Send a learner message: subject, body, open line and button from the key.
     *
     * @param stdClass $client
     * @param stdClass $ticket
     * @param string $key
     * @param stdClass $a
     * @return bool
     */
    protected static function to_learner(stdClass $client, stdClass $ticket, string $key, stdClass $a): bool {
        $user = \core_user::get_user((int)$ticket->userid);
        $scope = new scope($client, manager::ROLE_MANAGER, true);
        $url = new moodle_url($a->url);
        $body = get_string($key . '_body', 'local_clientportal', $a);
        $extra = trim((string)($a->refresher ?? ''));
        $text = $body . ($extra !== '' ? "\n\n" . $extra : '') . "\n\n" . get_string('msg_tkt_openmine', 'local_clientportal', $a);
        $html = \html_writer::tag('p', s($body)) . ($extra !== '' ? \html_writer::tag('p', s($extra)) : '') .
            \html_writer::tag('p', \html_writer::link($url, get_string('msg_tkt_buttonmine', 'local_clientportal')));
        return sender::send(
            $scope,
            $user,
            get_string($key . '_subject', 'local_clientportal', $a),
            $text,
            $html,
            $url,
            0,
            'tickets'
        );
    }
}
