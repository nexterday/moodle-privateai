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

use assignfeedback_privateai\local\ai_log;
use assignfeedback_privateai\local\criterion;
use assignfeedback_privateai\local\drafter;
use assignfeedback_privateai\local\drafts;
use assignfeedback_privateai\local\gate;
use assignfeedback_privateai\local\requests;
use assignfeedback_privateai\output\panel;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * The plugin in the assignment: settings, grading form, saving and what learners see.
 *
 * @coversNothing
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plugin_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Settings are stored per assignment and the notes for AI never leave through web services.
     */
    public function test_settings(): void {
        $this->resetAfterTest();
        [$assign] = $this->assignment(['assignfeedback_privateai_guidance' => ' The answer is 42. ',
            'assignfeedback_privateai_transparency' => 1]);
        $plugin = gate::plugin($assign);
        $this->assertSame('The answer is 42.', $plugin->get_config('guidance'));
        $this->assertEquals(1, $plugin->get_config('transparency'));
        $this->assertSame([], $plugin->get_config_for_external());
        [$off] = $this->assignment(['assignfeedback_privateai_enabled' => 0]);
        $this->assertNull(gate::plugin($off));
    }

    /**
     * Saving the grade approves the drafts that were taken over, and only those of this submission.
     */
    public function test_save_approves(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment();
        $other = $this->getDataGenerator()->create_and_enrol($assign->get_course(), 'student');
        $ids = [];
        foreach ([$learner, $other] as $user) {
            $submission = $this->submit($assign, $user);
            $ids[] = (new drafter($assign, $submission, (int)$user->id, (int)$teacher->id))->draft(criterion::all($assign)[0])->id;
        }
        $sink = $this->redirectEvents();
        $data = (object)['attemptnumber' => -1, 'grade' => '70', 'assignfeedbackprivateai_used' => implode(',', $ids),
            'assignfeedbackcomments_editor' => ['text' => 'Good work', 'format' => FORMAT_HTML]];
        $assign->save_grade((int)$learner->id, $data);
        $this->assertSame(drafts::APPROVED, $DB->get_field(drafts::TABLE, 'status', ['id' => $ids[0]]));
        $this->assertEquals($teacher->id, $DB->get_field(drafts::TABLE, 'approvedby', ['id' => $ids[0]]));
        $this->assertSame(drafts::DRAFT, $DB->get_field(drafts::TABLE, 'status', ['id' => $ids[1]]));
        $events = array_filter($sink->get_events(), static fn($e): bool => $e instanceof event\draft_approved);
        $this->assertCount(1, $events);
        $this->assertStringContainsString("'{$ids[0]}'", reset($events)->get_description());

        $plugin = gate::plugin($assign);
        $grade = $assign->get_user_grade((int)$learner->id, false);
        $this->assertFalse($plugin->is_feedback_modified($grade, (object)[]));
        $this->assertTrue($plugin->is_empty($grade));
        $this->assertFalse($plugin->has_user_summary());
    }

    /**
     * The panel shows criteria, drafts, what waits and what learners say.
     */
    public function test_panel(): void {
        global $PAGE;
        $this->resetAfterTest();
        $mock = $this->mock();
        $PAGE->set_url('/');
        [$assign, $teacher, $learner] = $this->assignment(
            ['assignfeedback_privateai_transparency' => 1],
            criterion::RUBRIC
        );
        $renderer = $PAGE->get_renderer('core');
        $export = static fn(): array => (new panel($assign, (int)$learner->id, -1))->export_for_template($renderer);
        $this->assertSame(get_string('error:nosubmission', 'assignfeedback_privateai'), $export()['notice']);
        // Notes need no submission: a talk is graded too.
        $titles = array_column($export()['notes']['choices'], 'title');
        $this->assertSame(['Use of sources', 'Clear language', 'Overall feedback'], $titles);

        $submission = $this->submit($assign, $learner);
        ai_log::add($assign, (int)$learner->id, 'Course assistant', 'ideas', 'Asked for topics.');
        $criteria = criterion::all($assign);
        $mock->engine->results['draft_feedback'] = self::feedback(['level' => 3]);
        (new drafter($assign, $submission, (int)$learner->id, (int)$teacher->id))->draft(reset($criteria));
        $data = $export();
        $this->assertCount(3, $data['cards']);
        $this->assertSame([true, false, false], array_column($data['cards'], 'hasdraft'));
        $this->assertSame('Three fitting sources (2 points)', $data['cards'][0]['suggestion']);
        $this->assertTrue($data['canask']);
        $this->assertSame('', $data['notice']);
        $this->assertSame('Course assistant', $data['log']['entries'][0]['tool']);

        requests::add($assign, [(int)$learner->id], (int)$teacher->id);
        $this->assertSame(get_string('panel:waiting', 'assignfeedback_privateai'), $export()['notice']);
        set_config('enabled', 0, 'local_privateai');
        $this->assertFalse($export()['canask']);
        $this->assertNull($export()['notes']);
        set_config('enabled', 1, 'local_privateai');
        $this->connect_older_engine($mock);
        $this->assertNull($export()['notes'], 'An older engine does not know the task');
    }

    /**
     * Learners are asked about AI on the assignment page, teachers are not. Actions are for graders.
     */
    public function test_header_and_actions(): void {
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment(['assignfeedback_privateai_transparency' => 1]);
        $plugin = gate::plugin($assign);
        $this->assertSame('', $plugin->view_header());
        $this->assertArrayHasKey('overview', $plugin->get_grading_actions());
        $this->assertSame('draft', $plugin->get_grading_batch_operation_details()[0]->key);
        $this->setUser($learner);
        $assign = gate::assign((int)$assign->get_course_module()->id);
        $plugin = gate::plugin($assign);
        $this->assertStringContainsString('log.php', $plugin->view_header());
        $this->assertSame([], $plugin->get_grading_actions());
        $this->assertSame([], $plugin->get_grading_batch_operation_details());
    }

    /**
     * Everything goes with the assignment.
     */
    public function test_delete_instance(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment(['assignfeedback_privateai_transparency' => 1]);
        $submission = $this->submit($assign, $learner);
        ai_log::add($assign, (int)$learner->id, 'Tool', 'ideas', 'Note');
        (new drafter($assign, $submission, (int)$learner->id, (int)$teacher->id))->draft(criterion::all($assign)[0]);
        $assign->delete_instance();
        $this->assertSame(0, $DB->count_records(ai_log::TABLE));
        $this->assertSame(0, $DB->count_records(drafts::TABLE));
    }
}
