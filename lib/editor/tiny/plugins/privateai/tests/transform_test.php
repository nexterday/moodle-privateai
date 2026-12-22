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

namespace tiny_privateai;

#[\PHPUnit\Framework\Attributes\CoversClass(external\transform::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(plugininfo::class)]
/**
 * Editor actions through the web service.
 *
 * @covers     \tiny_privateai\external\transform
 * @covers     \tiny_privateai\plugininfo
 * @package    tiny_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class transform_test extends \advanced_testcase {
    /**
     * Teachers can simplify text; learners cannot; only own draft images are read.
     */
    public function test_transform(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $context = \context_course::instance($course->id);

        $this->setUser($teacher);
        $this->assertTrue(plugininfo::is_enabled($context, [], []));
        $_POST['sesskey'] = sesskey();
        $response = \core_external\external_api::call_external_function(
            'tiny_privateai_transform',
            ['contextid' => $context->id, 'action' => 'simplify', 'text' => '<p>Die Standardabweichung misst die Streuung.</p>']
        );
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertNotSame('', $response['data']['html']);

        $response = \core_external\external_api::call_external_function(
            'tiny_privateai_transform',
            ['contextid' => $context->id, 'action' => 'alttext', 'imageurl' => 'https://example.com/a.png']
        );
        $this->assertTrue($response['error']);

        // A breaker hides the button and stops the service.
        \local_privateai\local\policy::set('pause', true);
        $this->assertFalse(plugininfo::is_enabled($context, [], []));
        $response = \core_external\external_api::call_external_function(
            'tiny_privateai_transform',
            ['contextid' => $context->id, 'action' => 'simplify', 'text' => 'Text']
        );
        $this->assertSame('error:resting_pause', $response['exception']->errorcode);
        \local_privateai\local\policy::set('pause', false);

        $this->setUser($student);
        $this->assertFalse(plugininfo::is_enabled($context, [], []));
        $_POST['sesskey'] = sesskey();
        $response = \core_external\external_api::call_external_function(
            'tiny_privateai_transform',
            ['contextid' => $context->id, 'action' => 'simplify', 'text' => 'Text']
        );
        $this->assertTrue($response['error']);
    }
}
