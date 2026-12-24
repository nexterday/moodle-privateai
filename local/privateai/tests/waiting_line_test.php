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
use local_privateai\local\waiting_line;

defined('MOODLE_INTERNAL') || die();
require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\waiting_line::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\external\waiting::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\external\stop_answer::class)]
/**
 * People who wait for an answer, and people who stop waiting.
 *
 * @covers     \local_privateai\local\waiting_line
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
