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

use local_privateai\local\partial_answer;

#[\PHPUnit\Framework\Attributes\CoversClass(local\partial_answer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\stream_poll::class)]
/**
 * Answers the browser collects while they are written.
 *
 * @covers     \local_privateai\local\partial_answer
 * @covers     \local_privateai\external\stream_poll
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class partial_answer_test extends \advanced_testcase {
    use testcase_trait;

    /** @var string Id. */
    private const ID = '0123456789abcdef0123456789abcdef';

    /**
     * The owner sees the answer grow; nobody else sees anything, and nothing stays behind.
     */
    public function test_answer(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, , $student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'chunktext' => 'The median is robust.']);
        $this->setUser($student);
        $poll = fn(): array => $this->ws('local_privateai_stream_poll', ['pollid' => self::ID])['data'];
        $this->assertSame(partial_answer::WAITING, $poll()['state']);

        $partial = new partial_answer((int)$student->id, self::ID);
        $result = api::stream('What is the median?', $partial->event(...), ['courseid' => $course->id]);
        $data = $poll();
        $this->assertSame(partial_answer::WRITING, $data['state']);
        $this->assertCount(1, $data['sources']);
        $this->assertStringStartsWith($data['text'], $result['answer']);
        $this->assertNotSame('', $data['text']);

        $partial->finish('<p>Done</p>');
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame(partial_answer::WAITING, $poll()['state']);
        $this->setUser($student);
        $data = $poll();
        $this->assertSame([partial_answer::DONE, '<p>Done</p>'], [$data['state'], $data['html']]);
        $this->assertSame($result['answer'], $data['text']);
        $this->assertSame(partial_answer::WAITING, $poll()['state']);
    }

    /**
     * Failures reach the user, also when the request just stopped.
     */
    public function test_failure(): void {
        $this->resetAfterTest();
        $partial = new partial_answer(5, self::ID);
        $partial->event('sources', []);
        $partial->fail('The AI server is asleep.');
        $data = partial_answer::read(5, self::ID);
        $this->assertSame([partial_answer::FAILED, 'The AI server is asleep.'], [$data['state'], $data['message']]);

        $stale = ['state' => partial_answer::WRITING, 'text' => 'Half', 'html' => '', 'message' => '', 'sources' => [],
            'time' => time() - config::timeout() - 2 * MINSECS];
        \cache::make('local_privateai', 'partialanswers')->set('5_' . self::ID, $stale);
        $this->assertSame(partial_answer::FAILED, partial_answer::read(5, self::ID)['state']);
    }

    /**
     * Ids that could be guessed are refused.
     */
    public function test_id(): void {
        $this->resetAfterTest();
        $this->assertTrue(partial_answer::is_valid_id(self::ID));
        foreach (['', '1', 'abc/../0123456789012', str_repeat('a', 65)] as $id) {
            $this->assertFalse(partial_answer::is_valid_id($id));
        }
        $this->setAdminUser();
        $this->assertTrue($this->ws('local_privateai_stream_poll', ['pollid' => '1'])['error']);
    }
}
