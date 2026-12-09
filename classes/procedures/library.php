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

use local_clientportal\clientsettings;
use local_clientportal\compliance\engine;
use local_clientportal\manager;
use local_clientportal\scope;
use moodle_exception;
use stdClass;

/**
 * Procedures: the library, published versions and read acknowledgements.
 *
 * A procedure has versions. A major version must be acknowledged again by everyone; a minor version (typo, formatting)
 * keeps earlier acknowledgements. Acknowledgements are never edited or deleted here: they are the audit record.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class library {
    /** @var string file area for procedure files, item id = version id */
    public const FILEAREA = 'procedure';

    /** @var string[] statuses */
    public const STATUSES = ['draft', 'published', 'archived'];

    /**
     * Procedures a client can see: its own and shared ones (shared drafts only for site staff).
     *
     * @param scope $scope
     * @param bool $publishedonly
     * @return stdClass[]
     */
    public static function all(scope $scope, bool $publishedonly = false): array {
        global $DB;
        $where = '(p.clientid = :clientid OR (p.clientid = 0 AND (p.status = :pub OR :support = 1)))';
        $params = ['clientid' => $scope->id(), 'pub' => 'published', 'support' => $scope->support ? 1 : 0];
        if ($publishedonly) {
            $where .= ' AND p.status = :pub2';
            $params['pub2'] = 'published';
        }
        return $DB->get_records_sql(
            "SELECT p.*, v.version AS versionlabel, v.timepublished
               FROM {local_clientportal_proc} p
          LEFT JOIN {local_clientportal_procver} v ON v.id = p.currentversionid
              WHERE $where
           ORDER BY p.status DESC, p.title",
            $params
        );
    }

    /**
     * One procedure the client can see.
     *
     * @param scope $scope
     * @param int $id
     * @return stdClass
     */
    public static function get(scope $scope, int $id): stdClass {
        global $DB;
        $p = $DB->get_record('local_clientportal_proc', ['id' => $id]);
        if (!$p || ((int)$p->clientid !== $scope->id() && (int)$p->clientid !== 0)) {
            throw new moodle_exception('error_noprocedure', 'local_clientportal');
        }
        return $p;
    }

    /**
     * Can this person change the procedure? Its own client's managers; shared ones only site staff.
     *
     * @param scope $scope
     * @param stdClass $p
     * @return bool
     */
    public static function can_edit(scope $scope, stdClass $p): bool {
        if (!$scope->is_manager()) {
            return false;
        }
        return (int)$p->clientid === $scope->id() || ((int)$p->clientid === 0 && $scope->support);
    }

    /**
     * Create or update a procedure's details (not its content: that is a published version).
     *
     * @param scope $scope
     * @param stdClass $data id, title, code, category, ownerid, mintime, requirefileopen, reviewdate, ackwording, shared
     * @return int
     */
    public static function save(scope $scope, stdClass $data): int {
        global $DB, $USER;
        if (!$scope->is_manager()) {
            throw new moodle_exception('error_managersonly', 'local_clientportal');
        }
        $now = time();
        $record = (object)[
            'title' => trim((string)$data->title),
            'code' => trim((string)($data->code ?? '')),
            'category' => trim((string)($data->category ?? '')),
            'ownerid' => (int)($data->ownerid ?? 0),
            'mintime' => max(0, min(3600, (int)($data->mintime ?? 0))),
            'requirefileopen' => empty($data->requirefileopen) ? 0 : 1,
            'reviewdate' => (int)($data->reviewdate ?? 0),
            'ackwording' => trim((string)($data->ackwording ?? '')),
            'usermodified' => (int)$USER->id,
            'timemodified' => $now,
        ];
        if ($record->title === '') {
            throw new moodle_exception('error_notitle', 'local_clientportal');
        }
        if (!empty($data->id)) {
            $old = self::get($scope, (int)$data->id);
            if (!self::can_edit($scope, $old)) {
                throw new moodle_exception('error_notyourprocedure', 'local_clientportal');
            }
            $record->id = $old->id;
            if ((int)$old->reviewdate !== $record->reviewdate) {
                $record->reviewsent = 0;
            }
            $DB->update_record('local_clientportal_proc', $record);
            manager::log($scope->id(), 'procedure_updated', null, $record->title);
            return (int)$old->id;
        }
        $record->clientid = $scope->support && !empty($data->shared) ? 0 : $scope->id();
        $record->status = 'draft';
        $record->currentversionid = 0;
        $record->timecreated = $now;
        $id = (int)$DB->insert_record('local_clientportal_proc', $record);
        manager::log($scope->id(), 'procedure_created', null, $record->title);
        return $id;
    }

    /**
     * Publish a new version. The first version is always major.
     *
     * @param scope $scope
     * @param int $procedureid
     * @param stdClass $data version, content (array text/format or string), contentformat, changenote, major, files (draft id)
     * @return int version id
     */
    public static function publish(scope $scope, int $procedureid, stdClass $data): int {
        global $DB, $USER;
        $p = self::get($scope, $procedureid);
        if (!self::can_edit($scope, $p)) {
            throw new moodle_exception('error_notyourprocedure', 'local_clientportal');
        }
        $content = $data->content ?? '';
        $format = (int)($data->contentformat ?? FORMAT_HTML);
        if (is_array($content)) {
            $format = (int)($content['format'] ?? FORMAT_HTML);
            $content = (string)($content['text'] ?? '');
        }
        $seq = (int)$DB->get_field('local_clientportal_procver', 'COALESCE(MAX(seq), 0)', ['procedureid' => $p->id]) + 1;
        $label = trim((string)($data->version ?? ''));
        if ($label === '') {
            $label = self::next_label($p, !empty($data->major) || $seq === 1);
        }
        $now = time();
        $version = (object)[
            'procedureid' => $p->id,
            'seq' => $seq,
            'version' => \core_text::substr($label, 0, 20),
            'content' => $content,
            'contentformat' => $format,
            'changenote' => trim((string)($data->changenote ?? '')),
            'major' => $seq === 1 || !empty($data->major) ? 1 : 0,
            'publishedby' => (int)$USER->id,
            'timepublished' => $now,
        ];
        $version->id = (int)$DB->insert_record('local_clientportal_procver', $version);
        if (!empty($data->files)) {
            file_save_draft_area_files(
                (int)$data->files,
                \context_system::instance()->id,
                'local_clientportal',
                self::FILEAREA,
                $version->id,
                self::file_options()
            );
        }
        if (trim(strip_tags($content)) === '' && !self::files($version->id)) {
            $DB->delete_records('local_clientportal_procver', ['id' => $version->id]);
            throw new moodle_exception('error_procempty', 'local_clientportal');
        }
        $DB->update_record('local_clientportal_proc', (object)['id' => $p->id, 'currentversionid' => $version->id,
            'status' => 'published', 'timemodified' => $now]);
        manager::log(
            $scope->id(),
            $version->major ? 'procedure_published_major' : 'procedure_published_minor',
            null,
            $p->title . ' ' . $version->version
        );
        // Assigned people move on now: a major version re-opens their cycle on the next run.
        if ($version->major && $seq > 1) {
            (new engine())->run_items('procedure', (int)$p->id);
        }
        return $version->id;
    }

    /**
     * Archive (or restore) a procedure. Archived procedures stop being required; history stays.
     *
     * @param scope $scope
     * @param int $id
     * @param bool $archive
     */
    public static function archive(scope $scope, int $id, bool $archive): void {
        global $DB;
        $p = self::get($scope, $id);
        if (!self::can_edit($scope, $p)) {
            throw new moodle_exception('error_notyourprocedure', 'local_clientportal');
        }
        $status = $archive ? 'archived' : ($p->currentversionid ? 'published' : 'draft');
        $DB->update_record('local_clientportal_proc', (object)['id' => $p->id, 'status' => $status, 'timemodified' => time()]);
        manager::log($scope->id(), $archive ? 'procedure_archived' : 'procedure_restored', null, $p->title);
    }

    /**
     * Suggested label for the next version: 1.0, then 1.1 for minor, 2.0 for major.
     *
     * @param stdClass $p
     * @param bool $major
     * @return string
     */
    public static function next_label(stdClass $p, bool $major): string {
        global $DB;
        $current = $p->currentversionid ? (string)$DB->get_field(
            'local_clientportal_procver',
            'version',
            ['id' => $p->currentversionid]
        ) : '';
        if (!preg_match('/^(\d+)(?:\.(\d+))?$/', $current, $m)) {
            return $current === '' ? '1.0' : ($major ? '2.0' : $current . '.1');
        }
        return $major ? ((int)$m[1] + 1) . '.0' : $m[1] . '.' . ((int)($m[2] ?? 0) + 1);
    }

    /**
     * A version.
     *
     * @param int $versionid
     * @return stdClass|null
     */
    public static function version(int $versionid): ?stdClass {
        global $DB;
        return $DB->get_record('local_clientportal_procver', ['id' => $versionid]) ?: null;
    }

    /**
     * Every version of a procedure, newest first.
     *
     * @param int $procedureid
     * @return stdClass[]
     */
    public static function versions(int $procedureid): array {
        global $DB;
        return $DB->get_records('local_clientportal_procver', ['procedureid' => $procedureid], 'seq DESC');
    }

    /**
     * The sequence an acknowledgement must reach: the latest major version.
     *
     * @param int $procedureid
     * @return int
     */
    public static function required_seq(int $procedureid): int {
        global $DB;
        return (int)$DB->get_field_sql(
            'SELECT COALESCE(MAX(seq), 0) FROM {local_clientportal_procver} WHERE procedureid = ? AND major = 1',
            [$procedureid]
        );
    }

    /**
     * The learner's acknowledgement that still counts (of the latest major version or later), if any.
     *
     * @param int $procedureid
     * @param int $userid
     * @param int $since only acknowledgements made at or after this time
     * @return stdClass|null with ->version and ->seq
     */
    public static function valid_ack(int $procedureid, int $userid, int $since = 0): ?stdClass {
        global $DB;
        $required = self::required_seq($procedureid);
        if (!$required) {
            return null;
        }
        $rows = $DB->get_records_sql(
            "SELECT a.*, v.version, v.seq
               FROM {local_clientportal_procack} a
               JOIN {local_clientportal_procver} v ON v.id = a.versionid
              WHERE a.procedureid = :pid AND a.userid = :uid AND v.seq >= :seq AND a.timeacknowledged >= :since
           ORDER BY a.timeacknowledged DESC, a.id DESC",
            ['pid' => $procedureid, 'uid' => $userid, 'seq' => $required, 'since' => $since],
            0,
            1
        );
        return $rows ? reset($rows) : null;
    }

    /**
     * The learner's latest acknowledgement of any version.
     *
     * @param int $procedureid
     * @param int $userid
     * @return stdClass|null
     */
    public static function last_ack(int $procedureid, int $userid): ?stdClass {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT a.*, v.version, v.seq
               FROM {local_clientportal_procack} a
               JOIN {local_clientportal_procver} v ON v.id = a.versionid
              WHERE a.procedureid = :pid AND a.userid = :uid
           ORDER BY a.timeacknowledged DESC, a.id DESC",
            ['pid' => $procedureid, 'uid' => $userid],
            0,
            1
        );
        return $rows ? reset($rows) : null;
    }

    /**
     * Record that the signed-in learner read and understood the current version.
     *
     * @param stdClass $client the learner's client
     * @param int $procedureid
     * @param int $seconds time spent on the page
     * @param bool $fileopened
     * @return stdClass the acknowledgement
     */
    public static function acknowledge(stdClass $client, int $procedureid, int $seconds, bool $fileopened): stdClass {
        global $DB, $USER;
        if (\core\session\manager::is_loggedinas()) {
            throw new moodle_exception('error_ackloginas', 'local_clientportal');
        }
        $p = $DB->get_record('local_clientportal_proc', ['id' => $procedureid], '*', MUST_EXIST);
        if ($p->status !== 'published' || ((int)$p->clientid !== (int)$client->id && (int)$p->clientid !== 0)) {
            throw new moodle_exception('error_noprocedure', 'local_clientportal');
        }
        if (!self::visible_to_learner($p, (int)$client->id, (int)$USER->id)) {
            throw new moodle_exception('error_noprocedure', 'local_clientportal');
        }
        if ((int)$p->mintime > 0 && $seconds < (int)$p->mintime) {
            throw new moodle_exception('error_acktooquick', 'local_clientportal', '', (int)$p->mintime);
        }
        if ($p->requirefileopen && self::files((int)$p->currentversionid) && !$fileopened) {
            throw new moodle_exception('error_ackfile', 'local_clientportal');
        }
        $ack = (object)[
            'procedureid' => $p->id,
            'versionid' => (int)$p->currentversionid,
            'userid' => (int)$USER->id,
            'clientid' => (int)$client->id,
            'timeacknowledged' => time(),
            'secondsonpage' => max(0, $seconds),
            'fileopened' => $fileopened ? 1 : 0,
            'ip' => \core_text::substr(getremoteaddr(), 0, 45),
        ];
        $ack->id = (int)$DB->insert_record('local_clientportal_procack', $ack);
        manager::log((int)$client->id, 'procedure_acknowledged', (int)$USER->id, $p->title);
        (new engine())->complete_item('procedure', (int)$p->id, (int)$USER->id);
        return $ack;
    }

    /**
     * Can the learner open this procedure? When it is required of them, or published by their client.
     *
     * @param stdClass $p
     * @param int $clientid
     * @param int $userid
     * @return bool
     */
    public static function visible_to_learner(stdClass $p, int $clientid, int $userid): bool {
        global $DB;
        if ($p->status !== 'published') {
            return false;
        }
        if ((int)$p->clientid === $clientid) {
            return true;
        }
        return $DB->record_exists('local_clientportal_cdue', ['clientid' => $clientid, 'userid' => $userid,
            'itemtype' => 'procedure', 'itemid' => $p->id]);
    }

    /**
     * Procedures a learner has been asked to read in a client, with their latest cycle.
     *
     * @param int $clientid
     * @param int $userid
     * @return stdClass[]
     */
    public static function for_learner(int $clientid, int $userid): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT d.*, p.title, p.code, p.category
               FROM {local_clientportal_cdue} d
               JOIN {local_clientportal_proc} p ON p.id = d.itemid
               JOIN {local_clientportal_crule} r ON r.id = d.ruleid
              WHERE d.clientid = :clientid AND d.userid = :userid AND d.itemtype = 'procedure' AND d.status <> 'cancelled'
                AND p.status = 'published'
                AND NOT EXISTS (SELECT 1 FROM {local_clientportal_cdue} d2
                                 WHERE d2.ruleid = d.ruleid AND d2.userid = d.userid AND d2.cycle > d.cycle)
           ORDER BY d.status DESC, d.timedue, p.title",
            ['clientid' => $clientid, 'userid' => $userid]
        );
    }

    /**
     * Acknowledgement report for one procedure: everyone it is required of, with the version they acknowledged.
     *
     * @param scope $scope
     * @param int $procedureid
     * @return stdClass[] cycle rows with ->state (acknowledged, ontrack, duesoon, overdue, reread) and ->ack
     */
    public static function report(scope $scope, int $procedureid): array {
        $rows = \local_clientportal\compliance\view::rows($scope, ['itemtype' => 'procedure', 'itemid' => $procedureid]);
        $required = self::required_seq($procedureid);
        foreach ($rows as $row) {
            $row->ack = self::last_ack($procedureid, (int)$row->userid);
            $row->reread = $row->state !== 'completed' && $row->ack && (int)$row->ack->seq < $required;
        }
        return $rows;
    }

    /**
     * Files of a version.
     *
     * @param int $versionid
     * @return \stored_file[]
     */
    public static function files(int $versionid): array {
        if (!$versionid) {
            return [];
        }
        $fs = get_file_storage();
        return $fs->get_area_files(
            \context_system::instance()->id,
            'local_clientportal',
            self::FILEAREA,
            $versionid,
            'filename',
            false
        );
    }

    /**
     * File manager options for procedure files.
     *
     * @return array
     */
    public static function file_options(): array {
        return ['subdirs' => 0, 'maxfiles' => 10, 'maxbytes' => 50 * 1024 * 1024,
            'accepted_types' => ['.pdf', '.docx', '.doc', '.pptx', '.xlsx', '.odt', '.txt', 'image']];
    }

    /**
     * Can the signed-in user download a procedure file? Staff of the procedure's client (or any client for shared ones),
     * site staff, and learners it is visible to.
     *
     * @param int $versionid
     * @return bool
     */
    public static function can_download(int $versionid): bool {
        global $DB, $USER;
        $v = self::version($versionid);
        if (!$v) {
            return false;
        }
        $p = $DB->get_record('local_clientportal_proc', ['id' => $v->procedureid]);
        if (!$p) {
            return false;
        }
        if (has_capability('local/clientportal:manageclients', \context_system::instance())) {
            return true;
        }
        foreach (scope::memberships((int)$USER->id) as $m) {
            if ((int)$p->clientid === 0 || (int)$p->clientid === (int)$m->id) {
                return true;
            }
        }
        foreach (scope::learner_clients((int)$USER->id) as $c) {
            if (self::visible_to_learner($p, (int)$c->id, (int)$USER->id)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Owners to choose from: the client's managers and representatives.
     *
     * @param scope $scope
     * @return string[] user id => name
     */
    public static function owner_options(scope $scope): array {
        $out = [0 => get_string('none')];
        foreach (manager::get_members($scope->id()) as $m) {
            if ($m->role !== manager::ROLE_TRAINER) {
                $out[(int)$m->id] = fullname($m);
            }
        }
        return $out;
    }

    /**
     * Is the procedure feature on for this client? Throws when it is not.
     *
     * @param scope $scope
     */
    public static function require_enabled(scope $scope): void {
        if (!clientsettings::procedures($scope->client)) {
            throw new moodle_exception('error_proceduresoff', 'local_clientportal');
        }
    }
}
