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

use local_privateai\local\scrubber;
use local_privateai\local\tracer;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(scrubber::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(assistant::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(indexer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(context_collector::class)]
/**
 * Scrubber: personal details are replaced before a model sees them and put back for the asker.
 *
 * @covers     \local_privateai\local\scrubber
 * @covers     \local_privateai\assistant
 * @covers     \local_privateai\api
 * @covers     \local_privateai\indexer
 * @covers     \local_privateai\context_collector
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scrubber_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Examples become patterns; examples that would match ordinary words are refused.
     */
    public function test_id_pattern(): void {
        $this->assertSame('/(?<![\p{L}\p{N}])\p{Lu}\d{7}(?![\p{L}\p{N}])/u', scrubber::id_pattern('S1234567'));
        $this->assertSame('/(?<![\p{L}\p{N}])\p{Lu}{2}\-\d{2}\-\d{3}(?![\p{L}\p{N}])/u', scrubber::id_pattern(' AB-12-345 '));
        $this->assertNull(scrubber::id_pattern('Smith'));
        $this->assertNull(scrubber::id_pattern('A12'));
        $this->assertNull(scrubber::id_pattern(str_repeat('1', 41)));
        $scrubber = new scrubber(['S1234567', 'Smith']);
        $text = 'Ids T7654321 and S1234567, not s1234567 or XS12345678.';
        $this->assertSame('Ids [ID_1] and [ID_2], not s1234567 or XS12345678.', $scrubber->scrub($text));
    }

    /**
     * E-mail addresses, phone numbers, ids and names get stable placeholders and come back unchanged.
     */
    public function test_scrub_and_restore(): void {
        $scrubber = new scrubber(['S1234567'], [['James', 'Carter'], ['Lena', 'Müller'], ['Al', 'Li']]);
        $text = "Lena Müller (lena.mueller@example.org, +49 30 1234567) asked about S7654321.\n"
            . 'Ask lena   müller or Mrs Müller; JAMES CARTER wrote to Lena.Mueller@Example.org. Li stays, so does Carterville.';
        $expected = "[PERSON_1] ([EMAIL_1], [PHONE_1]) asked about [ID_1].\n"
            . 'Ask [PERSON_1] or Mrs [PERSON_3]; [PERSON_2] wrote to [EMAIL_1]. Li stays, so does Carterville.';
        $this->assertSame($expected, $scrubber->scrub($text));
        $this->assertSame(8, $scrubber->replaced());
        $this->assertSame(
            'Dear Lena Müller and Mrs Müller, write to lena.mueller@example.org. [PERSON_9] is unknown.',
            $scrubber->restore('Dear [PERSON_1] and Mrs [PERSON_3], write to [EMAIL_1]. [PERSON_9] is unknown.')
        );
        $this->assertSame(3, $scrubber->restored());
        $this->assertSame(['name' => 'JAMES CARTER', 'days' => 3], $scrubber->restore_value(['name' => '[PERSON_2]', 'days' => 3]));
    }

    /**
     * Numbers that are not phone numbers stay: dates, plain numbers, decimals and short groups.
     */
    public function test_phone_numbers(): void {
        $scrubber = new scrubber();
        $kept = 'On 2026-12-21 or 21.12.2026 the total was 1234567, pi is 3.1415926 and room 12 34 is free.';
        $this->assertSame($kept, $scrubber->scrub($kept));
        $this->assertSame(
            'Call [PHONE_1], [PHONE_2] or [PHONE_3].',
            $scrubber->scrub('Call (030) 123-4567, 0171 2345678 or +441632960961.')
        );
        $this->assertTrue(scrubber::is_phone('+49 30 1234567'));
        $this->assertFalse(scrubber::is_phone('12345678'));
        $this->assertFalse(scrubber::is_phone('+1 23'));
    }

    /**
     * Names and phone numbers as they are written in Europe.
     */
    public function test_european_details(): void {
        $people = [['Siobhán', "O'Connor"], ['Jan', 'van der Berg'], ['María José', 'García López'], ['Łukasz', 'Wójcik'],
            ['Jörg', 'Strauß'], ['Anne-Laure', 'Dupont-Müller'], ['Ελένη', 'Παπαδοπούλου'], ['Åsa', 'Öberg']];
        $scrubber = new scrubber([], $people);
        foreach ($people as [$first, $last]) {
            $text = "Hat $first $last abgegeben? $last fehlt.";
            $this->assertMatchesRegularExpression(
                '/^Hat \[PERSON_\d+\] abgegeben\? \[PERSON_\d+\] fehlt\.$/',
                $scrubber->scrub($text)
            );
            $this->assertSame($text, $scrubber->restore($scrubber->scrub($text)));
        }
        $phones = ['030/1234567', '0171-2345678', '+49 (0)30 1234567', '01 23 45 67 89', '01.23.45.67.89', '+33 1 23 45 67 89',
            '044 123 45 67', '+41 44 123 45 67', '06-12345678', '612 345 678', '+48 123 456 789', '+39 06 1234 5678'];
        foreach ($phones as $phone) {
            $this->assertSame('Tel. [PHONE_1], danke.', (new scrubber())->scrub("Tel. $phone, danke."), $phone);
        }
        $ids = ['756.1234.5678.97' => '756.9217.0769.85', 'M12345678' => 'M87654321', '12-345-678' => '87-654-321'];
        foreach ($ids as $example => $id) {
            $this->assertSame('Nr. [ID_1].', (new scrubber([(string)$example]))->scrub("Nr. $id."), $id);
        }
    }

    /**
     * A streamed placeholder split across pieces is put back as a whole.
     */
    public function test_stream(): void {
        $scrubber = new scrubber([], [['James', 'Carter']]);
        $scrubber->scrub('James Carter');
        $out = '';
        $emit = function (string $text) use (&$out): void {
            $out .= $text;
        };
        foreach (['Hello [PER', 'SON_', '1], and [', 'a] costs [', '5'] as $piece) {
            $scrubber->stream($piece, $emit);
        }
        $this->assertSame('Hello James Carter, and [a] costs ', $out);
        $scrubber->flush($emit);
        $this->assertSame('Hello James Carter, and [a] costs [5', $out);
    }

    /**
     * Messages get a note for the model only when something was replaced; tool call arguments are scrubbed as well.
     */
    public function test_scrub_messages(): void {
        $scrubber = new scrubber([], [['James', 'Carter']]);
        $this->assertSame([['role' => 'user', 'content' => 'Hi']], $scrubber->scrub_messages([['role' => 'user',
            'content' => 'Hi']]));
        $messages = $scrubber->scrub_messages([
            ['role' => 'user', 'content' => 'Grades of James Carter?'],
            ['role' => 'assistant', 'content' => '', 'tool_calls' => [['name' => 'x', 'arguments' => ['who' => 'Carter']]]],
        ]);
        $this->assertStringContainsString('placeholders: [PERSON_1], [PERSON_2].', $messages[0]['content']);
        $this->assertStringNotContainsString('EMAIL', $messages[0]['content']);
        $this->assertSame('Grades of [PERSON_1]?', $messages[1]['content']);
        $this->assertSame('[PERSON_2]', $messages[2]['tool_calls'][0]['arguments']['who']);
    }

    /**
     * A question never reaches the model with the names, ids and addresses in it, and the asker gets them back.
     */
    public function test_assistant(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        set_config('scrubberids', "S1234567\nshort", 'local_privateai');
        [$course, , , $student] = $this->course_with_page();
        $this->setUser($student);
        $mock->answer = 'I will tell [PERSON_1] that [ID_1] belongs to [EMAIL_1].';
        $question = 'Tell Lena Müller that S7654321 is mine, mail james@example.org or call +49 30 1234567.';
        $result = api::query($question, ['courseid' => $course->id, 'trace' => true]);
        $this->assertSame('I will tell Lena Müller that S7654321 belongs to james@example.org.', $result['answer']);

        $sent = json_encode(end($mock->requests)['body'], JSON_UNESCAPED_UNICODE);
        foreach (['Müller', 'S7654321', 'james@example.org', '1234567'] as $detail) {
            $this->assertStringNotContainsString($detail, $sent);
        }
        $this->assertStringContainsString('[PERSON_1] that [ID_1] is mine, mail [EMAIL_1] or call [PHONE_1]', $sent);
        $this->assertStringContainsString('placeholders', $sent);

        // The asker's own history keeps the real text.
        $stored = $DB->get_records('local_privateai_messages', ['userid' => $student->id], 'id');
        $this->assertSame([$question, $result['answer']], array_values(array_map(fn($m) => $m->content, $stored)));

        $spans = array_column(tracer::get($result['traceid'])->spans, null, 'stage');
        $this->assertSame(4, $spans['scrub']['counts']['scrubbed']);
        $this->assertSame(3, $spans['restore']['counts']['restored']);
        $this->assertStringNotContainsString('Müller', json_encode($spans));
    }

    /**
     * Streaming puts the details back before the learner sees a word.
     */
    public function test_stream_answer(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        $this->setUser($student);
        $mock->answer = 'Ask [PERSON_1] about it.';
        $tokens = '';
        $result = api::stream('Can Lena Müller help?', function (string $type, mixed $data) use (&$tokens): void {
            if ($type === 'token') {
                $tokens .= $data;
            }
        }, ['courseid' => $course->id]);
        $this->assertSame('Ask Lena Müller about it.', $tokens);
        $this->assertSame('Ask Lena Müller about it.', $result['answer']);
    }

    /**
     * A caller of the API that reads along gets the real names back, also when a placeholder arrives in two pieces.
     */
    public function test_api_chat_in_pieces(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        $name = fullname($student);
        $mock->answer = 'Ask [PERSON_1] about it.';
        $text = '';
        $result = api::chat([['role' => 'user', 'content' => 'Who is ' . $name . '?']], [
            'component' => 'mod_example', 'userid' => (int)$student->id,
            'context' => \context_course::instance((int)$course->id),
            'ontoken' => static function (string $piece) use (&$text): void {
                $text .= $piece;
            },
        ]);
        $this->assertStringNotContainsString($name, json_encode($mock->requests));
        $this->assertSame('Ask ' . $name . ' about it.', $text);
        $this->assertSame($text, $result['content']);
    }

    /**
     * Calls through the API are scrubbed too; switched off, nothing is replaced.
     */
    public function test_api_chat_and_off(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        $this->setUser($student);
        $context = \context_course::instance($course->id);
        $mock->answer = 'Feedback for [PERSON_1].';
        $this->assertSame('Feedback for James Carter.', api::complete('Write feedback for James Carter.', ['context' => $context]));
        $this->assertStringNotContainsString('Carter', json_encode(end($mock->requests)['body']));

        set_config('scrubber', 0, 'local_privateai');
        $mock->answer = 'Feedback for James Carter.';
        api::complete('Write feedback for James Carter.', ['context' => $context]);
        $this->assertStringContainsString('James Carter', json_encode(end($mock->requests)['body']));
        $this->assertNull(scrubber::for_request((int)$student->id, $context));
    }

    /**
     * The people of the course are found, also when the question comes from the Dashboard.
     */
    public function test_people(): void {
        $this->resetAfterTest();
        [$course, , $teacher, $student] = $this->course_with_page();
        $people = scrubber::people((int)$student->id, \context_course::instance($course->id));
        $this->assertContains(['Lena', 'Müller'], $people);
        $this->assertContains(['James', 'Carter'], $people);
        // Without a course, the people of the asker's courses count.
        $this->assertContains(['Lena', 'Müller'], scrubber::people((int)$student->id, \context_system::instance()));
        $this->assertContains(['James', 'Carter'], scrubber::people((int)$teacher->id, null));
        $this->assertSame([], scrubber::people(0, null));
    }

    /**
     * Masked details have no number, so the same person looks the same in every text, and they are not remembered.
     */
    public function test_mask(): void {
        $scrubber = new scrubber(['S1234567'], [['Lena', 'Müller'], ['James', 'Carter']]);
        $this->assertSame(
            '[PERSON] and [PERSON] ([EMAIL], [ID])',
            $scrubber->mask('James Carter and Lena Müller (lena@example.org, S7654321)')
        );
        $this->assertSame('[PERSON]', $scrubber->restore('[PERSON]'));
        $this->assertSame('[PERSON_1]', $scrubber->scrub('Lena Müller'));
    }

    /**
     * A search model outside the network gets passages and questions without personal details. Moodle keeps the full text.
     */
    public function test_vectors_of_a_remote_server(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'Contact',
            'content' => '<p>Lena Müller answers questions: lena@example.org.</p>']);
        $this->use_remote_search();

        $this->assertSame(0, (new indexer())->index_course($course)['errors']);
        $sent = $this->embedded($mock);
        $this->assertStringContainsString('[PERSON] answers questions: [EMAIL]', $sent);
        $this->assertStringNotContainsString('Müller', $sent);
        $this->assertStringNotContainsString('lena@example.org', $sent);
        $text = implode(' ', $DB->get_fieldset_select('local_privateai_chunks', 'chunktext', 'courseid = ?', [$course->id]));
        $this->assertStringContainsString('Lena Müller answers questions: lena@example.org.', $text);

        $mock->requests = [];
        $this->setUser($student);
        (new context_collector())->collect('What does Lena Müller answer?', (int)$student->id, (int)$course->id);
        $this->assertStringContainsString('What does [PERSON] answer?', $this->embedded($mock));
        $this->assertStringNotContainsString('Müller', $this->embedded($mock));

        $mock->requests = [];
        api::embed(['Ask Lena Müller'], ['context' => \context_course::instance($course->id)]);
        $this->assertStringContainsString('Ask [PERSON]', $this->embedded($mock));
    }

    /**
     * Passages indexed before the filter covered them are made again, and only those with personal details.
     */
    public function test_vectors_are_renewed(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'Contact',
            'content' => '<p>Lena Müller answers questions.</p>']);
        $this->use_remote_search();
        set_config('scrubber', 0, 'local_privateai');
        (new indexer())->index_course($course);
        $this->assertStringContainsString('Lena Müller', $this->embedded($mock));

        set_config('scrubber', 1, 'local_privateai');
        $this->assertSame(1, (new indexer())->index_course($course)['embedded']);
        $this->assertSame(0, (new indexer())->index_course($course)['embedded']);
    }

    /**
     * A search model in the network of the site reads the full text, so people can be found by name.
     */
    public function test_vectors_of_a_local_server(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        api::embed(['Ask Lena Müller'], ['context' => \context_course::instance($course->id)]);
        $this->assertStringContainsString('Ask Lena Müller', json_encode(end($mock->requests)['body'], JSON_UNESCAPED_UNICODE));
    }

    /**
     * The instruction for an image is filtered like a chat, and the answer gets the details back.
     */
    public function test_vision(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        set_config('visionmodel', 'mock-vision', 'local_privateai');
        [$course, , , $student] = $this->course_with_page();
        $this->setUser($student);
        $mock->answer = 'A portrait of [PERSON_1].';
        $answer = api::vision_analyze('image', 'Describe this picture of Lena Müller.', [
            'context' => \context_course::instance($course->id)]);
        $this->assertSame('A portrait of Lena Müller.', $answer);
        $sent = json_encode(end($mock->requests)['body'], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('picture of [PERSON_1]', $sent);
        $this->assertStringContainsString(base64_encode('image'), $sent);
        $this->assertStringNotContainsString('Müller', $sent);
    }

    /**
     * Let a server outside the network make the search vectors.
     */
    private function use_remote_search(): void {
        $id = local\connections::save((object)['name' => 'University AI centre', 'kind' => 'backend', 'driver' => 'openai',
            'enabled' => 1, 'allowremote' => 1, 'config' => ['endpoint' => 'http://8.8.8.8/v1', 'embedmodel' => 'mock-embed'],
            'mapping' => []]);
        set_config('route_embed', $id, 'local_privateai');
        backend\factory::reset();
    }

    /**
     * Texts sent to the search model.
     *
     * @param local\mock_backend $mock Mock server.
     * @return string
     */
    private function embedded(local\mock_backend $mock): string {
        $requests = array_filter($mock->requests, fn(array $request): bool => $request['path'] === '/embeddings');
        return json_encode(array_column(array_column($requests, 'body'), 'input'), JSON_UNESCAPED_UNICODE);
    }

    /**
     * Descriptions and given values of tools are filtered, names of tools and fields stay.
     */
    public function test_definitions(): void {
        $scrubber = new scrubber([], [['James', 'Carter']]);
        $given = [['type' => 'function', 'function' => ['name' => 'write_mail', 'description' => 'Write to James Carter',
            'parameters' => ['type' => 'object', 'required' => ['to'], 'properties' => ['to' => ['type' => 'string',
                'enum' => ['james@example.com']], 'none' => new \stdClass()]]]]];
        $changed = $scrubber->scrub_definition($given);
        $text = json_encode($changed);
        $this->assertStringNotContainsString('Carter', $text);
        $this->assertStringNotContainsString('james@', $text);
        $this->assertStringContainsString('"name":"write_mail"', $text);
        $this->assertStringContainsString('"none":{}', $text);
        $address = $changed[0]['function']['parameters']['properties']['to']['enum'][0];
        $this->assertSame('james@example.com', $scrubber->restore($address));
    }
}
