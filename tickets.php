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
 * Client Portal - licences and tickets: who holds what, checking uploads, expiry, missing tickets and ticket types.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_clientportal\compliance\rules;
use local_clientportal\compliance\view;
use local_clientportal\form\ticket_form;
use local_clientportal\form\tickettype_form;
use local_clientportal\integration\matrix;
use local_clientportal\manager;
use local_clientportal\scope;
use local_clientportal\tickets\evidence;
use local_clientportal\tickets\tickets;
use local_clientportal\tickets\types;
use local_clientportal\ui;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/csvlib.class.php');

require_login(null, false);
// Access comes from client membership, checked by scope::require_portal(), so no require_capability() here.

$view = optional_param('view', 'report', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);
$typeid = optional_param('type', 0, PARAM_INT);
$userid = optional_param('user', 0, PARAM_INT);
$groupid = optional_param('group', 0, PARAM_INT);
$state = optional_param('state', '', PARAM_ALPHANUM);
$download = optional_param('download', '', PARAM_ALPHA);
$scope = scope::require_portal(new moodle_url('/local/clientportal/tickets.php', array_filter(['view' => $view,
    'action' => $action, 'id' => $id])));
types::require_enabled($scope);
if ($scope->is_trainer() && !in_array($action, ['ticket', 'verify', 'reject'], true)) {
    // A trainer who checks tickets only sees the checking queue.
    $view = 'verify';
    $action = '';
}
$str = fn(string $k, $a = null) => get_string($k, 'local_clientportal', $a);
$notify = \core\output\notification::NOTIFY_SUCCESS;
$base = fn(array $p = []) => $scope->url('/local/clientportal/tickets.php', $p);
if ($groupid) {
    manager::get_group($scope->id(), $groupid);
}

/**
 * Sub-navigation for the licences and tickets pages.
 *
 * @param scope $scope
 * @param string $active
 * @return string
 */
function local_clientportal_ticket_nav(scope $scope, string $active): string {
    $pending = $scope->can_verify() ? count(tickets::pending($scope)) : 0;
    $items = ['report' => get_string('tkt_nav_report', 'local_clientportal')];
    if ($scope->can_verify()) {
        $items['verify'] = get_string('tkt_nav_verify', 'local_clientportal') . ($pending ? ' ' .
            html_writer::span($pending, 'badge bg-warning text-dark') : '');
    }
    $items['calendar'] = get_string('tkt_nav_calendar', 'local_clientportal');
    $items['missing'] = get_string('tkt_nav_missing', 'local_clientportal');
    if ($scope->is_manager()) {
        $items['types'] = get_string('tkt_nav_types', 'local_clientportal');
    }
    $out = '';
    foreach ($items as $key => $label) {
        $out .= $key === $active ? html_writer::span($label, 'btn btn-sm btn-secondary disabled') . ' '
            : html_writer::link(
                $scope->url('/local/clientportal/tickets.php', ['view' => $key]),
                $label,
                ['class' => 'btn btn-sm btn-outline-secondary']
            ) . ' ';
    }
    return html_writer::div($out, 'mb-3 cport-ticketnav');
}

/**
 * Proof thumbnails (links to the full file).
 *
 * @param int $ticketid
 * @param int $size
 * @return string
 */
function local_clientportal_ticket_thumbs(int $ticketid, int $size = 64): string {
    $out = '';
    foreach (tickets::files($ticketid) as $f) {
        $url = moodle_url::make_pluginfile_url(
            $f->get_contextid(),
            'local_clientportal',
            tickets::FILEAREA,
            $f->get_itemid(),
            $f->get_filepath(),
            $f->get_filename(),
            false
        );
        $label = get_string('tkt_side_' . trim($f->get_filepath(), '/'), 'local_clientportal');
        $inner = $f->is_valid_image()
            ? html_writer::empty_tag('img', ['src' => $url, 'alt' => $label, 'class' => 'cport-thumb',
                'style' => "max-width:{$size}px;max-height:{$size}px"])
            : html_writer::span('PDF', 'badge bg-secondary');
        $out .= html_writer::link($url, $inner, ['target' => '_blank', 'title' => $label, 'class' => 'me-1']);
    }
    return $out;
}

// Ticket types (managers).
if ($action === 'use' && confirm_sesskey()) {
    if (!$scope->is_manager()) {
        throw new moodle_exception('error_managersonly', 'local_clientportal');
    }
    $ids = $id ? [$id] : array_keys(types::starters_available($scope));
    foreach ($ids as $sid) {
        types::use_starter($scope, (int)$sid);
    }
    redirect($base(['view' => 'types']), $str('tt_used', count($ids)), null, $notify);
}
if ($action === 'deletetype' && $id && confirm_sesskey()) {
    if (!$scope->is_manager()) {
        throw new moodle_exception('error_managersonly', 'local_clientportal');
    }
    $deleted = types::delete($scope, $id);
    redirect($base(['view' => 'types']), $str($deleted ? 'tt_deleted' : 'tt_switchedoff'), null, $notify);
}
if ($action === 'type') {
    if (!$scope->is_manager()) {
        throw new moodle_exception('error_managersonly', 'local_clientportal');
    }
    $type = $id ? types::get($scope, $id) : null;
    $competencies = [];
    if (matrix::available()) {
        foreach (matrix::competencies($scope) as $c) {
            $competencies[$c->id] = format_string($c->name);
        }
    }
    $form = new tickettype_form($base()->out(false), ['courses' => rules::course_options($scope),
        'competencies' => $competencies]);
    if ($form->is_cancelled()) {
        redirect($base(['view' => 'types']));
    }
    if ($data = $form->get_data()) {
        $data->courses_refresher = $data->courses_refresher ?? [];
        $data->courses_block = $data->courses_block ?? [];
        types::save($scope, $data);
        redirect($base(['view' => 'types']), $str('tt_saved'), null, $notify);
    }
    $defaults = ['action' => 'type', 'view' => 'types', 'client' => $scope->support ? $scope->id() : 0,
        'field_number' => 1, 'field_issuer' => 1, 'field_issuedate' => 1, 'field_expirydate' => 1];
    if ($type) {
        $defaults = ['action' => 'type', 'view' => 'types', 'client' => $scope->support ? $scope->id() : 0] + (array)$type;
        foreach (types::FIELDS as $f) {
            $defaults['field_' . $f] = in_array($f, types::fields($type), true) ? 1 : 0;
        }
        $defaults['reminders'] = str_replace(',', ', ', $type->reminders);
        $defaults['courses_refresher'] = types::courses((int)$type->id, 'refresher');
        $defaults['courses_block'] = types::courses((int)$type->id, 'block');
    }
    $form->set_data($defaults);
    echo ui::header($scope, 'compliance', $str($type ? 'tt_edit' : 'tt_add'));
    echo view::tabs($scope, 'tickets');
    echo ui::card('', html_writer::div($form->render(), 'cport-pad'));
    echo ui::footer();
    exit;
}

// Add a ticket for a learner.
if ($action === 'add') {
    if (!$scope->can_add_tickets()) {
        throw new moodle_exception('error_cannotaddticket', 'local_clientportal');
    }
    $options = types::options($scope);
    if (!$typeid) {
        // Choose the type first.
        echo ui::header($scope, 'compliance', $str('tkt_addfor'));
        echo view::tabs($scope, 'tickets');
        if (!$options) {
            echo ui::card('', ui::empty($str('tt_none')));
        } else {
            $list = '';
            foreach ($options as $tid => $name) {
                $list .= html_writer::link(
                    $base(array_filter(['action' => 'add', 'type' => $tid, 'user' => $userid])),
                    s($name),
                    ['class' => 'list-group-item list-group-item-action']
                );
            }
            echo ui::card($str('tkt_choosetype'), html_writer::div($list, 'list-group'));
        }
        echo ui::footer();
        exit;
    }
    $type = types::get($scope, $typeid);
    [$join, $where, $params] = $scope->learner_sql('u', 'ta');
    $names = \core_user\fields::for_name()->get_sql('u', false, '', '', false);
    $learners = [];
    foreach (
        $DB->get_records_sql("SELECT u.id, {$names->selects} FROM {user} u $join WHERE $where AND u.suspended = 0
        ORDER BY u.lastname, u.firstname", $params + $names->params) as $u
    ) {
        $learners[(int)$u->id] = fullname($u);
    }
    $form = new ticket_form($base()->out(false), ['type' => $type, 'learners' => $learners,
        'selfdeclared' => types::verification($scope->client, $type) === 'selfdeclared']);
    if ($form->is_cancelled()) {
        redirect($userid ? $scope->url('/local/clientportal/learner.php', ['id' => $userid]) : $base());
    }
    if ($data = $form->get_ticket_data()) {
        $scope->require_learner((int)$data->user);
        $ticket = tickets::add($scope->client, (int)$data->user, $type, $data, (int)$USER->id);
        redirect($base(['action' => 'ticket', 'id' => $ticket->id]), $str('tkt_added'), null, $notify);
    }
    $form->set_data(['client' => $scope->support ? $scope->id() : 0, 'type' => $type->id, 'action' => 'add',
        'user' => $userid]);
    echo ui::header($scope, 'compliance', $str('tkt_addfor'));
    echo view::tabs($scope, 'tickets');
    echo ui::card(format_string($type->name), html_writer::div($form->render(), 'cport-pad'));
    echo ui::footer();
    exit;
}

// Verify or reject.
if (in_array($action, ['verify', 'reject'], true) && $id && confirm_sesskey()) {
    $back = optional_param('back', '', PARAM_ALPHA) === 'verify' ? $base(['view' => 'verify'])
        : $base(['action' => 'ticket', 'id' => $id]);
    try {
        if ($action === 'verify') {
            tickets::verify($scope, $id, optional_param('register', 0, PARAM_BOOL), optional_param('note', '', PARAM_TEXT));
            redirect($back, $str('tkt_verifieddone'), null, $notify);
        }
        tickets::reject($scope, $id, optional_param('reason', '', PARAM_TEXT));
        redirect($back, $str('tkt_rejecteddone'), null, $notify);
    } catch (moodle_exception $e) {
        redirect($back, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

// Evidence pack.
if ($action === 'evidence' && confirm_sesskey()) {
    $path = evidence::build($scope, $userid, $typeid);
    $name = clean_filename(format_string($scope->client->name) . '-evidence-' . ($userid ? fullname(core_user::get_user($userid))
        . '-' : '') . date('Y-m-d') . '.zip');
    send_temp_file($path, $name);
}

/**
 * The verify and reject buttons for a pending ticket.
 *
 * @param scope $scope
 * @param stdClass $t
 * @param string $back
 * @return string
 */
function local_clientportal_ticket_check(scope $scope, stdClass $t, string $back): string {
    global $USER;
    if ($t->status !== 'pending' || !$scope->can_verify() || (int)$t->userid === (int)$USER->id) {
        return '';
    }
    $url = $scope->url('/local/clientportal/tickets.php')->out_omit_querystring();
    $hidden = fn(array $p) => implode('', array_map(fn($k, $v) => html_writer::empty_tag('input', ['type' => 'hidden',
        'name' => $k, 'value' => $v]), array_keys($p), $p));
    $common = ['id' => $t->id, 'sesskey' => sesskey(), 'back' => $back] + ($scope->support ? ['client' => $scope->id()] : []);
    $verify = html_writer::tag('form', $hidden($common + ['action' => 'verify']) .
        html_writer::div(html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'register', 'value' => 1,
            'id' => 'reg' . $t->id, 'class' => 'form-check-input']) . ' ' . html_writer::label(get_string(
                'tkt_registerchecked',
                'local_clientportal'
            ), 'reg' . $t->id, false, ['class' => 'form-check-label small']), 'form-check mb-1') .
        html_writer::tag('button', get_string('tkt_verify', 'local_clientportal'), ['type' => 'submit',
            'class' => 'btn btn-sm btn-success']), ['method' => 'post', 'action' => $url, 'class' => 'mb-2']);
    $reject = html_writer::tag('form', $hidden($common + ['action' => 'reject']) .
        html_writer::empty_tag('input', ['type' => 'text', 'name' => 'reason', 'required' => 'required',
            'class' => 'form-control form-control-sm mb-1', 'placeholder' => get_string('tkt_rejectreason', 'local_clientportal'),
            'aria-label' => get_string('tkt_rejectreason', 'local_clientportal')]) .
        html_writer::tag('button', get_string('tkt_reject', 'local_clientportal'), ['type' => 'submit',
            'class' => 'btn btn-sm btn-outline-danger']), ['method' => 'post', 'action' => $url]);
    return html_writer::div($verify . $reject, 'cport-check');
}

// One ticket.
if ($action === 'ticket' && $id) {
    $t = tickets::get($scope, $id);
    $learner = $scope->require_learner((int)$t->userid);
    $type = types::by_id((int)$t->typeid);
    $fmt = fn($time) => $time ? userdate((int)$time, get_string('strftimedate', 'langconfig')) : '–';
    $verifier = $t->verifiedby ? core_user::get_user((int)$t->verifiedby) : null;
    $adder = $t->addedby ? core_user::get_user((int)$t->addedby) : null;
    $rows = [
        [$str('learner'), html_writer::link(
            $scope->url('/local/clientportal/learner.php', ['id' => $learner->id]),
            fullname($learner)
        )],
        [$str('tt_name'), format_string($type->name)],
        [$str('status'), tickets::chip($t)],
        [$str('tfield_number'), s((string)$t->number) ?: '–'],
        [$str('tfield_issuer'), s((string)$t->issuer) ?: '–'],
        [$str('tfield_classes'), $t->classes ? nl2br(s($t->classes)) : '–'],
        [$str('tfield_state'), s((string)$t->state) ?: '–'],
        [$str('tfield_issuedate'), $fmt($t->issuedate)],
        [$str('tfield_expirydate'), $t->expirydate ? $fmt($t->expirydate) : $str('tkt_noexpiry')],
        [$str('tkt_addedby'), ($adder ? fullname($adder) : '–') . ' · ' . userdate((int)$t->timecreated)],
    ];
    if ($verifier) {
        $rows[] = [$str($t->status === 'rejected' ? 'tkt_rejectedby' : 'tkt_checkedby'), fullname($verifier) . ' · ' .
            userdate((int)$t->timeverified) . ($t->registerchecked ? ' · ' . $str('tkt_registerchecked') : '')];
    }
    if ($t->status === 'rejected') {
        $rows[] = [$str('tkt_rejectreason'), s((string)$t->rejectreason)];
    }
    if (trim((string)$t->note) !== '') {
        $rows[] = [$str('tkt_note'), nl2br(s($t->note))];
    }
    $table = new html_table();
    $table->attributes['class'] = 'table cport-table';
    $table->data = $rows;
    $buttons = html_writer::link($base(['action' => 'evidence', 'user' => $t->userid, 'type' => $t->typeid,
        'sesskey' => sesskey()]), $str('ev_download'), ['class' => 'btn btn-outline-secondary']);
    echo ui::header($scope, 'compliance', fullname($learner) . ' · ' . format_string($type->name), $buttons);
    echo view::tabs($scope, 'tickets');
    echo html_writer::start_div('row');
    echo html_writer::div(ui::card($str('tkt_details'), html_writer::table($table) .
        local_clientportal_ticket_check($scope, $t, 'ticket')), 'col-lg-6');
    $proof = '';
    foreach (tickets::files((int)$t->id) as $f) {
        $url = moodle_url::make_pluginfile_url(
            $f->get_contextid(),
            'local_clientportal',
            tickets::FILEAREA,
            $f->get_itemid(),
            $f->get_filepath(),
            $f->get_filename(),
            false
        );
        $label = $str('tkt_side_' . trim($f->get_filepath(), '/'));
        $proof .= html_writer::div(html_writer::div($label, 'small text-muted mb-1') . ($f->is_valid_image()
            ? html_writer::link($url, html_writer::empty_tag('img', ['src' => $url, 'alt' => $label,
                'class' => 'img-fluid rounded border']), ['target' => '_blank'])
            : html_writer::link($url, s($f->get_filename()), ['target' => '_blank'])), 'mb-3');
    }
    echo html_writer::div(ui::card($str('tkt_proof'), $proof ?: ui::empty($str('tstate_noproof'))), 'col-lg-6');
    echo html_writer::end_div();
    $history = tickets::list($scope, ['userid' => $t->userid, 'typeid' => $t->typeid, 'history' => true]);
    if (count($history) > 1) {
        $ht = new html_table();
        $ht->attributes['class'] = 'table cport-table';
        $ht->head = [$str('tkt_added'), $str('tfield_number'), $str('tfield_expirydate'), $str('status')];
        foreach ($history as $h) {
            $ht->data[] = [html_writer::link($base(['action' => 'ticket', 'id' => $h->id]), userdate(
                (int)$h->timecreated,
                get_string('strftimedate', 'langconfig')
            )), s((string)$h->number), $h->expirydate ? $fmt($h->expirydate) : '–',
                tickets::chip($h)];
        }
        echo ui::card($str('tkt_history'), html_writer::table($ht));
    }
    echo ui::footer();
    exit;
}

$typeoptions = [0 => $str('tt_all')] + types::options($scope);

// Checking queue.
if ($view === 'verify') {
    if (!$scope->can_verify()) {
        throw new moodle_exception('error_cannotverify', 'local_clientportal');
    }
    $pending = tickets::pending($scope);
    echo ui::header($scope, 'compliance', get_string('nav_compliance', 'local_clientportal'));
    echo view::tabs($scope, 'tickets');
    echo local_clientportal_ticket_nav($scope, 'verify');
    echo html_writer::tag('p', $str('tkt_verify_intro'), ['class' => 'cport-subtitle']);
    if (!$pending) {
        echo ui::card('', ui::empty($str('tkt_verify_none')));
        echo ui::footer();
        exit;
    }
    foreach ($pending as $t) {
        $details = html_writer::tag('dl', implode('', array_map(fn($p) => html_writer::tag('dt', $p[0], ['class' => 'small']) .
            html_writer::tag('dd', $p[1]), [
            [$str('tfield_number'), s((string)$t->number) ?: '–'],
            [$str('tfield_classes'), $t->classes ? s(implode(', ', types::lines($t->classes))) : '–'],
            [$str('tfield_expirydate'), $t->expirydate ? userdate((int)$t->expirydate, get_string('strftimedate', 'langconfig'))
                : $str('tkt_noexpiry')],
            [$str('tkt_added'), userdate((int)$t->timecreated, get_string('strftimedatetime', 'langconfig'))],
        ])), ['class' => 'mb-2']);
        $body = html_writer::div(
            html_writer::div(local_clientportal_ticket_thumbs((int)$t->id, 220), 'col-md-6') .
            html_writer::div($details . local_clientportal_ticket_check($scope, $t, 'verify'), 'col-md-6'),
            'row'
        );
        echo ui::card(fullname($t) . ' · ' . format_string($t->typename), $body, html_writer::link($base(['action' => 'ticket',
            'id' => $t->id]), $str('tkt_open'), ['class' => 'btn btn-sm btn-outline-secondary']));
    }
    echo ui::footer();
    exit;
}

// Expiry calendar: the next 12 months.
if ($view === 'calendar') {
    $now = time();
    $list = array_filter(tickets::list($scope, ['typeid' => $typeid, 'groupid' => $groupid]), fn($t) =>
        in_array($t->status, tickets::VALID, true) && $t->expirydate && $t->expirydate > $now - 30 * DAYSECS
            && $t->expirydate <= tickets::add_months($now, 12));
    usort($list, fn($a, $b) => (int)$a->expirydate <=> (int)$b->expirydate);
    echo ui::header($scope, 'compliance', get_string('nav_compliance', 'local_clientportal'));
    echo view::tabs($scope, 'tickets');
    echo local_clientportal_ticket_nav($scope, 'calendar');
    echo ui::filters($scope, $base(['view' => 'calendar']), $groupid, ['type' => [$typeoptions, $typeid, $str('tt_name')]]);
    if (!$list) {
        echo ui::card('', ui::empty($str('tkt_cal_none')));
        echo ui::footer();
        exit;
    }
    $months = [];
    foreach ($list as $t) {
        $months[userdate((int)$t->expirydate, '%Y-%m')][] = $t;
    }
    foreach ($months as $key => $items) {
        $table = new html_table();
        $table->attributes['class'] = 'table cport-table';
        $table->head = [$str('tfield_expirydate'), $str('learner'), $str('tt_name'), $str('status')];
        foreach ($items as $t) {
            $table->data[] = [ui::date((int)$t->expirydate), html_writer::link($scope->url(
                '/local/clientportal/learner.php',
                ['id' => $t->userid]
            ), fullname($t)), html_writer::link(
                $base(['action' => 'ticket', 'id' => $t->id]),
                format_string($t->typename)
            ), tickets::chip($t)];
        }
        echo ui::card(
            userdate((int)reset($items)->expirydate, '%B %Y') . ' · ' . ui::count('tkt_count', count($items)),
            html_writer::table($table)
        );
    }
    echo ui::footer();
    exit;
}

// Missing: required by a rule and not held.
if ($view === 'missing') {
    $rows = tickets::missing($scope);
    if ($typeid) {
        $rows = array_filter($rows, fn($r) => (int)$r->itemid === $typeid);
    }
    if ($groupid) {
        $ingroup = array_flip(array_map('intval', $DB->get_fieldset_select(
            'local_clientportal_groupmem',
            'userid',
            'groupid = ?',
            [$groupid]
        )));
        $rows = array_filter($rows, fn($r) => isset($ingroup[(int)$r->userid]));
    }
    echo ui::header($scope, 'compliance', get_string('nav_compliance', 'local_clientportal'));
    echo view::tabs($scope, 'tickets');
    echo local_clientportal_ticket_nav($scope, 'missing');
    echo html_writer::tag('p', $str('tkt_missing_intro'), ['class' => 'cport-subtitle']);
    echo ui::filters($scope, $base(['view' => 'missing']), $groupid, ['type' => [$typeoptions, $typeid, $str('tt_name')]]);
    if (!$rows) {
        echo ui::card('', ui::empty($str('tkt_missing_none')));
        echo ui::footer();
        exit;
    }
    $table = new html_table();
    $table->attributes['class'] = 'table cport-table';
    $table->head = [$str('learner'), $str('tt_name'), $str('status'), $str('due_date'), ''];
    foreach ($rows as $r) {
        $now = $r->current ? tickets::chip($r->current)
            : html_writer::span($str('tstate_missing'), 'cport-chip cport-chip-expired');
        $add = $scope->can_add_tickets() ? html_writer::link($base(['action' => 'add', 'type' => $r->itemid,
            'user' => $r->userid]), $str('tkt_addone'), ['class' => 'btn btn-sm btn-outline-primary']) : '';
        $table->data[] = [html_writer::link($scope->url('/local/clientportal/learner.php', ['id' => $r->userid]), fullname($r)),
            s($r->coursename), $now, view::chip($r), $add];
    }
    echo ui::card('', html_writer::table($table));
    echo ui::footer();
    exit;
}

// Ticket types.
if ($view === 'types') {
    if (!$scope->is_manager()) {
        throw new moodle_exception('error_managersonly', 'local_clientportal');
    }
    $own = types::for_client($scope);
    $starters = types::starters_available($scope);
    $add = html_writer::link($base(['action' => 'type']), $str('tt_add'), ['class' => 'btn btn-primary']);
    echo ui::header($scope, 'compliance', get_string('nav_compliance', 'local_clientportal'), $add);
    echo view::tabs($scope, 'tickets');
    echo local_clientportal_ticket_nav($scope, 'types');
    echo html_writer::tag('p', $str('tt_intro'), ['class' => 'cport-subtitle']);
    if ($own) {
        $table = new html_table();
        $table->attributes['class'] = 'table cport-table';
        $table->head = [$str('tt_name'), $str('tt_category'), $str('tt_expiryhdr'), $str('tt_verification'), ''];
        foreach ($own as $t) {
            $expiry = $t->expires ? $str('tt_remindersx', str_replace(',', ', ', $t->reminders)) .
                ($t->expiredaction === 'block' ? html_writer::div($str('set_expired_block'), 'small text-warning') : '')
                : $str('tkt_noexpiry');
            $actions = html_writer::link(
                $base(['action' => 'type', 'id' => $t->id]),
                get_string('edit'),
                ['class' => 'btn btn-sm btn-outline-secondary']
            ) . ' ' .
                html_writer::link($scope->url('/local/clientportal/compliancerules.php', ['action' => 'edit',
                    'itemtype' => 'ticket', 'item' => $t->id]), $str('tt_require'), ['class' => 'btn btn-sm btn-outline-primary']) .
                ' ' . html_writer::link(
                    $base(['action' => 'deletetype', 'id' => $t->id, 'sesskey' => sesskey()]),
                    get_string('delete'),
                    ['class' => 'btn btn-sm btn-outline-danger']
                );
            $table->data[] = [format_string($t->name) . ($t->enabled ? '' : ' ' . html_writer::span(
                $str('rule_off'),
                'badge bg-secondary'
            )) . ($t->code ? html_writer::div(s($t->code), 'small text-muted') : ''),
                $str('ttcat_' . $t->category), $expiry, $str('tt_verification_' . types::verification($scope->client, $t)),
                html_writer::div($actions, 'text-nowrap')];
        }
        echo ui::card($str('tt_yours'), html_writer::table($table));
    } else {
        echo ui::card($str('tt_yours'), ui::empty($str('tt_none')));
    }
    if ($starters) {
        $list = '';
        foreach ($starters as $s) {
            $list .= html_writer::div(html_writer::span(format_string($s->name)) . ' ' .
                html_writer::link(
                    $base(['action' => 'use', 'id' => $s->id, 'sesskey' => sesskey()]),
                    $str('tt_use'),
                    ['class' => 'btn btn-sm btn-outline-primary']
                ), 'd-flex justify-content-between align-items-center py-1 border-bottom');
        }
        echo ui::card(
            $str('tt_ready'),
            html_writer::tag('p', $str('tt_ready_intro'), ['class' => 'small text-muted']) . $list,
            html_writer::link(
                $base(['action' => 'use', 'sesskey' => sesskey()]),
                $str('tt_useall'),
                ['class' => 'btn btn-sm btn-primary']
            )
        );
    }
    echo ui::footer();
    exit;
}

// Report: who holds what.
$list = tickets::list($scope, ['typeid' => $typeid, 'groupid' => $groupid, 'state' => $state]);
if ($download === 'csv') {
    $csv = new csv_export_writer();
    $csv->set_filename(clean_filename(format_string($scope->client->name) . '-licences-tickets-' . date('Y-m-d')));
    $csv->add_data([$str('learner'), get_string('email'), $str('tt_name'), $str('tfield_number'), $str('tfield_issuer'),
        $str('tfield_classes'), $str('tfield_state'), $str('tfield_issuedate'), $str('tfield_expirydate'), $str('status'),
        $str('tkt_checkedby'), $str('tkt_registerchecked')]);
    $fmt = fn($t) => $t ? userdate((int)$t, '%Y-%m-%d') : '';
    foreach ($list as $t) {
        $verifier = $t->verifiedby ? core_user::get_user((int)$t->verifiedby) : null;
        $csv->add_data([fullname($t), $t->email, format_string($t->typename), (string)$t->number, (string)$t->issuer,
            implode('; ', types::lines((string)$t->classes)), (string)$t->state, $fmt($t->issuedate), $fmt($t->expirydate),
            $str('tstate_' . $t->tstate), $verifier ? fullname($verifier) : '', $t->registerchecked ? get_string('yes') : '']);
    }
    manager::log($scope->id(), 'tickets_downloaded');
    $csv->download_file();
    exit;
}
$all = $state === '' ? $list : tickets::list($scope, ['typeid' => $typeid, 'groupid' => $groupid]);
$now = time();
$sum = ['valid' => 0, 'expiring' => 0, 'expired' => 0, 'pending' => 0];
foreach ($all as $t) {
    $k = $t->tstate === 'selfdeclared' || $t->tstate === 'noproof' ? 'valid' : $t->tstate;
    if (isset($sum[$k])) {
        $sum[$k]++;
    }
}
$missing = count(tickets::missing($scope));
$buttons = ($scope->can_add_tickets() ? html_writer::link(
    $base(['action' => 'add']),
    $str('tkt_addfor'),
    ['class' => 'btn btn-primary']
) . ' ' : '') .
    html_writer::link(
        $base(array_filter(['type' => $typeid, 'group' => $groupid, 'state' => $state, 'download' => 'csv'])),
        $str('exportcsv'),
        ['class' => 'btn btn-outline-secondary']
    ) . ' ' .
    html_writer::link(
        $base(array_filter(['action' => 'evidence', 'type' => $typeid, 'sesskey' => sesskey()])),
        $str('ev_download'),
        ['class' => 'btn btn-outline-secondary']
    );
echo ui::header($scope, 'compliance', get_string('nav_compliance', 'local_clientportal'), $buttons);
echo view::tabs($scope, 'tickets');
echo local_clientportal_ticket_nav($scope, 'report');
echo html_writer::start_div('cport-stats');
echo ui::stat($str('tkt_stat_valid'), $sum['valid'], $str('tkt_stat_valid_sub'), 'good');
echo ui::stat($str('tkt_stat_expiring'), $sum['expiring'], $str('tkt_stat_expiring_sub'), $sum['expiring'] ? 'warn' : 'neutral');
echo ui::stat($str('tkt_stat_expired'), $sum['expired'], $str('tkt_stat_expired_sub'), $sum['expired'] ? 'warn' : 'neutral');
echo ui::stat($str('tkt_stat_pending'), $sum['pending'], $str('tkt_stat_pending_sub'), 'accent');
echo ui::stat($str('tkt_stat_missing'), $missing, $str('tkt_stat_missing_sub'), $missing ? 'warn' : 'neutral');
echo html_writer::end_div();
$stateoptions = ['' => $str('allstatuses')];
foreach (['valid', 'expiring', 'expiring60', 'expiring90', 'expired', 'pending', 'rejected', 'noproof'] as $s) {
    $stateoptions[$s] = $str('tstate_' . $s);
}
echo ui::filters($scope, $base(array_filter(['type' => $typeid, 'state' => $state])), $groupid, [
    'type' => [$typeoptions, $typeid, $str('tt_name')],
    'state' => [$stateoptions, $state, $str('status')],
]);
if (!$list) {
    echo ui::card('', ui::empty($str(types::for_client($scope) ? 'tkt_none' : 'tt_none')));
    echo ui::footer();
    exit;
}
$table = new html_table();
$table->attributes['class'] = 'table cport-table';
$table->head = [$str('learner'), $str('tt_name'), $str('tfield_number'), $str('tfield_expirydate'), $str('status'),
    $str('tkt_proof'), ''];
foreach ($list as $t) {
    $table->data[] = [
        html_writer::link($scope->url('/local/clientportal/learner.php', ['id' => $t->userid]), fullname($t)),
        format_string($t->typename) . ($t->classes ? html_writer::div(
            s(implode(', ', types::lines($t->classes))),
            'small text-muted'
        ) : ''),
        s((string)$t->number) ?: '–',
        $t->expirydate ? ui::date((int)$t->expirydate) : $str('tkt_noexpiry'),
        tickets::chip($t),
        local_clientportal_ticket_thumbs((int)$t->id, 48),
        html_writer::link(
            $base(['action' => 'ticket', 'id' => $t->id]),
            $str('tkt_open'),
            ['class' => 'btn btn-sm btn-outline-secondary']
        ),
    ];
}
echo ui::card('', html_writer::table($table));
echo ui::footer();
