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
 * Client Portal - read a procedure and acknowledge it. Client staff see the same page as a preview, without the tick box.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_clientportal\clientsettings;
use local_clientportal\procedures\library;
use local_clientportal\scope;

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$clientid = optional_param('client', 0, PARAM_INT);
$versionid = optional_param('version', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

require_login(null, false);
// Learners see procedures their client asks them to read; staff of the client see a preview. Checked below.

$p = $DB->get_record('local_clientportal_proc', ['id' => $id], '*', MUST_EXIST);
$url = new moodle_url('/local/clientportal/procedure.php', array_filter(['id' => $id, 'client' => $clientid,
    'version' => $versionid]));
$syscontext = context_system::instance();
$PAGE->set_context($syscontext);
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');

// Who is looking: a learner of one of their clients, or staff previewing.
$client = null;
foreach (scope::learner_clients((int)$USER->id) as $c) {
    if (
        (!$clientid || (int)$c->id === $clientid) && library::visible_to_learner($p, (int)$c->id, (int)$USER->id)
        && clientsettings::procedures($c)
    ) {
        $client = $c;
        break;
    }
}
$preview = false;
if (!$client) {
    $memberships = scope::memberships((int)$USER->id);
    $isstaff = has_capability('local/clientportal:manageclients', $syscontext);
    foreach ($memberships as $m) {
        $isstaff = $isstaff || (int)$p->clientid === 0 || (int)$m->id === (int)$p->clientid;
    }
    if (!$isstaff) {
        throw new moodle_exception('error_noprocedure', 'local_clientportal');
    }
    $preview = true;
}

$version = library::version($versionid && $preview ? $versionid : (int)$p->currentversionid);
if (!$version || (int)$version->procedureid !== (int)$p->id) {
    throw new moodle_exception('error_noversion', 'local_clientportal');
}
$files = library::files((int)$version->id);

// Opening a file is recorded (when the procedure asks for it), then the file is sent.
if ($action === 'file') {
    $fileid = required_param('file', PARAM_INT);
    foreach ($files as $f) {
        if ((int)$f->get_id() === $fileid) {
            $SESSION->local_clientportal_opened[$p->id . ':' . $version->id] = true;
            redirect(moodle_url::make_pluginfile_url(
                $f->get_contextid(),
                'local_clientportal',
                library::FILEAREA,
                $f->get_itemid(),
                $f->get_filepath(),
                $f->get_filename(),
                false
            ));
        }
    }
    throw new moodle_exception('error_noversion', 'local_clientportal');
}

$key = $p->id . ':' . $version->id;
$started = (int)($SESSION->local_clientportal_procstart[$key] ?? 0);

// Acknowledge.
if (!$preview && $action === 'ack' && confirm_sesskey()) {
    if (!optional_param('agree', 0, PARAM_BOOL)) {
        redirect($url, get_string('proc_tickfirst', 'local_clientportal'), null, \core\output\notification::NOTIFY_WARNING);
    }
    $seconds = $started ? time() - $started : 0;
    $opened = !empty($SESSION->local_clientportal_opened[$key]);
    try {
        library::acknowledge($client, (int)$p->id, $seconds, $opened);
    } catch (moodle_exception $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    unset($SESSION->local_clientportal_procstart[$key], $SESSION->local_clientportal_opened[$key]);
    redirect(
        new moodle_url('/local/clientportal/myprocedures.php', ['client' => $client->id]),
        get_string('proc_ackdone', 'local_clientportal', format_string($p->title)),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}
if (!$started) {
    $SESSION->local_clientportal_procstart[$key] = time();
    $started = time();
}

$title = format_string($p->title);
$PAGE->set_title($title);
$PAGE->set_heading($preview ? get_string('pluginname', 'local_clientportal') : format_string($client->name));
$PAGE->navbar->add(get_string('myprocedures', 'local_clientportal'), new moodle_url('/local/clientportal/myprocedures.php'));
$PAGE->navbar->add($title);

echo $OUTPUT->header();
echo html_writer::start_div('cport-read');
if ($preview) {
    echo $OUTPUT->notification(get_string('proc_previewnote', 'local_clientportal'), 'info');
}
echo html_writer::tag('h2', $title);
$meta = [get_string('proc_versionx', 'local_clientportal', s($version->version)),
    userdate((int)$version->timepublished, get_string('strftimedate', 'langconfig'))];
if ($p->code) {
    array_unshift($meta, s($p->code));
}
echo html_writer::div(implode(' · ', $meta), 'text-muted mb-3');

$last = $preview ? null : library::last_ack((int)$p->id, (int)$USER->id);
$valid = $preview ? null : library::valid_ack((int)$p->id, (int)$USER->id);
if ($last && !$valid && $version->changenote) {
    echo $OUTPUT->notification(html_writer::tag('strong', get_string('proc_whatchanged', 'local_clientportal')) . ' ' .
        s($version->changenote), 'warning');
}
if ($files) {
    $items = '';
    foreach ($files as $f) {
        $link = $preview ? moodle_url::make_pluginfile_url(
            $f->get_contextid(),
            'local_clientportal',
            library::FILEAREA,
            $f->get_itemid(),
            $f->get_filepath(),
            $f->get_filename(),
            false
        )
            : new moodle_url($url, ['action' => 'file', 'file' => $f->get_id()]);
        $items .= html_writer::tag('li', $OUTPUT->pix_icon(file_file_icon($f), '') . ' ' .
            html_writer::link($link, s($f->get_filename()), ['target' => '_blank']) . ' ' .
            html_writer::span(display_size($f->get_filesize()), 'small text-muted'));
    }
    echo html_writer::div(html_writer::tag('strong', get_string('proc_files', 'local_clientportal')) .
        html_writer::tag('ul', $items, ['class' => 'list-unstyled mt-2 mb-0']), 'card card-body mb-3');
}
if (trim(strip_tags((string)$version->content)) !== '') {
    echo html_writer::div(
        format_text($version->content, $version->contentformat, ['context' => $syscontext]),
        'card card-body mb-3 cport-proc-content'
    );
}

if ($preview) {
    echo $OUTPUT->footer();
    exit;
}
if ($valid) {
    echo $OUTPUT->notification(get_string('proc_alreadyack', 'local_clientportal', (object)['version' => s($valid->version),
        'date' => userdate((int)$valid->timeacknowledged, get_string('strftimedatetime', 'langconfig'))]), 'success');
    echo $OUTPUT->footer();
    exit;
}

// The tick box: waits for the minimum time and the file, when the procedure asks for them.
$wait = max(0, (int)$p->mintime - (time() - $started));
$needfile = $p->requirefileopen && $files && empty($SESSION->local_clientportal_opened[$key]);
$form = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'cport-ack card card-body']);
$form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
$form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'ack']);
$attrs = ['type' => 'checkbox', 'name' => 'agree', 'value' => 1, 'id' => 'cport-agree', 'class' => 'form-check-input'];
if ($wait || $needfile) {
    $attrs['disabled'] = 'disabled';
}
$form .= html_writer::div(
    html_writer::empty_tag('input', $attrs) . ' ' .
    html_writer::label(s(clientsettings::ackwording($client, $p)), 'cport-agree', false, ['class' => 'form-check-label']),
    'form-check mb-3'
);
if ($needfile) {
    $form .= html_writer::div(get_string('proc_openfilefirst', 'local_clientportal'), 'small text-muted mb-2');
}
if ($wait) {
    $form .= html_writer::div(get_string('proc_waitx', 'local_clientportal', html_writer::span(
        $wait,
        '',
        ['id' => 'cport-wait']
    )), 'small text-muted mb-2', ['id' => 'cport-waitline']);
}
$form .= html_writer::div(html_writer::tag('button', get_string('proc_acknowledge', 'local_clientportal'), ['type' => 'submit',
    'class' => 'btn btn-primary', 'id' => 'cport-ackbtn']));
$form .= html_writer::end_tag('form');
echo $form;
if ($wait && !$needfile) {
    $PAGE->requires->js_init_code("(function(){var s=$wait;var el=document.getElementById('cport-wait');" .
        "var t=setInterval(function(){s--;if(el){el.textContent=s;}if(s<=0){clearInterval(t);" .
        "document.getElementById('cport-agree').removeAttribute('disabled');" .
        "var l=document.getElementById('cport-waitline');if(l){l.remove();}}},1000);})();");
}
if ($needfile) {
    // Reload after a file is opened so the tick box becomes available.
    $PAGE->requires->js_init_code("document.querySelectorAll('.cport-read a[target=_blank]').forEach(function(a){" .
        "a.addEventListener('click',function(){setTimeout(function(){window.location.reload();},1500);});});");
}
echo html_writer::end_div();
echo $OUTPUT->footer();
