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
 * Client Portal - one learner: their courses, and drill-down into a course's activities.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_clientportal\certificates;
use local_clientportal\integration\matrix;
use local_clientportal\integration\pathways;
use local_clientportal\manager;
use local_clientportal\report;
use local_clientportal\scope;
use local_clientportal\ui;

require(__DIR__ . '/../../config.php');

require_login(null, false);
// Access comes from client membership, checked by scope::require_portal(), so no require_capability() here.

$userid = required_param('id', PARAM_INT);
$courseid = optional_param('course', 0, PARAM_INT);
$params = ['id' => $userid] + ($courseid ? ['course' => $courseid] : []);
$scope = scope::require_portal(new moodle_url('/local/clientportal/learner.php', $params));
$learner = $scope->require_learner($userid);
if ($scope->support && optional_param('makemain', 0, PARAM_BOOL) && confirm_sesskey()) {
    \local_clientportal\people::set_main_client($userid, $scope->id());
    redirect(
        $scope->url('/local/clientportal/learner.php', ['id' => $userid]),
        get_string('mainclientset', 'local_clientportal'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}
$report = new report($scope);
$rows = $report->enrolments([$userid]);
$groups = $report->user_groups([$userid])[$userid] ?? [];
$showemail = (bool)get_config('local_clientportal', 'showemail');

$back = html_writer::link(
    $scope->url('/local/clientportal/learners.php'),
    get_string('backtolearners', 'local_clientportal'),
    ['class' => 'btn btn-outline-secondary']
);
$hasmatrix = matrix::available();
$haspathways = pathways::available();
if (!$courseid && $scope->is_manager() && ($hasmatrix || $haspathways)) {
    $back = html_writer::link(
        $scope->url('/local/clientportal/onboarding.php', ['id' => $userid]),
        get_string('setuprole', 'local_clientportal'),
        ['class' => 'btn btn-primary']
    ) . ' ' . $back;
}
echo ui::header($scope, 'learners', fullname($learner), $back);

// Profile summary.
$completed = count(array_filter($rows, fn($r) => $r->status === report::COMPLETED));
$items = [];
if ($showemail) {
    $items[get_string('email')] = s($learner->email);
}
$tags = '';
foreach ($groups as $g) {
    $tags .= html_writer::span(s($g), 'cport-tag');
}
$items[get_string('groups', 'local_clientportal')] = $tags ?: '–';
$compliance = $hasmatrix ? (matrix::compliance($scope, [$userid])[$userid] ?? null) : null;
if ($compliance) {
    $staff = $compliance['staff'];
    $positions = matrix::positions($scope);
    $departments = matrix::departments($scope);
    $managers = matrix::manager_options($scope);
    $items[get_string('position', 'local_clientportal')] = s(isset($positions[$staff->positionid])
        ? format_string($positions[$staff->positionid]->name) : '–');
    $items[get_string('department', 'local_clientportal')] = s($departments[$staff->departmentid] ?? '–');
    $items[get_string('startdate', 'local_clientportal')] = ui::date((int)$staff->startdate ?: null);
    if (!empty($staff->managerid) && isset($managers[(int)$staff->managerid])) {
        $items[get_string('directmanager', 'local_clientportal')] = s($managers[(int)$staff->managerid]);
    }
    if (!empty($staff->employeeid)) {
        $items[get_string('employeeid', 'local_clientportal')] = s($staff->employeeid);
    }
} else if ($hasmatrix) {
    $items[get_string('jobrole', 'local_clientportal')] = html_writer::span(
        get_string('notsetup', 'local_clientportal'),
        'cport-pill cport-pill-notstarted'
    );
}
$otherclients = \local_clientportal\people::other_client_counts([$userid], $scope->id())[$userid] ?? 0;
if ($otherclients) {
    $ismain = \local_clientportal\people::main_client($userid) === $scope->id();
    $mainvalue = get_string($ismain ? 'mainclient_this' : 'mainclient_other', 'local_clientportal');
    if (!$ismain && $scope->support) {
        $mainvalue .= ' ' . html_writer::link(
            $scope->url('/local/clientportal/learner.php', ['id' => $userid, 'makemain' => 1, 'sesskey' => sesskey()]),
            get_string('mainclient_make', 'local_clientportal'),
            ['class' => 'btn btn-sm btn-outline-primary ms-2']
        );
    }
    $items[get_string('mainclient', 'local_clientportal')] = $mainvalue . ui::other_clients_badge($otherclients);
}
$items[get_string('nav_courses', 'local_clientportal')] = count($rows);
$items[get_string('status_completed', 'local_clientportal')] = $completed;
$items[get_string('lastlogin', 'local_clientportal')] = ui::date($learner->lastaccess ? (int)$learner->lastaccess : null, true);
if ($learner->suspended) {
    $items[get_string('account', 'local_clientportal')] = html_writer::span(
        get_string('suspended', 'local_clientportal'),
        'cport-pill cport-pill-suspended'
    );
}
$dl = '';
foreach ($items as $label => $value) {
    $dl .= html_writer::div(html_writer::tag('dt', s($label)) . html_writer::tag('dd', $value));
}
echo ui::card('', html_writer::tag('dl', $dl, ['class' => 'cport-profile mb-0']));

if (!$courseid) {
    $fmt = get_string('strftimedate', 'langconfig');
    $required = \local_clientportal\compliance\view::rows($scope, ['userid' => $userid]);
    if ($required) {
        $list = '';
        foreach ($required as $r) {
            $when = $r->state === 'completed'
                ? get_string('due_donedate', 'local_clientportal', userdate((int)$r->timecompleted, $fmt)) .
                    ($r->nextdue ? ' · ' . get_string('due_nextdate', 'local_clientportal', userdate((int)$r->nextdue, $fmt))
                    : '')
                : get_string('due_by', 'local_clientportal', userdate((int)$r->timedue, $fmt));
            $list .= html_writer::tag(
                'li',
                html_writer::span(
                    \local_clientportal\compliance\items::badge($r->itemtype) . ' ' . s($r->coursename),
                    'cport-comp-name'
                ) .
                html_writer::span(s($when), 'cport-muted') . \local_clientportal\compliance\view::chip($r)
            );
        }
        echo ui::card(
            get_string('due_required', 'local_clientportal'),
            html_writer::div(html_writer::tag('ul', $list, ['class' => 'cport-complist']), 'cport-pad'),
            html_writer::link(
                $scope->url('/local/clientportal/compliancedue.php'),
                get_string('nav_compliance', 'local_clientportal'),
                ['class' => 'btn btn-sm btn-outline-secondary']
            )
        );
    }
}

if (!$courseid && \local_clientportal\clientsettings::procedures($scope->client)) {
    // Procedures: the version this person acknowledged and when.
    $procs = \local_clientportal\procedures\library::for_learner($scope->id(), $userid);
    if ($procs) {
        $list = '';
        foreach ($procs as $r) {
            $r->state = \local_clientportal\compliance\view::state($r, time());
            $ack = \local_clientportal\procedures\library::last_ack((int)$r->itemid, $userid);
            $when = $ack ? get_string('proc_ackline', 'local_clientportal', (object)['version' => s($ack->version),
                'date' => userdate((int)$ack->timeacknowledged, get_string('strftimedatetime', 'langconfig'))])
                : get_string('proc_notyet', 'local_clientportal');
            $chip = $r->state === 'completed' ? html_writer::span(
                get_string('ackstate_acknowledged', 'local_clientportal'),
                'cport-chip cport-chip-completed'
            ) : \local_clientportal\compliance\view::chip($r);
            $list .= html_writer::tag('li', html_writer::link($scope->url(
                '/local/clientportal/procedures.php',
                ['action' => 'view', 'id' => $r->itemid]
            ), s(format_string($r->title)), ['class' => 'cport-comp-name']) .
                html_writer::span(s($when), 'cport-muted') . $chip);
        }
        echo ui::card(
            get_string('ctab_procedures', 'local_clientportal'),
            html_writer::div(html_writer::tag('ul', $list, ['class' => 'cport-complist']), 'cport-pad')
        );
    }
}
if (!$courseid && \local_clientportal\clientsettings::tickets($scope->client)) {
    // Licences and tickets, with thumbnails of the proof.
    $held = \local_clientportal\tickets\tickets::list($scope, ['userid' => $userid]);
    $list = '';
    foreach ($held as $t) {
        $thumbs = '';
        foreach (\local_clientportal\tickets\tickets::files((int)$t->id) as $f) {
            if ($f->is_valid_image()) {
                $furl = moodle_url::make_pluginfile_url(
                    $f->get_contextid(),
                    'local_clientportal',
                    'ticketproof',
                    $f->get_itemid(),
                    $f->get_filepath(),
                    $f->get_filename(),
                    false
                );
                $thumbs .= html_writer::empty_tag('img', ['src' => $furl, 'alt' => '', 'class' => 'cport-thumb me-1',
                    'style' => 'max-width:48px;max-height:48px']);
            }
        }
        $when = $t->expirydate ? get_string('tkt_expireson', 'local_clientportal', userdate(
            (int)$t->expirydate,
            get_string('strftimedate', 'langconfig')
        )) : get_string('tkt_noexpiry', 'local_clientportal');
        $list .= html_writer::tag('li', html_writer::link($scope->url('/local/clientportal/tickets.php', ['action' => 'ticket',
            'id' => $t->id]), $thumbs . s(format_string($t->typename)), ['class' => 'cport-comp-name']) .
            html_writer::span(s($when), 'cport-muted') . \local_clientportal\tickets\tickets::chip($t));
    }
    $tbuttons = ($scope->can_add_tickets() ? html_writer::link(
        $scope->url(
            '/local/clientportal/tickets.php',
            ['action' => 'add', 'user' => $userid]
        ),
        get_string('tkt_addone', 'local_clientportal'),
        ['class' => 'btn btn-sm btn-outline-primary']
    ) . ' ' : '') .
        ($held ? html_writer::link(
            $scope->url('/local/clientportal/tickets.php', ['action' => 'evidence', 'user' => $userid,
            'sesskey' => sesskey()]),
            get_string('ev_download', 'local_clientportal'),
            ['class' => 'btn btn-sm btn-outline-secondary']
        ) : '');
    if ($held || $scope->can_add_tickets()) {
        echo ui::card(get_string('ctab_tickets', 'local_clientportal'), html_writer::div($list
            ? html_writer::tag('ul', $list, ['class' => 'cport-complist']) : ui::empty(get_string(
                'tkt_nonefor',
                'local_clientportal'
            )), 'cport-pad'), $tbuttons);
    }
}

if (!$courseid && ($compliance || $haspathways)) {
    echo html_writer::start_div('cport-grid');
    if ($compliance) {
        $comps = matrix::competencies($scope, (int)$compliance['staff']->positionid);
        $fmt = get_string('strftimedate', 'langconfig');
        $list = '';
        foreach ($comps as $compid => $comp) {
            $item = $compliance['competencies'][$compid] ?? null;
            if (!$item) {
                continue;
            }
            $when = '';
            if ($item->expirydate) {
                $when = get_string('expireson', 'local_clientportal', userdate($item->expirydate, $fmt));
            } else if ($item->status === 'in_progress') {
                $when = $item->progress . '%';
            }
            $list .= html_writer::tag(
                'li',
                html_writer::span(s(format_string($comp->name)), 'cport-comp-name') .
                html_writer::span($when, 'cport-muted') . ui::chip($item->status)
            );
        }
        $stats = $compliance['stats'];
        $body = html_writer::div(
            html_writer::span(get_string('compliancerate', 'local_clientportal'), 'cport-mini-label') .
            html_writer::span(get_string(
                'compliedcount',
                'local_clientportal',
                ['done' => $stats['completed'], 'total' => $stats['total']]
            ), 'cport-muted'),
            'cport-split'
        ) . ui::progress((int)$stats['compliance_rate']) .
            ($list ? html_writer::tag('ul', $list, ['class' => 'cport-complist']) :
                ui::empty(get_string('nocompetencies', 'local_clientportal')));
        echo ui::card(
            get_string('competencies', 'local_clientportal'),
            html_writer::div($body, 'cport-pad'),
            html_writer::link(
                $scope->url('/local/clientportal/compliance.php'),
                get_string('nav_compliance', 'local_clientportal'),
                ['class' => 'btn btn-sm btn-outline-secondary']
            )
        );
    }
    if ($haspathways) {
        $mine = pathways::assignments($scope, [$userid]);
        $cansignoff = $scope->is_manager() && pathways::signoff_allowed();
        $body = '';
        foreach ($mine as $a) {
            $head = html_writer::div(
                ui::pathway_badge($scope, $a) .
                ($a->overdue ? ' ' . html_writer::span(
                    get_string('overdue', 'local_clientportal'),
                    'cport-pill cport-pill-late'
                ) : ''),
                'mb-1'
            );
            $stage = $a->status === 'completed' ? get_string('pathwaycomplete', 'local_clientportal')
                : get_string('nowon', 'local_clientportal', $a->stage ? format_string($a->stage->name) : '–');
            $target = $a->targetdate ? ' · ' . get_string(
                'targetby',
                'local_clientportal',
                userdate((int)$a->targetdate, get_string('strftimedate', 'langconfig'))
            ) : '';
            $signoffs = '';
            foreach ($a->signoffs as $task) {
                if ($cansignoff) {
                    $signoffs .= html_writer::start_tag('form', ['method' => 'post', 'class' => 'cport-signoff',
                        'action' => $scope->url('/local/clientportal/pathways.php')->out(false)]);
                    foreach (
                        ['sesskey' => sesskey(), 'action' => 'signoff', 'assignment' => $a->id, 'task' => $task->id,
                            'returnto' => $userid] as $k => $v
                    ) {
                        $signoffs .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $k, 'value' => $v]);
                    }
                    $signoffs .= html_writer::tag(
                        'button',
                        get_string('signoff', 'local_clientportal', format_string($task->name)),
                        ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-primary']
                    );
                    $signoffs .= html_writer::end_tag('form');
                } else {
                    $signoffs .= html_writer::div(get_string(
                        'waitingsignoff',
                        'local_clientportal',
                        format_string($task->name)
                    ), 'cport-muted');
                }
            }
            $body .= html_writer::div(
                $head . html_writer::div(s($stage . $target), 'cport-muted') . ui::progress($a->percent) . $signoffs,
                'cport-pwitem'
            );
        }
        echo ui::card(
            get_string('nav_pathways', 'local_clientportal'),
            $body ? html_writer::div($body, 'cport-pad') : ui::empty(get_string('nopathwaysforlearner', 'local_clientportal'))
        );
    }
    echo html_writer::end_div();
}

$certs = certificates::for_learner($userid, array_map(fn($r) => (int)$r->courseid, $rows));

/**
 * Certificate links for a course.
 *
 * @param array $items
 * @param scope $scope
 * @param int $userid
 * @return string
 */
function local_clientportal_cert_links(array $items, scope $scope, int $userid): string {
    $out = [];
    foreach ($items as $c) {
        if ($c->state === 'locked') {
            $out[] = html_writer::span(s($c->name) . ': ' . get_string('cert_locked', 'local_clientportal'), 'cport-muted');
            continue;
        }
        $url = $scope->url('/local/clientportal/certificate.php', ['user' => $userid, 'type' => $c->type, 'id' => $c->id]);
        $label = $c->state === 'issued'
            ? get_string('downloadcert', 'local_clientportal', s($c->name))
            : get_string('issuecert', 'local_clientportal', s($c->name));
        $link = html_writer::link(
            $url,
            $label,
            ['class' => 'btn btn-sm ' . ($c->state === 'issued' ? 'btn-primary' : 'btn-outline-primary')]
        );
        if ($c->state === 'issued' && $c->issued) {
            $link .= html_writer::span(get_string('issuedon', 'local_clientportal', userdate(
                $c->issued,
                get_string('strftimedate', 'langconfig')
            )), 'cport-cell-date');
        }
        $out[] = html_writer::div($link, 'mb-1');
    }
    return implode('', $out);
}

if (!$courseid) {
    if (!$rows) {
        echo ui::card(
            get_string('nav_courses', 'local_clientportal'),
            ui::empty(get_string('nolearnercourses', 'local_clientportal'))
        );
        echo ui::footer();
        exit;
    }
    $table = new html_table();
    $table->attributes['class'] = 'table cport-table';
    $table->head = [get_string('course'), get_string('status', 'local_clientportal'), get_string('progress', 'local_clientportal'),
        get_string('enrolled', 'local_clientportal'), get_string('completeddate', 'local_clientportal'),
        get_string('grade', 'local_clientportal'), get_string('lastaccess', 'local_clientportal'),
        get_string('certificates', 'local_clientportal')];
    foreach ($rows as $r) {
        $name = html_writer::link(
            $scope->url('/local/clientportal/learner.php', ['id' => $userid, 'course' => $r->courseid]),
            s($r->coursename),
            ['class' => 'cport-name']
        );
        if ($r->enrolstatus !== report::ENROL_ACTIVE) {
            $name .= html_writer::div(html_writer::span(
                get_string('enrol_' . $r->enrolstatus, 'local_clientportal'),
                'cport-pill cport-pill-' . $r->enrolstatus
            ));
        }
        $name .= html_writer::div(
            get_string('activitiescount', 'local_clientportal', ['done' => $r->done, 'total' => $r->total]),
            'cport-muted'
        );
        $table->data[] = [
            $name,
            ui::status($r->status),
            ui::progress($r->percent),
            ui::date($r->enrolled),
            ui::date($r->completed),
            $r->grade !== '' ? s($r->grade) : html_writer::span('–', 'text-muted'),
            ui::date($r->lastaccess),
            !empty($certs[$r->courseid]) ? local_clientportal_cert_links($certs[$r->courseid], $scope, $userid)
                : html_writer::span('–', 'text-muted'),
        ];
    }
    echo ui::card(
        get_string('nav_courses', 'local_clientportal'),
        html_writer::div(html_writer::table($table), 'cport-table-wrap')
    );
    manager::log($scope->id(), 'learner_viewed', $userid);
    echo ui::footer();
    exit;
}

// One course: activities. A course this client did not enrol the learner in stays private.
if (!$scope->owns($userid, $courseid)) {
    echo html_writer::div(
        html_writer::tag('h3', get_string('privatecourse', 'local_clientportal'), ['class' => 'h5']) .
        html_writer::tag('p', get_string('privatecourse_desc', 'local_clientportal')) .
        html_writer::link(
            $scope->url('/local/clientportal/learner.php', ['id' => $userid]),
            get_string('allcoursesfor', 'local_clientportal', fullname($learner)),
            ['class' => 'btn btn-outline-secondary']
        ),
        'cport-card cport-pad cport-private'
    );
    echo ui::footer();
    exit;
}
$row = null;
foreach ($rows as $r) {
    if ((int)$r->courseid === $courseid) {
        $row = $r;
    }
}
$sections = $report->activities($userid, $courseid);

$summary = html_writer::start_div('cport-stats');
$summary .= ui::stat(
    get_string('status', 'local_clientportal'),
    get_string('status_' . $row->status, 'local_clientportal'),
    '',
    $row->status === report::COMPLETED ? 'good' : ($row->status === report::INPROGRESS ? 'info' : 'warn')
);
$summary .= ui::stat(
    get_string('progress', 'local_clientportal'),
    $row->percent === null ? '–' : $row->percent . '%',
    get_string('activitiescount', 'local_clientportal', ['done' => $row->done, 'total' => $row->total])
);
$summary .= ui::stat(get_string('grade', 'local_clientportal'), $row->grade !== '' ? $row->grade : '–');
$summary .= ui::stat(
    get_string('completeddate', 'local_clientportal'),
    $row->completed ? userdate($row->completed, get_string('strftimedate', 'langconfig')) : '–'
);
$summary .= html_writer::end_div();
echo html_writer::tag('p', html_writer::link(
    $scope->url('/local/clientportal/learner.php', ['id' => $userid]),
    get_string('allcoursesfor', 'local_clientportal', fullname($learner))
), ['class' => 'cport-subtitle']);
echo html_writer::tag('h3', s($row->coursename), ['class' => 'h5 mb-3']);
echo $summary;
if (!empty($certs[$courseid])) {
    echo ui::card(
        get_string('certificates', 'local_clientportal'),
        html_writer::div(local_clientportal_cert_links($certs[$courseid], $scope, $userid), 'cport-pad')
    );
}

if (!$sections) {
    echo ui::card(get_string('activities', 'local_clientportal'), ui::empty(get_string('noactivities', 'local_clientportal')));
    echo ui::footer();
    exit;
}
$table = new html_table();
$table->attributes['class'] = 'table cport-table';
$table->head = [get_string('activity', 'local_clientportal'), get_string('status', 'local_clientportal'),
    get_string('completedat', 'local_clientportal'), get_string('grade', 'local_clientportal')];
foreach ($sections as $section) {
    $cell = new html_table_cell(s($section->name));
    $cell->colspan = 4;
    $cell->attributes['class'] = 'cport-section-title';
    $table->data[] = new html_table_row([$cell]);
    foreach ($section->activities as $a) {
        $name = html_writer::empty_tag('img', ['src' => $a->icon, 'alt' => '', 'class' => 'cport-icon']) . s($a->name) .
            html_writer::span(' · ' . s($a->modname), 'cport-muted');
        if (!$a->tracked) {
            $state = html_writer::span(get_string('notracked', 'local_clientportal'), 'text-muted small');
        } else if ($a->state === COMPLETION_COMPLETE || $a->state === COMPLETION_COMPLETE_PASS) {
            $state = html_writer::span(get_string(
                $a->state === COMPLETION_COMPLETE_PASS ? 'act_passed' : 'act_done',
                'local_clientportal'
            ), 'cport-pill cport-pill-completed');
        } else if ($a->state === COMPLETION_COMPLETE_FAIL || $a->state === COMPLETION_COMPLETE_FAIL_HIDDEN) {
            $state = html_writer::span(get_string('act_failed', 'local_clientportal'), 'cport-pill cport-pill-ready');
        } else if (!$a->available) {
            $state = html_writer::span(get_string('act_locked', 'local_clientportal'), 'cport-pill cport-pill-notstarted');
        } else {
            $state = html_writer::span(get_string('act_todo', 'local_clientportal'), 'cport-pill cport-pill-notstarted');
        }
        $table->data[] = [$name, $state, ui::date($a->time, true),
            $a->grade !== '' ? s($a->grade) : html_writer::span('–', 'text-muted')];
    }
}
echo ui::card(get_string('activities', 'local_clientportal'), html_writer::div(html_writer::table($table), 'cport-table-wrap'));
manager::log($scope->id(), 'learner_course_viewed', $userid, (string)$courseid);
echo ui::footer();
