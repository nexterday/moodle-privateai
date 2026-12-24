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

namespace aiprovider_privateai;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(abstract_processor::class)]
/**
 * Moodle AI subsystem requests through Private AI.
 *
 * @covers     \aiprovider_privateai\provider
 * @covers     \aiprovider_privateai\abstract_processor
 * @package    aiprovider_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends \advanced_testcase {
    /**
     * Each text action produces content and is logged under this component.
     */
    public function test_actions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $manager = \core\di::get(\core_ai\manager::class);
        $config = ['enabled' => true];
        $instance = $manager->create_provider_instance(
            classname: provider::class,
            name: 'Private AI',
            enabled: true,
            config: $config
        );
        $this->assertTrue($instance->is_provider_configured());
        $context = \context_system::instance();
        foreach (['generate_text', 'summarise_text', 'explain_text'] as $name) {
            $class = '\\core_ai\\aiactions\\' . $name;
            $action = new $class(contextid: $context->id, userid: (int)$user->id, prompttext: 'Explain the median.');
            $processorclass = '\\aiprovider_privateai\\process_' . $name;
            $response = (new $processorclass($instance, $action))->process();
            $this->assertTrue($response->get_success(), $name);
            $this->assertNotEmpty($response->get_response_data()['generatedcontent'], $name);
        }
        $this->assertSame(3, $DB->count_records('local_privateai_usage', ['component' => 'aiprovider_privateai']));
        // So does a quiz attempt in progress.
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->getDataGenerator()->create_course()->id]);
        $DB->insert_record('quiz_attempts', (object)['quiz' => $quiz->id, 'userid' => $user->id, 'attempt' => 1,
            'uniqueid' => 1, 'layout' => '', 'currentpage' => 0, 'preview' => 0, 'state' => 'inprogress',
            'timestart' => time() - 60, 'timefinish' => 0, 'timemodified' => time(), 'timemodifiedoffline' => 0]);
        $action = new \core_ai\aiactions\generate_text(contextid: $context->id, userid: (int)$user->id, prompttext: 'Median?');
        $response = (new process_generate_text($instance, $action))->process();
        $this->assertFalse($response->get_success());
        $this->assertSame(get_string('error:assessmentactive', 'local_privateai'), $response->get_errormessage());
        $DB->delete_records('quiz_attempts');
        // A breaker stops core AI actions with the message for learners.
        \local_privateai\local\policy::set('pause', true);
        $action = new \core_ai\aiactions\explain_text(contextid: $context->id, userid: (int)$user->id, prompttext: 'Median?');
        $response = (new process_explain_text($instance, $action))->process();
        $this->assertFalse($response->get_success());
        $this->assertSame(\local_privateai\api::get_policy_state($context)['message'], $response->get_errormessage());
        $this->assertNotEmpty(provider::get_action_setting_defaults(\core_ai\aiactions\summarise_text::class)['systeminstruction']);
    }
}
