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
     * Versions for learners with different needs and concept maps.
     */
    public function test_adaptations_and_maps(): void {
        $this->resetAfterTest();
        $mock = $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $context = \context_course::instance($course->id);
        $_POST['sesskey'] = sesskey();
        $call = fn(string $action): array => \core_external\external_api::call_external_function(
            'tiny_privateai_transform',
            ['contextid' => $context->id, 'action' => $action, 'text' => '<p>Hand in the essay by Friday.</p>']
        );
        foreach (['checklist', 'literal', 'easyread', 'plainread'] as $action) {
            $mock->requests = [];
            $response = $call($action);
            $this->assertFalse($response['error'], json_encode($response));
            $this->assertNotSame('', $response['data']['html']);
            $sent = json_encode(array_column($mock->requests, 'body'));
            $this->assertStringContainsString('Keep every requirement, date', $sent);
        }

        filter_set_global_state('privateai', TEXTFILTER_ON);
        $this->assertFalse(plugininfo::get_plugin_configuration_for_context($context, [], [])['conceptmap']);
        $mock->engine = new \local_privateai\local\mock_engine();
        $mock->engine->tasks = ['draw_map'];
        $mock->engine->results = ['draw_map' => ['links' => [['from' => 'Essay', 'label' => 'due', 'to' => 'Friday']]]];
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->create_engine_connection();
        $response = $call('conceptmap');
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertSame('[privateai mode="map" map="Essay > due > Friday"]', $response['data']['text']);
        $this->assertStringContainsString('<svg', $response['data']['html']);

        // The menu offers maps only where the filter draws them and an engine finds the links.
        foreach ([TEXTFILTER_DISABLED => false, TEXTFILTER_ON => true] as $state => $expected) {
            filter_set_global_state('privateai', $state);
            $config = plugininfo::get_plugin_configuration_for_context($context, [], []);
            $this->assertSame($expected, $config['conceptmap']);
        }
    }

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

        // Outside of courses the switch of the site counts, also for the service.
        $this->setAdminUser();
        $_POST['sesskey'] = sesskey();
        $args = ['contextid' => \context_system::instance()->id, 'action' => 'simplify', 'text' => 'Text'];
        $this->assertFalse(\core_external\external_api::call_external_function('tiny_privateai_transform', $args)['error']);
        set_config('sitefeatures', 'assistant', 'local_privateai');
        $response = \core_external\external_api::call_external_function('tiny_privateai_transform', $args);
        $this->assertSame('error:featureoff', $response['exception']->errorcode);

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
