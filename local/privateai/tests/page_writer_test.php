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

use local_privateai\local\mock_engine;
use local_privateai\local\page_writer;

#[\PHPUnit\Framework\Attributes\CoversClass(page_writer::class)]
/**
 * Texts of pages from the material of a teacher.
 *
 * @covers     \local_privateai\local\page_writer
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page_writer_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * The draft uses the material, says what it rests on, and is saved only when nobody changed the page.
     */
    public function test_draft_and_save(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        $mock->engine = $engine = new mock_engine();
        $engine->tasks = [page_writer::TASK];
        $engine->results = [page_writer::TASK => ['missing' => [2, 9], 'parts' => [
            ['heading' => 'Rain', 'text' => 'Water <b>falls</b>.', 'evidence' => [['source' => 1, 'text' => 'Rain is water.']],
                'unsupported' => ['777'], 'copied' => true],
            ['heading' => '', 'text' => ''],
        ]]];
        $this->pai()->create_engine_connection();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student');
        $outline = '<p>Start</p><ul><li>Rain &amp; snow</li><li> Wind </li><li></li></ul>';
        $page = $generator->create_module('page', ['course' => $course->id, 'name' => 'Weather', 'content' => $outline]);
        $generator->create_module('page', ['course' => $course->id, 'content' => str_repeat('Long text. ', 100)]);
        $assign = $generator->create_module('assign', ['course' => $course->id, 'name' => 'Diary']);
        $this->setUser($teacher);
        $cm = get_fast_modinfo($course)->get_cm($page->cmid);

        $this->assertSame(['Rain & snow', 'Wind'], page_writer::points($outline));
        $outlines = page_writer::outlines($course);
        $this->assertSame(['Weather'], array_column($outlines['pages'], 'name'));
        // Assignments without a rubric are only listed where the plugin that writes one is installed.
        $hasdrafts = \core_component::get_component_directory('assignfeedback_privateai') !== null;
        $this->assertSame($hasdrafts ? ['Diary'] : [], array_column($outlines['assignments'], 'name'));
        if ($hasdrafts) {
            $this->assertStringContainsString('id=' . $assign->cmid, $outlines['assignments'][0]['url']);
        }
        $this->assertTrue(page_writer::is_available($cm->context));
        $this->assertFalse(page_writer::is_available($cm->context, (int)$student->id));

        $draft = page_writer::draft($cm, "Rain\n\nWind", str_repeat("Rain is water.\n", 2500), [], (int)$teacher->id);
        $this->assertSame('<h3>Rain</h3><p>Water &lt;b&gt;falls&lt;/b&gt;.</p>', $draft['html']);
        $this->assertSame(['Wind'], $draft['missing']);
        $this->assertTrue($draft['cut']);
        $this->assertTrue($draft['parts'][0]['copied']);
        $this->assertSame('777', $draft['parts'][0]['unsupported']);
        $this->assertSame('Rain is water.', $draft['parts'][0]['sources'][0]['text']);
        $inputs = array_values(array_filter(array_column(array_filter($engine->requests), 'input')));
        $this->assertSame(['Rain', 'Wind'], $inputs[0]['points']);
        $this->assertLessThanOrEqual(12, count($inputs[0]['passages']));
        $this->assertLessThanOrEqual(page_writer::MAX_TEXT, strlen(implode('', array_column($inputs[0]['passages'], 'text'))));

        $record = $DB->get_record('page', ['id' => $page->id]);
        $before = page_writer::fingerprint($record);
        $sink = $this->redirectEvents();
        page_writer::save($cm, $outline . $draft['html'], file_get_unused_draft_itemid(), $before);
        $this->assertInstanceOf(\core\event\course_module_updated::class, $sink->get_events()[0]);
        $record = $DB->get_record('page', ['id' => $page->id]);
        $this->assertStringContainsString('Start', $record->content);
        $this->assertStringContainsString('<h3>Rain</h3>', $record->content);
        $this->expectExceptionMessage(get_string('fill:changed', 'local_privateai'));
        page_writer::save($cm, 'Other', file_get_unused_draft_itemid(), $before);
    }

    /**
     * Without material nothing is sent to a model.
     */
    public function test_no_material(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $this->setAdminUser();
        try {
            page_writer::draft(get_fast_modinfo($course)->get_cm($page->cmid), 'Rain', ' ', [], 2);
            $this->fail('A draft without material.');
        } catch (\moodle_exception $e) {
            $this->assertSame('fill:nomaterial', $e->errorcode);
        }
        $this->assertSame([], $mock->requests);
    }
}
