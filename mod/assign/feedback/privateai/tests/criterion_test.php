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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\local\criterion::class)]
/**
 * Criteria come from the grading form of the assignment.
 *
 * @covers     \assignfeedback_privateai\local\criterion
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class criterion_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Without a grading form there is the work as a whole.
     */
    public function test_simple_grading(): void {
        $this->resetAfterTest();
        [$assign] = $this->assignment();
        $criteria = criterion::all($assign);
        $this->assertSame([0], array_keys($criteria));
        $this->assertSame(criterion::OVERALL, $criteria[0]->method);
        $this->assertSame('Overall feedback', $criteria[0]->title);
    }

    /**
     * A rubric gives its criteria, levels from the lowest, and the whole work last.
     */
    public function test_rubric(): void {
        $this->resetAfterTest();
        [$assign] = $this->assignment([], criterion::RUBRIC);
        $criteria = criterion::all($assign);
        $this->assertCount(3, $criteria);
        $this->assertSame(0, array_key_last($criteria));
        $sources = reset($criteria);
        $this->assertSame(array_key_first($criteria), $sources->id);
        $this->assertSame('Use of sources', $sources->title);
        $this->assertSame(['No sources', 'One source', 'Three fitting sources'], array_column($sources->levels, 'text'));
        $this->assertSame([0.0, 1.0, 2.0], array_column($sources->levels, 'score'));
    }

    /**
     * A marking guide gives descriptions for both sides and the most points.
     */
    public function test_guide(): void {
        $this->resetAfterTest();
        [$assign] = $this->assignment([], criterion::GUIDE);
        $criteria = criterion::all($assign);
        $this->assertCount(2, $criteria);
        $reasoning = reset($criteria);
        $this->assertSame('Reasoning', $reasoning->title);
        $this->assertSame("Give reasons.\nOne point for each reason.", $reasoning->description);
        $this->assertSame(8.0, $reasoning->maxscore);
    }
}
