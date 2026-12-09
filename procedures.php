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
 * Client Portal - procedures: the library, publishing versions, and who has read and acknowledged each one.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_clientportal\clientsettings;
use local_clientportal\compliance\view;
use local_clientportal\form\procedure_form;
use local_clientportal\form\procversion_form;
use local_clientportal\manager;
use local_clientportal\pdfreport;
use local_clientportal\procedures\library;
use local_clientportal\scope;
use local_clientportal\ui;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/csvlib.class.php');

require_login(null, false);
// Access comes from client membership, checked by scope::require_portal(), so no require_capability() here.

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);
$groupid = optional_param('group', 0, PARAM_INT);
$status = optional_param('status', '', PARAM_ALPHA);
$download = optional_param('download', '', PARAM_ALPHA);
$scope = scope::require_portal(new moodle_url('/local/clientportal/procedures.php', array_filter(['action' => $action,
    'id' => $id])));
library::require_enabled($scope);
$listurl = $scope->url('/local/clientportal/procedures.php');
$str = fn(string $k, $a = null) => get_string($k, 'local_clientportal', $a);
$notify = \core\output\notification::NOTIFY_SUCCESS;

// Details: create or edit.
if ($action === 'edit') {
    if (!$scope->is_manager()) {
        throw new moodle_exception('error_managersonly', 'local_clientportal');
    }
    $p = $id ? library::get($scope, $id) : null;
    if ($p && !library::can_edit($scope, $p)) {
        throw new moodle_exception('error_notyourprocedure', 'local_clientportal');
    }
    $form = new procedure_form($listurl->out(false), ['owners' => library::owner_options($scope),
        'shared' => $scope->support && !$p]);
    if ($form->is_cancelled()) {
        redirect($p ? $scope->url('/local/clientportal/procedures.php', ['action' => 'view', 'id' => $p->id]) : $listurl);
    }
    if ($data = $form->get_data()) {
        $newid = library::save($scope, $data);
        $next = $p ? ['action' => 'view', 'id' => $newid] : ['action' => 'publish', 'id' => $newid];
        redirect($scope->url('/local/clientportal/procedures.php', $next), $str('proc_saved'), null, $notify);
    }
    $defaults = ['action' => 'edit', 'client' => $scope->support ? $scope->id() : 0];
    if ($p) {
        $defaults += (array)$p;
        if (!$p->reviewdate) {
            unset($defaults['reviewdate']);
        }
    }
    $form->set_data($defaults);
    echo ui::header($scope, 'compliance', $str($p ? 'proc_edit' : 'proc_add'));
    echo view::tabs($scope, 'procedures');
    echo ui::card('', html_writer::div($form->render(), 'cport-pad'));
    echo ui::footer();
    exit;
}

// Publish a version.
if ($action === 'publish' && $id) {
    $p = library::get($scope, $id);
    if (!library::can_edit($scope, $p)) {
        throw new moodle_exception('error_notyourprocedure', 'local_clientportal');
    }
    $first = !$p->currentversionid;
    $form = new procversion_form($listurl->out(false), ['content' => clientsettings::get($scope->client, 'procedurecontent'),
        'first' => $first, 'label' => library::next_label($p, true)]);
    $viewurl = $scope->url('/local/clientportal/procedures.php', ['action' => 'view', 'id' => $p->id]);
    if ($form->is_cancelled()) {
        redirect($viewurl);
    }
    if ($data = $form->get_data()) {
        library::publish($scope, $p->id, $data);
        redirect($viewurl, $str(!empty($data->major) || $first ? 'proc_published_major' : 'proc_published_minor'), null, $notify);
    }
    $draft = file_get_submitted_draft_itemid('files');
    $defaults = ['action' => 'publish', 'id' => $p->id, 'client' => $scope->support ? $scope->id() : 0, 'major' => 1];
    if (!$first) {
        // Start from the current version's text and files.
        $current = library::version((int)$p->currentversionid);
        $defaults['content'] = ['text' => $current->content, 'format' => $current->contentformat];
        file_prepare_draft_area(
            $draft,
            context_system::instance()->id,
            'local_clientportal',
            library::FILEAREA,
            $current->id,
            library::file_options()
        );
    }
    $defaults['files'] = $draft;
    $form->set_data($defaults);
    echo ui::header($scope, 'compliance', $str($first ? 'proc_publishfirst' : 'proc_publishnew', format_string($p->title)));
    echo view::tabs($scope, 'procedures');
    echo html_writer::tag('p', $str($first ? 'proc_publishfirst_intro' : 'proc_publishnew_intro'), ['class' => 'cport-subtitle']);
    echo ui::card('', html_writer::div($form->render(), 'cport-pad'));
    echo ui::footer();
    exit;
}

// Archive or restore.
if (in_array($action, ['archive', 'restore'], true) && $id && confirm_sesskey()) {
    library::archive($scope, $id, $action === 'archive');
    redirect($listurl, $str($action === 'archive' ? 'proc_archived' : 'proc_restored'), null, $notify);
}

// One procedure: details, versions and who has acknowledged it.
if ($action === 'view' && $id) {
    $p = library::get($scope, $id);
    $rows = library::report($scope, $p->id);
    if ($groupid) {
        manager::get_group($scope->id(), $groupid);
        $ingroup = array_flip(array_map('intval', $DB->get_fieldset_select(
            'local_clientportal_groupmem',
            'userid',
            'groupid = ?',
            [$groupid]
        )));
        $rows = array_filter($rows, fn($r) => isset($ingroup[(int)$r->userid]));
    }
    $statekey = function (stdClass $r): string {
        if ($r->state === 'completed') {
            return 'acknowledged';
        }
        return $r->reread ? 'reread' : $r->state;
    };
    if ($status !== '') {
        $rows = array_filter($rows, fn($r) => $statekey($r) === $status);
    }
    $current = $p->currentversionid ? library::version((int)$p->currentversionid) : null;
    $fmt = fn($t) => $t ? userdate((int)$t, '%Y-%m-%d %H:%M') : '';
    $lines = [];
    foreach ($rows as $r) {
        $lines[] = [fullname($r), $r->email, $str('ackstate_' . $statekey($r)), $r->ack ? $r->ack->version : '',
            $r->ack ? $fmt($r->ack->timeacknowledged) : '',
            $r->state === 'completed' ? '' : userdate((int)$r->timedue, '%Y-%m-%d')];
    }
    $head = [$str('learner'), get_string('email'), $str('status'), $str('proc_version'), $str('proc_acknowledged'),
        $str('due_date')];
    if ($download === 'csv') {
        $csv = new csv_export_writer();
        $csv->set_filename(clean_filename(format_string($scope->client->name) . '-' . format_string($p->title) . '-' .
            date('Y-m-d')));
        $csv->add_data($head);
        foreach ($lines as $line) {
            $csv->add_data($line);
        }
        manager::log($scope->id(), 'procedure_report_downloaded', null, $p->title);
        $csv->download_file();
        exit;
    }
    if ($download === 'pdf') {
        $done = count(array_filter($rows, fn($r) => $r->state === 'completed'));
        $content = pdfreport::build(
            format_string($p->title) . ($current ? ' — ' . $str('proc_versionx', $current->version) : ''),
            [format_string($scope->client->name), $str('proc_pdf_summary', (object)['done' => $done, 'total' => count($rows)]),
                $str('proc_pdf_generated', userdate(time()))],
            $head,
            $lines
        );
        manager::log($scope->id(), 'procedure_report_downloaded', null, $p->title);
        pdfreport::send(format_string($p->title) . '-' . date('Y-m-d') . '.pdf', $content);
        exit;
    }

    $buttons = '';
    if (library::can_edit($scope, $p)) {
        $buttons .= html_writer::link(
            $scope->url('/local/clientportal/procedures.php', ['action' => 'publish', 'id' => $p->id]),
            $str($p->currentversionid ? 'proc_publishnewbtn' : 'proc_publishfirstbtn'),
            ['class' => 'btn btn-primary']
        ) . ' ' .
            html_writer::link(
                $scope->url('/local/clientportal/procedures.php', ['action' => 'edit', 'id' => $p->id]),
                $str('proc_editdetails'),
                ['class' => 'btn btn-outline-secondary']
            ) . ' ';
    }
    if ($scope->is_manager() && $p->status === 'published') {
        $buttons .= html_writer::link($scope->url('/local/clientportal/compliancerules.php', ['action' => 'edit',
            'itemtype' => 'procedure', 'item' => $p->id]), $str('proc_assign'), ['class' => 'btn btn-outline-primary']) . ' ';
    }
    $params = array_filter(['action' => 'view', 'id' => $p->id, 'group' => $groupid, 'status' => $status]);
    $buttons .= html_writer::link(
        $scope->url('/local/clientportal/procedures.php', $params + ['download' => 'csv']),
        $str('exportcsv'),
        ['class' => 'btn btn-outline-secondary']
    ) . ' ' .
        html_writer::link(
            $scope->url('/local/clientportal/procedures.php', $params + ['download' => 'pdf']),
            $str('exportpdf'),
            ['class' => 'btn btn-outline-secondary']
        );
    echo ui::header($scope, 'compliance', format_string($p->title), $buttons);
    echo view::tabs($scope, 'procedures');

    // Details.
    $owner = $p->ownerid ? core_user::get_user((int)$p->ownerid) : null;
    $meta = [];
    if ($p->code) {
        $meta[] = s($p->code);
    }
    $meta[] = $str('procstatus_' . $p->status);
    if ($current) {
        $meta[] = $str('proc_versionx', s($current->version)) . ' · ' . ui::date((int)$current->timepublished);
    }
    if ($owner) {
        $meta[] = $str('proc_ownedby', fullname($owner));
    }
    if ($p->reviewdate) {
        $meta[] = $str('proc_reviewon', userdate((int)$p->reviewdate, get_string('strftimedate', 'langconfig')));
    }
    if ((int)$p->clientid === 0) {
        $meta[] = $str('proc_sharedlabel');
    }
    $sum = ['acknowledged' => 0, 'overdue' => 0, 'reread' => 0];
    $total = 0;
    foreach (library::report($scope, $p->id) as $r) {
        $total++;
        $k = $statekey($r);
        if (isset($sum[$k])) {
            $sum[$k]++;
        }
    }
    echo html_writer::div(implode(' · ', $meta), 'cport-subtitle');
    echo html_writer::start_div('cport-stats');
    echo ui::stat(
        $str('proc_stat_ack'),
        $total ? (int)round($sum['acknowledged'] * 100 / $total) . '%' : '–',
        $str('proc_stat_ack_sub', (object)['done' => $sum['acknowledged'], 'total' => $total]),
        'good'
    );
    echo ui::stat($str('proc_stat_overdue'), $sum['overdue'], $str('proc_stat_overdue_sub'), $sum['overdue'] ? 'warn' : 'neutral');
    echo ui::stat($str('proc_stat_reread'), $sum['reread'], $str('proc_stat_reread_sub'), 'accent');
    echo html_writer::end_div();

    // Who.
    $statusoptions = ['' => $str('allstatuses')];
    foreach (['acknowledged', 'reread', 'overdue', 'duesoon', 'ontrack'] as $k) {
        $statusoptions[$k] = $str('ackstate_' . $k);
    }
    echo ui::filters($scope, new moodle_url($scope->url('/local/clientportal/procedures.php', $params)), $groupid, [
        'status' => [$statusoptions, $status, $str('status')],
    ]);
    if (!$rows) {
        echo ui::card($str('proc_who'), ui::empty($str($total ? 'proc_nomatch' : 'proc_noneassigned')));
    } else {
        $table = new html_table();
        $table->attributes['class'] = 'table cport-table';
        $table->head = [$str('learner'), $str('status'), $str('proc_version'), $str('proc_acknowledged'), $str('due_date')];
        foreach ($rows as $r) {
            $k = $statekey($r);
            $tone = ['acknowledged' => 'completed', 'reread' => 'expiring_soon', 'overdue' => 'expired',
                'duesoon' => 'expiring_soon', 'ontrack' => 'in_progress'][$k];
            $table->data[] = [
                html_writer::link($scope->url('/local/clientportal/learner.php', ['id' => $r->userid]), fullname($r)),
                $k === 'acknowledged' ? html_writer::span($str('ackstate_acknowledged'), 'cport-chip cport-chip-completed')
                    : ($k === 'reread' ? html_writer::span($str('ackstate_reread'), 'cport-chip cport-chip-' . $tone)
                    : view::chip($r)),
                $r->ack ? s($r->ack->version) : '–',
                $r->ack ? ui::date((int)$r->ack->timeacknowledged, true) : '–',
                $r->state === 'completed' ? '–' : ui::date((int)$r->timedue),
            ];
        }
        echo ui::card($str('proc_who'), html_writer::table($table));
    }

    // Versions.
    $vt = new html_table();
    $vt->attributes['class'] = 'table cport-table';
    $vt->head = [$str('proc_version'), $str('proc_change'), $str('proc_changenote'), $str('proc_publishedon'), ''];
    foreach (library::versions((int)$p->id) as $v) {
        $vt->data[] = [s($v->version), $str($v->major ? 'proc_change_majorshort' : 'proc_change_minorshort'),
            s((string)$v->changenote), ui::date((int)$v->timepublished),
            html_writer::link(
                $scope->url('/local/clientportal/procedure.php', ['id' => $p->id, 'version' => $v->id]),
                $str('proc_preview'),
                ['class' => 'btn btn-sm btn-outline-secondary']
            )];
    }
    echo ui::card($str('proc_versions'), $vt->data ? html_writer::table($vt) : ui::empty($str('proc_noversion')));
    echo ui::footer();
    exit;
}

// Matrix: people down, procedures across.
if ($action === 'matrix') {
    $procs = library::all($scope, true);
    $rows = view::rows($scope, ['itemtype' => 'procedure', 'groupid' => $groupid]);
    $people = [];
    $cells = [];
    foreach ($rows as $r) {
        $people[(int)$r->userid] = $r;
        $cells[(int)$r->userid][(int)$r->itemid] = $r;
    }
    $usedprocs = array_filter($procs, fn($p) => (bool)array_filter($cells, fn($c) => isset($c[(int)$p->id])));
    if ($download === 'csv') {
        $csv = new csv_export_writer();
        $csv->set_filename(clean_filename(format_string($scope->client->name) . '-procedures-' . date('Y-m-d')));
        $csv->add_data(array_merge([$str('learner'), get_string('email')], array_map(
            fn($p) => format_string($p->title),
            array_values($usedprocs)
        )));
        foreach ($people as $uid => $person) {
            $line = [fullname($person), $person->email];
            foreach ($usedprocs as $p) {
                $c = $cells[$uid][(int)$p->id] ?? null;
                $line[] = !$c ? '' : ($c->state === 'completed' ? userdate((int)$c->timecompleted, '%Y-%m-%d')
                    : get_string('due_' . $c->state, 'local_clientportal'));
            }
            $csv->add_data($line);
        }
        $csv->download_file();
        exit;
    }
    $buttons = html_writer::link($scope->url('/local/clientportal/procedures.php', array_filter(['action' => 'matrix',
        'group' => $groupid, 'download' => 'csv'])), $str('exportcsv'), ['class' => 'btn btn-outline-secondary']);
    echo ui::header($scope, 'compliance', $str('proc_matrix'), $buttons);
    echo view::tabs($scope, 'procedures');
    echo html_writer::div(
        html_writer::link($listurl, $str('proc_library'), ['class' => 'btn btn-sm btn-outline-secondary']) . ' ' .
        html_writer::span($str('proc_matrix'), 'btn btn-sm btn-secondary disabled'),
        'mb-3'
    );
    echo ui::filters($scope, $scope->url('/local/clientportal/procedures.php', ['action' => 'matrix']), $groupid);
    if (!$people || !$usedprocs) {
        echo ui::card('', ui::empty($str('proc_noneassigned')));
        echo ui::footer();
        exit;
    }
    $table = new html_table();
    $table->attributes['class'] = 'table cport-table cport-matrix';
    $table->head = array_merge([$str('learner')], array_map(fn($p) => html_writer::link($scope->url(
        '/local/clientportal/procedures.php',
        ['action' => 'view', 'id' => $p->id]
    ), format_string($p->title)), array_values($usedprocs)));
    foreach ($people as $uid => $person) {
        $line = [html_writer::link($scope->url('/local/clientportal/learner.php', ['id' => $uid]), fullname($person))];
        foreach ($usedprocs as $p) {
            $c = $cells[$uid][(int)$p->id] ?? null;
            if (!$c) {
                $line[] = html_writer::span('–', 'text-muted');
            } else if ($c->state === 'completed') {
                $line[] = html_writer::span(
                    '✓ ' . userdate((int)$c->timecompleted, get_string('strftimedateshort', 'langconfig')),
                    'cport-chip cport-chip-completed'
                );
            } else {
                $line[] = view::chip($c);
            }
        }
        $table->data[] = $line;
    }
    echo ui::card('', html_writer::div(html_writer::table($table), 'table-responsive'));
    echo ui::footer();
    exit;
}

// Library.
$procs = library::all($scope);
$counts = [];
foreach (view::rows($scope, ['itemtype' => 'procedure']) as $r) {
    $counts[(int)$r->itemid][$r->state] = ($counts[(int)$r->itemid][$r->state] ?? 0) + 1;
}
$add = $scope->is_manager() ? html_writer::link(
    $scope->url('/local/clientportal/procedures.php', ['action' => 'edit']),
    $str('proc_add'),
    ['class' => 'btn btn-primary']
) : '';
echo ui::header($scope, 'compliance', get_string('nav_compliance', 'local_clientportal'), $add);
echo view::tabs($scope, 'procedures');
echo html_writer::tag('p', $str('proc_intro'), ['class' => 'cport-subtitle']);
echo html_writer::div(
    html_writer::span($str('proc_library'), 'btn btn-sm btn-secondary disabled') . ' ' .
    html_writer::link(
        $scope->url('/local/clientportal/procedures.php', ['action' => 'matrix']),
        $str('proc_matrix'),
        ['class' => 'btn btn-sm btn-outline-secondary']
    ),
    'mb-3'
);
if (!$procs) {
    echo ui::card('', ui::empty($str('proc_none')));
    echo ui::footer();
    exit;
}
$table = new html_table();
$table->attributes['class'] = 'table cport-table';
$table->head = [$str('proc_title'), $str('proc_version'), $str('status'), $str('proc_progress'), ''];
foreach ($procs as $p) {
    $c = $counts[(int)$p->id] ?? [];
    $total = array_sum($c);
    $progress = $total ? $str('proc_progress_done', (object)['done' => $c['completed'] ?? 0, 'total' => $total]) .
        html_writer::div($str('rule_progress_overdue', $c['overdue'] ?? 0), 'small ' . (empty($c['overdue'])
            ? 'text-muted' : 'text-warning')) : html_writer::span($str('proc_notassigned'), 'text-muted');
    $actions = html_writer::link(
        $scope->url('/local/clientportal/procedures.php', ['action' => 'view', 'id' => $p->id]),
        $str('proc_open'),
        ['class' => 'btn btn-sm btn-outline-primary']
    );
    if (library::can_edit($scope, $p)) {
        $actions .= ' ' . html_writer::link(
            $scope->url('/local/clientportal/procedures.php', ['action' => 'publish',
            'id' => $p->id]),
            $str($p->currentversionid ? 'proc_newversion' : 'proc_publishfirstbtn'),
            ['class' => 'btn btn-sm btn-outline-secondary']
        );
        $arch = $p->status === 'archived' ? 'restore' : 'archive';
        $actions .= ' ' . html_writer::link($scope->url('/local/clientportal/procedures.php', ['action' => $arch,
            'id' => $p->id, 'sesskey' => sesskey()]), $str('proc_' . $arch), ['class' => 'btn btn-sm btn-outline-secondary']);
    }
    $name = html_writer::link(
        $scope->url('/local/clientportal/procedures.php', ['action' => 'view', 'id' => $p->id]),
        format_string($p->title)
    ) . ($p->code ? html_writer::div(s($p->code), 'small text-muted') : '') .
        ((int)$p->clientid === 0 ? ' ' . html_writer::span($str('proc_sharedlabel'), 'badge bg-info') : '');
    $statuschip = html_writer::span($str('procstatus_' . $p->status), 'cport-chip cport-chip-' .
        ['draft' => 'not_started', 'published' => 'completed', 'archived' => 'not_started'][$p->status]);
    $table->data[] = [$name, $p->versionlabel ? s($p->versionlabel) . html_writer::div(
        ui::date((int)$p->timepublished),
        'small text-muted'
    ) : '–', $statuschip, $progress, html_writer::div($actions, 'text-nowrap')];
}
echo ui::card('', html_writer::table($table));
echo ui::footer();
