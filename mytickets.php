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
 * Client Portal - the learner's licences and tickets: what they hold, what is asked for, and uploading a new one.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_clientportal\clientsettings;
use local_clientportal\form\ticket_form;
use local_clientportal\manager;
use local_clientportal\scope;
use local_clientportal\tickets\tickets;
use local_clientportal\tickets\types;

require(__DIR__ . '/../../config.php');

require_login(null, false);
// Every signed-in learner sees only their own licences and tickets, so no capability is needed.

$clientid = optional_param('client', 0, PARAM_INT);
$typeid = optional_param('type', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$url = new moodle_url('/local/clientportal/mytickets.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('mytickets', 'local_clientportal'));
$PAGE->set_heading(get_string('mytickets', 'local_clientportal'));
$str = fn(string $k, $a = null) => get_string($k, 'local_clientportal', $a);

$clients = array_filter(scope::learner_clients((int)$USER->id), fn($c) => clientsettings::tickets($c));

// Upload a new or renewed ticket.
if ($action === 'add' && $typeid) {
    $type = types::by_id($typeid);
    $client = $type ? ($clients[(int)$type->clientid] ?? null) : null;
    if (!$client || !$type->enabled || !clientsettings::get($client, 'learnerscanaddtickets')) {
        throw new moodle_exception('error_cannotaddticket', 'local_clientportal');
    }
    $form = new ticket_form($url->out(false), ['type' => $type,
        'selfdeclared' => types::verification($client, $type) === 'selfdeclared']);
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_ticket_data()) {
        tickets::add($client, (int)$USER->id, $type, $data, (int)$USER->id);
        redirect(
            $url,
            $str(types::verification($client, $type) === 'selfdeclared' ? 'tkt_savedself' : 'tkt_savedpending'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $form->set_data(['client' => $client->id, 'type' => $type->id, 'action' => 'add']);
    $PAGE->navbar->add($str('mytickets'), $url);
    echo $OUTPUT->header();
    echo html_writer::tag('h2', $str('tkt_upload', format_string($type->name)));
    echo $form->render();
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo html_writer::tag('h2', $str('mytickets'));
if (!$clients) {
    echo $OUTPUT->notification($str('mytickets_none'), 'info');
    echo $OUTPUT->footer();
    exit;
}
foreach ($clients as $client) {
    $scope = new scope($client, manager::ROLE_MANAGER, true);
    $types = types::for_client($scope, true);
    if (!$types) {
        continue;
    }
    $required = [];
    foreach (
        $DB->get_records_select('local_clientportal_cdue', "clientid = ? AND userid = ? AND itemtype = 'ticket'
        AND status <> 'cancelled'", [$client->id, $USER->id], 'cycle DESC') as $d
    ) {
        $required[(int)$d->itemid] = $required[(int)$d->itemid] ?? $d;
    }
    $canadd = (bool)clientsettings::get($client, 'learnerscanaddtickets');
    $table = new html_table();
    $table->attributes['class'] = 'table generaltable';
    $table->head = [$str('tt_name'), $str('status'), $str('tfield_expirydate'), ''];
    $shown = 0;
    foreach ($types as $type) {
        $current = tickets::current((int)$client->id, (int)$USER->id, (int)$type->id);
        $req = $required[(int)$type->id] ?? null;
        $rejected = $DB->get_records('local_clientportal_ticket', ['clientid' => $client->id, 'userid' => $USER->id,
            'typeid' => $type->id, 'status' => 'rejected'], 'id DESC', '*', 0, 1);
        $rejected = $rejected ? reset($rejected) : null;
        if (!$current && !$req && !$rejected && $typeid !== (int)$type->id) {
            continue;
        }
        $shown++;
        if ($current) {
            $status = tickets::chip($current);
        } else if ($rejected) {
            $status = tickets::chip($rejected) . html_writer::div(s((string)$rejected->rejectreason), 'small text-muted');
        } else {
            $status = html_writer::span($str('tstate_missing'), 'badge bg-warning text-dark');
        }
        if ($req && $req->status === 'open' && !$current) {
            $status .= html_writer::div($str('tkt_requiredby', userdate((int)$req->timedue, get_string(
                'strftimedate',
                'langconfig'
            ))), 'small text-danger');
        }
        $label = $current && in_array(tickets::state($current), ['expired', 'expiring'], true) ? 'tkt_renew'
            : ($current ? 'tkt_replace' : 'tkt_uploadbtn');
        $button = $canadd ? html_writer::link(
            new moodle_url($url, ['action' => 'add', 'type' => $type->id]),
            $str($label),
            ['class' => 'btn btn-sm ' . ($current && tickets::state($current) === 'valid' ? 'btn-outline-secondary'
            : 'btn-primary')]
        ) : '';
        $table->data[] = [format_string($type->name), $status,
            $current && $current->expirydate ? userdate((int)$current->expirydate, get_string('strftimedate', 'langconfig'))
                : ($current ? $str('tkt_noexpiry') : '–'), $button];
    }
    // Other types the learner can add on their own.
    $others = array_filter($types, fn($t) => !tickets::current((int)$client->id, (int)$USER->id, (int)$t->id)
        && !isset($required[(int)$t->id]));
    echo html_writer::tag('h3', format_string($client->name), ['class' => 'h5 mt-3']);
    if ($shown) {
        echo html_writer::table($table);
    } else {
        echo html_writer::div($str('mytickets_nothing'), 'text-muted mb-2');
    }
    if ($canadd && $others) {
        $select = html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out_omit_querystring(),
            'class' => 'd-flex gap-2 align-items-center mb-3']);
        $select .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'add']);
        $select .= html_writer::label($str('tkt_addanother'), 'cport-addtype-' . $client->id, false, ['class' => 'mb-0']);
        $select .= html_writer::select(
            array_map(fn($t) => format_string($t->name), $others),
            'type',
            '',
            false,
            ['id' => 'cport-addtype-' . $client->id, 'class' => 'form-select w-auto']
        );
        $select .= html_writer::tag('button', $str('tkt_uploadbtn'), ['type' => 'submit', 'class' => 'btn btn-outline-primary']);
        $select .= html_writer::end_tag('form');
        echo $select;
    }
}
echo $OUTPUT->footer();
