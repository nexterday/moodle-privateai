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

use GuzzleHttp\Psr7\Response;
use local_privateai\local\mock_backend;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * An AI server that is off, broken or talks nonsense, seen by the people who are waiting for an answer.
 *
 * @coversNothing
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class outage_test extends \advanced_testcase {
    use testcase_trait;

    /** @var string What must never reach a person: addresses, paths, code and pages of a proxy. */
    private const INNER = '~127\.0\.0\.1|11434|https?://|/api/|<html|<body|stack trace|\.php|\[\[|JSON|Undefined~i';

    /**
     * Ways in which a server fails.
     *
     * @return array[]
     */
    public static function trouble_provider(): array {
        return [
            'switched off' => ['off'],
            'an error of its own' => ['error'],
            'no memory for the model' => ['memory'],
            'the page of a proxy in place of an answer' => ['proxy'],
            'an answer that stops in the middle' => ['cut'],
            'an empty answer' => ['empty'],
            'the model was removed' => ['gone'],
        ];
    }

    /**
     * Break the stand-in server.
     *
     * @param mock_backend $mock Stand-in server.
     * @param string $trouble What is wrong, empty to repair it.
     * @param string $path Path that is concerned.
     */
    private function break_server(mock_backend $mock, string $trouble, string $path = '/api/chat'): void {
        $mock->errors = $trouble === 'off' ? [$path => 'cURL error 7: Failed to connect to 127.0.0.1 port 11434'] : [];
        $answer = match ($trouble) {
            'error' => new Response(500, [], '{"error":"runner at http://127.0.0.1:41233 terminated"}'),
            'memory' => new Response(500, [], '{"error":"model requires more system memory (9.1 GiB) than is available"}'),
            'proxy' => new Response(200, ['Content-Type' => 'text/html'], '<html><body>Bad gateway 127.0.0.1</body></html>'),
            'cut' => new Response(200, ['Content-Type' => 'application/json'], '{"model":"mock","message":{"content":"The med'),
            'empty' => new Response(200, [], '{"model":"mock","message":{"role":"assistant","content":""},"done":true}'),
            'gone' => new Response(404, [], '{"error":"model \'mock-chat\' not found"}'),
            default => null,
        };
        $mock->answers = $answer ? [$path => $answer] : [];
    }

    /**
     * Everybody who asks gets a sentence they can act on, the half finished work is gone, and the next try works.
     *
     * @dataProvider trouble_provider
     * @param string $trouble What is wrong with the server.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('trouble_provider')]
    public function test_people_get_a_clear_message(string $trouble): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, , $teacher, $learner] = $this->course_with_page();
        (new indexer())->index_course($course);
        $courseid = (int)$course->id;
        $calls = [
            'ask' => [$learner, ['question' => 'What is the median?', 'courseid' => $courseid]],
            'study_tool' => [$learner, ['tool' => 'summary', 'courseid' => $courseid]],
            'generate_quiz_xml' => [$teacher, ['courseid' => $courseid, 'count' => 1]],
            'improve_try' => [$teacher, ['courseid' => $courseid, 'question' => 'What is the median?']],
        ];
        foreach ($calls as $name => [$user, $args]) {
            $this->setUser($user);
            $this->break_server($mock, $trouble);
            $sink = $this->redirectEvents();
            $response = $this->ws('local_privateai_' . $name, $args);
            $events = array_map(fn(\core\event\base $event): string => $event->eventname, $sink->get_events());
            $sink->close();
            // The chat says in its own bubble that nothing came back. All others refuse.
            $said = $response['error'] ? $response['exception']->message : $response['data']['answer'] ?? 'no message';
            $this->assertTrue($response['error'] || $name === 'ask', "{$name}: {$said}");
            $this->assertDoesNotMatchRegularExpression(self::INNER, $said, $name);
            $this->assertMatchesRegularExpression('~[Tt]ry again~', $said, $name);
            if ($response['error']) {
                $this->assertNotContains('\local_privateai\event\study_tool_used', $events);
                $this->assertNotContains('\local_privateai\event\quiz_xml_generated', $events);
                $this->assertSame(0, $DB->count_records('local_privateai_messages'), 'Half a conversation was saved');
            }

            $this->break_server($mock, '');
            $response = $this->ws('local_privateai_' . $name, $args);
            $this->assertFalse($response['error'], $name . ' after the repair: ' . ($response['exception']->message ?? ''));
            $DB->delete_records('local_privateai_messages');
        }
    }

    /**
     * The search index is on another server than the model. Without it nobody gets an answer that looks founded and is not.
     */
    public function test_search_is_down(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, , , $learner] = $this->course_with_page();
        (new indexer())->index_course($course);
        $this->setUser($learner);
        $this->break_server($mock, 'off', '/api/embed');
        $response = $this->ws('local_privateai_ask', ['question' => 'What is the median?', 'courseid' => (int)$course->id]);
        $this->assertTrue($response['error']);
        $this->assertSame('error:ollama', $response['exception']->errorcode);
        $this->assertDoesNotMatchRegularExpression(self::INNER, $response['exception']->message);
        $asked = array_filter($mock->requests, fn(array $request): bool => $request['path'] === '/api/chat');
        $this->assertSame([], $asked, 'The model was asked without any material');
    }

    /**
     * A server that fails while it writes: the page that asks for the pieces learns that it is over, and says why.
     */
    public function test_failure_reaches_the_waiting_page(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, , , $learner] = $this->course_with_page();
        (new indexer())->index_course($course);
        $this->setUser($learner);
        $tokens = [];
        $collect = function (string $event, mixed $data) use (&$tokens): void {
            $tokens[$event][] = $data;
        };
        $mock->answers['/api/chat'] = new Response(200, [], '{"message":{"content":"The median "},"done":false}' . "\n"
            . '{"error":"runner at http://127.0.0.1:41233 terminated"}' . "\n");
        $error = null;
        try {
            api::stream('What is the median?', $collect, ['userid' => (int)$learner->id, 'courseid' => (int)$course->id]);
        } catch (\moodle_exception $e) {
            $error = $e;
        }
        $this->assertSame('The median ', implode('', $tokens['token'] ?? []));
        $this->assertArrayNotHasKey('done', $tokens);
        $this->assertNotNull($error);
        $this->assertDoesNotMatchRegularExpression(self::INNER, $error->getMessage());
        $this->assertSame(0, $DB->count_records('local_privateai_messages'), 'Half an answer was saved');
    }
}
