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

namespace tool_privateai_gateway;

use local_privateai\local\mock_backend;
use local_privateai\local\policy;
use local_privateai\testcase_trait;
use tool_privateai_gateway\form\key_form;
use tool_privateai_gateway\local\chat_request;
use tool_privateai_gateway\local\gateway;
use tool_privateai_gateway\local\keys;
use tool_privateai_gateway\local\page;
use tool_privateai_gateway\local\quota;
use tool_privateai_gateway\local\refusal;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/privateai/tests/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(gateway::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(keys::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(quota::class)]
/**
 * The campus gateway.
 *
 * @covers     \tool_privateai_gateway\local\gateway
 * @covers     \tool_privateai_gateway\local\chat_request
 * @covers     \tool_privateai_gateway\local\keys
 * @covers     \tool_privateai_gateway\local\quota
 * @covers     \tool_privateai_gateway\local\page
 * @covers     \tool_privateai_gateway\local\refusal
 * @covers     \tool_privateai_gateway\form\key_form
 * @covers     \tool_privateai_gateway\event\key_changed
 * @covers     \tool_privateai_gateway\hook_callbacks
 * @covers     \tool_privateai_gateway\task\cleanup
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gateway_test extends \advanced_testcase {
    use testcase_trait;

    /** @var mock_backend Stand-in for the AI server. */
    private mock_backend $mock;

    /** @var array Pieces of the last streamed answer. */
    private array $pieces = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->mock = $this->pai()->setup_mock();
        keys::set_open(true);
    }

    /**
     * Make a key.
     *
     * @param array $fields Fields that differ from the usual ones.
     * @return array Id and key.
     */
    private function key(array $fields = []): array {
        return keys::save((object)($fields + [
            'name' => 'Library', 'enabled' => 1, 'maychat' => 1, 'mayembed' => 1, 'dailyrequests' => 0, 'dailytokens' => 0,
            'maxparallel' => 2, 'addresses' => '', 'restsinexams' => 1, 'timeexpires' => 0,
        ]));
    }

    /**
     * Send a request.
     *
     * @param string $key Key.
     * @param array|string $body Body.
     * @param string $path Path.
     * @param string $address Address of the program.
     * @return array|null Status and body.
     */
    private function ask(
        string $key,
        array|string $body,
        string $path = '/v1/chat/completions',
        string $address = '10.1.2.3'
    ): ?array {
        $this->pieces = [];
        $gateway = new gateway($key, $address, function (array|string $piece): void {
            $this->pieces[] = is_array($piece) ? json_decode(json_encode($piece), true) : $piece;
        });
        return $gateway->answer($path === '/v1/models' ? 'GET' : 'POST', $path, static fn(): string
            => is_array($body) ? (string)json_encode($body) : $body);
    }

    /**
     * A usual request for a text.
     *
     * @param array $more More fields.
     * @return array
     */
    private static function chat(array $more = []): array {
        return $more + ['model' => gateway::CHAT, 'messages' => [['role' => 'user', 'content' => 'What is a median?']]];
    }

    /**
     * An answer has the form programs know, and is counted without a person.
     */
    public function test_chat(): void {
        global $DB;
        [$id, $key] = $this->key();
        [$status, $body] = $this->ask($key, self::chat(['user' => 'student-4711', 'temperature' => 9]));
        $this->assertSame(200, $status);
        $this->assertSame('chat.completion', $body['object']);
        $this->assertSame(gateway::CHAT, $body['model']);
        $this->assertSame('assistant', $body['choices'][0]['message']['role']);
        $this->assertStringContainsString('median', $body['choices'][0]['message']['content']);
        $this->assertSame('stop', $body['choices'][0]['finish_reason']);
        $this->assertSame(['prompt_tokens' => 10, 'completion_tokens' => 20, 'total_tokens' => 30], $body['usage']);
        $this->assertStringNotContainsString('4711', json_encode($this->mock->requests));
        $use = $DB->get_record(quota::TABLE, ['keyid' => $id]);
        $this->assertSame([1, 0, 10, 20], [(int)$use->requests, (int)$use->refused, (int)$use->tokensin, (int)$use->tokensout]);
        $log = $DB->get_records('local_privateai_usage', ['component' => keys::COMPONENT]);
        $this->assertCount(1, $log);
        $this->assertSame(0, (int)reset($log)->userid);
    }

    /**
     * A streamed answer arrives in pieces and ends as programs expect it.
     */
    public function test_stream(): void {
        global $DB;
        [$id, $key] = $this->key();
        $this->assertNull($this->ask($key, self::chat(['stream' => true, 'stream_options' => ['include_usage' => true]])));
        $this->assertSame('[DONE]', array_pop($this->pieces));
        $usage = array_pop($this->pieces);
        $this->assertSame([], $usage['choices']);
        $this->assertArrayHasKey('total_tokens', $usage['usage']);
        $last = array_pop($this->pieces);
        $this->assertSame('stop', $last['choices'][0]['finish_reason']);
        $this->assertGreaterThan(1, count($this->pieces));
        $this->assertSame('assistant', $this->pieces[0]['choices'][0]['delta']['role']);
        $this->assertCount(1, array_unique(array_column($this->pieces, 'id')));
        $text = implode('', array_map(static fn(array $piece): string => $piece['choices'][0]['delta']['content'], $this->pieces));
        $this->assertStringContainsString('median', $text);
        $this->assertSame(1, (int)$DB->get_field(quota::TABLE, 'requests', ['keyid' => $id]));
    }

    /**
     * A program that hangs up in the middle still uses up its tokens and frees its place.
     */
    public function test_hang_up(): void {
        global $DB;
        [$id, $key] = $this->key(['maxparallel' => 1]);
        $gateway = new gateway($key, '10.1.2.3', static function (): void {
            throw new \moodle_exception('error:answerstopped', 'local_privateai');
        });
        try {
            $gateway->answer('POST', '/v1/chat/completions', static fn(): string => json_encode(self::chat(['stream' => true])));
            $this->fail('Nobody listens any more.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:answerstopped', $e->errorcode);
        }
        $this->resetDebugging();
        $this->assertGreaterThan(0, (int)$DB->get_field(quota::TABLE, 'tokensin', ['keyid' => $id]));
        $this->assertSame(200, $this->ask($key, self::chat())[0]);
    }

    /**
     * The model can ask for tools of the program. They come back in the form of the interface.
     */
    public function test_tools(): void {
        [, $key] = $this->key();
        $tools = [['type' => 'function', 'function' => ['name' => 'get_upcoming_deadlines', 'description' => 'Deadlines',
            'parameters' => ['type' => 'object', 'properties' => (object)[]]]]];
        $messages = [['role' => 'user', 'content' => 'When is the next deadline?']];
        [$status, $body] = $this->ask($key, self::chat(['tools' => $tools, 'messages' => $messages]));
        $this->assertSame(200, $status);
        // An empty object stays one.
        $this->assertStringContainsString('"properties":{}', json_encode(end($this->mock->requests)['body']));
        $this->assertSame('tool_calls', $body['choices'][0]['finish_reason']);
        $call = $body['choices'][0]['message']['tool_calls'][0];
        $this->assertSame('function', $call['type']);
        $this->assertSame('get_upcoming_deadlines', $call['function']['name']);
        $this->assertIsString($call['function']['arguments']);

        // The program sends the result of the tool back.
        $messages[] = ['role' => 'assistant', 'content' => null, 'tool_calls' => [$call]];
        $messages[] = ['role' => 'tool', 'tool_call_id' => $call['id'], 'content' => 'Friday'];
        $this->assertSame(200, $this->ask($key, self::chat(['tools' => $tools, 'messages' => $messages]))[0]);

        $this->assertNull($this->ask($key, self::chat(['stream' => true, 'tools' => $tools, 'messages' => [$messages[0]]])));
        $this->assertStringContainsString('"index":0,"id":"call_', json_encode($this->pieces));
    }

    /**
     * Vectors come as numbers or packed.
     */
    public function test_embeddings(): void {
        [, $key] = $this->key();
        $body = ['model' => gateway::EMBED, 'input' => ['Rain', 'Snow']];
        [$status, $plain] = $this->ask($key, $body, '/v1/embeddings');
        $this->assertSame(200, $status);
        $this->assertCount(2, $plain['data']);
        $this->assertSame(1, $plain['data'][1]['index']);
        [, $packed] = $this->ask($key, $body + ['encoding_format' => 'base64'], '/v1/embeddings');
        $numbers = array_values(unpack('g*', base64_decode($packed['data'][0]['embedding'])));
        $this->assertEqualsWithDelta($plain['data'][0]['embedding'], $numbers, 0.0001);
        $wrongs = [['input' => []], ['input' => [[1, 2]]], ['input' => ' '], ['input' => array_fill(0, 65, 'x')],
            ['input' => 'x', 'dimensions' => 5], ['input' => str_repeat('x', 8001)]];
        foreach ($wrongs as $wrong) {
            $this->assertSame(400, $this->ask($key, $wrong + ['model' => gateway::EMBED], '/v1/embeddings')[0]);
        }
    }

    /**
     * Requests that cannot be answered are refused with a reason before they cost anything.
     *
     * @dataProvider wrong_requests
     * @param array|string $body Body.
     * @param int $status Expected status.
     * @param string $code Expected code.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrong_requests')]
    public function test_wrong_requests(array|string $body, int $status, string $code): void {
        global $DB;
        [, $key] = $this->key();
        $answer = $this->ask($key, $body);
        $this->assertSame([$status, $code], [$answer[0], $answer[1]['error']['code']]);
        $this->assertSame(0, $DB->count_records(quota::TABLE));
        $this->assertSame([], $this->mock->requests);
    }

    /**
     * Requests for test_wrong_requests().
     *
     * @return array
     */
    public static function wrong_requests(): array {
        $picture = [['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,AAAA']]];
        $user = static fn(mixed $content): array => [['role' => 'user', 'content' => $content]];
        return [
            'no JSON' => ['hello', 400, 'invalid_json'],
            'a list' => ['[1]', 400, 'invalid_json'],
            'too large' => [str_repeat(' ', gateway::BYTES + 1), 413, 'too_large'],
            'other model' => [self::chat(['model' => 'gpt-4o']), 404, 'model_not_found'],
            'model of vectors' => [self::chat(['model' => gateway::EMBED]), 404, 'model_not_found'],
            'no messages' => [self::chat(['messages' => []]), 400, 'invalid_request'],
            'too many messages' => [self::chat(['messages' => array_fill(0, 201, $user('x')[0])]), 400, 'invalid_request'],
            'unknown role' => [self::chat(['messages' => [['role' => 'root', 'content' => 'x']]]), 400, 'invalid_request'],
            'picture' => [self::chat(['messages' => $user($picture)]), 400, 'invalid_request'],
            'number as text' => [self::chat(['messages' => $user(5)]), 400, 'invalid_request'],
            'too long' => [self::chat(['messages' => $user(str_repeat('x', chat_request::CHARACTERS + 1))]), 400,
                'context_length_exceeded'],
            'two answers' => [self::chat(['n' => 2]), 400, 'invalid_request'],
            'tool without a name' => [self::chat(['tools' => [['type' => 'function']]]), 400, 'invalid_request'],
            'unknown form' => [self::chat(['response_format' => ['type' => 'xml']]), 400, 'invalid_request'],
            'temperature' => [self::chat(['temperature' => 'hot']), 400, 'invalid_request'],
        ];
    }

    /**
     * Texts in parts, the newer role, and forms of the answer reach the model.
     */
    public function test_options(): void {
        $schema = ['type' => 'object', 'properties' => ['a' => ['type' => 'string']], 'required' => ['a']];
        $request = new chat_request(self::chat([
            'messages' => [['role' => 'developer', 'content' => 'Be brief.'],
                ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'One'], ['type' => 'text', 'text' => 'Two']]]],
            'response_format' => ['type' => 'json_schema', 'json_schema' => ['name' => 'x', 'schema' => $schema]],
            'temperature' => -1,
        ]));
        $this->assertSame('system', $request->messages[0]['role']);
        $this->assertSame("One\nTwo", $request->messages[1]['content']);
        $this->assertSame($schema, $request->options['format']);
        $this->assertSame(0.0, $request->options['temperature']);
        $this->assertFalse($request->options['longtext']);
        $request = new chat_request(self::chat(['response_format' => ['type' => 'json_object'], 'tool_choice' => 'none',
            'tools' => [['type' => 'function', 'function' => ['name' => 'x']]],
            'messages' => [['role' => 'user', 'content' => str_repeat('word ', 3000)]]]));
        $this->assertSame('json', $request->options['format']);
        $this->assertArrayNotHasKey('tools', $request->options);
        $this->assertTrue($request->options['longtext']);
    }

    /**
     * A key works only when it is right, active, not expired, and used from an allowed address for an allowed purpose.
     */
    public function test_access(): void {
        [$id, $key] = $this->key(['addresses' => "10.1.0.0/16\n192.168.1.5", 'mayembed' => 0]);
        $this->assertSame(200, $this->ask($key, self::chat())[0]);
        $this->assertSame(200, $this->ask($key, self::chat(), '/v1/chat/completions', '192.168.1.5')[0]);
        $this->assertSame(403, $this->ask($key, self::chat(), '/v1/chat/completions', '10.2.0.1')[0]);
        $this->assertSame(403, $this->ask($key, self::chat(), '/v1/chat/completions', '')[0]);
        $this->assertSame(403, $this->ask($key, ['model' => gateway::EMBED, 'input' => 'x'], '/v1/embeddings')[0]);
        $this->assertSame([gateway::CHAT], array_column($this->ask($key, '', '/v1/models')[1]['data'], 'id'));
        $this->assertSame(404, $this->ask($key, self::chat(), '/v1/files')[0]);
        foreach (['', 'pai_', 'wrong', $key . 'x', substr($key, 0, -1), hash('sha256', $key)] as $wrong) {
            $answer = $this->ask($wrong, self::chat());
            $this->assertSame([401, 'invalid_api_key'], [$answer[0], $answer[1]['error']['code']]);
        }
        $new = keys::renew($id);
        $this->assertSame(401, $this->ask($key, self::chat())[0]);
        $this->assertSame(200, $this->ask($new, self::chat())[0]);

        [, $expired] = $this->key(['timeexpires' => time() - 1]);
        $this->assertSame('expired_api_key', $this->ask($expired, self::chat())[1]['error']['code']);
        [, $off] = $this->key(['enabled' => 0]);
        $this->assertSame(401, $this->ask($off, self::chat())[0]);
        keys::set_open(false);
        $this->assertSame([503, 'gateway_off'], [$this->ask($new, '')[0], $this->ask($new, '')[1]['error']['code']]);
    }

    /**
     * The body is not read before the key was checked.
     */
    public function test_body_is_read_late(): void {
        $gateway = new gateway('pai_wrong', '10.1.2.3', static fn() => null);
        $answer = $gateway->answer('POST', '/v1/chat/completions', function (): string {
            $this->fail('A stranger must not make the server read anything.');
        });
        $this->assertSame(401, $answer[0]);
    }

    /**
     * Daily limits stop a key, and other keys go on.
     */
    public function test_limits(): void {
        [$id, $key] = $this->key(['dailyrequests' => 2]);
        [, $other] = $this->key();
        $this->assertSame(200, $this->ask($key, self::chat())[0]);
        $this->assertSame(200, $this->ask($key, self::chat())[0]);
        $answer = $this->ask($key, self::chat());
        $this->assertSame([429, 'insufficient_quota'], [$answer[0], $answer[1]['error']['code']]);
        $this->assertSame(200, $this->ask($other, self::chat())[0]);
        $today = quota::overview()['today'][$id];
        $this->assertSame([2, 1], [(int)$today->requests, (int)$today->refused]);

        [, $few] = $this->key(['dailytokens' => 25]);
        $this->assertSame(200, $this->ask($few, self::chat())[0]);
        $this->assertSame(429, $this->ask($few, self::chat())[0]);
    }

    /**
     * All places of a key can be taken.
     */
    public function test_parallel(): void {
        global $CFG;
        // Locks of the database belong to its connection, and a test has only one.
        $CFG->lock_factory = '\\core\\lock\\file_lock_factory';
        [$id] = $this->key(['maxparallel' => 99]);
        $this->assertSame(keys::MAX_PARALLEL, (int)keys::get($id)->maxparallel);
        [$id] = $this->key(['maxparallel' => 1]);
        $place = quota::take_place(keys::get($id));
        try {
            quota::take_place(keys::get($id));
            $this->fail('The only place is taken.');
        } catch (refusal $e) {
            $this->assertSame([429, 'too_many_parallel_requests'], [$e->status, $e->reason]);
        } finally {
            $place->release();
        }
        quota::take_place(keys::get($id))->release();
    }

    /**
     * Safety controls of the site reach the gateway, and errors do not tell about the servers.
     */
    public function test_policies(): void {
        [, $key] = $this->key();
        [, $always] = $this->key(['restsinexams' => 0]);
        policy::set(policy::LOCKDOWN, true, []);
        $this->assertSame('exam_lockdown', $this->ask($key, self::chat())[1]['error']['code']);
        $this->assertSame(200, $this->ask($always, self::chat())[0]);
        policy::set(policy::LOCKDOWN, false, []);
        policy::set(policy::PAUSE, true, ['reason' => 'Maintenance']);
        $answer = $this->ask($key, self::chat());
        $this->assertSame([503, 'ai_resting'], [$answer[0], $answer[1]['error']['code']]);
        policy::set(policy::PAUSE, false, []);

        $this->mock->errors['/api/chat'] = 'http://10.9.9.9:11434 is broken';
        $answer = $this->ask($key, self::chat());
        $this->resetDebugging();
        $this->assertSame([502, 'model_error'], [$answer[0], $answer[1]['error']['code']]);
        $this->assertStringNotContainsString('10.9.9.9', json_encode($answer));
    }

    /**
     * Changes are logged, the page never shows a key again, and old numbers go away.
     */
    public function test_keys_and_page(): void {
        global $DB;
        $sink = $this->redirectEvents();
        [$id, $key] = $this->key(['name' => 'Search <b>x</b>', 'dailyrequests' => 1000]);
        keys::save((object)['name' => 'Search', 'maxparallel' => 3, 'addresses' => '10.0.0.1, 10.0.0.1'], $id);
        $new = keys::renew($id);
        $actions = array_map(static fn($event): string => $event->other['action'], $sink->get_events());
        $this->assertSame(['created', 'updated', 'renewed'], $actions);
        $record = keys::get($id);
        $this->assertSame('10.0.0.1', $record->addresses);
        $this->assertStringNotContainsString($new, json_encode($record));
        $page = page::export();
        $this->assertStringNotContainsString($key, json_encode($page));
        $this->assertSame('1 000', $page['keys'][0]['limit']);

        $DB->insert_record(quota::TABLE, (object)['keyid' => $id, 'day' => 20200101, 'requests' => 5]);
        quota::add(keys::get($id), ['tokensin' => 5]);
        (new task\cleanup())->execute();
        $this->assertSame([quota::day()], array_map('intval', $DB->get_fieldset_select(quota::TABLE, 'day', '1 = 1')));
        keys::delete($id);
        $this->assertSame(0, $DB->count_records(quota::TABLE));
        $this->assertSame([], keys::get_all());
        $this->assertStringContainsString(keys::COMPONENT, json_encode(\local_privateai\local\clients::get_overview()));
    }

    /**
     * The form refuses wrong addresses, numbers out of range and a key without a purpose.
     */
    public function test_form(): void {
        $form = new key_form();
        $data = ['dailyrequests' => -1, 'dailytokens' => 0, 'addresses' => "10.0.0.1\nlibrary.example.org", 'maychat' => 0,
            'mayembed' => 0, 'name' => 'x'];
        $errors = $form->validation($data, []);
        $this->assertSame(['dailyrequests', 'addresses', 'maychat'], array_keys($errors));
        $this->assertStringContainsString('library.example.org', $errors['addresses']);
        $this->assertStringNotContainsString('10.0.0.1', $errors['addresses']);
        $right = ['dailyrequests' => 0, 'addresses' => '10.0.0.0/8 fe80::/10 10.1.1.1-20 ::1', 'maychat' => 1] + $data;
        $this->assertSame([], $form->validation($right, []));
    }

    /**
     * The page opens with its own right, without the right to configure the site, and nobody else finds it.
     */
    public function test_page_needs_only_its_right(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $context = \context_system::instance();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->assertFalse((bool)admin_get_root(true, false)->locate('tool_privateai_gateway')?->check_access());
        $role = $this->getDataGenerator()->create_role();
        assign_capability('tool/privateai_gateway:manage', CAP_ALLOW, $role, $context->id);
        role_assign($role, $user->id, $context->id);
        $this->assertTrue(admin_get_root(true, false)->locate('tool_privateai_gateway')->check_access());
        $this->setAdminUser();
        $this->assertTrue(admin_get_root(true, false)->locate('tool_privateai_gateway')->check_access());
    }
}
