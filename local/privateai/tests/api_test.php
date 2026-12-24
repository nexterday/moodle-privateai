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

use local_privateai\local\clients;

#[\PHPUnit\Framework\Attributes\CoversClass(api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(clients::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(backend\factory::class)]
/**
 * The public API used by other plugins.
 *
 * @covers     \local_privateai\api
 * @covers     \local_privateai\local\clients
 * @covers     \local_privateai\backend\factory
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class api_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Calls are logged per component, and policies switch components off or limit them.
     */
    public function test_policies_and_logging(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->assertTrue(api::is_available());
        $this->assertSame(api::VERSION, api::get_capabilities()['version']);

        $text = api::complete('Say hello', ['component' => 'mod_example']);
        $this->assertNotSame('', $text);
        $this->assertTrue($DB->record_exists('local_privateai_usage', ['component' => 'mod_example', 'success' => 1]));
        $data = api::complete_structured('List terms', ['type' => 'object', 'properties' => ['terms' => ['type' => 'array',
            'items' => ['type' => 'string']]]], ['component' => 'mod_example']);
        $this->assertCount(2, $data['terms']);
        $this->assertCount(64, api::embed(['Median'], ['component' => 'mod_example'])[0]);

        clients::set_policy('mod_example', ['enabled' => 1, 'dailyquota' => 3]);
        try {
            api::complete('Again', ['component' => 'mod_example']);
            $this->fail('Quota not enforced.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:clientquota', $e->errorcode);
        }
        clients::set_policy('mod_example', ['enabled' => 0]);
        $this->expectExceptionMessage(get_string('error:clientdisabled', 'local_privateai', 'mod_example'));
        api::complete('Again', ['component' => 'mod_example']);
    }

    /**
     * A remote endpoint is refused unless the connection allows it explicitly.
     */
    public function test_remote_connection_needs_opt_in(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $id = local\connections::save((object)['name' => 'University AI centre', 'kind' => 'backend', 'driver' => 'openai',
            'enabled' => 1, 'allowremote' => 0, 'config' => ['endpoint' => 'http://8.8.8.8/v1', 'chatmodel' => 'big'],
            'mapping' => []]);
        set_config('route_chat', $id, 'local_privateai');
        backend\factory::reset();
        try {
            api::complete('Hello', ['component' => 'mod_example']);
            $this->fail('Remote endpoint was not refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:endpointnotlocal', $e->errorcode);
        }
        $connection = local\connections::get($id);
        $connection->allowremote = 1;
        local\connections::save($connection);
        backend\factory::reset();
        $this->assertFalse(backend\factory::for_purpose('chat')->is_local());
        $this->assertNotSame('', api::complete('Hello', ['component' => 'mod_example']));
    }

    /**
     * Tokens of an answer that arrives in pieces are counted, also when the server does not know how to count them.
     */
    public function test_tokens_of_streamed_answers(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        $id = local\connections::save((object)['name' => 'Lab server', 'kind' => 'backend', 'driver' => 'openai',
            'enabled' => 1, 'allowremote' => 0, 'config' => ['endpoint' => 'http://127.0.0.1:8000/v1', 'chatmodel' => 'big'],
            'mapping' => []]);
        $connection = backend\factory::from_connection(local\connections::get($id));
        $result = $connection->chat_stream([['role' => 'user', 'content' => 'Hello']], fn() => null);
        $this->assertSame([10, 20], [$result['prompttokens'], $result['completiontokens']]);
        $this->assertNotSame('', $result['content']);
        $this->assertTrue(end($mock->requests)['body']['stream_options']['include_usage']);
    }

    /**
     * Plugins ask for their content to be read again, once per place, and learn whether they are switched on.
     */
    public function test_refresh_index_and_client_state(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm] = $this->course_with_page();
        $DB->delete_records('task_adhoc');
        for ($i = 0; $i < 2; $i++) {
            api::refresh_index(\context_module::instance($cm->id));
            api::refresh_index(\context_course::instance($course->id));
            api::refresh_index(\context_system::instance());
        }
        $places = array_map(
            fn($task): array => [(int)$task->get_custom_data()->courseid, (int)$task->get_custom_data()->cmid],
            \core\task\manager::get_adhoc_tasks(task\reindex_item::class)
        );
        $this->assertEqualsCanonicalizing([[(int)$course->id, (int)$cm->id], [(int)$course->id, 0]], array_values($places));

        $this->assertTrue(api::is_client_enabled('mod_example'));
        local\clients::set_policy('mod_example', ['enabled' => 0]);
        $this->assertFalse(api::is_client_enabled('mod_example'));
    }

    /**
     * Registries: every built-in source, tool and job handler can be created.
     */
    public function test_registries(): void {
        $this->resetAfterTest();
        $this->assertGreaterThanOrEqual(8, count(source\registry::get_all()));
        foreach (source\registry::get_all() as $provider) {
            $this->assertInstanceOf(source\provider_interface::class, $provider);
        }
        foreach (['complete', 'complete_structured', 'vision_analyze', 'reindex_course'] as $type) {
            $this->assertNotNull(job\registry::get_handler($type), $type);
        }
        $this->assertNull(job\registry::get_handler('nope'));
    }

    /**
     * Ollama gets a larger window for long prompts, and only when the caller asks for it.
     */
    public function test_long_text(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        $cases = [[100, true, null], [15000, false, null], [15000, true, 8192], [90000, true, 16384]];
        foreach ($cases as [$length, $long, $window]) {
            api::complete(str_repeat('a', $length), ['longtext' => $long]);
            $this->assertSame($window, end($mock->requests)['body']['options']['num_ctx'] ?? null);
        }
    }

    /**
     * Other plugins can choose a server and refuse a request.
     */
    public function test_hooks_for_server_and_limits(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $mock = $generator->get_plugin_generator('local_privateai')->setup_mock();
        $course = $generator->create_course();
        $user = $generator->create_and_enrol($course, 'editingteacher');
        $context = \context_course::instance($course->id);
        $server = local\connections::save((object)['kind' => 'backend', 'driver' => 'ollama', 'name' => 'Medicine', 'enabled' => 1,
            'config' => ['endpoint' => 'http://localhost:11999', 'chatmodel' => 'medical']]);
        $choice = $server;
        $seen = [];
        $this->redirectHook(hook\choose_backend::class, function (hook\choose_backend $hook) use (&$choice, &$seen): void {
            $seen[] = [$hook->purpose, $hook->component, $hook->courseid, $hook->get_connection_id()];
            $hook->choose($choice);
        });
        $model = static fn(): string => backend\factory::for_purpose('chat', 'mod_example', (int)$course->id)->get_model('chat');
        $this->assertSame('medical', $model());
        $this->assertSame([['chat', 'mod_example', (int)$course->id, 0]], $seen);
        backend\factory::for_purpose('embed', 'mod_example', (int)$course->id);
        $this->assertCount(1, $seen);
        $choice = 999;
        $this->assertNotSame('medical', $model());
        $this->assertDebuggingCalled();
        $choice = 0;

        $reason = '';
        $this->redirectHook(hook\check_usage::class, function (hook\check_usage $hook) use (&$reason, $context): void {
            $this->assertSame($context->id, $hook->context->id);
            if ($reason !== '') {
                $hook->refuse($reason);
                $hook->refuse('Too late');
            }
        });
        $options = ['component' => 'mod_example', 'userid' => (int)$user->id, 'context' => $context];
        $this->assertNotSame('', api::complete('Hello', $options));
        $reason = 'The <b>limit</b> of this week is reached.';
        $count = count($mock->requests);
        try {
            api::complete('Hello', $options);
            $this->fail('The request was not refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:refused', $e->errorcode);
            $this->assertStringContainsString('The &lt;b&gt;limit&lt;/b&gt; of this week is reached.', $e->getMessage());
        }
        $this->assertCount($count, $mock->requests);
    }
}
