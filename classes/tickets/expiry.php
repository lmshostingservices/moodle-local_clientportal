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
use local_clientportal\manager;
use stdClass;

/**
 * The daily licence and ticket run: expiry reminders, the managers' summary, blocking and restoring courses, the
 * verifiers' list and Training Matrix competencies.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class expiry {
    /** @var int current time, fixed for one run (tests set it) */
    protected int $now;

    /** @var array counts for the run */
    public array $stats = ['reminded' => 0, 'expired' => 0, 'managers' => 0, 'blocked' => 0, 'restored' => 0,
        'verifiers' => 0];

    /**
     * Constructor.
     *
     * @param int|null $now
     */
    public function __construct(?int $now = null) {
        $this->now = $now ?? time();
    }

    /**
     * Run for every active client with tickets switched on, or one client.
     *
     * @param int $clientid
     * @param bool $digest send the verifiers' daily list
     * @return array
     */
    public function run(int $clientid = 0, bool $digest = true): array {
        global $DB;
        $clients = $clientid ? [$DB->get_record('local_clientportal_client', ['id' => $clientid], '*', MUST_EXIST)]
            : $DB->get_records('local_clientportal_client', ['active' => 1]);
        foreach ($clients as $client) {
            if (!$client->active || !clientsettings::tickets($client)) {
                continue;
            }
            try {
                $this->run_client($client, $digest);
            } catch (\Throwable $e) {
                debugging('Ticket expiry for client ' . $client->id . ' failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        return $this->stats;
    }

    /**
     * One client.
     *
     * @param stdClass $client
     * @param bool $digest
     */
    public function run_client(stdClass $client, bool $digest): void {
        global $DB;
        $types = $DB->get_records('local_clientportal_tickettype', ['clientid' => $client->id]);
        // The current, counted ticket of each learner and type (newest first); older ones are superseded.
        $tickets = $DB->get_records_select(
            'local_clientportal_ticket',
            "clientid = ? AND status IN ('verified', 'selfdeclared') AND expirydate > 0",
            [$client->id],
            'id DESC'
        );
        $seen = [];
        $newlyexpired = [];
        $soon = [];
        foreach ($tickets as $t) {
            $k = $t->userid . ':' . $t->typeid;
            if (isset($seen[$k]) || empty($types[$t->typeid]) || !$this->is_learner($client, (int)$t->userid)) {
                continue;
            }
            $seen[$k] = true;
            $type = $types[$t->typeid];
            $sent = (string)$t->sent === '' ? [] : explode(',', (string)$t->sent);
            $expiry = (int)$t->expirydate;
            if ($this->now < $expiry) {
                // Before expiry: the most recent reminder point passed and not yet sent.
                $point = null;
                foreach (types::reminder_days($type) as $d) {
                    if ($this->now >= $expiry - $d * DAYSECS && !in_array('b' . $d, $sent, true)) {
                        $point = $d;
                    }
                }
                if ($point !== null) {
                    $days = (int)ceil(($expiry - $this->now) / DAYSECS);
                    if (notifier::expiry($client, $t, $point === 0 ? 0 : max(1, $days))) {
                        $tags = array_map(fn($d) => 'b' . $d, array_filter(types::reminder_days($type), fn($d) => $d >= $point));
                        $this->mark($t, $sent, $tags);
                        $this->stats['reminded']++;
                    }
                }
                if ($expiry <= $this->now + 30 * DAYSECS) {
                    $soon[] = $t;
                }
                continue;
            }
            // Expired.
            if (!in_array('e', $sent, true)) {
                if (notifier::expiry($client, $t, -1)) {
                    $this->stats['expired']++;
                }
                $newlyexpired[] = $t;
                $sent = $this->mark($t, $sent, ['e']);
                $DB->set_field('local_clientportal_ticket', 'lastexpired', $this->now, ['id' => $t->id]);
                $t->lastexpired = $this->now;
            } else if (
                (int)$type->overdueevery > 0 && $this->now - (int)$t->lastexpired >= (int)$type->overdueevery * DAYSECS - HOURSECS
            ) {
                if (notifier::expiry($client, $t, -1)) {
                    $this->stats['reminded']++;
                }
                $DB->set_field('local_clientportal_ticket', 'lastexpired', $this->now, ['id' => $t->id]);
            }
            if ($type->expiredaction === 'block') {
                $this->stats['blocked'] += self::block($client, $t, $type, $this->now);
            }
            self::sync_matrix($t);
        }
        if ($newlyexpired) {
            $this->stats['managers'] += notifier::managers($client, $newlyexpired, $soon);
        }
        // Blocks whose learner now holds a valid ticket again.
        foreach (
            $DB->get_records_sql(
                "SELECT DISTINCT b.userid, t.typeid
               FROM {local_clientportal_tblock} b
               JOIN {local_clientportal_ticket} t ON t.id = b.ticketid
              WHERE b.timerestored = 0 AND t.clientid = ?",
                [$client->id]
            ) as $b
        ) {
            $this->stats['restored'] += self::lift_blocks((int)$b->userid, (int)$b->typeid, (int)$client->id, $this->now);
        }
        if ($digest) {
            $pending = $DB->get_records('local_clientportal_ticket', ['clientid' => $client->id, 'status' => 'pending']);
            $this->stats['verifiers'] += notifier::verifiers($client, $pending);
        }
    }

    /**
     * Suspend the learner's client-owned enrolments in the type's blocked courses. Refresher courses are never blocked.
     *
     * @param stdClass $client
     * @param stdClass $ticket expired
     * @param stdClass $type
     * @param int|null $now
     * @return int enrolments suspended
     */
    public static function block(stdClass $client, stdClass $ticket, stdClass $type, ?int $now = null): int {
        global $DB;
        if (tickets::valid_for((int)$client->id, (int)$ticket->userid, (int)$type->id, [], $now)) {
            return 0;
        }
        $courses = array_diff(types::courses((int)$type->id, 'block'), types::courses((int)$type->id, 'refresher'));
        $count = 0;
        foreach ($courses as $courseid) {
            if (
                !$DB->record_exists('local_clientportal_enrol', ['clientid' => $client->id, 'userid' => $ticket->userid,
                'courseid' => $courseid])
            ) {
                continue;
            }
            $ues = $DB->get_records_sql(
                "SELECT ue.*, e.enrol
                   FROM {user_enrolments} ue
                   JOIN {enrol} e ON e.id = ue.enrolid
                  WHERE e.courseid = ? AND ue.userid = ? AND ue.status = ?",
                [$courseid, $ticket->userid, ENROL_USER_ACTIVE]
            );
            foreach ($ues as $ue) {
                if ($DB->record_exists('local_clientportal_tblock', ['userenrolmentid' => $ue->id, 'timerestored' => 0])) {
                    continue;
                }
                $instance = $DB->get_record('enrol', ['id' => $ue->enrolid]);
                $plugin = enrol_get_plugin($ue->enrol);
                if (!$instance || !$plugin) {
                    continue;
                }
                $plugin->update_user_enrol($instance, (int)$ticket->userid, ENROL_USER_SUSPENDED);
                $DB->insert_record('local_clientportal_tblock', (object)['ticketid' => $ticket->id, 'userid' => $ticket->userid,
                    'courseid' => $courseid, 'userenrolmentid' => $ue->id, 'prevstatus' => (int)$ue->status,
                    'timeblocked' => time(), 'timerestored' => 0]);
                manager::log(
                    (int)$client->id,
                    'ticket_blocked',
                    (int)$ticket->userid,
                    format_string($type->name) . ' → ' . \local_clientportal\compliance\rules::course_name($courseid)
                );
                $count++;
            }
        }
        return $count;
    }

    /**
     * Restore enrolments suspended for an expired ticket of this type, now the learner holds a valid one.
     *
     * @param int $userid
     * @param int $typeid
     * @param int $clientid
     * @param int|null $now
     * @return int enrolments restored
     */
    public static function lift_blocks(int $userid, int $typeid, int $clientid, ?int $now = null): int {
        global $DB;
        if (!tickets::valid_for($clientid, $userid, $typeid, [], $now)) {
            return 0;
        }
        $blocks = $DB->get_records_sql(
            "SELECT b.* FROM {local_clientportal_tblock} b
               JOIN {local_clientportal_ticket} t ON t.id = b.ticketid
              WHERE b.userid = ? AND t.typeid = ? AND t.clientid = ? AND b.timerestored = 0",
            [$userid, $typeid, $clientid]
        );
        $count = 0;
        foreach ($blocks as $b) {
            $ue = $DB->get_record('user_enrolments', ['id' => $b->userenrolmentid]);
            if ($ue && (int)$ue->status === ENROL_USER_SUSPENDED) {
                $instance = $DB->get_record('enrol', ['id' => $ue->enrolid]);
                $plugin = $instance ? enrol_get_plugin($instance->enrol) : null;
                if ($plugin) {
                    $plugin->update_user_enrol($instance, $userid, (int)$b->prevstatus);
                    $count++;
                }
            }
            $DB->set_field('local_clientportal_tblock', 'timerestored', time(), ['id' => $b->id]);
        }
        if ($count) {
            manager::log($clientid, 'ticket_unblocked', $userid, types::name($typeid));
        }
        return $count;
    }

    /**
     * Expired tickets the learner has not replaced, for the warning on their dashboard.
     *
     * @param int $userid
     * @return stdClass[] tickets with ->typename
     */
    public static function warnings(int $userid): array {
        global $DB;
        $now = time();
        $rows = $DB->get_records_sql(
            "SELECT t.*, tt.name AS typename
               FROM {local_clientportal_ticket} t
               JOIN {local_clientportal_tickettype} tt ON tt.id = t.typeid AND tt.enabled = 1
               JOIN {local_clientportal_client} c ON c.id = t.clientid AND c.active = 1
              WHERE t.userid = :userid AND t.status IN ('verified', 'selfdeclared') AND t.expirydate > 0
                AND t.expirydate <= :now
                AND NOT EXISTS (SELECT 1 FROM {local_clientportal_ticket} t2
                                 WHERE t2.clientid = t.clientid AND t2.userid = t.userid AND t2.typeid = t.typeid
                                   AND t2.id > t.id AND t2.status IN ('pending', 'verified', 'selfdeclared'))",
            ['userid' => $userid, 'now' => $now]
        );
        foreach ($rows as $id => $row) {
            $client = $DB->get_record('local_clientportal_client', ['id' => $row->clientid]);
            if (!clientsettings::tickets($client)) {
                unset($rows[$id]);
            }
        }
        return $rows;
    }

    /**
     * Keep a linked Training Matrix competency in step with a ticket: met while valid, expired after.
     *
     * @param stdClass $ticket
     */
    public static function sync_matrix(stdClass $ticket): void {
        global $DB;
        if (!\local_clientportal\integration\matrix::available()) {
            return;
        }
        $type = types::by_id((int)$ticket->typeid);
        if (!$type || !$type->competencyid) {
            return;
        }
        $dbman = $DB->get_manager();
        if (!$dbman->field_exists('local_trainingmatrix_compl', 'ticketid')) {
            return;
        }
        $now = time();
        $valid = tickets::valid_for((int)$ticket->clientid, (int)$ticket->userid, (int)$type->id);
        $show = $valid ?: $ticket;
        $status = 'not_started';
        if ($valid) {
            $status = $valid->expirydate && $valid->expirydate <= $now + 30 * DAYSECS ? 'expiring_soon' : 'completed';
        } else if (in_array($ticket->status, tickets::VALID, true) && $ticket->expirydate && $ticket->expirydate <= $now) {
            $status = 'expired';
        }
        $record = $DB->get_record('local_trainingmatrix_compl', ['userid' => $ticket->userid,
            'competencyid' => $type->competencyid, 'source' => 'ticket']);
        $fields = [
            'userid' => (int)$ticket->userid,
            'competencyid' => (int)$type->competencyid,
            'courseid' => 0,
            'completiondate' => (int)($show->timeverified ?: $show->timecreated),
            'expirydate' => $show->expirydate ? (int)$show->expirydate : null,
            'status' => $status,
            'progress' => $valid ? 100 : 0,
            'source' => 'ticket',
            'ticketid' => (int)$show->id,
            'timemodified' => $now,
        ];
        if ($record) {
            $DB->update_record('local_trainingmatrix_compl', (object)(['id' => $record->id] + $fields));
        } else if ($status !== 'not_started') {
            $DB->insert_record('local_trainingmatrix_compl', (object)($fields + ['notified' => 0, 'timecreated' => $now]));
        }
    }

    /** @var bool[] learner checks done this run */
    protected array $learners = [];

    /**
     * Is the user still an active learner of the client? Leavers get no reminders.
     *
     * @param stdClass $client
     * @param int $userid
     * @return bool
     */
    protected function is_learner(stdClass $client, int $userid): bool {
        $k = $client->id . ':' . $userid;
        if (!isset($this->learners[$k])) {
            $user = \core_user::get_user($userid);
            $this->learners[$k] = $user && !$user->deleted && !$user->suspended
                && \local_clientportal\scope::is_learner((int)$client->id, $userid);
        }
        return $this->learners[$k];
    }

    /**
     * Add sent markers to a ticket.
     *
     * @param stdClass $t
     * @param string[] $sent
     * @param string[] $tags
     * @return string[]
     */
    protected function mark(stdClass $t, array $sent, array $tags): array {
        global $DB;
        $sent = array_values(array_unique(array_merge($sent, $tags)));
        $t->sent = implode(',', $sent);
        $DB->set_field('local_clientportal_ticket', 'sent', $t->sent, ['id' => $t->id]);
        return $sent;
    }
}
