<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace assignfeedback_privateai\privacy;

use assignfeedback_privateai\local\ai_log;
use assignfeedback_privateai\local\criterion;
use assignfeedback_privateai\local\drafter;
use assignfeedback_privateai\local\drafts;
use assignfeedback_privateai\local\hints;
use assignfeedback_privateai\local\requests;
use assignfeedback_privateai\testcase_trait;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\privacy\provider::class)]
/**
 * Privacy requests for drafts, requests and what learners say about AI.
 *
 * @covers     \assignfeedback_privateai\privacy\provider
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    use testcase_trait;

    /**
     * An assignment with a draft, a request and an entry.
     *
     * @return array Assignment, teacher, learner.
     */
    private function filled(): array {
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment(['assignfeedback_privateai_transparency' => 1,
            'assignfeedback_privateai_hints' => 1], criterion::GUIDE);
        $submission = $this->submit($assign, $learner);
        ai_log::add($assign, (int)$learner->id, 'Course assistant', 'ideas', 'Asked for topics.');
        $draft = (new drafter($assign, $submission, (int)$learner->id, (int)$teacher->id))->draft(criterion::all($assign)[0]);
        drafts::approve($assign, $submission, [$draft->id], (int)$teacher->id);
        hints::ask($assign, (int)$learner->id);
        requests::add($assign, [(int)$learner->id], (int)$teacher->id);
        return [$assign, $teacher, $learner];
    }

    /**
     * Rows in each table.
     *
     * @return int[]
     */
    private function rows(): array {
        global $DB;
        return array_map([$DB, 'count_records'], [drafts::TABLE, requests::TABLE, ai_log::TABLE, hints::TABLE]);
    }

    /**
     * Everything stored is declared.
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new collection('assignfeedback_privateai'))->get_collection();
        $this->assertCount(6, $items);
        foreach ($items as $item) {
            $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), 'assignfeedback_privateai'));
        }
    }

    /**
     * Learners and graders are found, and see their own side of the data.
     */
    public function test_export(): void {
        $this->resetAfterTest();
        [$assign, $teacher, $learner] = $this->filled();
        $context = $assign->get_context();
        $userlist = new userlist($context, 'assignfeedback_privateai');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$teacher->id, $learner->id], $userlist->get_userids());
        foreach ([$teacher, $learner] as $user) {
            $contexts = provider::get_contexts_for_userid((int)$user->id)->get_contextids();
            $this->assertEquals([$context->id], $contexts);
            provider::export_user_data(new approved_contextlist($user, 'assignfeedback_privateai', $contexts));
            $data = writer::with_context($context)->get_data(['Private AI feedback drafts']);
            $this->assertCount(1, $data->drafts);
            $this->assertSame(drafts::APPROVED, $data->drafts[0]['status']);
            $islearner = $user === $learner;
            // The grade is not released, so the learner only learns that there is a draft.
            $this->assertFalse(isset($data->drafts[0]['draft']));
            $this->assertSame($islearner, isset($data->drafts[0]['userid']));
            $this->assertSame(!$islearner, isset($data->drafts[0]['approvedby']));
            $this->assertCount((int)$islearner, $data->log);
            $this->assertCount((int)$islearner, $data->hints);
            writer::reset();
        }
        $this->assertCount(0, provider::get_contexts_for_userid((int)get_admin()->id));
    }

    /**
     * The words of a draft are part of the export once the learner can see the grade.
     */
    public function test_export_after_release(): void {
        $this->resetAfterTest();
        [$assign, , $learner] = $this->filled();
        $grade = $assign->get_user_grade((int)$learner->id, true);
        $grade->grade = 50;
        $assign->update_grade($grade);
        $context = $assign->get_context();
        provider::export_user_data(new approved_contextlist($learner, 'assignfeedback_privateai', [$context->id]));
        $data = writer::with_context($context)->get_data(['Private AI feedback drafts']);
        $this->assertNotEmpty($data->drafts[0]['draft'] ?? '');
    }

    /**
     * Members of a team are found and get rid of the draft for the team.
     */
    public function test_team(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment(['teamsubmission' => 1]);
        $generator = $this->getDataGenerator();
        $group = $generator->create_group(['courseid' => $assign->get_course()->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $learner->id]);
        $submission = $this->submit($assign, $learner);
        (new drafter($assign, $submission, (int)$learner->id, (int)$teacher->id))->draft(criterion::all($assign)[0]);
        $context = $assign->get_context();
        $this->assertEquals([$context->id], provider::get_contexts_for_userid((int)$learner->id)->get_contextids());
        $userlist = new userlist($context, 'assignfeedback_privateai');
        provider::get_users_in_context($userlist);
        $this->assertContainsEquals($learner->id, $userlist->get_userids());
        $approved = new approved_contextlist($learner, 'assignfeedback_privateai', [$context->id]);
        provider::export_user_data($approved);
        $this->assertCount(1, writer::with_context($context)->get_data(['Private AI feedback drafts'])->drafts);
        provider::delete_data_for_user($approved);
        $this->assertSame(0, $DB->count_records(drafts::TABLE));
    }

    /**
     * Deleting a learner removes everything about them.
     */
    public function test_delete_learner(): void {
        $this->resetAfterTest();
        [$assign, , $learner] = $this->filled();
        $this->assertSame([1, 1, 1, 1], $this->rows());
        provider::delete_data_for_user(new approved_contextlist(
            $learner,
            'assignfeedback_privateai',
            [$assign->get_context()->id]
        ));
        $this->assertSame([0, 0, 0, 0], $this->rows());
    }

    /**
     * Deleting a grader keeps the drafts for others without their name.
     */
    public function test_delete_grader(): void {
        global $DB;
        $this->resetAfterTest();
        [$assign, $teacher] = $this->filled();
        provider::delete_data_for_users(new approved_userlist(
            $assign->get_context(),
            'assignfeedback_privateai',
            [$teacher->id]
        ));
        $this->assertSame([1, 0, 1, 1], $this->rows());
        $draft = $DB->get_record(drafts::TABLE, []);
        $this->assertEquals([0, 0], [$draft->draftedby, $draft->approvedby]);
    }

    /**
     * A context can be emptied.
     */
    public function test_delete_context(): void {
        $this->resetAfterTest();
        [$assign] = $this->filled();
        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assertSame([1, 1, 1, 1], $this->rows());
        provider::delete_data_for_all_users_in_context($assign->get_context());
        $this->assertSame([0, 0, 0, 0], $this->rows());
    }
}
