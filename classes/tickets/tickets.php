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

use local_clientportal\clientsettings;
use local_clientportal\compliance\engine;
use local_clientportal\manager;
use local_clientportal\scope;
use moodle_exception;
use stdClass;

/**
 * Licences, tickets and cards held by learners, with photo proof, verification and expiry.
 *
 * A ticket is never edited once checked: a renewal or correction is a new record that replaces the old one, so the
 * history stays.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tickets {
    /** @var string file area for proof, item id = ticket id */
    public const FILEAREA = 'ticketproof';

    /** @var int longest side of a stored photo, in pixels */
    public const MAXPX = 2000;

    /** @var string[] statuses that count as holding the ticket */
    public const VALID = ['verified', 'selfdeclared'];

    /**
     * Add a ticket for a learner.
     *
     * @param stdClass $client
     * @param int $userid
     * @param stdClass $type
     * @param stdClass $data number, issuer, classes (array or text), state, issuedate, expirydate, note, front, back (draft ids)
     * @param int $addedby
     * @return stdClass the ticket
     */
    public static function add(stdClass $client, int $userid, stdClass $type, stdClass $data, int $addedby): stdClass {
        global $DB;
        if ((int)$type->clientid !== (int)$client->id || !$type->enabled) {
            throw new moodle_exception('error_notickettype', 'local_clientportal');
        }
        if (!scope::is_learner((int)$client->id, $userid)) {
            throw new moodle_exception('error_notlearner', 'local_clientportal');
        }
        $classes = $data->classes ?? '';
        if (is_array($classes)) {
            $classes = implode("\n", array_keys(array_filter($classes)) ?: array_values($classes));
        }
        $classes = types::clean_lines((string)$classes);
        $allowed = types::classes($type);
        if ($allowed) {
            $classes = implode("\n", array_values(array_intersect(types::lines($classes), $allowed)));
        }
        $expiry = $type->expires ? (int)($data->expirydate ?? 0) : 0;
        $issue = (int)($data->issuedate ?? 0);
        if ($type->expires && !$expiry && $type->defaultmonths && $issue) {
            $expiry = self::add_months($issue, (int)$type->defaultmonths);
        }
        if ($expiry) {
            $expiry = usergetmidnight($expiry, \core_date::get_server_timezone()) + DAYSECS - 1;
        }
        $mode = types::verification($client, $type);
        $now = time();
        $previous = self::current((int)$client->id, $userid, (int)$type->id);
        $ticket = (object)[
            'clientid' => (int)$client->id,
            'userid' => $userid,
            'typeid' => (int)$type->id,
            'number' => \core_text::substr(trim((string)($data->number ?? '')), 0, 100),
            'issuer' => \core_text::substr(trim((string)($data->issuer ?? '')), 0, 255),
            'classes' => $classes,
            'state' => in_array($data->state ?? '', types::STATES, true) ? $data->state : null,
            'issuedate' => $issue,
            'expirydate' => $expiry,
            'status' => $mode === 'selfdeclared' ? 'selfdeclared' : 'pending',
            'verifiedby' => 0,
            'timeverified' => 0,
            'registerchecked' => 0,
            'note' => trim((string)($data->note ?? '')),
            'replacesid' => $previous ? (int)$previous->id : 0,
            'hasproof' => 0,
            'sent' => '',
            'lastexpired' => 0,
            'addedby' => $addedby,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $ticket->id = (int)$DB->insert_record('local_clientportal_ticket', $ticket);
        $count = 0;
        foreach (['front', 'back'] as $side) {
            if (!empty($data->$side)) {
                $count += self::save_proof($ticket->id, (int)$data->$side, $side);
            }
        }
        if (!empty($data->files)) {
            $count += self::save_proof($ticket->id, (int)$data->files, 'file');
        }
        if ($count) {
            $ticket->hasproof = 1;
            $DB->set_field('local_clientportal_ticket', 'hasproof', 1, ['id' => $ticket->id]);
        }
        manager::log((int)$client->id, 'ticket_added', $userid, format_string($type->name));
        if ($ticket->status === 'selfdeclared') {
            self::now_valid($ticket);
        }
        return $ticket;
    }

    /**
     * Verify a pending ticket. Nobody verifies their own.
     *
     * @param scope $scope
     * @param int $ticketid
     * @param bool $registerchecked checked against the regulator's register
     * @param string $note
     * @return stdClass
     */
    public static function verify(scope $scope, int $ticketid, bool $registerchecked = false, string $note = ''): stdClass {
        global $DB, $USER;
        $ticket = self::get($scope, $ticketid);
        self::require_can_check($scope, $ticket);
        if ($ticket->status !== 'pending') {
            throw new moodle_exception('error_ticketnotpending', 'local_clientportal');
        }
        $ticket->status = 'verified';
        $ticket->verifiedby = (int)$USER->id;
        $ticket->timeverified = time();
        $ticket->registerchecked = $registerchecked ? 1 : 0;
        if (trim($note) !== '') {
            $ticket->note = trim(trim((string)$ticket->note) . "\n" . trim($note));
        }
        $ticket->timemodified = time();
        $DB->update_record('local_clientportal_ticket', $ticket);
        manager::log($scope->id(), 'ticket_verified', (int)$ticket->userid, types::name((int)$ticket->typeid));
        notifier::result($scope->client, $ticket, 'verified');
        self::now_valid($ticket);
        return $ticket;
    }

    /**
     * Reject a pending ticket with a reason the learner sees.
     *
     * @param scope $scope
     * @param int $ticketid
     * @param string $reason
     * @return stdClass
     */
    public static function reject(scope $scope, int $ticketid, string $reason): stdClass {
        global $DB, $USER;
        $ticket = self::get($scope, $ticketid);
        self::require_can_check($scope, $ticket);
        if ($ticket->status !== 'pending') {
            throw new moodle_exception('error_ticketnotpending', 'local_clientportal');
        }
        if (trim($reason) === '') {
            throw new moodle_exception('error_noreason', 'local_clientportal');
        }
        $ticket->status = 'rejected';
        $ticket->rejectreason = trim($reason);
        $ticket->verifiedby = (int)$USER->id;
        $ticket->timeverified = time();
        $ticket->timemodified = time();
        $DB->update_record('local_clientportal_ticket', $ticket);
        manager::log($scope->id(), 'ticket_rejected', (int)$ticket->userid, types::name((int)$ticket->typeid));
        notifier::result($scope->client, $ticket, 'rejected');
        return $ticket;
    }

    /**
     * A ticket became valid: older tickets of the type are superseded, blocks are lifted, requirements complete and
     * Training Matrix is updated.
     *
     * @param stdClass $ticket
     */
    public static function now_valid(stdClass $ticket): void {
        global $DB;
        $DB->set_field_select(
            'local_clientportal_ticket',
            'status',
            'superseded',
            "clientid = ? AND userid = ? AND typeid = ? AND id < ? AND status IN ('verified', 'selfdeclared', 'pending')",
            [$ticket->clientid, $ticket->userid, $ticket->typeid, $ticket->id]
        );
        expiry::lift_blocks((int)$ticket->userid, (int)$ticket->typeid, (int)$ticket->clientid);
        (new engine())->complete_item('ticket', (int)$ticket->typeid, (int)$ticket->userid);
        expiry::sync_matrix($ticket);
    }

    /**
     * One ticket of this client.
     *
     * @param scope $scope
     * @param int $id
     * @return stdClass
     */
    public static function get(scope $scope, int $id): stdClass {
        global $DB;
        $ticket = $DB->get_record('local_clientportal_ticket', ['id' => $id, 'clientid' => $scope->id()]);
        if (!$ticket) {
            throw new moodle_exception('error_noticket', 'local_clientportal');
        }
        return $ticket;
    }

    /**
     * Stop unless this person may check the ticket.
     *
     * @param scope $scope
     * @param stdClass $ticket
     */
    public static function require_can_check(scope $scope, stdClass $ticket): void {
        global $USER;
        if (!$scope->can_verify()) {
            throw new moodle_exception('error_cannotverify', 'local_clientportal');
        }
        if ((int)$ticket->userid === (int)$USER->id || \core\session\manager::is_loggedinas()) {
            throw new moodle_exception('error_verifyown', 'local_clientportal');
        }
    }

    /**
     * The learner's latest ticket of a type that is not rejected or superseded.
     *
     * @param int $clientid
     * @param int $userid
     * @param int $typeid
     * @return stdClass|null
     */
    public static function current(int $clientid, int $userid, int $typeid): ?stdClass {
        global $DB;
        $rows = $DB->get_records_select(
            'local_clientportal_ticket',
            "clientid = ? AND userid = ? AND typeid = ? AND status IN ('pending', 'verified', 'selfdeclared')",
            [$clientid, $userid, $typeid],
            'id DESC',
            '*',
            0,
            1
        );
        return $rows ? reset($rows) : null;
    }

    /**
     * The learner's ticket of a type that counts now (checked or self-declared, in date, with the classes asked for).
     *
     * @param int $clientid
     * @param int $userid
     * @param int $typeid
     * @param string[] $classes classes that must be held
     * @param int|null $now
     * @return stdClass|null
     */
    public static function valid_for(int $clientid, int $userid, int $typeid, array $classes = [], ?int $now = null): ?stdClass {
        global $DB;
        $now = $now ?? time();
        $rows = $DB->get_records_select(
            'local_clientportal_ticket',
            "clientid = ? AND userid = ? AND typeid = ? AND status IN ('verified', 'selfdeclared')
                AND (expirydate = 0 OR expirydate > ?)",
            [$clientid, $userid, $typeid, $now],
            'expirydate DESC, id DESC'
        );
        foreach ($rows as $row) {
            if (!$classes || !array_diff($classes, types::lines((string)$row->classes))) {
                return $row;
            }
        }
        return null;
    }

    /**
     * Does a ticket count now?
     *
     * @param stdClass $ticket
     * @param int|null $now
     * @return bool
     */
    public static function is_valid(stdClass $ticket, ?int $now = null): bool {
        $now = $now ?? time();
        return in_array($ticket->status, self::VALID, true) && (!$ticket->expirydate || (int)$ticket->expirydate > $now);
    }

    /**
     * Status for display: pending, rejected, superseded, expired, expiring (within 30 days), valid or selfdeclared,
     * plus noproof when there is no photo or file.
     *
     * @param stdClass $ticket
     * @param int|null $now
     * @return string
     */
    public static function state(stdClass $ticket, ?int $now = null): string {
        $now = $now ?? time();
        if (in_array($ticket->status, ['pending', 'rejected', 'superseded'], true)) {
            return $ticket->status;
        }
        if ($ticket->expirydate && (int)$ticket->expirydate <= $now) {
            return 'expired';
        }
        if ($ticket->expirydate && (int)$ticket->expirydate <= $now + 30 * DAYSECS) {
            return 'expiring';
        }
        if (!$ticket->hasproof) {
            return 'noproof';
        }
        return $ticket->status === 'selfdeclared' ? 'selfdeclared' : 'valid';
    }

    /**
     * Status chip.
     *
     * @param stdClass $ticket
     * @return string
     */
    public static function chip(stdClass $ticket): string {
        $state = self::state($ticket);
        $tone = ['valid' => 'completed', 'selfdeclared' => 'completed', 'expiring' => 'expiring_soon', 'expired' => 'expired',
            'pending' => 'in_progress', 'rejected' => 'expired', 'superseded' => 'not_started', 'noproof' => 'expiring_soon'];
        return \html_writer::span(get_string('tstate_' . $state, 'local_clientportal'), 'cport-chip cport-chip-' . $tone[$state]);
    }

    /**
     * The client's tickets (latest per learner and type unless history is asked for), for reports.
     *
     * @param scope $scope
     * @param array $filters typeid, userid, groupid, state, history (bool), userids (int[])
     * @return stdClass[] with type name and the learner's names
     */
    public static function list(scope $scope, array $filters = []): array {
        global $DB;
        [$join, $where, $params] = $scope->learner_sql('u', 'tl');
        $params['clientid'] = $scope->id();
        $extra = '';
        foreach (['typeid', 'userid'] as $f) {
            if (!empty($filters[$f])) {
                $extra .= " AND t.$f = :$f";
                $params[$f] = (int)$filters[$f];
            }
        }
        if (!empty($filters['groupid'])) {
            $extra .= ' AND EXISTS (SELECT 1 FROM {local_clientportal_groupmem} gm WHERE gm.userid = u.id AND gm.groupid = :gid)';
            $params['gid'] = (int)$filters['groupid'];
        }
        if (isset($filters['userids'])) {
            if (!$filters['userids']) {
                return [];
            }
            [$in, $inparams] = $DB->get_in_or_equal($filters['userids'], SQL_PARAMS_NAMED, 'tu');
            $extra .= " AND t.userid $in";
            $params += $inparams;
        }
        if (empty($filters['history'])) {
            $extra .= " AND t.status <> 'superseded'
                AND NOT EXISTS (SELECT 1 FROM {local_clientportal_ticket} t2
                                 WHERE t2.clientid = t.clientid AND t2.userid = t.userid AND t2.typeid = t.typeid
                                   AND t2.id > t.id AND t2.status <> 'superseded')";
        }
        $names = \core_user\fields::for_name()->get_sql('u', false, '', '', false);
        $rows = $DB->get_records_sql(
            "SELECT t.*, tt.name AS typename, tt.expires AS typeexpires, u.email, {$names->selects}
               FROM {local_clientportal_ticket} t
               JOIN {local_clientportal_tickettype} tt ON tt.id = t.typeid
               JOIN {user} u ON u.id = t.userid
               $join
              WHERE $where AND t.clientid = :clientid $extra
           ORDER BY u.lastname, u.firstname, tt.sortorder, tt.name, t.id DESC",
            $params + $names->params
        );
        $now = time();
        foreach ($rows as $id => $row) {
            $row->tstate = self::state($row, $now);
            if (!empty($filters['state'])) {
                $want = $filters['state'];
                $match = $want === $row->tstate
                    || ($want === 'expiring90' && $row->expirydate > $now && $row->expirydate <= $now + 90 * DAYSECS
                        && in_array($row->status, self::VALID, true))
                    || ($want === 'expiring60' && $row->expirydate > $now && $row->expirydate <= $now + 60 * DAYSECS
                        && in_array($row->status, self::VALID, true))
                    || ($want === 'valid' && $row->tstate === 'selfdeclared');
                if (!$match) {
                    unset($rows[$id]);
                }
            }
        }
        return $rows;
    }

    /**
     * People whose rules ask for a ticket type they do not validly hold.
     *
     * @param scope $scope
     * @return stdClass[] open ticket cycles with ->typename and ->current (their latest ticket, if any)
     */
    public static function missing(scope $scope): array {
        $rows = \local_clientportal\compliance\view::rows($scope, ['itemtype' => 'ticket']);
        $out = [];
        foreach ($rows as $row) {
            if ($row->status === 'open') {
                $row->current = self::current($scope->id(), (int)$row->userid, (int)$row->itemid);
                $out[] = $row;
            }
        }
        return $out;
    }

    /**
     * Pending tickets waiting to be checked.
     *
     * @param scope $scope
     * @return stdClass[]
     */
    public static function pending(scope $scope): array {
        return array_filter(self::list($scope), fn($t) => $t->status === 'pending');
    }

    /**
     * Proof files of a ticket.
     *
     * @param int $ticketid
     * @return \stored_file[]
     */
    public static function files(int $ticketid): array {
        $files = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_clientportal',
            self::FILEAREA,
            $ticketid,
            'filepath, filename',
            false
        );
        // Front first, then back, then any other file.
        $order = ['/front/' => 0, '/back/' => 1];
        uasort($files, fn($a, $b) => [$order[$a->get_filepath()] ?? 2, $a->get_filename()]
            <=> [$order[$b->get_filepath()] ?? 2, $b->get_filename()]);
        return $files;
    }

    /**
     * Move uploaded proof into the ticket's area: photos are scaled to at most 2000 px and re-saved, which removes EXIF
     * data such as location.
     *
     * @param int $ticketid
     * @param int $draftid
     * @param string $side front, back or file (folder the files go in)
     * @return int files saved
     */
    public static function save_proof(int $ticketid, int $draftid, string $side): int {
        global $USER;
        $fs = get_file_storage();
        $usercontext = \context_user::instance((int)$USER->id);
        $syscontext = \context_system::instance();
        $max = (int)clientsettings::site('ticketproofmaxsize') * 1024 * 1024;
        $count = 0;
        foreach ($fs->get_area_files($usercontext->id, 'user', 'draft', $draftid, 'id', false) as $file) {
            if ($max && $file->get_filesize() > $max) {
                continue;
            }
            $mime = $file->get_mimetype();
            $isimage = in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
            if (!$isimage && $mime !== 'application/pdf') {
                continue;
            }
            $record = ['contextid' => $syscontext->id, 'component' => 'local_clientportal', 'filearea' => self::FILEAREA,
                'itemid' => $ticketid, 'filepath' => '/' . $side . '/', 'filename' => clean_param(
                    $file->get_filename(),
                    PARAM_FILE
                ), 'userid' => (int)$USER->id];
            if (
                $fs->file_exists(
                    $syscontext->id,
                    'local_clientportal',
                    self::FILEAREA,
                    $ticketid,
                    $record['filepath'],
                    $record['filename']
                )
            ) {
                $record['filename'] = time() . '-' . $record['filename'];
            }
            $content = $isimage ? self::clean_image($file->get_content(), $mime) : null;
            if ($content !== null) {
                $record['filename'] = preg_replace('/\.(png|webp|gif|jpe?g)$/i', '', $record['filename']) .
                    ($mime === 'image/png' ? '.png' : '.jpg');
                $fs->create_file_from_string($record, $content);
            } else if (!$isimage) {
                $fs->create_file_from_storedfile($record, $file);
            } else {
                continue;
            }
            $count++;
        }
        return $count;
    }

    /**
     * Scale a photo down and re-encode it (dropping EXIF and other metadata).
     *
     * @param string $content
     * @param string $mime
     * @return string|null
     */
    public static function clean_image(string $content, string $mime): ?string {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }
        $img = @imagecreatefromstring($content);
        if (!$img) {
            return null;
        }
        // Phone photos carry their rotation in EXIF; apply it before the EXIF goes.
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($content));
            $angle = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
            if ($angle) {
                $rotated = imagerotate($img, $angle, 0);
                if ($rotated) {
                    imagedestroy($img);
                    $img = $rotated;
                }
            }
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, self::MAXPX / max($w, $h));
        if ($scale < 1) {
            $nw = (int)round($w * $scale);
            $nh = (int)round($h * $scale);
            $small = imagecreatetruecolor($nw, $nh);
            imagealphablending($small, false);
            imagesavealpha($small, true);
            imagecopyresampled($small, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($img);
            $img = $small;
        }
        ob_start();
        if ($mime === 'image/png') {
            imagepng($img, null, 6);
        } else {
            imagejpeg($img, null, 85);
        }
        $out = ob_get_clean();
        imagedestroy($img);
        return $out === false ? null : $out;
    }

    /**
     * Can the signed-in user see a ticket's proof? The learner, the client's managers, representatives and verifiers,
     * and site staff. Never other learners.
     *
     * @param int $ticketid
     * @return bool
     */
    public static function can_view(int $ticketid): bool {
        global $DB, $USER;
        $ticket = $DB->get_record('local_clientportal_ticket', ['id' => $ticketid]);
        if (!$ticket) {
            return false;
        }
        if ((int)$ticket->userid === (int)$USER->id) {
            return true;
        }
        if (has_capability('local/clientportal:manageclients', \context_system::instance())) {
            return true;
        }
        $m = $DB->get_record('local_clientportal_member', ['clientid' => $ticket->clientid, 'userid' => $USER->id]);
        return $m && ($m->role !== manager::ROLE_TRAINER || $m->verifier);
    }

    /**
     * Add months to a time.
     *
     * @param int $time
     * @param int $months
     * @return int
     */
    public static function add_months(int $time, int $months): int {
        $d = new \DateTime('@' . $time);
        $d->setTimezone(\core_date::get_server_timezone_object());
        $d->modify('+' . $months . ' months');
        return $d->getTimestamp();
    }

    /**
     * File manager options for proof.
     *
     * @return array
     */
    public static function file_options(): array {
        return ['subdirs' => 0, 'maxfiles' => 1, 'maxbytes' => (int)clientsettings::site('ticketproofmaxsize') * 1024 * 1024,
            'accepted_types' => ['image', '.pdf']];
    }
}
