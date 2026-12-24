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

use GuzzleHttp\Psr7\Response;
use local_privateai\engine\client;
use local_privateai\engine\runner;
use local_privateai\form\connection_form;
use local_privateai\local\connections;
use local_privateai\local\diagnostics;
use local_privateai\local\engine;
use local_privateai\local\mock_engine;
use local_privateai\local\tracer;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\engine\client::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\engine\runner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\engine::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\form\connection_form::class)]
/**
 * The Private AI Engine: connection, address rules, health check and the way from a task to its result.
 *
 * @covers     \local_privateai\engine\client
 * @covers     \local_privateai\engine\runner
 * @covers     \local_privateai\local\engine
 * @covers     \local_privateai\api
 * @covers     \local_privateai\form\connection_form
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class engine_test extends \advanced_testcase {
    use testcase_trait;

    /** @var local\mock_backend Stand-in for the servers. */
    private local\mock_backend $mock;

    /** @var mock_engine Stand-in for the engine. */
    private mock_engine $engine;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->mock = $this->pai()->setup_mock();
        $this->engine = $this->mock->engine = new mock_engine();
    }

    /**
     * Run a task that must fail.
     *
     * @param array $options Options of the call.
     * @param string $task Task.
     * @return string Error code.
     */
    private function error(array $options = [], string $task = 'demo'): string {
        try {
            api::run_task($task, ['text' => 'Rain'], $options);
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        $this->fail('The task did not fail.');
    }

    /**
     * Paths of the requests to models.
     *
     * @return array[]
     */
    private function questions(): array {
        return array_values(array_filter($this->mock->requests, static fn(array $r): bool => $r['path'] === '/api/chat'));
    }

    /**
     * The engine asks, the hub calls the model with the privacy filter, and the engine gets the real names back.
     */
    public function test_round_trip(): void {
        global $DB;
        [$course, , , $student] = $this->course_with_page();
        $this->pai()->create_engine_connection();
        $this->assertContains('engine', api::get_capabilities()['features']);
        $this->assertSame(['demo'], api::get_capabilities()['engine']['tasks']);
        $this->engine->steps = 2;
        unset($this->engine->results['demo']);
        $this->engine->ask = ['messages' => [['role' => 'user', 'content' => 'What did James Carter write?', 'secret' => 'x']],
            'options' => ['temperature' => 9, 'long' => true, 'tools' => ['x']]];
        $this->mock->structured = [['text' => 'About [PERSON_1]'], ['text' => 'Done']];
        $result = api::run_task('demo', ['text' => 'By James Carter'], ['component' => 'mod_example', 'userid' => $student->id,
            'context' => \context_course::instance($course->id), 'trace' => true]);

        $this->assertSame(['{"text":"About James Carter"}', '{"text":"Done"}'], $result['answers']);
        $this->assertSame('By James Carter', $this->engine->requests[1]['input']['text']);
        $questions = $this->questions();
        $this->assertCount(2, $questions);
        $this->assertStringNotContainsString('Carter', json_encode($questions));
        $this->assertStringNotContainsString('secret', json_encode($questions));
        $this->assertArrayNotHasKey('tools', $questions[0]['body']);
        $this->assertSame('object', $questions[0]['body']['format']['type']);
        $this->assertEquals(2.0, $questions[0]['body']['options']['temperature']);

        $trace = tracer::get($result['traceid']);
        $this->assertSame(['ok', 'task'], [$trace->status, $trace->purpose]);
        $this->assertSame(3, count(array_keys(array_column($trace->spans, 'stage'), 'engine', true)));
        $this->assertSame('Engine', local\trace_view::export($trace)['spans'][2]['name']);
        $this->assertSame(2, $DB->count_records('local_privateai_usage', ['component' => 'mod_example', 'purpose' => 'task']));
    }

    /**
     * Images stay in the hub. The engine only knows how many there are and names them by number.
     */
    public function test_images(): void {
        $this->pai()->create_engine_connection();
        $this->assertSame('error:novision', $this->error(['images' => ['one']]));
        set_config('visionmodel', 'mock-vision', 'local_privateai');
        \local_privateai\backend\factory::reset();
        $page = get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id,
            'component' => 'local_privateai', 'filearea' => 'test', 'itemid' => 0, 'filepath' => '/',
            'filename' => 'Ada.png'], 'two');
        $this->engine->ask = ['messages' => [['role' => 'user', 'content' => 'Read', 'images' => [2, 2]]]];
        api::run_task('demo', ['text' => 'Rain'], ['images' => ['one', $page]]);
        $this->assertContains(['input' => ['text' => 'Rain'], 'images' => 2], $this->engine->requests);
        $question = $this->questions()[0]['body'];
        $this->assertSame('mock-vision', $question['model']);
        $this->assertSame([base64_encode('two')], end($question['messages'])['images']);
        $this->assertStringNotContainsString(base64_encode('two'), json_encode($this->engine->requests));

        // Images of nobody, or of another piece of work.
        foreach ([[3], [0], [-1], ['1'], ['../file'], 1] as $wrong) {
            $this->engine->ask = ['messages' => [['role' => 'user', 'content' => 'Read', 'images' => $wrong]]];
            $this->assertSame('error:engineresponse', $this->error(['images' => ['one', 'two']]));
        }
        $this->assertCount(1, $this->questions());
    }

    /**
     * The privacy filter works on texts. What is written on an image reaches the model as it is.
     */
    public function test_filter_does_not_cover_images(): void {
        $scrubber = new local\scrubber([], [['Ada', 'Example']]);
        $message = $scrubber->scrub_messages([['role' => 'user', 'content' => 'By Ada Example', 'images' => ['Ada Example']]])[1];
        $this->assertStringNotContainsString('Ada Example', $message['content']);
        $this->assertSame(['Ada Example'], $message['images']);
    }

    /**
     * Questions that make no sense never reach a model, and a faulty engine is stopped.
     */
    public function test_faulty_engine(): void {
        $this->pai()->create_engine_connection();
        $user = ['role' => 'user', 'content' => 'x'];
        $wrong = [
            ['messages' => []],
            ['messages' => 'x'],
            ['messages' => ['a' => $user]],
            ['messages' => [['role' => 'tool'] + $user]],
            ['messages' => [['role' => 'user', 'content' => ['x']]]],
            ['messages' => array_fill(0, 251, $user)],
            ['messages' => [['role' => 'user', 'content' => str_repeat('x', 1000001)]]],
            ['schema' => 'x'],
            ['schema' => ['type' => 'array']],
        ];
        foreach ($wrong as $ask) {
            $this->engine->ask = $ask;
            $this->assertSame('error:engineresponse', $this->error());
        }
        $this->assertSame([], $this->questions());

        $this->engine->ask = [];
        $this->engine->steps = 1000;
        $this->assertSame('error:enginesteps', $this->error());
        $this->assertCount(runner::MAX_STEPS, $this->questions());
        $this->assertSame('error:enginesteps', $this->error(['maxsteps' => 2]));
        $this->assertCount(runner::MAX_STEPS + 2, $this->questions());
    }

    /**
     * Nothing goes to the engine while a safety control or a setting says no.
     */
    public function test_rules_come_first(): void {
        $this->pai()->create_engine_connection();
        $before = count($this->engine->requests);
        set_config('breaker_pause', 1, 'local_privateai');
        $student = $this->getDataGenerator()->create_user();
        $this->assertStringContainsString('resting', $this->error(['userid' => $student->id]));
        set_config('breaker_pause', 0, 'local_privateai');
        set_config('enabled', 0, 'local_privateai');
        $this->assertSame('error:disabled', $this->error());
        $this->assertCount($before, $this->engine->requests);
    }

    /**
     * Every problem has a message that says what to do.
     */
    public function test_errors(): void {
        $this->assertSame('error:noengine', $this->error());
        $id = $this->pai()->create_engine_connection();
        $this->assertSame('error:enginetask', $this->error([], 'unknown'));
        $answers = [
            'error:enginekey' => new Response(401, [], '{"error": "Wrong <key>", "code": "key"}'),
            'error:enginebusy' => new Response(503, [], '{"error": "Busy", "code": "busy"}'),
            'error:enginestate' => new Response(409, [], '{"error": "Old", "code": "state"}'),
            'error:enginetoolarge' => new Response(413, [], '{"error": "Large", "code": "too_large"}'),
            'error:enginerefused' => new Response(422, [], '{"error": "No <text>", "code": "input"}'),
            'error:structured' => new Response(422, [], '{"error": "Lost", "code": "model"}'),
            'error:engineresponse' => new Response(404, [], '<html>Not an engine</html>'),
        ];
        foreach ($answers as $code => $answer) {
            $this->mock->answers['/engine/v1/tasks/demo'] = $answer;
            $this->assertSame($code, $this->error());
            $this->assertNotSame(get_string('explain:code_other', 'local_privateai'), diagnostics::explain_code($code));
        }
        $this->mock->answers['/engine/v1/status'] = new Response(200, [], '{"version": "9", "interface": 2, "tasks": []}');
        $this->assertSame(
            ['ok' => false, 'message' => get_string('error:engineversion', 'local_privateai')],
            engine::check(connections::get($id))
        );
        $this->mock->answers['/engine/v1/status'] = new Response(200, [], '{"models": []}');
        $this->assertSame(get_string('error:engineresponse', 'local_privateai'), engine::check(connections::get($id))['message']);
        $this->expectException(\coding_exception::class);
        api::run_task('../status', []);
    }

    /**
     * A feature can say what is missing, in words that fit the person.
     */
    public function test_state(): void {
        $c = 'local_privateai';
        $student = $this->getDataGenerator()->create_user();
        $state = api::get_engine_state('demo');
        $this->assertSame([false, get_string('engine:missing_admin', $c)], [$state['ready'], $state['message']]);
        $this->assertStringContainsString('/local/privateai/connections.php#lpai-engine', $state['url']->out(false));
        $this->setUser($student);
        $missing = ['ready' => false, 'message' => get_string('engine:missing', $c), 'url' => null];
        $this->assertSame($missing, api::get_engine_state('demo'));
        $this->setAdminUser();
        $this->pai()->create_engine_connection();
        $this->assertSame(['ready' => true, 'message' => '', 'url' => null], api::get_engine_state('demo'));
        $this->assertSame(get_string('engine:old_admin', $c), api::get_engine_state('newer')['message']);
        $this->setUser($student);
        $this->assertSame(get_string('engine:old', $c), api::get_engine_state('newer')['message']);
    }

    /**
     * The health check covers the engine only when there is one.
     */
    public function test_health_check(): void {
        $status = static fn(): array => array_intersect_key(
            array_column(diagnostics::checks(), 'status', 'id'),
            ['engine' => 1, 'remote_engine' => 1]
        );
        $this->assertSame([], $status());
        $id = $this->pai()->create_engine_connection();
        $this->assertSame(['engine' => 'ok'], $status());
        $this->assertTrue(api::get_capabilities()['local']);
        $this->mock->errors['/engine/v1/status'] = 'HTTP 500';
        $this->assertSame(['engine' => 'error'], $status());
        unset($this->mock->errors['/engine/v1/status']);
        connections::delete($id);
        $this->pai()->create_engine_connection('https://8.8.8.8', true);
        $this->assertSame(['engine' => 'ok', 'remote_engine' => 'warn'], $status());
        $this->assertFalse(api::get_capabilities()['local']);
    }

    /**
     * An engine outside the network needs a confirmation and https, whatever is stored.
     */
    public function test_address_rules(): void {
        $this->assertFalse(client::is_outside('http://10.0.0.5:8090'));
        $this->assertTrue(client::is_outside('https://8.8.8.8'));
        foreach ([['https://8.8.8.8', false, 'error:endpointnotlocal'], ['http://8.8.8.8', true, 'error:enginehttps']] as $case) {
            [$url, $allowed, $expected] = $case;
            try {
                (new client($url, 'key', $allowed))->status();
                $this->fail('Asked an engine outside the network.');
            } catch (\moodle_exception $e) {
                $this->assertSame($expected, $e->errorcode);
            }
        }
        $this->assertSame([], $this->engine->requests);
        $this->assertSame('mock', (new client('https://8.8.8.8', 'key', true))->status()['version']);
    }

    /**
     * The form asks for a key, and for a confirmation that is not kept for the next change.
     */
    public function test_form(): void {
        $form = new connection_form(null, ['kind' => 'engine', 'id' => 0]);
        $data = ['id' => 0, 'kind' => 'engine', 'driver' => 'engine', 'name' => 'Engine', 'enabled' => 1, 'allowremote' => 0,
            'url' => 'http://127.0.0.1:8090', 'apikey' => 'a key for these tests'];
        $wrong = static fn(array $changes): array => array_keys($form->validation($changes + $data, []));
        $this->assertSame([], $wrong([]));
        $this->assertSame(['apikey'], $wrong(['apikey' => '']));
        $this->assertSame(['apikey'], $wrong(['apikey' => 'short', 'id' => 5]));
        $this->assertSame([], $wrong(['apikey' => '', 'id' => 5]));
        $this->assertSame(['url'], $wrong(['url' => '']));
        $this->assertSame(['url'], $wrong(['url' => 'ftp://127.0.0.1']));
        $this->assertSame(['url'], $wrong(['url' => 'http://8.8.8.8', 'allowremote' => 1]));
        $this->assertSame(['allowremote'], $wrong(['url' => 'https://8.8.8.8']));
        $this->assertSame([], $wrong(['url' => 'https://8.8.8.8', 'allowremote' => 1]));

        // The tick is only kept where it is needed, and never shown as given.
        $this->assertSame(0, connection_form::to_connection((object)(['allowremote' => 1] + $data))->allowremote);
        $outside = connection_form::to_connection((object)(['allowremote' => 1, 'url' => 'https://8.8.8.8'] + $data));
        $this->assertSame(1, $outside->allowremote);
        $stored = connections::get(connections::save($outside));
        $this->assertSame('a key for these tests', $stored->config['apikey']);
        $shown = connection_form::to_form($stored);
        $this->assertSame([0, ''], [$shown['allowremote'], $shown['apikey']]);

        ob_start();
        $form->display();
        $this->assertMatchesRegularExpression('/ENGINE_KEY=[0-9a-f]{48} /', ob_get_clean());
    }

    /**
     * Administrators can try engine and model together.
     */
    public function test_try_out(): void {
        $this->assertSame(['ok' => false, 'message' => get_string('error:noengine', 'local_privateai')], engine::try_out());
        $this->pai()->create_engine_connection();
        $this->assertStringContainsString('water, turbine', engine::try_out()['message']);
        $this->engine->results['demo'] = ['title' => '', 'words' => [], 'complete' => false];
        $this->assertSame(['ok' => false, 'message' => get_string('engine:tried_poor', 'local_privateai')], engine::try_out());
    }
}
