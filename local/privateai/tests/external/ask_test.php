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

namespace local_privateai\external;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testcase_trait.php');


#[\PHPUnit\Framework\Attributes\CoversClass(ask::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(clear_conversation::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\assistant::class)]
/**
 * The assistant through its web services, the way the browser and the mobile app call it.
 *
 * @covers     \local_privateai\external\ask
 * @covers     \local_privateai\external\clear_conversation
 * @covers     \local_privateai\assistant
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ask_test extends \advanced_testcase {
    use \local_privateai\testcase_trait;

    /**
     * A grounded answer with sources, stored history, an event and a working clear.
     */
    public function test_ask_and_clear(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, , $student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'sourcetype' => 'page',
            'sourcelabel' => 'Lagemaße', 'chunktext' => 'The median is robust against outliers.']);
        $this->setUser($student);

        $sink = $this->redirectEvents();
        $response = $this->ws(
            'local_privateai_ask',
            ['question' => 'Why is the median robust?', 'courseid' => $course->id]
        );
        $this->assertFalse($response['error'], json_encode($response));
        $data = $response['data'];
        $this->assertStringStartsWith('Mock answer:', $data['answer']);
        $this->assertSame('Lagemaße', $data['sources'][0]['label']);
        $this->assertSame(2, $DB->count_records('local_privateai_messages', ['userid' => $student->id]));
        $asked = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof \local_privateai\event\question_asked));
        $this->assertCount(1, $asked);
        $this->assertSame((int)\context_course::instance($course->id)->id, (int)$asked[0]->contextid);
        $this->assertStringNotContainsString('median', $asked[0]->get_description());

        $response = $this->ws('local_privateai_clear_conversation', ['courseid' => $course->id]);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertSame(0, $DB->count_records('local_privateai_messages', ['userid' => $student->id]));
    }

    /**
     * Live tools answer from the learner's own data.
     */
    public function test_tool_call(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'name' => 'Hausaufgabe 1',
            'duedate' => time() + 3 * DAYSECS]);
        $this->setUser($student);
        $response = $this->ws(
            'local_privateai_ask',
            ['question' => 'What deadline is next?', 'courseid' => $course->id]
        );
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertStringStartsWith('Based on your deadlines:', $response['data']['answer']);
    }

    /**
     * Guardrails: blocked topics, switched-off courses, open quiz attempts and people without access.
     */
    public function test_guardrails(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        $coursectx = \context_course::instance($course->id);
        $this->setUser($student);

        \local_privateai\local\context_settings::save_overrides($coursectx, ['blockedtopics' => "exam answers"]);
        $response = $this->ws(
            'local_privateai_ask',
            ['question' => 'Give me the exam answers please', 'courseid' => $course->id]
        );
        $this->assertSame(get_string('blockedtopic', 'local_privateai'), $response['data']['answer']);

        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $this->insert_open_attempt((int)$quiz->id, (int)$student->id);
        $response = $this->ws(
            'local_privateai_ask',
            ['question' => 'What is the median?', 'courseid' => $course->id]
        );
        $this->assertTrue($response['error']);
        $this->assertSame('error:assessmentactive', $response['exception']->errorcode);

        \local_privateai\local\context_settings::save_overrides($coursectx, ['enabled' => 0]);
        $response = $this->ws(
            'local_privateai_ask',
            ['question' => 'What is the median?', 'courseid' => $course->id]
        );
        $this->assertTrue($response['error']);

        $this->setUser($this->getDataGenerator()->create_user());
        $response = $this->ws(
            'local_privateai_ask',
            ['question' => 'What is the median?', 'courseid' => $course->id]
        );
        $this->assertTrue($response['error']);
    }

    /**
     * Insert an attempt in progress without running the question engine.
     *
     * @param int $quizid Quiz.
     * @param int $userid User.
     */
    private function insert_open_attempt(int $quizid, int $userid): void {
        global $DB;
        $DB->insert_record('quiz_attempts', (object)['quiz' => $quizid, 'userid' => $userid, 'attempt' => 1,
            'uniqueid' => random_int(100000, 999999), 'layout' => '', 'currentpage' => 0, 'preview' => 0,
            'state' => 'inprogress', 'timestart' => time() - 60, 'timefinish' => 0, 'timemodified' => time(),
            'timemodifiedoffline' => 0, 'timecheckstate' => null, 'sumgrades' => null]);
    }
}
