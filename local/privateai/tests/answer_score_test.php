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

namespace local_privateai;

use local_privateai\local\answer_score;

#[\PHPUnit\Framework\Attributes\CoversClass(answer_score::class)]
/**
 * Scores of test answers.
 *
 * @covers     \local_privateai\local\answer_score
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_score_test extends \basic_testcase {
    /**
     * Answers with the scores they should get.
     *
     * @return array
     */
    public static function answers(): array {
        $good = 'Clouds are made of tiny water droplets and ice crystals [1].';
        return [
            'supported and cited' => [$good, 0, 100, 100],
            'right activity cited' => [$good, 7, 100, 100],
            'other activity expected' => [$good, 8, 100, 0],
            'no citation' => ['Clouds are made of tiny water droplets and ice crystals.', 0, 100, 0],
            'citation that does not exist' => ['Clouds are made of tiny water droplets and ice crystals [9].', 0, 100, 0],
            'citation of another passage' => ['Clouds are made of tiny water droplets and ice crystals [2].', 0, 100, 0],
            'invented' => ['Penguins usually prefer chocolate pancakes for breakfast [1].', 0, 0, 0],
            'half invented' => [$good . ' Penguins usually prefer chocolate pancakes for breakfast.', 0, 50, 100],
            'range behind the full stop' => ['Clouds are made of tiny water droplets and ice crystals. [1-2] '
                . 'Penguins usually prefer chocolate pancakes for breakfast.', 0, 50, 50],
            'empty' => ['', 0, 0, 0],
        ];
    }

    /**
     * Sentences and citations are compared with the passages.
     *
     * @param string $answer Answer.
     * @param int $cmid Expected activity.
     * @param int $grounded Expected score.
     * @param int $citations Expected score.
     * @dataProvider answers
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('answers')]
    public function test_score(string $answer, int $cmid, int $grounded, int $citations): void {
        $chunks = [
            (object)['cmid' => 7, 'sourcelabel' => 'Condensation',
                'chunktext' => 'Clouds are made of countless tiny water droplets and, high up, of ice crystals.'],
            (object)['cmid' => 8, 'sourcelabel' => 'Rules', 'chunktext' => 'Office hours are every Tuesday in room 204.'],
        ];
        $this->assertSame(['grounded' => $grounded, 'citations' => $citations], answer_score::score($answer, $chunks, $cmid));
    }

    /**
     * Without any material nothing is grounded.
     */
    public function test_no_material(): void {
        $this->assertSame(['grounded' => 0, 'citations' => 0], answer_score::score('Clouds are made of water droplets [1].', []));
    }

    /**
     * Citations as models write them.
     */
    public function test_cited(): void {
        $this->assertSame([1, 3], answer_score::cited('Rain [1, 3]. Snow [3].'));
        $this->assertSame([2, 3, 4, 5, 8], answer_score::cited('Rain [2-5, 8].'));
        $this->assertSame([1, 2], answer_score::cited('Rain [1–2].'));
        // Intervals, years and turned ranges name no source.
        $this->assertSame([], answer_score::cited('Values in [0-5], [5-2] and [100-900].'));
    }
}
