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

#[\PHPUnit\Framework\Attributes\CoversClass(context_collector::class)]
/**
 * Retrieval only returns material the user is allowed to see.
 *
 * @covers     \local_privateai\context_collector
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class context_collector_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Enrolled users find course material, others get no access.
     */
    public function test_scope_follows_enrolment(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, , $student] = $this->course_with_page();
        $outsider = $this->getDataGenerator()->create_user();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'sourcetype' => 'page',
            'chunktext' => 'The median is robust against outliers.']);

        $collector = new context_collector();
        $chunks = $collector->collect('median outliers', (int)$student->id, (int)$course->id);
        $this->assertNotEmpty($chunks);

        $this->assertNotContains((int)$course->id, context_collector::get_accessible_course_ids((int)$outsider->id));
        $this->expectException(\moodle_exception::class);
        $collector->collect('median outliers', (int)$outsider->id, (int)$course->id);
    }

    /**
     * Hidden activities and other learners' private passages are filtered out.
     */
    public function test_hidden_and_private_chunks_are_filtered(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, $teacher, $student] = $this->course_with_page();
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        set_coursemodule_visible($cm->id, 0);
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'sourcetype' => 'page',
            'chunktext' => 'Hidden answer key: the median is 42.']);
        $this->pai()->create_chunk(['courseid' => $course->id, 'userid' => $other->id, 'isprivate' => 1,
            'sourcetype' => 'grades', 'chunktext' => 'Your grade in the median quiz is 9 of 10.']);
        $this->pai()->create_chunk(['courseid' => $course->id, 'userid' => $student->id, 'isprivate' => 1,
            'sourcetype' => 'grades', 'chunktext' => 'Your grade in the median quiz is 7 of 10.']);
        \course_modinfo::purge_course_cache($course->id);

        $collector = new context_collector();
        $texts = array_map(fn($c) => $c->chunktext, $collector->collect(
            'median quiz grade',
            (int)$student->id,
            (int)$course->id
        ));
        $this->assertContains('Your grade in the median quiz is 7 of 10.', $texts);
        $this->assertNotContains('Your grade in the median quiz is 9 of 10.', $texts);
        $this->assertNotContains('Hidden answer key: the median is 42.', $texts);

        $teachertexts = array_map(fn($c) => $c->chunktext, $collector->collect(
            'median answer key',
            (int)$teacher->id,
            (int)$course->id
        ));
        $this->assertContains('Hidden answer key: the median is 42.', $teachertexts);
    }
}
