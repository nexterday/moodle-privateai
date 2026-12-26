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

namespace assignfeedback_privateai;

use assignfeedback_privateai\local\criterion;
use assignfeedback_privateai\local\drafts;
use assignfeedback_privateai\local\gate;
use assignfeedback_privateai\local\requests;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\local\requests::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\task\draft_submission::class)]
/**
 * Whole classes are drafted in the background.
 *
 * @covers     \assignfeedback_privateai\local\requests
 * @covers     \assignfeedback_privateai\task\draft_submission
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class requests_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Everybody who submitted gets drafts, and the teacher one message.
     */
    public function test_whole_class(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment(['name' => 'Rivers & lakes'], criterion::RUBRIC);
        $generator = $this->getDataGenerator();
        $second = $generator->create_and_enrol($assign->get_course(), 'student');
        $idle = $generator->create_and_enrol($assign->get_course(), 'student');
        $this->submit($assign, $learner);
        $this->submit($assign, $second);
        $ids = [(int)$learner->id, (int)$second->id, (int)$idle->id];
        $this->assertSame(2, requests::add($assign, $ids, (int)$teacher->id));
        $this->assertSame(0, requests::add($assign, $ids, (int)$teacher->id));
        $this->assertSame(2, requests::summary((int)$assign->get_instance()->id)['waiting']);

        $messages = $this->redirectMessages();
        $this->run_tasks();
        $this->assertSame(6, $DB->count_records(drafts::TABLE));
        $this->assertSame(2, drafts::count_submissions((int)$assign->get_instance()->id));
        $this->assertSame(0, $DB->count_records(requests::TABLE));
        $this->assertCount(1, $messages->get_messages());
        $message = $messages->get_messages()[0];
        $this->assertEquals($teacher->id, $message->useridto);
        $this->assertStringContainsString('Rivers & lakes', $message->subject);
        $this->assertStringNotContainsString('Zauber', $message->fullmessage);
        $this->assertSame(0, requests::add($assign, $ids, (int)$teacher->id));
    }

    /**
     * Graded submissions can be left out.
     */
    public function test_ungraded_only(): void {
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment();
        $this->submit($assign, $learner);
        $grade = $assign->get_user_grade((int)$learner->id, true);
        $grade->grade = 50;
        $assign->update_grade($grade);
        $this->assertSame(0, requests::add($assign, [(int)$learner->id], (int)$teacher->id, true));
        $this->assertSame(1, requests::add($assign, [(int)$learner->id], (int)$teacher->id));
    }

    /**
     * A server that fails is asked three times, then the teacher is told. A new request starts again.
     */
    public function test_failure(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, $teacher, $learner] = $this->assignment();
        $submission = $this->submit($assign, $learner);
        requests::add($assign, [(int)$learner->id], (int)$teacher->id);
        $mock->errors['/api/chat'] = 'out of memory';
        $messages = $this->redirectMessages();
        $this->expectOutputRegex('/failed/');
        $this->run_tasks();
        $this->assertEquals(1, requests::of_submission((int)$submission->id)->attempts);
        $this->run_tasks();
        $this->assertCount(0, $messages->get_messages());
        $this->run_tasks();
        $request = requests::of_submission((int)$submission->id);
        $this->assertSame(requests::FAILED, $request->status);
        $this->assertCount(1, $messages->get_messages());
        $summary = requests::summary((int)$assign->get_instance()->id);
        $this->assertSame([0, 1, 1], [$summary['waiting'], $summary['failed'], $summary['reasons'][0]['number']]);
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(task\draft_submission::class));

        $mock->errors = [];
        $this->assertSame(1, requests::add($assign, [(int)$learner->id], (int)$teacher->id));
        $this->run_tasks();
        $this->assertSame(0, $DB->count_records(requests::TABLE));
        $this->assertSame(1, $DB->count_records(drafts::TABLE));
    }

    /**
     * While AI is switched off the work waits without counting as a failure.
     */
    public function test_waits_while_off(): void {
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment();
        $submission = $this->submit($assign, $learner);
        requests::add($assign, [(int)$learner->id], (int)$teacher->id);
        set_config('enabled', 0, 'local_privateai');
        $this->run_tasks();
        $request = requests::of_submission((int)$submission->id);
        $this->assertSame([requests::QUEUED, 0], [$request->status, (int)$request->attempts]);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(task\draft_submission::class));
    }

    /**
     * Cancelled requests, withdrawn work and people without the right to grade cause no drafts.
     */
    public function test_nothing_to_do(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment();
        $submission = $this->submit($assign, $learner);
        $messages = $this->redirectMessages();
        requests::add($assign, [(int)$learner->id], (int)$teacher->id);
        requests::cancel((int)$assign->get_instance()->id);
        $this->run_tasks();
        $this->assertCount(0, $messages->get_messages());

        requests::add($assign, [(int)$learner->id], (int)$teacher->id);
        $DB->set_field('assign_submission', 'status', ASSIGN_SUBMISSION_STATUS_DRAFT, ['id' => $submission->id]);
        $this->run_tasks();
        $this->assertSame(0, $DB->count_records(requests::TABLE));

        $DB->set_field('assign_submission', 'status', ASSIGN_SUBMISSION_STATUS_SUBMITTED, ['id' => $submission->id]);
        requests::add($assign, [(int)$learner->id], (int)$learner->id);
        $this->expectOutputRegex('/not switched on/');
        $this->run_tasks();
        $this->assertSame(0, $DB->count_records(drafts::TABLE));
    }

    /**
     * Nothing stays behind when the submission is removed.
     */
    public function test_submission_removed(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment();
        $this->submit($assign, $learner);
        requests::add($assign, [(int)$learner->id], (int)$teacher->id);
        $this->run_tasks();
        $this->assertSame(1, $DB->count_records(drafts::TABLE));
        $this->setAdminUser();
        $assign->remove_submission((int)$learner->id);
        $this->assertSame(0, $DB->count_records(drafts::TABLE));
    }

    /**
     * A group gets one draft for its one submission.
     */
    public function test_groups(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment(['teamsubmission' => 1]);
        $generator = $this->getDataGenerator();
        $second = $generator->create_and_enrol($assign->get_course(), 'student');
        $group = $generator->create_group(['courseid' => $assign->get_course()->id]);
        foreach ([$learner, $second] as $member) {
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        }
        $this->submit($assign, $learner);
        $this->assertSame(1, requests::add($assign, [(int)$learner->id, (int)$second->id], (int)$teacher->id));
        $this->run_tasks();
        $this->assertEquals(0, $DB->get_field(drafts::TABLE, 'userid', []));
    }

    /**
     * Work of a teacher whose account was closed can be asked for again.
     */
    public function test_closed_account(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment();
        $this->submit($assign, $learner);
        $second = $this->getDataGenerator()->create_and_enrol($assign->get_course(), 'editingteacher');
        $this->assertSame(1, requests::add($assign, [(int)$learner->id], (int)$teacher->id));
        $this->assertSame(0, requests::add($assign, [(int)$learner->id], (int)$second->id));
        $DB->set_field('user', 'suspended', 1, ['id' => $teacher->id]);
        $this->assertSame(1, requests::add($assign, [(int)$learner->id], (int)$second->id));
        $this->assertEquals([$second->id], $DB->get_fieldset_select(requests::TABLE, 'requestedby', '1 = 1'));
    }

    /**
     * In separate groups, a teacher sees, saves and cancels drafts of the own group only, also when the group changes later.
     */
    public function test_separate_groups(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/');
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment(['groupmode' => SEPARATEGROUPS]);
        $generator = $this->getDataGenerator();
        $courseid = $assign->get_course()->id;
        $other = $generator->create_and_enrol($assign->get_course(), 'student');
        $tutor = $generator->create_and_enrol($assign->get_course(), 'teacher');
        $group = $generator->create_group(['courseid' => $courseid]);
        foreach ([$learner, $tutor] as $member) {
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        }
        $own = $this->submit($assign, $learner);
        $foreign = $this->submit($assign, $other);
        $id = (int)$assign->get_instance()->id;
        requests::add($assign, [(int)$learner->id, (int)$other->id], (int)$teacher->id);
        $this->assertNull(gate::own_submissions($assign));

        $this->setUser($tutor);
        $assign = gate::assign((int)$assign->get_course_module()->id);
        $this->assertTrue(gate::is_learner($assign, (int)$learner->id));
        $this->assertFalse(gate::is_learner($assign, (int)$other->id));
        $this->assertSame([(int)$own->id], gate::own_submissions($assign));
        $this->assertSame(1, requests::summary($id, gate::own_submissions($assign))['waiting']);
        $form = new \MoodleQuickForm('grade', 'post', '');
        $plugin = gate::plugin($assign);
        $this->assertFalse($plugin->get_form_elements_for_user(null, $form, new \stdClass(), (int)$other->id));
        $this->assertTrue($plugin->get_form_elements_for_user(null, $form, new \stdClass(), (int)$learner->id));
        requests::cancel($id, gate::own_submissions($assign));
        $this->assertEquals([$foreign->id], $DB->get_fieldset_select(requests::TABLE, 'submission', '1 = 1'));

        // The tutor leaves the group before the task runs.
        $this->assertSame(1, requests::add($assign, [(int)$learner->id], (int)$tutor->id));
        groups_remove_member($group->id, $tutor->id);
        $this->expectOutputRegex('/failed: You do not grade this learner/');
        $this->run_tasks();
        $this->assertEquals([$foreign->id], $DB->get_fieldset_select(drafts::TABLE, 'submission', '1 = 1'));
    }
}
