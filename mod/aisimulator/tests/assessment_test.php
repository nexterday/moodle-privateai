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

declare(strict_types=1);

namespace mod_aisimulator;

use local_privateai\local\clients;
use local_privateai\local\policy;
use mod_aisimulator\form\review_form;
use mod_aisimulator\local\attempts;
use mod_aisimulator\local\results;
use mod_aisimulator\output\attempt_page;
use mod_aisimulator\output\report_page;
use mod_aisimulator\output\review_page;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\assessor::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\results::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\grades::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\messenger::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\task\assess_attempt::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\task\maintain::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\form\review_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\output\report_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\output\review_page::class)]
/**
 * Assessment by criteria, results and grades.
 *
 * @covers     \mod_aisimulator\local\assessor
 * @covers     \mod_aisimulator\local\results
 * @covers     \mod_aisimulator\local\grades
 * @covers     \mod_aisimulator\local\messenger
 * @covers     \mod_aisimulator\task\assess_attempt
 * @covers     \mod_aisimulator\task\maintain
 * @covers     \mod_aisimulator\form\review_form
 * @covers     \mod_aisimulator\output\report_page
 * @covers     \mod_aisimulator\output\review_page
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class assessment_test extends \advanced_testcase {
    use testcase_trait;

    /** @var array Two criteria of different weight. */
    private const CRITERIA = [['title' => 'Asking', 'description' => 'Open questions', 'points' => 10],
        ['title' => 'Empathy', 'description' => '', 'points' => 30]];

    /**
     * Prepare the answers of the engine: one for each criterion, and one about the whole.
     *
     * @param array $first Changes to the answer about the first criterion.
     * @param array $second Changes to the answer about the second criterion.
     */
    private function answers(array $first = [], array $second = []): void {
        $title = static fn(array $input): string => $input['criterion']['title'] ?? '';
        $this->mock->engine->results['assess_practice'] = static fn(array $input): array => match ($title($input)) {
            'Asking' => $first + ['quote' => 'how did it BEGIN', 'remark' => 'You asked an open question.', 'points' => 8],
            'Empathy' => $second + ['quote' => '', 'remark' => 'Say that you understand her.', 'points' => 12.0],
            default => ['summary' => 'A good start.', 'next' => 'Name her feelings.', 'complete' => true],
        };
    }

    /**
     * The AI suggests, the teacher decides, and the learner gets grade and message.
     */
    public function test_teacher_releases(): void {
        $simulation = $this->simulation(['criteria' => self::CRITERIA]);
        $attempt = $this->attempt($simulation);
        attempts::submit($simulation, $attempt->id);
        $this->answers();
        $attempt = $this->assess();
        $this->assertSame(attempts::ASSESSED, $attempt->state);
        $this->assertSame([8, 12], array_map(intval(...), array_column($attempt->assessment['criteria'], 'given')));
        $this->assertSame(['how did it BEGIN', ''], array_column($attempt->assessment['criteria'], 'quote'));
        $this->assertNull($this->grade($simulation));
        $inputs = $this->inputs();
        $this->assertCount(3, $inputs);
        $this->assertSame(self::CRITERIA[0], $inputs[0]['criterion']);
        $this->assertNull($inputs[2]['criterion']);
        $this->assertSame(['conversation', 'English'], [$inputs[0]['form'], $inputs[0]['language']]);
        $this->assertSame(['partner', 'learner'], array_column($inputs[0]['turns'], 'speaker'));
        $this->assertStringNotContainsString('Khan', json_encode($this->mock->engine->requests));
        // Learners see nothing of it yet.
        $this->setUser($this->student);
        $html = $this->html(new attempt_page($simulation, $attempt, ''), 'attempt');
        $this->assertStringNotContainsString('You asked an open question.', $html);
        $this->setUser($this->teacher);
        $html = $this->html(new report_page($simulation, 0), 'report');
        $this->assertStringContainsString('Aisha Khan', $html);
        $this->assertStringContainsString('50%', $html);

        review_form::mock_submit(['given0' => '10', 'given1' => '15', 'remark0' => 'Well asked!', 'remark1' => '',
            'summary' => 'Good', 'next' => '']);
        $form = new review_form(null, ['attempt' => $attempt, 'isgraded' => true]);
        $html = $this->html(new review_page($simulation, $attempt, $form), 'review');
        $this->assertStringContainsString('You asked an open question.', $html . json_encode($attempt->assessment));
        $this->assertStringContainsString('how did it begin?', $html);
        $this->assertStringContainsString(get_string('review:quote', 'mod_aisimulator'), $html);
        $this->assertStringNotContainsString(get_string('speaker:partner', 'mod_aisimulator'), $html);
        $sink = $this->redirectMessages();
        $events = $this->redirectEvents();
        results::release($simulation, $attempt, $form->get_result(), (int)$this->teacher->id);
        $this->assertSame(62.5, $this->grade($simulation));
        $messages = $sink->get_messages_by_component('mod_aisimulator');
        $this->assertCount(1, $messages);
        $this->assertEquals($this->student->id, reset($messages)->useridto);
        $released = array_filter($events->get_events(), static fn($event): bool => $event instanceof event\attempt_released);
        $this->assertEquals($this->teacher->id, reset($released)->userid);

        $this->setUser($this->student);
        $attempt = attempts::get($attempt->id);
        $html = $this->html(new attempt_page($simulation, $attempt, ''), 'attempt');
        foreach (['Well asked!', '10 of 10 points', '62.5%'] as $part) {
            $this->assertStringContainsString($part, $html);
        }
        $this->assertStringNotContainsString(get_string('result:bymachine', 'mod_aisimulator'), $html);

        // A change afterwards replaces the grade without another message.
        $lower = results::reviewed($attempt->result, [0 => 0.0, 1 => 99.0], [], '', '');
        results::release($simulation, $attempt, $lower, (int)$this->teacher->id);
        $this->assertSame(75.0, $this->grade($simulation));
        $this->assertCount(1, $sink->get_messages_by_component('mod_aisimulator'));
    }

    /**
     * Results reach learners without a teacher only when that is chosen and every criterion could be judged.
     */
    public function test_automatic_release(): void {
        $simulation = $this->simulation(['criteria' => self::CRITERIA, 'autorelease' => 1]);
        $sink = $this->redirectMessages();
        $attempt = $this->attempt($simulation);
        attempts::submit($simulation, $attempt->id);
        $this->answers();
        $attempt = $this->assess();
        $this->assertSame([attempts::RELEASED, 50.0], [$attempt->state, $attempt->finalpercent]);
        $this->assertSame(50.0, $this->grade($simulation));
        $this->assertCount(1, $sink->get_messages_by_component('mod_aisimulator'));
        $this->assertStringContainsString(
            get_string('result:bymachine', 'mod_aisimulator'),
            $this->html(new attempt_page($simulation, $attempt, ''), 'attempt')
        );

        foreach ([['points' => null], ['points' => 11]] as $i => $change) {
            $attempt = $this->attempt($simulation, attempts::OPEN, ['attempt' => $i + 2]);
            attempts::submit($simulation, $attempt->id);
            $this->answers($change);
            $attempt = $this->assess();
            $this->assertSame(attempts::ASSESSED, $attempt->state);
            $this->assertNull($attempt->assessment['criteria'][0]['given']);
        }
    }

    /**
     * Practice without a grade needs no teacher.
     */
    public function test_ungraded(): void {
        $simulation = $this->simulation(['criteria' => self::CRITERIA, 'grade' => 0]);
        attempts::submit($simulation, $this->attempt($simulation)->id);
        $this->answers();
        $attempt = $this->assess();
        $this->assertSame([attempts::RELEASED, null], [$attempt->state, $attempt->finalpercent]);
        $html = $this->html(new attempt_page($simulation, $attempt, ''), 'attempt');
        $this->assertStringContainsString('You asked an open question.', $html);
        $this->assertStringNotContainsString('of 10 points', $html);
        $form = new review_form(null, ['attempt' => $attempt, 'isgraded' => false]);
        $this->assertStringNotContainsString('given0', $form->render());
    }

    /**
     * What a teacher tries out never counts.
     */
    public function test_preview(): void {
        global $DB;
        $simulation = $this->simulation(['criteria' => self::CRITERIA]);
        $sink = $this->redirectMessages();
        $id = attempts::start($simulation, (int)$this->teacher->id);
        attempts::say($simulation, $id, 'How did it begin?');
        attempts::submit($simulation, $id);
        $this->answers();
        $this->assertSame(attempts::RELEASED, $this->assess()->state);
        $this->assertSame(0, $sink->count());
        $this->assertFalse($DB->record_exists_select('grade_grades', 'finalgrade IS NOT NULL'));
        $this->setUser($this->teacher);
        $html = $this->html(new report_page($simulation, 0), 'report');
        $this->assertStringContainsString(get_string('report:none', 'mod_aisimulator'), $html);
    }

    /**
     * After a failure the work goes on where it stopped. After three, the teacher grades.
     */
    public function test_failures(): void {
        $simulation = $this->simulation(['criteria' => self::CRITERIA]);
        $attempt = $this->attempt($simulation);
        attempts::submit($simulation, $attempt->id);
        $this->answers([], ['remark' => '']);
        $attempt = $this->assess();
        $this->assertSame(attempts::SUBMITTED, $attempt->state);
        $this->assertSame(['You asked an open question.', ''], array_column($attempt->assessment['criteria'], 'remark'));
        $this->mock->errors['/api/chat'] = 'out of memory';
        $this->assess();
        $this->assertSame(2, $this->tasks()[0]->get_custom_data()->tries);
        $attempt = $this->assess();
        $this->assertSame(attempts::ASSESSED, $attempt->state);
        $this->assertNotSame('', $attempt->assessment['error']);
        $this->assertSame([], $this->tasks());
        $this->setUser($this->teacher);
        $form = new review_form(null, ['attempt' => $attempt, 'isgraded' => true]);
        $html = $this->html(new review_page($simulation, $attempt, $form), 'review');
        $this->assertStringContainsString(get_string('review:error', 'mod_aisimulator'), $html);
        $this->assertArrayHasKey('given0', $form->validation(['given0' => 11, 'given1' => 3], []));
        $this->assertArrayNotHasKey('given1', $form->validation(['given0' => 11, 'given1' => 3], []));
    }

    /**
     * The assessment waits while AI rests, and gives way when a teacher was faster or AI is switched off.
     */
    public function test_waiting(): void {
        $simulation = $this->simulation(['criteria' => self::CRITERIA]);
        $attempt = $this->attempt($simulation);
        attempts::submit($simulation, $attempt->id);
        policy::set(policy::PAUSE, true);
        ob_start();
        try {
            $this->tasks()[0]->execute();
        } finally {
            ob_end_clean();
        }
        $this->assertSame(attempts::SUBMITTED, attempts::get($attempt->id)->state);
        $this->assertSame([], $this->inputs());
        policy::set(policy::PAUSE, false);

        clients::set_policy('mod_aisimulator', ['enabled' => 0]);
        foreach (\core\task\manager::get_adhoc_tasks(task\assess_attempt::class) as $task) {
            ob_start();
            $task->execute();
            ob_end_clean();
        }
        $attempt = attempts::get($attempt->id);
        $this->assertSame(attempts::ASSESSED, $attempt->state);
        $this->assertSame(get_string('notice:off', 'mod_aisimulator'), $attempt->assessment['error']);
    }

    /**
     * The scheduled task finds assessments without a task and forgotten recordings.
     */
    public function test_maintain(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $simulation = $this->simulation();
        $attempt = $this->attempt($simulation, attempts::SUBMITTED);
        $file = get_file_storage()->create_file_from_string(['contextid' => $simulation->context->id,
            'component' => 'mod_aisimulator', 'filearea' => 'speech', 'itemid' => 0, 'filepath' => '/',
            'filename' => 'old.webm'], 'x');
        $DB->set_field('files', 'timecreated', time() - DAYSECS, ['id' => $file->get_id()]);
        $clock->bump(7 * HOURSECS);
        $this->expectOutputRegex('/1 assessments queued again/');
        (new task\maintain())->execute();
        (new task\maintain())->execute();
        $this->assertCount(1, $this->tasks());
        $this->assertSame($attempt->id, $this->tasks()[0]->get_custom_data()->id);
        $this->assertFalse($DB->record_exists('files', ['id' => $file->get_id()]));
    }

    /**
     * The best or the last attempt counts, as points or on a scale.
     */
    public function test_grades(): void {
        global $DB;
        $simulation = $this->simulation(['grade' => 50]);
        $first = $this->attempt($simulation, attempts::RELEASED, ['percent' => 80]);
        $this->attempt($simulation, attempts::RELEASED, ['percent' => 60, 'attempt' => 2]);
        $this->assertSame(40.0, $this->grade($simulation));
        $scale = $this->getDataGenerator()->create_scale(['scale' => 'Poor, Fair, Good']);
        $record = $DB->get_record('aisimulator', ['id' => $simulation->record->id]);
        $record->instance = $record->id;
        $record->coursemodule = $simulation->cm->id;
        $record->grademethod = 'latest';
        aisimulator_update_instance(clone $record);
        $this->assertSame(30.0, $this->grade($simulation));
        $record->grade = -$scale->id;
        aisimulator_update_instance(clone $record);
        $this->assertSame(2.0, $this->grade($simulation));

        $record->grade = 100;
        aisimulator_update_instance(clone $record);
        $simulation = local\simulation::from_instance($simulation->record->id);
        attempts::delete($simulation, attempts::of_user($simulation, (int)$this->student->id)[0]);
        $this->assertSame(80.0, $this->grade($simulation));
        attempts::delete($simulation, $first);
        $this->assertNull($this->grade($simulation));
        $this->assertSame(0, $DB->count_records(attempts::TURNS));
    }

    /**
     * In separate groups, teachers without access to all groups only see their own learners.
     */
    public function test_report_groups(): void {
        $simulation = $this->simulation(['groupmode' => SEPARATEGROUPS]);
        $this->attempt($simulation, attempts::ASSESSED);
        $tutor = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->setUser($tutor);
        $this->assertStringNotContainsString('Aisha', $this->html(new report_page($simulation, 0), 'report'));
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        groups_add_member($group->id, $tutor->id);
        $this->assertStringNotContainsString('Aisha', $this->html(new report_page($simulation, 0), 'report'));
        groups_add_member($group->id, $this->student->id);
        $this->assertStringContainsString('Aisha', $this->html(new report_page($simulation, 0), 'report'));
    }
}
