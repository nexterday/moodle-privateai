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

use local_privateai\local\partial_answer;
use local_privateai\local\right_of_way;
use local_privateai\local\waiting_line;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\waiting_line::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\right_of_way::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\endless_text::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\external\waiting::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\external\stop_answer::class)]
/**
 * People who wait for an answer, and people who stop waiting.
 *
 * @covers     \local_privateai\local\waiting_line
 * @covers     \local_privateai\local\right_of_way
 * @covers     \local_privateai\local\endless_text
 * @covers     \local_privateai\external\waiting
 * @covers     \local_privateai\external\stop_answer
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class waiting_line_test extends \advanced_testcase {
    use testcase_trait;

    /** @var string Id. */
    private const ID = '0123456789abcdef0123456789abcdef';

    /**
     * People read about others only when several really wait, and never about themselves.
     */
    public function test_many(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $many = fn(): bool => $this->ws('local_privateai_waiting', [])['data']['many'];
        waiting_line::enter((int)$user->id);
        waiting_line::enter($user->id + 1);
        waiting_line::enter($user->id + 2);
        $this->assertFalse($many());
        waiting_line::enter($user->id + 3);
        $this->assertTrue($many());
        waiting_line::leave($user->id + 2);
        $this->assertFalse($many());
        // Requests that ended without a word do not count for long.
        \cache::make('local_privateai', 'waitingline')->set(($user->id + 2) % 48, time() - 1);
        $this->assertFalse($many());
    }

    /**
     * A learner waits until the first word, and a failed question does not leave a mark.
     */
    public function test_answer(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, $cm, , $student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'chunktext' => 'The median is robust.']);
        $this->setUser($student);
        $place = fn(): bool => (bool)\cache::make('local_privateai', 'waitingline')->get($student->id % 48);
        $seen = [];
        api::stream('What is the median?', function (string $type) use (&$seen, $place): void {
            $seen[$type] ??= $place();
        }, ['courseid' => $course->id]);
        $this->assertTrue($seen['sources']);
        $this->assertFalse($seen['token']);
        $mock->errors['/api/chat'] = 'Out of memory';
        try {
            api::stream('What is the median?', fn() => null, ['courseid' => $course->id]);
            $this->fail('The error was lost.');
        } catch (server_exception $e) {
            $this->assertFalse($place());
        }
    }

    #[\Override]
    protected function tearDown(): void {
        right_of_way::set_background(null);
        parent::tearDown();
    }

    /**
     * Background work waits for people, gives up what it has started, and still comes to an end.
     */
    public function test_people_first(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        $mock->answer = 'One two three';
        $backend = \local_privateai\backend\factory::for_purpose('chat');
        $messages = [['role' => 'user', 'content' => 'Write.']];
        $slept = 0;
        $pause = function () use (&$slept): void {
            $slept++;
            if ($slept === 3) {
                waiting_line::leave(5);
            }
        };
        $this->assertTrue(waiting_line::enter(5));
        $this->assertFalse(waiting_line::enter(5));

        // A person never waits for others here.
        (new right_of_way($pause))->wait();
        $this->assertSame(0, $slept);

        // The request is given up with the first word, and asked again once nobody waits.
        right_of_way::set_background(true);
        $this->assertSame('One two three', (new right_of_way($pause))->chat($backend, $messages, [])['content']);
        $this->assertSame(3, $slept);
        $this->assertCount(2, $mock->requests);
        $this->assertTrue($mock->requests[1]['body']['stream']);
        // A task leaves no mark, even when it works for a person.
        $this->assertFalse(waiting_line::enter(7));
        $this->assertFalse(waiting_line::is_anybody());

        // Somebody always waits: the time is limited, and then the request goes through.
        right_of_way::set_background(null);
        waiting_line::enter(6);
        right_of_way::set_background(true);
        $slept = 10;
        $mock->requests = [];
        $this->assertSame('One two three', (new right_of_way($pause))->chat($backend, $messages, [])['content']);
        $this->assertSame(10 + right_of_way::LONGEST_WAIT, $slept);
        $this->assertCount(2, $mock->requests);
        $this->assertFalse($mock->requests[1]['body']['stream']);

        set_config('peoplefirst', 0, 'local_privateai');
        (new right_of_way($pause))->wait();
        $this->assertSame(10 + right_of_way::LONGEST_WAIT, $slept);
    }

    /**
     * When the connection breaks, half a text does not pass for a whole one.
     */
    public function test_broken_stream(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        $half = json_encode(['message' => ['content' => 'Half'], 'done' => false]);
        $piece = 'data: ' . json_encode(['choices' => [['delta' => ['content' => 'Half']]]]);
        $servers = ['/api/chat' => [new \local_privateai\ollama_client('http://localhost:1', ['chat' => 'x']), $half],
            '/chat/completions' => [new \local_privateai\backend\openai_compatible('http://localhost:1', ['chat' => 'x']), $piece]];
        foreach ($servers as $path => [$backend, $body]) {
            $mock->answers[$path] = new \GuzzleHttp\Psr7\Response(200, [], $body . "\n");
            $text = '';
            try {
                $backend->chat_stream([['role' => 'user', 'content' => 'Write.']], function (string $part) use (&$text): void {
                    $text .= $part;
                });
                $this->fail('Half a text was taken.');
            } catch (server_exception $e) {
                $this->assertSame('Half', $text);
            }
        }
        $mock->answers['/chat/completions'] = new \GuzzleHttp\Psr7\Response(200, [], $piece . "\n\ndata: [DONE]\n");
        $result = $servers['/chat/completions'][0]->chat_stream([['role' => 'user', 'content' => 'Write.']], fn() => null);
        $this->assertSame(['Half', 'stop'], [$result['content'], $result['finishreason']]);
    }

    /**
     * A model that says the same thing without end is stopped, and only the first piece stays. JSON is left as it is.
     */
    public function test_endless_answers(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        $servers = ['/api/chat' => new \local_privateai\ollama_client('http://localhost:1', ['chat' => 'x']),
            '/chat/completions' => new \local_privateai\backend\openai_compatible('http://localhost:1', ['chat' => 'x'])];
        $words = array_merge(['The tails [1]. '], array_fill(0, 400, 'Zürich '));
        foreach ($servers as $path => $backend) {
            $lines = array_map(static fn(string $word): string => $path === '/api/chat'
                ? json_encode(['message' => ['content' => $word], 'done' => false])
                : 'data: ' . json_encode(['choices' => [['delta' => ['content' => $word]]]]), $words);
            $mock->answers[$path] = new \GuzzleHttp\Psr7\Response(200, [], implode("\n", $lines) . "\n");
            $pieces = 0;
            $result = $backend->chat_stream([['role' => 'user', 'content' => 'Write.']], function () use (&$pieces): void {
                $pieces++;
            });
            $this->assertSame(['The tails [1]. Zürich', 'repetition'], [$result['content'], $result['finishreason']]);
            $this->assertLessThan(80, $pieces);
        }
        $this->assertSame(4096, $mock->requests[0]['body']['options']['num_predict']);

        $row = '| --- | ---: ' . str_repeat('| --- ', 90);
        $song = str_repeat("La la la.\n", 12);
        foreach (['', 'Short.', $row, $song, '{"a": [' . str_repeat('1, 2, 3, ', 20) . '4]}'] as $text) {
            $this->assertSame($text, \local_privateai\local\endless_text::cut($text));
        }
        $endless = new \local_privateai\local\endless_text(false);
        $this->assertFalse($endless->add(str_repeat('0, ', 500)));
        $this->assertSame(1500, strlen($endless->text));
    }

    /**
     * Somebody who uses another function than the assistant waits as well, and the mark goes when the answer is there.
     */
    public function test_other_functions(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $seen = null;
        api::chat([['role' => 'user', 'content' => 'Hello']], ['ontoken' => function () use (&$seen): void {
            $seen ??= waiting_line::is_anybody();
        }]);
        $this->assertTrue($seen);
        $this->assertFalse(waiting_line::is_anybody());
        $mock->errors['/api/chat'] = 'Out of memory';
        try {
            api::chat([['role' => 'user', 'content' => 'Hello']]);
            $this->fail('The error was lost.');
        } catch (server_exception $e) {
            $this->assertFalse(waiting_line::is_anybody());
        }
    }

    /**
     * An answer that was stopped is not kept, and nobody can stop the answer of somebody else.
     */
    public function test_stop(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, , $student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'chunktext' => 'The median is robust.']);
        $partial = new partial_answer((int)$student->id, self::ID);
        $ask = fn() => api::stream('What is the median?', $partial->event(...), ['courseid' => $course->id]);

        $this->setUser($this->getDataGenerator()->create_user());
        $this->ws('local_privateai_stop_answer', ['pollid' => self::ID]);
        $this->setUser($student);
        $ask();
        $messages = $DB->count_records('local_privateai_messages');
        $this->assertGreaterThan(0, $messages);

        $this->ws('local_privateai_stop_answer', ['pollid' => self::ID]);
        try {
            $ask();
            $this->fail('The answer went on.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:answerstopped', $e->errorcode);
        }
        $this->assertSame($messages, $DB->count_records('local_privateai_messages'));
        // It is no failure of the server.
        $last = $DB->get_field_sql('SELECT MAX(id) FROM {local_privateai_traces}');
        $this->assertSame('refused', $DB->get_field('local_privateai_traces', 'status', ['id' => $last]));
    }
}
