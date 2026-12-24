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

namespace local_privateai;

use local_privateai\local\calculation;
use local_privateai\local\context_settings;
use local_privateai\local\policy;
use local_privateai\local\stated_facts;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\tool\calculator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\tool\count_time::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\tool\late_penalty::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\tool\grade_needed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\tool\calculation_base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\calculation::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\stated_facts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\agent_tools::class)]
/**
 * Calculations: code does the sums, and numbers a model made up give no result.
 *
 * @covers     \local_privateai\tool\calculator
 * @covers     \local_privateai\tool\count_time
 * @covers     \local_privateai\tool\late_penalty
 * @covers     \local_privateai\tool\grade_needed
 * @covers     \local_privateai\tool\calculation_base
 * @covers     \local_privateai\local\calculation
 * @covers     \local_privateai\local\stated_facts
 * @covers     \local_privateai\agent_tools
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class calculation_test extends \advanced_testcase {
    use testcase_trait;

    /** @var string Rule of the tries with real models. */
    private const RULE = 'The lab report is due on 14 March at 18:00. It has at most 2,500 words, not counting tables and '
        . 'references. Late reports lose 10 percentage points for each day that has started. '
        . 'Reports that are more than four days late are not marked. You may work in pairs, but each person hands in their '
        . 'own report.';

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Run a tool.
     *
     * @param string $tool Class name.
     * @param array $arguments Arguments from the model.
     * @param string $question Question.
     * @param string $passage Course material.
     * @param int $courseid Course.
     * @return calculation
     */
    private function run_tool(
        string $tool,
        array $arguments,
        string $question,
        string $passage = '',
        int $courseid = 0
    ): calculation {
        global $USER;
        $facts = new stated_facts([$question], [['name' => 'Rules', 'text' => $passage, 'url' => '']]);
        $class = '\\local_privateai\\tool\\' . $tool;
        return (new $class())->calculate($arguments, (int)$USER->id, $courseid, $facts);
    }

    /**
     * Late work.
     *
     * @dataProvider late_provider
     * @param string $rule Text of the course.
     * @param string $question Question.
     * @param array $arguments Days, hours, points and unit.
     * @param string|null $expected Result, null when there must be none.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('late_provider')]
    public function test_late_penalty(string $rule, string $question, array $arguments, ?string $expected): void {
        $result = $this->run_tool('late_penalty', array_combine(['days', 'hours', 'points', 'per'], $arguments), $question, $rule);
        $this->assertSame($expected !== null, $result->possible, $result->result);
        if ($expected !== null) {
            $this->assertSame($expected, $result->result);
        }
    }

    /**
     * Rules in several languages, limits, and numbers that are not in the question or the material.
     *
     * @return array
     */
    public static function late_provider(): array {
        $late = 'Too late: this work is no longer accepted or marked according to this rule.';
        $german = 'Abgabe bis Freitag. Pro angefangenem Tag werden 5 % abgezogen. '
            . 'Nach 3 Tagen wird die Arbeit nicht mehr angenommen.';
        return [
            'Started days count' => [self::RULE, 'I am two days and one hour late.', [2, 1, 10, 'day'], '30 percentage points'],
            'Loss as a negative number' => [self::RULE, 'I am 2 days late.', [2, 0, -10, 'day'], '20 percentage points'],
            'Exactly two days' => [self::RULE, 'I am 2 days late.', [2, 0, 10, 'day'], '20 percentage points'],
            'Last moment' => [self::RULE, 'I am four days late.', [4, 0, 10, 'day'], '40 percentage points'],
            'Not marked' => [self::RULE, 'I hand in my report five days late.', [5, 0, 10, 'day'], $late],
            'An hour more than the limit' => [self::RULE, 'It is 4 days and 1 hour late.', [4, 1, 10, 'day'], $late],
            'Made-up lateness' => [self::RULE, 'I am late.', [3, 0, 10, 'day'], null],
            'Rule not named by the model' => [self::RULE, 'I am 2 days late.', [2, 0, 0, ''], '20 percentage points'],
            'An hour left out' => [self::RULE, 'I am two days and one hour late.', [2, 0, 10, 'day'], null],
            'A number from another place' => [self::RULE, 'I hand it in on 16 March.', [2, 0, 10, 'day'], null],
            'One week' => [self::RULE, 'It is one week late.', [7, 0, 10, 'day'], $late],
            'Made-up points' => [self::RULE, 'I am two days late.', [2, 0, 15, 'day'], null],
            'Wrong unit' => [self::RULE, 'I am two days late.', [2, 0, 10, 'week'], null],
            'No rule and none named' => ['The exam is in room 5.', 'I am 2 days late.', [2, 0, 0, ''], null],
            'German' => [$german, 'Ich bin zwei Tage und 5 Stunden zu spät.', [2, 5, 5, 'day'], '15 %'],
            'German, too late' => [$german, 'Ich gebe vier Tage zu spät ab.', [4, 0, 5, 'day'], $late],
            'Most points' => ['Late work loses 10 points per day, up to 25 points.',
                'I am 4 days late', [4, 0, 10, 'day'], '25 points'],
            'Full days' => ['Late work loses 10 points for each full day.',
                'I am 2 days and 5 hours late', [2, 5, 10, 'day'], '20 points'],
            '24 hours are a day' => ['5 % are taken off every 24 hours, so each day costs 5 %.',
                '3 days late', [3, 0, 5, 'day'], '15 %'],
            'Two steps' => ['You lose 10 points on the first day and 5 points on each day after.',
                '3 days late', [3, 0, 5, 'day'], null],
            'Working days' => ['You lose 5 points for each working day.', 'I am 3 days late', [3, 0, 5, 'day'], null],
            'Limit as a rank' => ['You lose 5 points a day. From the 3rd day late, it is not marked.',
                '4 days late', [4, 0, 5, 'day'], null],
            'Limit as a word' => ['You lose 5 points a day. After the third day late, it is not marked.',
                '4 days late', [4, 0, 5, 'day'], null],
            'Rule in the question' => ['', 'I lose 5 points per day and I am 3 days late.', [3, 0, 5, 'day'], '15 points'],
            'French' => ['Chaque jour de retard coûte 2 points. Après 5 jours, le travail n\'est pas noté.',
                'Je suis en retard de trois jours.',
                [3, 0, 2, 'day'], '6 points'],
        ];
    }

    /**
     * Two tasks with the same points but other limits must not be mixed up.
     */
    public function test_rule_of_the_right_task(): void {
        global $USER;
        $facts = new stated_facts(['I am 5 days late.'], [
            ['name' => 'Rules for the lab report', 'text' => 'You lose 10 points for each day late, up to 30 points.', 'url' => ''],
            ['name' => 'Rules for the diary', 'text' => 'You lose 10 points for each day late, up to 40 points.', 'url' => ''],
        ]);
        $run = fn(string $activity): calculation => (new tool\late_penalty())->calculate(
            ['days' => 5, 'hours' => 0, 'points' => 10, 'per' => 'day', 'activity' => $activity],
            (int)$USER->id,
            0,
            $facts
        );
        $this->assertSame('30 points', $run('Lab report')->result);
        $this->assertSame('40 points', $run('diary')->result);
        $this->assertFalse($run('')->possible);
        $this->assertStringContainsString('up to 40 points', $run('')->result);
    }

    /**
     * The penalty rules of Moodle come first.
     */
    public function test_penalty_rules_of_moodle(): void {
        if (!class_exists(\gradepenalty_duedate\penalty_rule::class)) {
            $this->markTestSkipped('This Moodle has no penalty rules.');
        }
        $course = $this->getDataGenerator()->create_course();
        \core\plugininfo\gradepenalty::enable_plugin('duedate', 1);
        \core_grades\penalty_manager::enable_module('assign');
        $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'name' => 'Lab report', 'gradepenalty' => 1]);
        foreach ([[DAYSECS, 5], [3 * DAYSECS, 20]] as $i => [$overdue, $penalty]) {
            (new \gradepenalty_duedate\penalty_rule(0, (object)['contextid' => \context_course::instance($course->id)->id,
                'overdueby' => $overdue, 'penalty' => $penalty, 'sortorder' => $i]))->create();
        }
        $arguments = ['days' => 2, 'hours' => 0, 'points' => 10, 'per' => 'day', 'activity' => 'lab report'];
        $result = $this->run_tool('late_penalty', $arguments, 'My lab report is 2 days late.', self::RULE, (int)$course->id);
        $this->assertSame('20 % of the maximum grade', $result->result);
        $this->assertSame('Lab report', $result->source);
    }

    /**
     * Sums.
     */
    public function test_calculate(): void {
        $run = fn(string $formula, string $question): calculation
            => $this->run_tool('calculator', ['formula' => $formula], $question);
        $this->assertSame('82.3333', $run('average(70, 85, 92)', 'I have 70, 85 and 92 points.')->result);
        $this->assertSame('82.3333', $run('(70+85+92)/3', 'I have 70, 85 and 92 points.')->result);
        $this->assertSame('375', $run('2500*15/100', 'What is 15 % of 2,500?')->result);
        $this->assertSame('12.5', $run('10.5+2', 'Was ergibt 10,5 plus zwei?')->result);
        $this->assertSame('30', $run('0.15*200', 'What is 15 % of 200?')->result);
        foreach (['70+99', '1/0', 'phpinfo()', '70; 1', ''] as $formula) {
            $this->assertFalse($run($formula, 'I have 70, 1 and 0 points.')->possible, $formula);
        }
    }

    /**
     * Time between dates, with the change to summer time and dates a model made up.
     */
    public function test_count_time(): void {
        $this->setTimezone('Europe/Zurich');
        $year = (int)date('Y');
        $run = fn(string $from, string $to, string $text): calculation
            => $this->run_tool('count_time', ['from' => $from, 'to' => $to], $text, self::RULE);
        $result = $run("$year-03-14 18:00", "$year-03-16 19:00", 'I hand it in on 16 March at 7 pm.');
        $this->assertSame('2 days 1 hour', $result->result);
        $this->assertSame('3', $result->rows['Days, with the last one that has started']);
        // The texts name no year, so the one of the model is replaced.
        $this->assertSame($result->result, $run('2019-03-14 18:00', '2019-03-16 19:00', 'On 16 March at 7 pm.')->result);
        $this->assertStringNotContainsString('2019', json_encode($run('2019-03-14 18:00', 'now', 'How long?')->rows));
        $this->assertFalse($run("$year-03-14 18:00", "$year-03-17 19:00", 'I hand it in on 16 March at 7 pm.')->possible);
        $this->assertFalse($run("$year-04-14 18:00", 'now', 'How long until then?')->possible);
        $this->assertFalse($run("$year-02-30", 'now', 'How long is it until 30 February?')->possible);
        $result = $run('2027-03-27 12:00', '2027-03-28 12:00', 'From 27.3.2027, 12:00 to 28.3.2027, 12:00 Uhr?');
        $this->assertSame('23', $result->rows['In hours']);
        $this->assertSame('1 day', $result->result);
    }

    /**
     * The grade that is needed, and courses where it is not that simple.
     */
    public function test_grade_needed(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/grade/querylib.php');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $this->setUser($student);
        $category = \grade_category::fetch_course_category($course->id);
        $category->aggregation = GRADE_AGGREGATE_WEIGHTED_MEAN;
        $category->update();
        $items = [];
        foreach (['Lab' => 40, 'Diary' => 25, 'Exam' => 35] as $name => $weight) {
            $items[$name] = new \grade_item($generator->create_grade_item(['courseid' => $course->id, 'itemname' => $name,
                'grademax' => 50, 'aggregationcoef' => $weight]), false);
        }
        $run = fn(int $target): calculation
            => $this->run_tool('grade_needed', ['target' => $target], 'What do I need for 60, 95 or 20?', '', (int)$course->id);
        $this->assertStringContainsString('Lab, Diary, Exam', $run(60)->result);
        $items['Lab']->update_final_grade($student->id, 35);
        $items['Diary']->update_final_grade($student->id, 40);
        // The parts so far give 28 + 20 of 100, so 12 of the 35 of the exam are missing.
        $this->assertSame('You need at least 17.15 of 50 points in "Exam".', $run(60)->result);
        $this->assertStringContainsString('course total of 83.', $run(95)->result);
        $this->assertStringStartsWith('Already reached', $run(20)->result);
        $this->assertFalse($run(61)->possible);

        // The gradebook comes to the same total with that grade.
        $items['Exam']->update_final_grade($student->id, 17.15);
        grade_regrade_final_grades($course->id);
        $this->assertEqualsWithDelta(60, (float)grade_get_course_grade($student->id, $course->id)->grade, 0.01);
        $this->assertSame('All tasks have a grade already.', $run(60)->result);
        $items['Exam']->update_final_grade($student->id, null);

        // A hidden grade must not be found out through the result.
        $items['Lab']->set_hidden(1);
        $result = $run(60);
        $this->assertFalse($result->possible);
        $this->assertStringNotContainsString('Lab', json_encode($result->for_user()));
        $items['Lab']->set_hidden(0);
        $category->droplow = 1;
        $category->update();
        $this->assertFalse($run(60)->possible);
    }

    /**
     * The card comes before the words, is stored, and does not open the Grounded-Only Lock.
     */
    public function test_card_in_the_conversation(): void {
        global $DB;
        $mock = $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'Rules', 'content' => self::RULE]);
        (new indexer())->index_course($course);
        $this->setUser($student);
        $events = [];
        $ask = function (string $question, string $mode = 'tutor') use (&$events, $course): array {
            $events = [];
            return api::stream($question, function (string $type, $data) use (&$events): void {
                $events[] = $type;
            }, ['courseid' => (int)$course->id, 'mode' => $mode]);
        };
        $result = $ask('My report is 2 days late. How many points do I lose?');
        $this->assertSame('20 percentage points', $result['cards'][0]['result']);
        $this->assertSame('Rules', $result['cards'][0]['source']);
        $this->assertLessThan(array_search('token', $events, true), array_search('cards', $events, true));
        $stored = $DB->get_field('local_privateai_messages', 'cards', ['id' => $result['messageid']]);
        $this->assertSame('20 percentage points', calculation::clean_cards($stored)[0]['result']);
        $this->assertStringContainsString('20 percentage points', json_encode(end($mock->requests)));

        $this->assertStringContainsString('Never calculate yourself', json_encode(end($mock->requests)));

        // The calculator is not offered where learners get hints only.
        $ask('My report is 2 days late.', 'socratic');
        $this->assertStringNotContainsString('any other sum', json_encode(end($mock->requests)));

        policy::set('grounded', true);
        $DB->delete_records('local_privateai_chunks');
        $result = $ask('I lose 10 points per day and I am 2 days late.');
        $this->assertSame([], $result['cards']);
        $this->assertSame(get_string('notincourse', 'local_privateai'), $result['answer']);
        $this->assertNotContains('cards', $events);
    }
}
