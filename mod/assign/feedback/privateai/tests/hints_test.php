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

namespace assignfeedback_privateai;

use assignfeedback_privateai\local\{criterion, gate, hints};
use assignfeedback_privateai\output\panel;
use local_privateai\local\policy;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(hints::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\give_hints::class)]
/**
 * Hints for learners before they hand in.
 *
 * @covers     \assignfeedback_privateai\local\hints
 * @covers     \assignfeedback_privateai\task\give_hints
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hints_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * An assignment with hints.
     *
     * @param array $params Other settings.
     * @param string $method Method of grading.
     * @return array Assignment, teacher, learner.
     */
    private function hinted(array $params = [], string $method = criterion::GUIDE): array {
        return $this->assignment($params + ['assignfeedback_privateai_hints' => 1,
            'assignfeedback_privateai_guidance' => 'Secret solution'], $method);
    }

    /**
     * Why a learner cannot ask.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $learner Learner.
     * @return string Empty when they can.
     */
    private static function reason(\assign $assign, \stdClass $learner): string {
        return hints::state(gate::assign((int)$assign->get_course_module()->id), (int)$learner->id)['reason'];
    }

    /**
     * What the teacher sees about a learner.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $teacher Teacher.
     * @param \stdClass $learner Learner.
     * @return array|null
     */
    private function seen(\assign $assign, \stdClass $teacher, \stdClass $learner): ?array {
        global $PAGE;
        $this->setUser($teacher);
        return (new panel($assign, (int)$learner->id, -1))->export_for_template($PAGE->get_renderer('core'))['hints'];
    }

    /**
     * A learner gets hints for each criterion, and nothing secret goes to the model.
     */
    public function test_hints(): void {
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, $teacher, $learner] = $this->hinted();
        $this->assertSame(get_string('hints:nodraft', gate::COMPONENT), self::reason($assign, $learner));
        $submission = $this->submit($assign, $learner);
        $this->assertSame('', self::reason($assign, $learner));
        $this->assertNull($this->seen($assign, $teacher, $learner));

        $this->setUser($learner);
        $events = $this->redirectEvents();
        $messages = $this->redirectMessages();
        hints::ask($assign, (int)$learner->id);
        $this->assertInstanceOf(event\hints_requested::class, $events->get_events()[0]);
        $this->assertSame(get_string('hints:waiting', gate::COMPONENT), self::reason($assign, $learner));
        $this->run_tasks(task\give_hints::class);

        $input = self::input($mock);
        $this->assertSame('Reasoning', $input['criterion']);
        $this->assertSame('Give reasons.', $input['description']);
        $this->assertStringContainsString('rivers move sand', $input['draft']);
        $sent = json_encode($input);
        foreach (['Secret solution', 'One point for each reason', 'Zauber'] as $secret) {
            $this->assertStringNotContainsString($secret, $sent);
        }
        $rows = hints::of_learner($assign, (int)$learner->id);
        $result = hints::export($rows, $submission)[0];
        $this->assertFalse($result['outdated']);
        $this->assertSame([['title' => 'Reasoning', 'fine' => false, 'unsaid' => false,
            'hints' => [['hint' => 'Mock hint', 'quote' => 'rivers move sand']]]], $result['criteria']);
        $submission->timemodified = time() + 60;
        $this->assertTrue(hints::export($rows, $submission)[0]['outdated']);
        $this->assertEquals([$learner->id], array_column($messages->get_messages(), 'useridto'));

        // The teacher knows that hints were used, but the learner was not told that anybody reads them.
        $this->assertSame(['count' => 1, 'results' => []], $this->seen($assign, $teacher, $learner));
        gate::plugin($assign)->set_config('hintsshared', 1);
        $this->assertSame([], $this->seen($assign, $teacher, $learner)['results']);
        hints::ask($assign, (int)$learner->id);
        $this->run_tasks(task\give_hints::class);
        $this->assertCount(1, $this->seen($assign, $teacher, $learner)['results']);
        $this->assertSame(get_string('hints:nonleft', gate::COMPONENT), self::reason($assign, $learner));
    }

    /**
     * A learner chooses hints, ticks them off and sets others aside. Teachers see none of it, also where hints are shared.
     */
    public function test_marks(): void {
        $this->resetAfterTest();
        $mock = $this->mock();
        $mock->engine->results['give_hints'] = ['gaps' => true, 'hints' => [['hint' => 'Is p<0.05 enough?', 'quote' => ''],
            ['hint' => '', 'quote' => 'rivers move sand']]];
        [$assign, $teacher, $learner] = $this->hinted(['assignfeedback_privateai_hintsshared' => 1]);
        $submission = $this->submit($assign, $learner);
        $this->redirectMessages();
        $id = hints::ask($assign, (int)$learner->id);
        $this->run_tasks(task\give_hints::class);
        $own = static fn(): array => hints::export_own(hints::of_learner($assign, (int)$learner->id), $submission)[0];
        $flags = static fn(int $h): array => array_slice($own()['criteria'][0]['hints'][$h]['own'], 2);
        $before = $this->seen($assign, $teacher, $learner);
        $this->assertFalse($own()['haslist']);

        hints::mark($assign, (int)$learner->id, $id, '0-0', hints::TAKE);
        hints::mark($assign, (int)$learner->id, $id, '0-0', hints::TAKE);
        hints::mark($assign, (int)$learner->id, $id, '0-1', hints::SKIP);
        $this->assertSame(['istaken' => true, 'isdone' => false, 'isskipped' => false], $flags(0));
        $this->assertSame(['istaken' => false, 'isdone' => false, 'isskipped' => true], $flags(1));
        $this->assertSame(['Is p<0.05 enough?'], array_column($own()['list'], 'hint'));
        hints::mark($assign, (int)$learner->id, $id, '0-0', hints::DONE);
        $this->assertSame(['istaken' => true, 'isdone' => true, 'isskipped' => false], $flags(0));
        $row = current(hints::of_learner($assign, (int)$learner->id));
        $words = ['Is p<0.05 enough?: Done', 'rivers move sand: Does not fit'];
        $this->assertEqualsCanonicalizing($words, hints::marks_in_words($row));
        $this->assertSame($before, $this->seen($assign, $teacher, $learner));
        $this->assertStringNotContainsString('own', json_encode($before));

        hints::mark($assign, (int)$learner->id, $id, '0-0', '');
        hints::mark($assign, (int)$learner->id, $id, '0-1', '');
        $this->assertFalse($own()['haslist']);
        $this->assertNull(current(hints::of_learner($assign, (int)$learner->id))->marks);
    }

    /**
     * What nobody can mark.
     *
     * @return array[] Who, place of the hint, mark.
     */
    public static function refused_marks(): array {
        return [
            'hint of somebody else' => ['teacher', '0-0', hints::TAKE],
            'no such hint' => ['learner', '0-7', hints::TAKE],
            'no such criterion' => ['learner', '4-0', hints::TAKE],
            'no place' => ['learner', 'x', hints::TAKE],
            'longer place' => ['learner', '0-0-0', hints::TAKE],
            'unknown mark' => ['learner', '0-0', 'evil'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('refused_marks')]
    /**
     * Marks are only for the own hints, and only for those that exist.
     *
     * @dataProvider refused_marks
     * @param string $who Who marks.
     * @param string $key Place of the hint.
     * @param string $mark Mark.
     */
    public function test_refused_marks(string $who, string $key, string $mark): void {
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->hinted();
        $this->submit($assign, $learner);
        $this->redirectMessages();
        $id = hints::ask($assign, (int)$learner->id);
        $this->run_tasks(task\give_hints::class);
        $this->expectException(\moodle_exception::class);
        hints::mark($assign, (int)($who === 'teacher' ? $teacher : $learner)->id, $id, $key, $mark);
    }

    /**
     * A failure is no try, and the learner reads no inner details.
     */
    public function test_failure(): void {
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, , $learner] = $this->hinted(['assignfeedback_privateai_hintstries' => 1]);
        $this->submit($assign, $learner);
        hints::ask($assign, (int)$learner->id);
        $mock->engine->results['give_hints'] = static function (): never {
            throw new \RuntimeException('http://10.0.0.5 is down');
        };
        $messages = $this->redirectMessages();
        $this->expectOutputRegex('~hints \d+ failed~');
        for ($i = 0; $i < 3; $i++) {
            $this->run_tasks(task\give_hints::class);
        }
        $row = current(hints::of_learner($assign, (int)$learner->id));
        $this->assertSame(hints::FAILED, $row->status);
        $this->assertStringNotContainsString('10.0.0.5', $row->error);
        $this->assertStringContainsString('No hints', $messages->get_messages()[0]->subject);
        $this->assertSame('', self::reason($assign, $learner));
    }

    /**
     * No hints after the last day, for others, without a form, in an exam, or when switched off.
     */
    public function test_limits(): void {
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->hinted(['duedate' => time() + DAYSECS, 'assignfeedback_privateai_hintsdays' => 2]);
        $this->submit($assign, $learner);
        $closed = get_string('hints:closed', gate::COMPONENT);
        $this->assertSame($closed, self::reason($assign, $learner));
        $assign->save_user_extension((int)$learner->id, time() + 5 * DAYSECS);
        $this->assertSame('', self::reason($assign, $learner));
        $this->assertSame($closed, self::reason($assign, $teacher));

        policy::set(policy::LOCKDOWN, true, ['scope' => policy::SCOPE_SITE]);
        $this->assertNotSame('', self::reason($assign, $learner));
        policy::set(policy::LOCKDOWN, false);
        $this->assertSame('', self::reason($assign, $learner));

        set_config('allowhints', 0, gate::COMPONENT);
        $this->assertFalse(hints::is_on($assign));
        set_config('allowhints', 1, gate::COMPONENT);
        [$plain, , $other] = $this->hinted([], '');
        $this->submit($plain, $other);
        $this->assertSame([], hints::criteria($plain));
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:hintsoff', gate::COMPONENT));
        hints::ask($plain, (int)$other->id);
    }

    /**
     * No hints during a quiz, neither new ones nor those that were asked for before it began.
     */
    public function test_open_quiz_attempt(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock();
        [$assign, , $learner] = $this->hinted();
        $this->submit($assign, $learner);
        $this->setUser($learner);
        $id = hints::ask($assign, (int)$learner->id);
        $quizattempt = $this->getDataGenerator()->get_plugin_generator('local_privateai')
            ->create_open_quiz_attempt((int)$assign->get_course()->id, (int)$learner->id);
        $this->run_tasks(task\give_hints::class);
        $this->assertNotNull(hints::get_waiting($id));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(task\give_hints::class));
        $DB->set_field(hints::TABLE, 'status', hints::FAILED, ['id' => $id]);
        $this->assertSame(get_string('hints:quiz', gate::COMPONENT), self::reason($assign, $learner));

        $DB->set_field(hints::TABLE, 'status', hints::QUEUED, ['id' => $id]);
        $DB->set_field('quiz_attempts', 'state', 'finished', ['id' => $quizattempt]);
        $this->run_tasks(task\give_hints::class);
        $this->assertNull(hints::get_waiting($id));
        $this->assertSame('', self::reason($assign, $learner));
    }

    /**
     * The best level of a rubric is the goal, and old hints are deleted.
     */
    public function test_rubric_and_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->mock();
        $mock->engine->results['give_hints'] = ['gaps' => true, 'hints' => ['x', ['hint' => 3, 'quote' => ' ']]];
        [$assign, , $learner] = $this->hinted([], criterion::RUBRIC);
        $submission = $this->submit($assign, $learner);
        $id = hints::ask($assign, (int)$learner->id);
        $this->redirectMessages();
        $this->run_tasks(task\give_hints::class);
        $this->assertSame('Easy to follow', self::input($mock)['goal']);
        $criteria = hints::export(hints::of_learner($assign, (int)$learner->id), $submission)[0]['criteria'];
        $this->assertSame(['Use of sources', 'Clear language'], array_column($criteria, 'title'));
        $this->assertSame([true, true], array_column($criteria, 'unsaid'));
        hints::clean_up();
        $this->assertSame(1, $DB->count_records(hints::TABLE));
        $DB->set_field(hints::TABLE, 'timecreated', 1, ['id' => $id]);
        hints::clean_up();
        $this->assertSame(0, $DB->count_records(hints::TABLE));
    }
}
