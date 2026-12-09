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

/**
 * Client Portal - the learner's procedures: what to read, and what they have acknowledged.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_clientportal\clientsettings;
use local_clientportal\compliance\view;
use local_clientportal\procedures\library;
use local_clientportal\scope;

require(__DIR__ . '/../../config.php');

require_login(null, false);
// Every signed-in learner sees only their own procedures, so no capability is needed.

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/clientportal/myprocedures.php'));
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('myprocedures', 'local_clientportal'));
$PAGE->set_heading(get_string('myprocedures', 'local_clientportal'));

echo $OUTPUT->header();
echo html_writer::tag('h2', get_string('myprocedures', 'local_clientportal'));
$any = false;
$now = time();
foreach (scope::learner_clients((int)$USER->id) as $client) {
    if (!clientsettings::procedures($client)) {
        continue;
    }
    $rows = library::for_learner((int)$client->id, (int)$USER->id);
    if (!$rows) {
        continue;
    }
    $any = true;
    $table = new html_table();
    $table->attributes['class'] = 'table generaltable';
    $table->head = [get_string('proc_title', 'local_clientportal'), get_string('status', 'local_clientportal'),
        get_string('proc_acknowledged', 'local_clientportal'), ''];
    foreach ($rows as $r) {
        $r->state = view::state($r, $now);
        $ack = library::last_ack((int)$r->itemid, (int)$USER->id);
        $link = new moodle_url('/local/clientportal/procedure.php', ['id' => $r->itemid, 'client' => $client->id]);
        $table->data[] = [
            html_writer::link($link, format_string($r->title)) . ($r->code ? html_writer::div(s($r->code), 'small text-muted')
                : ''),
            $r->state === 'completed' ? html_writer::span(
                get_string('ackstate_acknowledged', 'local_clientportal'),
                'badge bg-success'
            ) : view::chip($r) . ' ' . html_writer::span(get_string(
                'due_by',
                'local_clientportal',
                userdate((int)$r->timedue, get_string('strftimedate', 'langconfig'))
            ), 'small'),
            $ack ? get_string('proc_ackline', 'local_clientportal', (object)['version' => s($ack->version),
                'date' => userdate((int)$ack->timeacknowledged, get_string('strftimedate', 'langconfig'))]) : '–',
            html_writer::link(
                $link,
                get_string($r->state === 'completed' ? 'proc_open' : 'proc_readnow', 'local_clientportal'),
                ['class' => 'btn btn-sm ' . ($r->state === 'completed' ? 'btn-outline-secondary' : 'btn-primary')]
            ),
        ];
    }
    echo html_writer::tag('h3', format_string($client->name), ['class' => 'h5 mt-3']);
    echo html_writer::table($table);
}
if (!$any) {
    echo $OUTPUT->notification(get_string('myprocedures_none', 'local_clientportal'), 'info');
}
echo $OUTPUT->footer();
