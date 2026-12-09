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

namespace local_clientportal;

/**
 * Learner menu items for themes (the Premium SaaS theme shows them in its left menu): "My procedures" and
 * "My licences and tickets", only for learners whose organisation uses them.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learnermenu {
    /**
     * Items for a user.
     *
     * @param int $userid
     * @return array[] each: key, label, path (site-relative), icon (Lucide name), count (things to do)
     */
    public static function items(int $userid): array {
        global $DB;
        $clients = scope::learner_clients($userid);
        if (!$clients) {
            return [];
        }
        $procs = false;
        $tickets = false;
        $proctodo = 0;
        $tickettodo = 0;
        foreach ($clients as $client) {
            if (clientsettings::procedures($client)) {
                $rows = $DB->get_records_select(
                    'local_clientportal_cdue',
                    "clientid = ? AND userid = ? AND itemtype = 'procedure' AND status <> 'cancelled'",
                    [$client->id, $userid],
                    '',
                    'id, status'
                );
                $procs = $procs || (bool)$rows;
                $proctodo += count(array_filter($rows, fn($r) => $r->status === 'open'));
            }
            if (
                clientsettings::tickets($client)
                    && $DB->record_exists('local_clientportal_tickettype', ['clientid' => $client->id, 'enabled' => 1])
            ) {
                $tickets = true;
                $tickettodo += $DB->count_records_select(
                    'local_clientportal_cdue',
                    "clientid = ? AND userid = ? AND itemtype = 'ticket' AND status = 'open'",
                    [$client->id, $userid]
                );
            }
        }
        $items = [];
        if ($procs) {
            $items[] = ['key' => 'myprocedures', 'label' => get_string('myprocedures', 'local_clientportal'),
                'path' => '/local/clientportal/myprocedures.php', 'icon' => 'scroll-text', 'count' => $proctodo];
        }
        if ($tickets) {
            $items[] = ['key' => 'mytickets', 'label' => get_string('mytickets', 'local_clientportal'),
                'path' => '/local/clientportal/mytickets.php', 'icon' => 'contact-round', 'count' => $tickettodo];
        }
        return $items;
    }
}
