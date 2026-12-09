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

namespace local_clientportal\privacy;

use context;
use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider. All portal data is stored at system context.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_clientportal_member', [
            'clientid' => 'privacy:metadata:member:clientid',
            'userid' => 'privacy:metadata:member:userid',
            'role' => 'privacy:metadata:member:role',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:member');
        $collection->add_database_table('local_clientportal_enrol', [
            'clientid' => 'privacy:metadata:enrol:clientid',
            'userid' => 'privacy:metadata:enrol:userid',
            'courseid' => 'privacy:metadata:enrol:courseid',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:enrol');
        $collection->add_database_table('local_clientportal_groupmem', [
            'groupid' => 'privacy:metadata:groupmem:groupid',
            'userid' => 'privacy:metadata:groupmem:userid',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:groupmem');
        $collection->add_database_table('local_clientportal_log', [
            'userid' => 'privacy:metadata:log:userid',
            'action' => 'privacy:metadata:log:action',
            'relateduserid' => 'privacy:metadata:log:relateduserid',
            'details' => 'privacy:metadata:log:details',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:log');
        $collection->add_database_table('local_clientportal_usage', [
            'userid' => 'privacy:metadata:usage:userid',
            'component' => 'privacy:metadata:usage:component',
            'quantity' => 'privacy:metadata:usage:quantity',
            'description' => 'privacy:metadata:usage:description',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:usage');
        $collection->add_database_table('local_clientportal_main', [
            'userid' => 'privacy:metadata:main:userid',
            'clientid' => 'privacy:metadata:main:clientid',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:main');
        $collection->add_database_table('local_clientportal_cdue', [
            'userid' => 'privacy:metadata:cdue:userid',
            'courseid' => 'privacy:metadata:cdue:courseid',
            'timedue' => 'privacy:metadata:cdue:timedue',
            'timecompleted' => 'privacy:metadata:cdue:timecompleted',
            'grade' => 'privacy:metadata:cdue:grade',
            'history' => 'privacy:metadata:cdue:history',
        ], 'privacy:metadata:cdue');
        $collection->add_database_table('local_clientportal_procack', [
            'userid' => 'privacy:metadata:procack:userid',
            'procedureid' => 'privacy:metadata:procack:procedureid',
            'versionid' => 'privacy:metadata:procack:versionid',
            'timeacknowledged' => 'privacy:metadata:procack:timeacknowledged',
            'secondsonpage' => 'privacy:metadata:procack:secondsonpage',
            'ip' => 'privacy:metadata:procack:ip',
        ], 'privacy:metadata:procack');
        $collection->add_database_table('local_clientportal_ticket', [
            'userid' => 'privacy:metadata:ticket:userid',
            'number' => 'privacy:metadata:ticket:number',
            'issuer' => 'privacy:metadata:ticket:issuer',
            'classes' => 'privacy:metadata:ticket:classes',
            'issuedate' => 'privacy:metadata:ticket:issuedate',
            'expirydate' => 'privacy:metadata:ticket:expirydate',
            'status' => 'privacy:metadata:ticket:status',
            'verifiedby' => 'privacy:metadata:ticket:verifiedby',
            'note' => 'privacy:metadata:ticket:note',
        ], 'privacy:metadata:ticket');
        $collection->add_database_table('local_clientportal_tblock', [
            'userid' => 'privacy:metadata:tblock:userid',
            'courseid' => 'privacy:metadata:tblock:courseid',
            'timeblocked' => 'privacy:metadata:tblock:timeblocked',
        ], 'privacy:metadata:tblock');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        $collection->add_external_location_link('xero', [
            'clientname' => 'privacy:metadata:xero:clientname',
            'usage' => 'privacy:metadata:xero:usage',
        ], 'privacy:metadata:xero');
        return $collection;
    }

    /**
     * Does the user have any portal data?
     *
     * @param int $userid
     * @return bool
     */
    private static function has_data(int $userid): bool {
        global $DB;
        return $DB->record_exists('local_clientportal_member', ['userid' => $userid]) ||
            $DB->record_exists('local_clientportal_enrol', ['userid' => $userid]) ||
            $DB->record_exists('local_clientportal_groupmem', ['userid' => $userid]) ||
            $DB->record_exists('local_clientportal_usage', ['userid' => $userid]) ||
            $DB->record_exists('local_clientportal_main', ['userid' => $userid]) ||
            $DB->record_exists('local_clientportal_cdue', ['userid' => $userid]) ||
            $DB->record_exists('local_clientportal_procack', ['userid' => $userid]) ||
            $DB->record_exists('local_clientportal_ticket', ['userid' => $userid]) ||
            $DB->record_exists_select('local_clientportal_log', 'userid = ? OR relateduserid = ?', [$userid, $userid]);
    }

    /**
     * Contexts with data for a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        if (self::has_data($userid)) {
            $list->add_system_context();
        }
        return $list;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        if (!$userlist->get_context() instanceof context_system) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_clientportal_member}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_clientportal_enrol}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_clientportal_groupmem}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_clientportal_log}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_clientportal_usage} WHERE userid > 0', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_clientportal_main}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_clientportal_cdue}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_clientportal_procack}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_clientportal_ticket}', []);
        $userlist->add_from_sql('relateduserid', 'SELECT relateduserid FROM {local_clientportal_log}
                                                  WHERE relateduserid IS NOT NULL', []);
    }

    /**
     * Export a user's data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_system) {
                continue;
            }
            $sub = [get_string('pluginname', 'local_clientportal')];
            $clients = $DB->get_records_menu('local_clientportal_client', null, '', 'id, name');
            $staff = array_map(fn($m) => [
                'client' => $clients[$m->clientid] ?? '',
                'role' => get_string('role_' . $m->role, 'local_clientportal'),
                'since' => transform::datetime($m->timecreated),
            ], array_values($DB->get_records('local_clientportal_member', ['userid' => $userid])));
            $owned = array_map(fn($e) => [
                'client' => $clients[$e->clientid] ?? '',
                'courseid' => $e->courseid,
                'since' => transform::datetime($e->timecreated),
            ], array_values($DB->get_records('local_clientportal_enrol', ['userid' => $userid])));
            $groups = array_values($DB->get_fieldset_sql('SELECT g.name FROM {local_clientportal_groupmem} gm
                                                            JOIN {local_clientportal_group} g ON g.id = gm.groupid
                                                           WHERE gm.userid = ?', [$userid]));
            $log = array_map(fn($l) => [
                'action' => $l->action,
                'details' => $l->details,
                'byyou' => transform::yesno((int)$l->userid === $userid),
                'time' => transform::datetime($l->timecreated),
            ], array_values($DB->get_records_select(
                'local_clientportal_log',
                'userid = ? OR relateduserid = ?',
                [$userid, $userid],
                'timecreated'
            )));
            $usage = array_map(fn($u) => [
                'component' => $u->component,
                'quantity' => $u->quantity,
                'description' => $u->description,
                'time' => transform::datetime($u->timecreated),
            ], array_values($DB->get_records('local_clientportal_usage', ['userid' => $userid], 'timecreated')));
            $required = array_map(fn($d) => [
                'client' => $clients[$d->clientid] ?? '',
                'courseid' => $d->courseid,
                'cycle' => $d->cycle,
                'status' => $d->status,
                'assigned' => transform::datetime($d->timeassigned),
                'due' => transform::datetime($d->timedue),
                'completed' => $d->timecompleted ? transform::datetime($d->timecompleted) : '',
                'grade' => (string)$d->grade,
                'cleared' => (string)$d->history,
            ], array_values($DB->get_records('local_clientportal_cdue', ['userid' => $userid], 'courseid, cycle')));
            $acks = array_map(fn($a) => [
                'client' => $clients[$a->clientid] ?? '',
                'procedure' => format_string($a->title),
                'version' => $a->version,
                'acknowledged' => transform::datetime($a->timeacknowledged),
                'secondsonpage' => (int)$a->secondsonpage,
                'fileopened' => transform::yesno($a->fileopened),
                'ip' => (string)$a->ip,
            ], array_values($DB->get_records_sql(
                'SELECT a.*, p.title, v.version FROM {local_clientportal_procack} a
                   JOIN {local_clientportal_proc} p ON p.id = a.procedureid
                   JOIN {local_clientportal_procver} v ON v.id = a.versionid
                  WHERE a.userid = ? ORDER BY a.timeacknowledged',
                [$userid]
            )));
            $ticketrows = $DB->get_records_sql(
                'SELECT t.*, tt.name AS typename FROM {local_clientportal_ticket} t
                   JOIN {local_clientportal_tickettype} tt ON tt.id = t.typeid
                  WHERE t.userid = ? ORDER BY t.timecreated',
                [$userid]
            );
            $tickets = [];
            foreach ($ticketrows as $t) {
                $tickets[] = [
                    'client' => $clients[$t->clientid] ?? '',
                    'type' => format_string($t->typename),
                    'number' => (string)$t->number,
                    'issuer' => (string)$t->issuer,
                    'classes' => (string)$t->classes,
                    'state' => (string)$t->state,
                    'issued' => $t->issuedate ? transform::date($t->issuedate) : '',
                    'expires' => $t->expirydate ? transform::date($t->expirydate) : '',
                    'status' => $t->status,
                    'checked' => $t->timeverified ? transform::datetime($t->timeverified) : '',
                    'reason' => (string)$t->rejectreason,
                    'note' => (string)$t->note,
                    'added' => transform::datetime($t->timecreated),
                ];
                writer::with_context($context)->export_area_files(array_merge($sub, [get_string(
                    'ctab_tickets',
                    'local_clientportal'
                ), $t->id]), 'local_clientportal', 'ticketproof', (int)$t->id);
            }
            $main = $DB->get_field('local_clientportal_main', 'clientid', ['userid' => $userid]);
            writer::with_context($context)->export_data($sub, (object)[
                'mainclient' => $main ? ($clients[$main] ?? '') : '',
                'requiredtraining' => $required,
                'procedureacknowledgements' => $acks,
                'licencesandtickets' => $tickets,
                'usage' => $usage,
                'staff' => $staff,
                'ownedenrolments' => $owned,
                'groups' => $groups,
                'log' => $log,
            ]);
        }
    }

    /**
     * Delete everyone's data in a context.
     *
     * @param context $context
     */
    public static function delete_data_for_all_users_in_context(context $context) {
        global $DB;
        if (!$context instanceof context_system) {
            return;
        }
        $DB->delete_records('local_clientportal_member');
        $DB->delete_records('local_clientportal_enrol');
        $DB->delete_records('local_clientportal_groupmem');
        $DB->delete_records('local_clientportal_log');
        $DB->delete_records('local_clientportal_main');
        $DB->delete_records('local_clientportal_cdue');
        $DB->delete_records('local_clientportal_procack');
        $DB->delete_records('local_clientportal_tblock');
        $DB->delete_records('local_clientportal_ticket');
        get_file_storage()->delete_area_files($context->id, 'local_clientportal', 'ticketproof');
        $DB->set_field('local_clientportal_usage', 'userid', 0);
    }

    /**
     * Delete one user's data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_system) {
                self::delete_users([(int)$contextlist->get_user()->id]);
            }
        }
    }

    /**
     * Delete several users' data.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        if ($userlist->get_context() instanceof context_system) {
            self::delete_users($userlist->get_userids());
        }
    }

    /**
     * Delete rows for users. Log rows written by others about the user keep the action but lose the link and details.
     *
     * @param int[] $userids
     */
    private static function delete_users(array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        [$in, $params] = $DB->get_in_or_equal($userids);
        $DB->delete_records_select('local_clientportal_member', "userid $in", $params);
        $DB->delete_records_select('local_clientportal_enrol', "userid $in", $params);
        $DB->delete_records_select('local_clientportal_groupmem', "userid $in", $params);
        $DB->delete_records_select('local_clientportal_main', "userid $in", $params);
        $DB->delete_records_select('local_clientportal_cdue', "userid $in", $params);
        // Acknowledgements are the client's audit proof; the privacy request removes them all the same.
        $DB->delete_records_select('local_clientportal_procack', "userid $in", $params);
        $DB->delete_records_select('local_clientportal_tblock', "userid $in", $params);
        $fs = get_file_storage();
        $syscontextid = \context_system::instance()->id;
        foreach ($DB->get_fieldset_select('local_clientportal_ticket', 'id', "userid $in", $params) as $ticketid) {
            $fs->delete_area_files($syscontextid, 'local_clientportal', 'ticketproof', (int)$ticketid);
        }
        $DB->delete_records_select('local_clientportal_ticket', "userid $in", $params);
        $DB->delete_records_select('local_clientportal_log', "userid $in", $params);
        // Usage stays for billing, without the person.
        $DB->set_field_select('local_clientportal_usage', 'userid', 0, "userid $in", $params);
        // Details can name the learner (for example a certificate file name), so they go too.
        $DB->set_field_select('local_clientportal_log', 'details', null, "relateduserid $in", $params);
        $DB->set_field_select('local_clientportal_log', 'relateduserid', null, "relateduserid $in", $params);
    }
}
