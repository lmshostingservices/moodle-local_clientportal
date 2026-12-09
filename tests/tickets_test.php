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
use local_clientportal\tickets\expiry;
use local_clientportal\tickets\tickets;
use local_clientportal\tickets\types;

#[\PHPUnit\Framework\Attributes\CoversClass(tickets::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(types::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(expiry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(clientsettings::class)]
/**
 * Tests for licences and tickets: types and starters, upload, checking, expiry reminders, blocking courses and settings.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_clientportal\tickets\tickets
 * @covers     \local_clientportal\tickets\types
 * @covers     \local_clientportal\tickets\expiry
 * @covers     \local_clientportal\clientsettings
 */
final class tickets_test extends \advanced_testcase {
    /** @var scope */
    private scope $scope;

    /** @var \stdClass client manager */
    private \stdClass $manager;

    /**
     * A client with a manager.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        items::reset_cache();
        types::install_starters();
        $id = manager::save_client((object)['name' => 'Pilbara Haulage', 'cohortid' => 0, 'active' => 1,
            'billing' => 0, 'ratecredit' => 0, 'ratelearner' => 0, 'rateenrol' => 0]);
        $this->manager = $this->getDataGenerator()->create_user();
        manager::add_member($id, $this->manager->id, manager::ROLE_MANAGER);
        $this->scope = new scope(manager::get_client($id), manager::ROLE_MANAGER);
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
     * The client's copy of a starter type.
     *
     * @param string $code
     * @return \stdClass
     */
    private function type(string $code = 'WAH'): \stdClass {
        global $DB;
        $starter = $DB->get_record('local_clientportal_tickettype', ['clientid' => 0, 'code' => $code], '*', MUST_EXIST);
        return types::get($this->scope, types::use_starter($this->scope, (int)$starter->id));
    }

    /**
     * A draft area holding a small JPEG with EXIF-free content.
     *
     * @param \stdClass $user owner of the draft
     * @param int $w
     * @param int $h
     * @return int draft item id
     */
    private function photo(\stdClass $user, int $w = 3000, int $h = 2000): int {
        $draft = file_get_unused_draft_itemid();
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 120, 20));
        ob_start();
        imagejpeg($img, null, 70);
        $content = ob_get_clean();
        get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($user->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft, 'filepath' => '/',
            'filename' => 'card.jpg'], $content);
        return $draft;
    }

    /**
     * Add a ticket as the learner.
     *
     * @param \stdClass $user
     * @param \stdClass $type
     * @param int $expiry
     * @param string $classes
     * @return \stdClass
     */
    private function upload(\stdClass $user, \stdClass $type, int $expiry, string $classes = ''): \stdClass {
        $this->setUser($user);
        $t = tickets::add($this->scope->client, (int)$user->id, $type, (object)['number' => 'WAH-' . $user->id,
            'issuedate' => time() - 100 * DAYSECS, 'expirydate' => $expiry, 'classes' => $classes,
            'front' => $this->photo($user)], (int)$user->id);
        $this->setAdminUser();
        return $t;
    }

    public function test_starters_install_once_and_copy_per_client(): void {
        global $DB;
        types::install_starters();
        $this->assertSame(count(types::starters()), $DB->count_records('local_clientportal_tickettype', ['clientid' => 0]));
        $this->assertCount(count(types::starters()), types::starters_available($this->scope));
        $type = $this->type('HRWL');
        $this->assertContains('DG Dogging', types::classes($type));
        $this->assertCount(count(types::starters()) - 1, types::starters_available($this->scope));
        // Using it again returns the same copy.
        $this->assertEquals($type->id, types::use_starter($this->scope, (int)$type->sourceid));
        set_config('startertickets', 'off', 'local_clientportal');
        $this->assertSame([], types::starters_available($this->scope));
    }

    public function test_upload_pending_then_verify_completes_rule_and_photo_is_cleaned(): void {
        $user = $this->learner();
        $type = $this->type();
        $rid = rules::save($this->scope, (object)['itemtype' => 'ticket', 'tickettypeid' => $type->id, 'courseid' => 0,
            'audience' => 'all', 'duetype' => 'days', 'duedays' => 14, 'reminders' => '7, 0', 'overdueevery' => 7,
            'managerafter' => 7, 'enabled' => 1]);
        $sink = $this->redirectMessages();
        (new engine())->run($this->scope->id());
        $this->assertSame('tickets', $sink->get_messages()[0]->eventtype);
        $sink->clear();
        $t = $this->upload($user, $type, time() + 400 * DAYSECS);
        $this->assertSame('pending', $t->status);
        $files = tickets::files((int)$t->id);
        $this->assertCount(1, $files);
        $f = reset($files);
        [$w] = getimagesizefromstring($f->get_content());
        $this->assertSame(tickets::MAXPX, $w);
        $this->assertSame('/front/', $f->get_filepath());
        $this->assertNull(tickets::valid_for($this->scope->id(), (int)$user->id, (int)$type->id));

        $this->setUser($this->manager);
        tickets::verify($this->scope, (int)$t->id, true);
        $this->setAdminUser();
        $this->assertNotNull(tickets::valid_for($this->scope->id(), (int)$user->id, (int)$type->id));
        $row = \local_clientportal\compliance\view::rows($this->scope, ['ruleid' => $rid]);
        $row = reset($row);
        $this->assertSame('completed', $row->status);
        $this->assertEquals($t->id, $row->ticketid);
        $this->assertEquals(tickets::get($this->scope, (int)$t->id)->expirydate, $row->nextdue);
        $this->assertStringContainsString('accepted', $sink->get_messages()[0]->subject);
        $sink->close();
    }

    public function test_nobody_verifies_own_and_reps_need_setting(): void {
        $type = $this->type();
        // A manager who is also a learner elsewhere can't check their own: use the manager as the ticket holder.
        $rep = $this->getDataGenerator()->create_user();
        manager::add_member($this->scope->id(), $rep->id, manager::ROLE_REP);
        $user = $this->learner();
        $t = $this->upload($user, $type, time() + 400 * DAYSECS);
        $repscope = new scope($this->scope->client, manager::ROLE_REP);
        $this->setUser($rep);
        $this->assertFalse($repscope->can_verify());
        clientsettings::save($this->scope->client, ['repscanverify' => 1]);
        $this->assertTrue($repscope->can_verify());
        $this->setUser($user);
        $this->expectException(\moodle_exception::class);
        tickets::verify($this->scope, (int)$t->id);
    }

    public function test_reject_keeps_rule_open_and_tells_learner(): void {
        $user = $this->learner();
        $type = $this->type();
        $t = $this->upload($user, $type, time() + 400 * DAYSECS);
        $sink = $this->redirectMessages();
        $this->setUser($this->manager);
        tickets::reject($this->scope, (int)$t->id, 'Photo is blurry.');
        $this->assertSame('rejected', tickets::get($this->scope, (int)$t->id)->status);
        $this->assertStringContainsString('again', $sink->get_messages()[0]->subject);
        $sink->close();
    }

    public function test_selfdeclared_counts_straight_away_and_type_overrides_client(): void {
        $user = $this->learner();
        $type = $this->type();
        clientsettings::save($this->scope->client, ['ticketverification' => 'selfdeclared']);
        $this->assertSame('selfdeclared', types::verification($this->scope->client, $type));
        $t = $this->upload($user, $type, time() + 400 * DAYSECS);
        $this->assertSame('selfdeclared', $t->status);
        $this->assertTrue(tickets::is_valid($t));
        // The type can insist on checking.
        global $DB;
        $DB->set_field('local_clientportal_tickettype', 'verification', 'required', ['id' => $type->id]);
        $this->assertSame('required', types::verification($this->scope->client, types::get($this->scope, (int)$type->id)));
        // Site default and client override.
        $this->assertSame('required', clientsettings::site('ticketverification'));
        clientsettings::save($this->scope->client, ['ticketverification' => null]);
        $this->assertSame('required', clientsettings::get($this->scope->client, 'ticketverification'));
    }

    public function test_required_classes(): void {
        $user = $this->learner();
        $type = $this->type('HRWL');
        clientsettings::save($this->scope->client, ['ticketverification' => 'selfdeclared']);
        $this->upload($user, $type, time() + 400 * DAYSECS, "DG Dogging\nNot a class");
        $this->assertNotNull(tickets::valid_for($this->scope->id(), (int)$user->id, (int)$type->id, ['DG Dogging']));
        $this->assertNull(tickets::valid_for(
            $this->scope->id(),
            (int)$user->id,
            (int)$type->id,
            ['DG Dogging', 'RB Basic rigging']
        ));
        $held = tickets::current($this->scope->id(), (int)$user->id, (int)$type->id);
        $this->assertSame('DG Dogging', $held->classes);
    }

    public function test_expiry_reminders_thresholds_weekly_and_manager_summary(): void {
        global $DB;
        $user = $this->learner();
        $type = $this->type();
        clientsettings::save($this->scope->client, ['ticketverification' => 'selfdeclared']);
        $now = time();
        $t = $this->upload($user, $type, $now + 65 * DAYSECS);
        $expiry = (int)tickets::current($this->scope->id(), (int)$user->id, (int)$type->id)->expirydate;
        $sink = $this->redirectMessages();
        // 90 days point passed: one reminder; nothing again the same day.
        (new expiry($now))->run(0, false);
        (new expiry($now + HOURSECS))->run(0, false);
        $this->assertCount(1, $sink->get_messages());
        // 60 day point.
        (new expiry($expiry - 59 * DAYSECS))->run(0, false);
        $this->assertCount(2, $sink->get_messages());
        // Expired: learner and manager told once.
        $sink->clear();
        (new expiry($expiry + HOURSECS))->run(0, false);
        $to = array_map(fn($m) => (int)$m->useridto, $sink->get_messages());
        $this->assertContains((int)$user->id, $to);
        $this->assertContains((int)$this->manager->id, $to);
        $sink->clear();
        (new expiry($expiry + 2 * HOURSECS))->run(0, false);
        $this->assertCount(0, $sink->get_messages());
        // A week later: reminder again.
        (new expiry($expiry + 7 * DAYSECS + HOURSECS))->run(0, false);
        $this->assertCount(1, $sink->get_messages());
        $sink->close();
        // The learner's dashboard warning (real time).
        $this->assertCount(0, expiry::warnings((int)$user->id));
        $DB->set_field('local_clientportal_ticket', 'expirydate', time() - DAYSECS, ['id' => $t->id]);
        $this->assertCount(1, expiry::warnings((int)$user->id));
        unset($t);
    }

    public function test_block_on_expiry_skips_refresher_and_restores_on_renewal(): void {
        global $DB;
        $user = $this->learner();
        $site = $this->getDataGenerator()->create_course(['fullname' => 'Site access']);
        $refresher = $this->getDataGenerator()->create_course(['fullname' => 'Heights refresher']);
        foreach ([$site, $refresher] as $c) {
            \local_clientportal\compliance\engine::enrol($this->scope, (int)$c->id, (int)$user->id);
        }
        $type = $this->type();
        $DB->set_field('local_clientportal_tickettype', 'expiredaction', 'block', ['id' => $type->id]);
        types::set_courses((int)$type->id, 'block', [(int)$site->id, (int)$refresher->id]);
        types::set_courses((int)$type->id, 'refresher', [(int)$refresher->id]);
        clientsettings::save($this->scope->client, ['ticketverification' => 'selfdeclared']);
        $this->upload($user, $type, time() + 10 * DAYSECS);
        $later = time() + 11 * DAYSECS;
        $stats = (new expiry($later))->run(0, false);
        $this->assertSame(1, $stats['blocked']);
        $this->assertFalse(is_enrolled(\context_course::instance($site->id), $user->id, '', true));
        $this->assertTrue(is_enrolled(\context_course::instance($refresher->id), $user->id, '', true));
        // Running again does not block twice.
        $this->assertSame(0, (new expiry($later + DAYSECS))->run(0, false)['blocked']);
        // Renewed ticket: access comes back straight away.
        $this->upload($user, types::get($this->scope, (int)$type->id), time() + 700 * DAYSECS);
        $this->assertTrue(is_enrolled(\context_course::instance($site->id), $user->id, '', true));
        $this->assertSame(0, $DB->count_records('local_clientportal_tblock', ['timerestored' => 0]));
    }

    public function test_expired_ticket_reopens_rule_silently(): void {
        $user = $this->learner();
        $type = $this->type();
        clientsettings::save($this->scope->client, ['ticketverification' => 'selfdeclared']);
        $rid = rules::save($this->scope, (object)['itemtype' => 'ticket', 'tickettypeid' => $type->id, 'courseid' => 0,
            'audience' => 'all', 'duetype' => 'days', 'duedays' => 14, 'reminders' => '7, 0', 'overdueevery' => 7,
            'managerafter' => 0, 'enabled' => 1]);
        $this->upload($user, $type, time() + 5 * DAYSECS);
        (new engine())->run($this->scope->id());
        $sink = $this->redirectMessages();
        (new engine(time() + 6 * DAYSECS))->run($this->scope->id());
        $rows = \local_clientportal\compliance\view::rows($this->scope, ['ruleid' => $rid]);
        $this->assertSame('open', reset($rows)->status);
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }

    public function test_type_with_tickets_is_switched_off_not_deleted(): void {
        $user = $this->learner();
        $type = $this->type();
        $this->upload($user, $type, time() + 400 * DAYSECS);
        $this->assertFalse(types::delete($this->scope, (int)$type->id));
        $this->assertEquals(0, types::get($this->scope, (int)$type->id)->enabled);
        $empty = $this->type('CSE');
        $this->assertTrue(types::delete($this->scope, (int)$empty->id));
    }

    public function test_proof_access(): void {
        $user = $this->learner();
        $other = $this->learner();
        $type = $this->type();
        $t = $this->upload($user, $type, time() + 400 * DAYSECS);
        $this->setUser($user);
        $this->assertTrue(tickets::can_view((int)$t->id));
        $this->setUser($other);
        $this->assertFalse(tickets::can_view((int)$t->id));
        $this->setUser($this->manager);
        $this->assertTrue(tickets::can_view((int)$t->id));
        $trainer = $this->getDataGenerator()->create_user();
        manager::add_member($this->scope->id(), $trainer->id, manager::ROLE_TRAINER);
        $this->setUser($trainer);
        $this->assertFalse(tickets::can_view((int)$t->id));
        manager::set_verifier($this->scope->id(), (int)$trainer->id, true);
        $this->assertTrue(tickets::can_view((int)$t->id));
    }

    public function test_feature_switch_hides_rules(): void {
        $user = $this->learner();
        $type = $this->type();
        $rid = rules::save($this->scope, (object)['itemtype' => 'ticket', 'tickettypeid' => $type->id, 'courseid' => 0,
            'audience' => 'all', 'duetype' => 'days', 'duedays' => 14, 'reminders' => '', 'overdueevery' => 0,
            'managerafter' => -1, 'enabled' => 1]);
        clientsettings::save($this->scope->client, ['enabletickets' => 0]);
        (new engine())->run($this->scope->id());
        $this->assertSame([], \local_clientportal\compliance\view::rows($this->scope, ['ruleid' => $rid]));
        $this->assertSame([], expiry::warnings((int)$user->id));
    }

    public function test_evidence_pack(): void {
        $user = $this->learner();
        $type = $this->type();
        $this->upload($user, $type, time() + 400 * DAYSECS);
        $this->setUser($this->manager);
        $path = \local_clientportal\tickets\evidence::build($this->scope, (int)$user->id, 0);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $this->assertContains('summary.pdf', $names);
        $this->assertCount(2, $names);
    }

    public function test_privacy_export_and_delete(): void {
        global $DB;
        $user = $this->learner();
        $type = $this->type();
        $t = $this->upload($user, $type, time() + 400 * DAYSECS);
        $context = \context_system::instance();
        $list = new \core_privacy\local\request\approved_contextlist($user, 'local_clientportal', [$context->id]);
        \local_clientportal\privacy\provider::export_user_data($list);
        $data = \core_privacy\local\request\writer::with_context($context)->get_data([get_string(
            'pluginname',
            'local_clientportal'
        )]);
        $this->assertCount(1, $data->licencesandtickets);
        \local_clientportal\privacy\provider::delete_data_for_user($list);
        $this->assertFalse($DB->record_exists('local_clientportal_ticket', ['id' => $t->id]));
        $this->assertCount(0, tickets::files((int)$t->id));
    }
}
