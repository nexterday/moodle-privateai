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

namespace local_paperexams;

use local_paperexams\local\booklets;
use local_paperexams\local\comparison;
use local_paperexams\local\exam;
use local_paperexams\local\suggestions;
use local_paperexams\local\view;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\local\comparison::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\local\marking::class)]
/**
 * Tests of the comparison: only points given without seeing the suggestions count.
 *
 * @package    local_paperexams
 * @category   test
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_paperexams\local\comparison
 * @covers     \local_paperexams\local\marking
 */
final class comparison_test extends \advanced_testcase {
    use tests\suggestion_exam;

    /**
     * Have points suggested for both booklets.
     *
     * @param exam $exam Exam.
     */
    private function suggest_all(exam $exam): void {
        foreach ([1, 2] as $number) {
            suggestions::start($exam, $number, $this->teacher, 'Text');
        }
        $this->run_tasks();
    }

    /**
     * Suggestions stay hidden until the teacher has given points, and later changes do not count.
     */
    public function test_compared(): void {
        $exam = $this->make_exam();
        $exam->save(1, 0, suggestions::COMPARED, 'Calculate the current.');
        $this->suggest_all($exam);
        $export = suggestions::export($exam, 1);
        $this->assertSame([true, [], '', ''], [$export['hidden'], $export['items'], $export['text'], $export['model']]);
        $this->assertSame(suggestions::COMPARED, suggestions::part($exam, 1));
        $data = comparison::export($exam, $this->teacher);
        $this->assertSame([false, 2, []], [$data['has'], $data['unmarked'], $data['differences']]);

        $this->give($exam, 1, ['score' => 1.5]);
        $this->give($exam, 2, ['score' => 1]);
        $data = comparison::export($exam, $this->teacher);
        $this->assertSame([2, true, 1, 0], [$data['booklets'], $data['few'], $data['totals'], $data['unmarked']]);
        $this->assertSame(['count' => 2, 'same' => 1, 'more' => 1, 'fewer' => 0, 'none' => 0, 'full' => 0, 'doubtful' => 0,
            'percent' => 50, 'different' => 1], $data['sum']);
        $difference = $data['differences'][0];
        $this->assertSame([2, '1', '1.5'], [$difference['booklet'], $difference['given'], $difference['suggested']]);

        // The teacher has seen the difference now. Neither a change nor another run makes the numbers better.
        $this->give($exam, 2, ['score' => 1.5]);
        $this->engine->results['suggest_points']['criteria'][0]['points'] = 1;
        $exam->save(1, 0, suggestions::COMPARED, 'Better question.');
        $this->assertSame(2, comparison::export($exam, $this->teacher)['outdated']);
        $this->suggest_all($exam);
        $data = comparison::export($exam, $this->teacher);
        $this->assertSame([1, 0, 1], [$data['sum']['same'], $data['sum']['more'], $data['sum']['fewer']]);
        $this->assertSame(1, $data['differences'][0]['booklet']);

        // Another model starts with nothing.
        set_config('chatmodel', 'other', 'local_privateai');
        \local_privateai\backend\factory::reset();
        $data = comparison::export($exam, $this->teacher);
        $this->assertSame([false, 2], [$data['has'], $data['other']]);
    }

    /**
     * Points given while the suggestions were visible do not count, those given before do.
     */
    public function test_shown(): void {
        $exam = $this->make_exam();
        $this->give($exam, 1, ['score' => 1.5]);
        $this->suggest_all($exam);
        $this->give($exam, 2, ['score' => 1.5]);
        $data = comparison::export($exam, $this->teacher);
        $this->assertSame([1, 1, 100], [$data['booklets'], $data['seen'], $data['sum']['percent']]);
        // Hiding them later does not make the points independent.
        $exam->save(1, 0, suggestions::COMPARED, 'Calculate the current.');
        $this->suggest_all($exam);
        $data = comparison::export($exam, $this->teacher);
        $this->assertSame([1, 1], [$data['booklets'], $data['seen']]);
        $this->assertSame(suggestions::SHOWN, suggestions::part($exam, 2));
    }

    /**
     * Showing suggestions that were hidden before is remembered, for the numbers and for the learners.
     */
    public function test_revealed(): void {
        $exam = $this->make_exam();
        $exam->save(1, 0, suggestions::COMPARED, 'Calculate the current.');
        $this->suggest_all($exam);
        $this->give($exam, 1, ['score' => 1.5]);
        $exam->save(1, 0, suggestions::SHOWN, 'Calculate the current.');
        $this->assertCount(1, suggestions::export($exam, 2)['items']);
        $this->give($exam, 2, ['score' => 1.5]);
        $data = comparison::export($exam, $this->teacher);
        $this->assertSame([1, 1], [$data['booklets'], $data['seen']]);
        $this->assertSame(suggestions::SHOWN, suggestions::part($exam, 1));
    }

    /**
     * Levels of a rubric are compared by their points.
     */
    public function test_rubric(): void {
        $exam = $this->make_exam('rubric');
        $exam->save(1, 0, suggestions::COMPARED, 'Q');
        $levels = array_column(array_values(suggestions::criteria($exam))[0]['levels'], 'id', 'text');
        $this->suggest_all($exam);
        $this->give($exam, 1, ['levelid' => $levels['Partly']]);
        $this->give($exam, 2, ['levelid' => $levels['Full']]);
        $sum = comparison::export($exam, $this->teacher)['sum'];
        $this->assertSame([1, 1, 1], [$sum['same'], $sum['fewer'], $sum['full']]);
    }

    /**
     * In separate groups, teachers compare only the booklets of their own learners.
     */
    public function test_groups(): void {
        $exam = $this->make_exam('guide', ['groupmode' => SEPARATEGROUPS]);
        $exam->save(1, 0, suggestions::COMPARED, 'Q');
        $gen = $this->getDataGenerator();
        $tutor = (int)$gen->create_and_enrol($this->course, 'teacher')->id;
        $lonely = (int)$gen->create_and_enrol($this->course, 'teacher')->id;
        $group = $gen->create_group(['courseid' => $this->course->id]);
        foreach ([$tutor, $this->learners[0]] as $userid) {
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $userid]);
        }
        $this->suggest_all($exam);
        $this->give($exam, 1, ['score' => 0]);
        $this->give($exam, 2, ['score' => 0]);
        $data = comparison::export($exam, $tutor);
        $this->assertSame([booklets::number_of($exam, $this->learners[0])], array_column($data['differences'], 'booklet'));
        $this->assertSame(0, comparison::export($exam, $lonely)['booklets']);
        $this->assertSame(2, comparison::export($exam, $this->teacher)['booklets']);
    }

    /**
     * The table offers the check of the text also for booklets with points, as long as suggestions are only compared.
     */
    public function test_index(): void {
        $exam = $this->make_exam();
        $this->give($exam, 1, ['score' => 1]);
        $this->assertNull(view::index($exam, $this->teacher)['rows'][0]['checkurl']);
        $this->assertSame(0, view::next_to_check($exam, [1], 0));
        $exam->save(1, 0, suggestions::COMPARED, 'Q');
        $this->assertNotNull(view::index($exam, $this->teacher)['rows'][0]['checkurl']);
        $this->assertSame(1, view::next_to_check($exam, [1], 0));
    }
}
