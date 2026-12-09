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

namespace local_clientportal\compliance;

use local_clientportal\clientsettings;
use local_clientportal\procedures\library;
use local_clientportal\tickets\tickets;
use local_clientportal\tickets\types;
use moodle_url;
use stdClass;

/**
 * What a rule can require: a course (completion), a procedure (read and acknowledged) or a licence or ticket (a valid
 * one held). The rule engine asks this class what "done" means for each.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class items {
    /** @var string[] item types */
    public const TYPES = ['course', 'procedure', 'ticket'];

    /** @var array names already looked up */
    protected static array $names = [];

    /**
     * The item a rule or cycle row is about: [type, id].
     *
     * @param stdClass $r rule or cycle row
     * @return array
     */
    public static function key(stdClass $r): array {
        $type = in_array($r->itemtype ?? 'course', self::TYPES, true) ? ($r->itemtype ?? 'course') : 'course';
        return [$type, $type === 'course' ? (int)$r->courseid : (int)$r->itemid];
    }

    /**
     * The item's name.
     *
     * @param stdClass $r rule or cycle row
     * @return string
     */
    public static function name(stdClass $r): string {
        global $DB;
        [$type, $id] = self::key($r);
        $k = $type . ':' . $id;
        if (!isset(self::$names[$k])) {
            if ($type === 'procedure') {
                $title = $DB->get_field('local_clientportal_proc', 'title', ['id' => $id]);
                self::$names[$k] = $title === false ? (string)$id : format_string($title);
            } else if ($type === 'ticket') {
                self::$names[$k] = types::name($id);
            } else {
                self::$names[$k] = rules::course_name($id);
            }
        }
        return self::$names[$k];
    }

    /**
     * Forget looked-up names (after a rename, and between tests).
     */
    public static function reset_cache(): void {
        self::$names = [];
    }

    /**
     * Where the learner goes to do it.
     *
     * @param stdClass $r rule or cycle row
     * @return moodle_url
     */
    public static function url(stdClass $r): moodle_url {
        [$type, $id] = self::key($r);
        $client = (int)($r->clientid ?? 0);
        if ($type === 'procedure') {
            return new moodle_url('/local/clientportal/procedure.php', ['id' => $id, 'client' => $client]);
        }
        if ($type === 'ticket') {
            return new moodle_url('/local/clientportal/mytickets.php', ['type' => $id, 'client' => $client]);
        }
        return new moodle_url('/course/view.php', ['id' => $id]);
    }

    /**
     * Is the rule's item usable now (procedure published, ticket type switched on, feature on for the client)?
     *
     * @param stdClass $client
     * @param stdClass $rule
     * @return bool
     */
    public static function active(stdClass $client, stdClass $rule): bool {
        global $DB;
        [$type, $id] = self::key($rule);
        if ($type === 'procedure') {
            return clientsettings::procedures($client)
                && $DB->record_exists('local_clientportal_proc', ['id' => $id, 'status' => 'published']);
        }
        if ($type === 'ticket') {
            return clientsettings::tickets($client)
                && $DB->record_exists('local_clientportal_tickettype', ['id' => $id, 'enabled' => 1, 'clientid' => $client->id]);
        }
        return $DB->record_exists('course', ['id' => $id]);
    }

    /**
     * Is the cycle's item done? Returns what to record on the cycle, or null.
     *
     * @param stdClass $rule
     * @param stdClass $row
     * @param int $now
     * @return array|null timecompleted, plus ackid or ticketid and nextdue for tickets
     */
    public static function done(stdClass $rule, stdClass $row, int $now): ?array {
        global $DB;
        [$type, $id] = self::key($row);
        if ($type === 'procedure') {
            // A renewed cycle (re-read) needs an acknowledgement made after it opened.
            $since = (int)$row->cycle > 1 ? (int)$row->timeassigned - DAYSECS : 0;
            $ack = library::valid_ack($id, (int)$row->userid, max(0, $since));
            return $ack ? ['timecompleted' => (int)$ack->timeacknowledged, 'ackid' => (int)$ack->id] : null;
        }
        if ($type === 'ticket') {
            $ticket = tickets::valid_for(
                (int)$row->clientid,
                (int)$row->userid,
                $id,
                types::lines((string)$rule->ticketclasses),
                $now
            );
            if (!$ticket) {
                return null;
            }
            return ['timecompleted' => (int)($ticket->timeverified ?: $ticket->timecreated), 'ticketid' => (int)$ticket->id,
                'nextdue' => (int)$ticket->expirydate];
        }
        $done = (int)$DB->get_field('course_completions', 'timecompleted', ['course' => $id, 'userid' => $row->userid]);
        if (!$done || ((int)$row->cycle > 1 && $done < (int)$row->timeassigned - DAYSECS)) {
            return null;
        }
        return ['timecompleted' => $done];
    }

    /**
     * Does a completed cycle still count? A new major procedure version, or a ticket that expired or was replaced, means
     * it does not. A renewed ticket moves the cycle on to the new ticket and its expiry.
     *
     * @param stdClass $rule
     * @param stdClass $row completed cycle, updated in place when a renewed ticket takes over
     * @param int $now
     * @return bool
     */
    public static function still_done(stdClass $rule, stdClass $row, int $now): bool {
        global $DB;
        [$type, $id] = self::key($row);
        if ($type === 'procedure') {
            $required = library::required_seq($id);
            $seq = (int)$DB->get_field_sql(
                'SELECT v.seq FROM {local_clientportal_procack} a JOIN {local_clientportal_procver} v ON v.id = a.versionid
                  WHERE a.id = ?',
                [(int)$row->ackid]
            );
            return !$row->ackid || $seq >= $required;
        }
        if ($type === 'ticket') {
            $ticket = tickets::valid_for(
                (int)$row->clientid,
                (int)$row->userid,
                $id,
                types::lines((string)$rule->ticketclasses),
                $now
            );
            if (!$ticket) {
                return false;
            }
            if ((int)$ticket->id !== (int)$row->ticketid || (int)$ticket->expirydate !== (int)$row->nextdue) {
                $row->ticketid = (int)$ticket->id;
                $row->nextdue = (int)$ticket->expirydate;
                $DB->update_record('local_clientportal_cdue', (object)['id' => $row->id, 'ticketid' => $row->ticketid,
                    'nextdue' => $row->nextdue, 'timemodified' => $now]);
            }
            return true;
        }
        return true;
    }

    /**
     * Words for a rule's item kind: Course, Procedure or Licence/ticket.
     *
     * @param string $type
     * @return string
     */
    public static function type_label(string $type): string {
        return get_string('itemtype_' . $type, 'local_clientportal');
    }

    /**
     * Small coloured label for an item kind.
     *
     * @param string $type
     * @return string
     */
    public static function badge(string $type): string {
        return \html_writer::span(self::type_label($type), 'cport-type cport-type-' . $type);
    }

    /**
     * Message string prefix for an item kind: msg_, msg_proc_ or msg_tkt_.
     *
     * @param string $type
     * @return string
     */
    public static function msg_prefix(string $type): string {
        return ['procedure' => 'msg_proc_', 'ticket' => 'msg_tkt_'][$type] ?? 'msg_';
    }

    /**
     * Message provider for an item kind.
     *
     * @param string $type
     * @return string
     */
    public static function provider(string $type): string {
        return ['procedure' => 'procedures', 'ticket' => 'tickets'][$type] ?? 'compliance';
    }
}
