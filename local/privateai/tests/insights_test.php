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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

use local_privateai\local\insights;

#[\PHPUnit\Framework\Attributes\CoversClass(insights::class)]
/**
 * Anonymous course insights.
 *
 * @covers     \local_privateai\local\insights
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class insights_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Details only appear with enough learners, and terms count learners, not questions.
     */
    public function test_threshold_and_terms(): void {
        $this->resetAfterTest();
        [$course, , , $student] = $this->course_with_page();
        foreach (range(1, 3) as $i) {
            $this->pai()->create_message(['userid' => $student->id, 'courseid' => $course->id,
                'content' => 'Standardabweichung berechnen?']);
        }
        $data = insights::for_course((int)$course->id, 30);
        $this->assertSame(3, $data['questions']);
        $this->assertFalse($data['details']);
        $this->assertSame([], $data['terms']);

        foreach (range(1, 2) as $i) {
            $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $this->pai()->create_message(['userid' => $user->id, 'courseid' => $course->id,
                'content' => 'Wie berechnet man die Standardabweichung?']);
            $this->pai()->create_message(['userid' => $user->id, 'courseid' => $course->id, 'role' => 'assistant',
                'content' => 'Mock', 'sources' => '[]']);
        }
        $data = insights::for_course((int)$course->id, 30);
        $this->assertTrue($data['details']);
        $this->assertSame(3, $data['terms']['standardabweichung']);
        $this->assertSame(2, $data['unsourced']);
        $this->assertNotEmpty($data['gaps']);
        $this->assertSame(['standardabweichung', 'berechnen'], insights::terms('Standardabweichung berechnen? Wie'));
    }
}
