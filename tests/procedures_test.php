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

namespace local_clientportal;

use local_clientportal\compliance\engine;
use local_clientportal\compliance\items;
use local_clientportal\compliance\rules;
use local_clientportal\compliance\view;
use local_clientportal\procedures\library;
use local_clientportal\procedures\review;

#[\PHPUnit\Framework\Attributes\CoversClass(library::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(items::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(engine::class)]
/**
 * Tests for procedures: versions, read acknowledgements, rules by audience, re-reading and the audit record.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_clientportal\procedures\library
 * @covers     \local_clientportal\compliance\items
 * @covers     \local_clientportal\compliance\engine
 */
final class procedures_test extends \advanced_testcase {
    /** @var scope */
    private scope $scope;

    /**
     * A client.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        items::reset_cache();
        $id = manager::save_client((object)['name' => 'Pilbara Haulage', 'cohortid' => 0, 'active' => 1,
            'billing' => 0, 'ratecredit' => 0, 'ratelearner' => 0, 'rateenrol' => 0]);
        $this->scope = new scope(manager::get_client($id), manager::ROLE_MANAGER, true);
    }

    /**
     * A learner in the client.
     *
     * @return \stdClass
     */
    private function learner(): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        cohort_add_member((int)$this->scope->client->cohortid, $user->id);
        return $user;
    }

    /**
     * A published procedure.
     *
     * @param array $extra
     * @return \stdClass
     */
    private function procedure(array $extra = []): \stdClass {
        $id = library::save($this->scope, (object)($extra + ['title' => 'Isolation and lockout', 'code' => 'WHS-PR-014']));
        library::publish($this->scope, $id, (object)['content' => ['text' => '<p>Isolate, lock, tag, test.</p>',
            'format' => FORMAT_HTML]]);
        return library::get($this->scope, $id);
    }

    /**
     * A rule asking for a procedure.
     *
     * @param int $procid
     * @param array $extra
     * @return \stdClass
     */
    private function rule(int $procid, array $extra = []): \stdClass {
        $id = rules::save($this->scope, (object)($extra + [
            'itemtype' => 'procedure', 'procedureid' => $procid, 'courseid' => 0, 'audience' => 'all', 'duetype' => 'days',
            'duedays' => 7, 'recurunit' => 'none', 'recurvalue' => 0, 'leaddays' => 0, 'reminders' => '3, 0',
            'overdueevery' => 3, 'managerafter' => 3, 'enabled' => 1,
        ]));
        return rules::get($this->scope, $id);
    }

    /**
     * The learner's latest cycle.
     *
     * @param int $ruleid
     * @param int $userid
     * @return \stdClass
     */
    private function latest(int $ruleid, int $userid): \stdClass {
        global $DB;
        $rows = $DB->get_records('local_clientportal_cdue', ['ruleid' => $ruleid, 'userid' => $userid], 'cycle DESC', '*', 0, 1);
        return reset($rows);
    }

    /**
     * Acknowledge as a user.
     *
     * @param \stdClass $user
     * @param int $procid
     * @return \stdClass
     */
    private function ack(\stdClass $user, int $procid): \stdClass {
        $this->setUser($user);
        $ack = library::acknowledge($this->scope->client, $procid, 60, true);
        $this->setAdminUser();
        return $ack;
    }

    public function test_versions_labels_and_required_sequence(): void {
        $p = $this->procedure();
        $this->assertSame('published', $p->status);
        $this->assertSame('1.0', library::version((int)$p->currentversionid)->version);
        $this->assertSame(1, library::required_seq((int)$p->id));
        $this->assertSame('1.1', library::next_label($p, false));
        $this->assertSame('2.0', library::next_label($p, true));
        // A minor version does not move the required sequence; a major one does.
        library::publish($this->scope, (int)$p->id, (object)['content' => 'Typo fixed', 'major' => 0]);
        $this->assertSame(1, library::required_seq((int)$p->id));
        library::publish($this->scope, (int)$p->id, (object)['content' => 'New step added', 'major' => 1]);
        $this->assertSame(3, library::required_seq((int)$p->id));
        $this->assertCount(3, library::versions((int)$p->id));
    }

    public function test_empty_version_is_refused(): void {
        $id = library::save($this->scope, (object)['title' => 'Empty']);
        $this->expectException(\moodle_exception::class);
        library::publish($this->scope, $id, (object)['content' => '   ']);
    }

    public function test_rule_assigns_messages_and_acknowledgement_completes(): void {
        global $DB;
        $user = $this->learner();
        $p = $this->procedure();
        $rule = $this->rule((int)$p->id);
        $sink = $this->redirectMessages();
        (new engine())->run($this->scope->id());
        $row = $this->latest((int)$rule->id, (int)$user->id);
        $this->assertSame('open', $row->status);
        $this->assertSame('procedure', $row->itemtype);
        $this->assertEquals($p->id, $row->itemid);
        $this->assertEquals(0, $row->courseid);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertSame('procedures', $messages[0]->eventtype);
        $this->assertStringContainsString('Isolation and lockout', $messages[0]->subject);
        $sink->close();

        $ack = $this->ack($user, (int)$p->id);
        $row = $this->latest((int)$rule->id, (int)$user->id);
        $this->assertSame('completed', $row->status);
        $this->assertEquals($ack->id, $row->ackid);
        $this->assertEquals(60, $DB->get_field('local_clientportal_procack', 'secondsonpage', ['id' => $ack->id]));
        $this->assertTrue(rules::covers((int)$user->id, 0) === false);
    }

    public function test_minor_version_keeps_and_major_version_reopens(): void {
        $user = $this->learner();
        $p = $this->procedure();
        $rule = $this->rule((int)$p->id);
        (new engine())->run($this->scope->id());
        $this->ack($user, (int)$p->id);
        $sink = $this->redirectMessages();
        library::publish($this->scope, (int)$p->id, (object)['content' => 'Formatting', 'major' => 0]);
        (new engine())->run($this->scope->id());
        $this->assertSame('completed', $this->latest((int)$rule->id, (int)$user->id)->status);
        $this->assertCount(0, $sink->get_messages());

        library::publish($this->scope, (int)$p->id, (object)['content' => 'New isolation step', 'major' => 1,
            'changenote' => 'Step 4 added']);
        $row = $this->latest((int)$rule->id, (int)$user->id);
        $this->assertEquals(2, $row->cycle);
        $this->assertSame('open', $row->status);
        $msgs = $sink->get_messages();
        $this->assertCount(1, $msgs);
        $this->assertStringContainsString('has changed', $msgs[0]->subject);
        // The first cycle and its acknowledgement are kept.
        $report = library::report($this->scope, (int)$p->id);
        $this->assertTrue(reset($report)->reread);
        $this->ack($user, (int)$p->id);
        $this->assertSame('completed', $this->latest((int)$rule->id, (int)$user->id)->status);
        $sink->close();
    }

    public function test_reread_every_months(): void {
        $user = $this->learner();
        $p = $this->procedure();
        $rule = $this->rule((int)$p->id, ['recurunit' => 'months', 'recurvalue' => 12, 'leaddays' => 14]);
        $now = time();
        (new engine($now))->run($this->scope->id());
        $this->ack($user, (int)$p->id);
        $row = $this->latest((int)$rule->id, (int)$user->id);
        $this->assertGreaterThan($now + 360 * DAYSECS, (int)$row->nextdue);
        // A year later the next cycle opens and the old acknowledgement does not count for it.
        $later = (int)$row->nextdue - 10 * DAYSECS;
        $sink = $this->redirectMessages();
        (new engine($later))->run($this->scope->id());
        $next = $this->latest((int)$rule->id, (int)$user->id);
        $this->assertEquals(2, $next->cycle);
        $this->assertSame('open', $next->status);
        $this->assertStringContainsString('again', $sink->get_messages()[0]->subject);
        $sink->close();
    }

    public function test_audience_by_group(): void {
        $in = $this->learner();
        $out = $this->learner();
        $gid = manager::save_group($this->scope->id(), (object)['name' => 'Workshop']);
        manager::add_to_group($this->scope->id(), $gid, [$in->id]);
        $p = $this->procedure();
        $rule = $this->rule((int)$p->id, ['audience' => 'group', 'audience_group' => $gid]);
        (new engine())->run($this->scope->id());
        $rows = view::rows($this->scope, ['itemtype' => 'procedure']);
        $this->assertSame([(int)$in->id], array_values(array_map(fn($r) => (int)$r->userid, $rows)));
        $this->assertSame('Isolation and lockout', reset($rows)->coursename);
        unset($rule, $out);
    }

    public function test_minimum_time_and_file_and_login_as_are_enforced(): void {
        $user = $this->learner();
        $p = $this->procedure(['mintime' => 30]);
        $this->rule((int)$p->id);
        (new engine())->run($this->scope->id());
        $this->setUser($user);
        try {
            library::acknowledge($this->scope->client, (int)$p->id, 5, false);
            $this->fail('Too quick should be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_acktooquick', $e->errorcode);
        }
        $ack = library::acknowledge($this->scope->client, (int)$p->id, 31, false);
        $this->assertNotEmpty($ack->id);

        // Logged in as someone else: refused.
        $other = $this->learner();
        $this->setAdminUser();
        \core\session\manager::loginas($other->id, \context_system::instance());
        $this->expectException(\moodle_exception::class);
        library::acknowledge($this->scope->client, (int)$p->id, 60, true);
    }

    public function test_archived_procedure_stops_and_shared_procedure_is_visible(): void {
        $user = $this->learner();
        $p = $this->procedure();
        $rule = $this->rule((int)$p->id);
        library::archive($this->scope, (int)$p->id, true);
        (new engine())->run($this->scope->id());
        global $DB;
        $this->assertFalse($DB->record_exists('local_clientportal_cdue', ['ruleid' => $rule->id, 'userid' => $user->id]));

        // Shared procedure made by site staff: another client can require it but not change it.
        $shared = library::save($this->scope, (object)['title' => 'Fatigue', 'shared' => 1]);
        $sp = library::get($this->scope, $shared);
        $this->assertEquals(0, $sp->clientid);
        library::publish($this->scope, $shared, (object)['content' => 'Rest breaks']);
        $otherid = manager::save_client((object)['name' => 'Other', 'cohortid' => 0, 'active' => 1, 'billing' => 0,
            'ratecredit' => 0, 'ratelearner' => 0, 'rateenrol' => 0]);
        $other = new scope(manager::get_client($otherid), manager::ROLE_MANAGER);
        $this->assertArrayHasKey($shared, rules::procedure_options($other));
        $this->assertFalse(library::can_edit($other, library::get($other, $shared)));
        $this->assertArrayNotHasKey((int)$p->id, rules::procedure_options($other));
    }

    public function test_review_reminder_goes_to_owner_once(): void {
        $owner = $this->getDataGenerator()->create_user();
        manager::add_member($this->scope->id(), $owner->id, manager::ROLE_MANAGER);
        $p = $this->procedure(['ownerid' => $owner->id, 'reviewdate' => time() - DAYSECS]);
        $sink = $this->redirectMessages();
        $this->assertSame(1, review::run());
        $this->assertSame(0, review::run());
        $this->assertEquals($owner->id, $sink->get_messages()[0]->useridto);
        $sink->close();
        unset($p);
    }

    public function test_upgrade_shape_course_rules_still_work(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        $CFG->enablecompletion = 1;
        $user = $this->learner();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        // A 2.4 rule: no item type given.
        $id = rules::save($this->scope, (object)['courseid' => $course->id, 'audience' => 'all', 'duetype' => 'days',
            'duedays' => 30, 'recurunit' => 'none', 'reminders' => '', 'overdueevery' => 0, 'managerafter' => -1,
            'enabled' => 1]);
        (new engine())->run($this->scope->id());
        $row = $this->latest($id, (int)$user->id);
        $this->assertSame('course', $row->itemtype);
        $this->assertTrue(is_enrolled(\context_course::instance($course->id), $user->id));
        (new \completion_completion(['userid' => $user->id, 'course' => $course->id]))->mark_complete(time());
        (new engine())->run($this->scope->id());
        $this->assertSame('completed', $this->latest($id, (int)$user->id)->status);
        $this->assertTrue(rules::covers((int)$user->id, (int)$course->id));
        $this->assertTrue($DB->record_exists('local_clientportal_crule', ['id' => $id, 'itemtype' => 'course']));
    }
}
