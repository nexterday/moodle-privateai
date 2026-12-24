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

namespace local_privateai_mobile;

use local_privateai\local\context_settings;
use local_privateai\local\mock_backend;
use local_privateai\testcase_trait;
use local_privateai_mobile\local\scope;
use local_privateai_mobile\output\mobile;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/privateai/tests/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(mobile::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(scope::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\start::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\poll::class)]
/**
 * The assistant in the Moodle App.
 *
 * @covers     \local_privateai_mobile\output\mobile
 * @covers     \local_privateai_mobile\local\scope
 * @covers     \local_privateai_mobile\local\items
 * @covers     \local_privateai_mobile\external\start
 * @covers     \local_privateai_mobile\external\poll
 * @package    local_privateai_mobile
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mobile_test extends \advanced_testcase {
    use testcase_trait;

    /** @var string Id of a request. */
    private const ID = 'abcdefabcdef1234';

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Learner in the course. */
    private \stdClass $student;

    /** @var mock_backend Stand-in for the AI server. */
    private mock_backend $mock;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock = $this->pai()->setup_mock();
        [$this->course, $cm, , $this->student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $this->course->id, 'cmid' => $cm->id, 'contextid' => $cm->context->id,
            'chunktext' => 'The median is the middle value of an ordered list.']);
        $this->setUser($this->student);
    }

    /**
     * Start a request and return the answer the app collects.
     *
     * @param array $args Arguments besides the id.
     * @return array
     */
    private function start(array $args): array {
        $started = $this->ws('local_privateai_mobile_start', $args + ['requestid' => self::ID]);
        $this->assertFalse($started['error'], json_encode($started));
        return $this->ws('local_privateai_mobile_poll', ['requestid' => self::ID])['data'];
    }

    /**
     * A question gets an answer with sources. Only its owner can collect it, also twice when the first try was lost.
     */
    public function test_question(): void {
        $this->ws('local_privateai_mobile_start', ['requestid' => self::ID, 'kind' => 'ask', 'courseid' => $this->course->id,
            'text' => 'What is the median, n<30?']);
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame('waiting', $this->ws('local_privateai_mobile_poll', ['requestid' => self::ID])['data']['state']);
        $this->setUser($this->student);
        $answer = $this->ws('local_privateai_mobile_poll', ['requestid' => self::ID])['data'];
        $this->assertSame('done', $answer['state']);
        $this->assertStringContainsString('median', $answer['html']);
        $this->assertNotEmpty($answer['sources']);
        $this->assertSame([], $answer['items']);
        $this->assertSame($answer, $this->ws('local_privateai_mobile_poll', ['requestid' => self::ID])['data']);

        // The conversation is there when the page opens again.
        $page = mobile::course(['courseid' => (string)$this->course->id]);
        $turns = json_decode($page['otherdata']['turns'], true);
        $this->assertSame([true, false], array_column($turns, 'mine'));
        $this->assertSame('What is the median, n<30?', $turns[0]['text']);
        $this->assertStringContainsString("send('flashcards')", $page['templates'][0]['html']);
        $this->assertStringContainsString('{{ turn.text }}', $page['templates'][0]['html']);
        $this->assertStringContainsString('local_privateai_mobile_poll', $page['javascript']);
        $this->assertStringNotContainsString("send('flashcards')", mobile::assistant()['templates'][0]['html']);
    }

    /**
     * Study tools come with their cards and questions.
     */
    public function test_study_tools(): void {
        $this->mock->structured = [['cards' => [['front' => 'Median', 'back' => 'Middle value, n<30']]]];
        $cards = $this->start(['kind' => 'flashcards', 'courseid' => $this->course->id, 'text' => 'median']);
        $this->assertSame('done', $cards['state'], $cards['message']);
        $this->assertSame('Middle value, n<30', $cards['items'][0]['back']);
        $summary = $this->start(['kind' => 'summary', 'courseid' => $this->course->id]);
        $this->assertSame('done', $summary['state'], $summary['message']);
        $this->assertNotSame('', $summary['html']);
        $this->assertSame([], $summary['items']);
    }

    /**
     * Problems of the model reach the app as a message, and a quiz attempt locks the app as well.
     */
    public function test_failures(): void {
        $this->mock->errors['/api/chat'] = 'http://10.9.9.9:11434 is broken';
        $answer = $this->start(['kind' => 'ask', 'courseid' => $this->course->id, 'text' => 'What is the median?']);
        $this->resetDebugging();
        $this->assertSame('failed', $answer['state']);
        $this->assertNotSame('', $answer['message']);
        $this->assertStringNotContainsString('10.9.9.9', $answer['message']);
        $this->mock->errors = [];

        $this->pai()->create_open_quiz_attempt((int)$this->course->id, (int)$this->student->id);
        foreach (['ask', 'summary'] as $kind) {
            $answer = $this->start(['kind' => $kind, 'courseid' => $this->course->id, 'text' => 'What is the median?']);
            $this->assertSame('failed', $answer['state']);
        }
    }

    /**
     * People see the assistant only where they may use it.
     */
    public function test_access(): void {
        $other = $this->getDataGenerator()->create_course();
        $this->assertSame([(int)$this->course->id], mobile::start_course()['restrict']['courses']);
        $this->assertFalse(mobile::start_assistant()['disabled']);
        $ask = ['requestid' => self::ID, 'kind' => 'ask', 'text' => 'Hi'];
        $this->assertTrue($this->ws('local_privateai_mobile_start', $ask + ['courseid' => $other->id])['error']);
        $this->assertTrue($this->ws('local_privateai_mobile_start', ['kind' => 'delete'] + $ask)['error']);
        $this->assertTrue($this->ws('local_privateai_mobile_start', ['requestid' => 'short'] + $ask)['error']);
        $this->assertTrue($this->ws('local_privateai_mobile_start', ['kind' => 'summary'] + $ask)['error']);
        $this->assertTrue($this->ws('local_privateai_mobile_poll', ['requestid' => 'short'])['error']);

        context_settings::save_overrides(\context_course::instance($this->course->id), ['feature_studytools' => 0]);
        $page = mobile::course(['courseid' => $this->course->id]);
        $this->assertStringNotContainsString("send('flashcards')", $page['templates'][0]['html']);
        $study = ['kind' => 'summary', 'courseid' => $this->course->id] + $ask;
        $this->assertTrue($this->ws('local_privateai_mobile_start', $study)['error']);

        set_config('enabled', 0, 'local_privateai');
        $this->assertTrue(mobile::start_assistant()['disabled']);
        $this->assertTrue(mobile::start_course()['disabled']);
        set_config('enabled', 1, 'local_privateai');
        $this->setGuestUser();
        $this->assertTrue(mobile::start_assistant()['disabled']);
        $this->expectException(\moodle_exception::class);
        mobile::assistant();
    }

    /**
     * A page of a course needs a course the person can enter.
     */
    public function test_course_of_others(): void {
        $other = $this->getDataGenerator()->create_course();
        $this->expectException(\moodle_exception::class);
        mobile::course(['courseid' => $other->id]);
    }

    /**
     * The app gets everything it needs to know, and a pause hides the controls.
     */
    public function test_app_definition(): void {
        global $CFG;
        $addons = [];
        require($CFG->dirroot . '/local/privateai_mobile/db/mobile.php');
        foreach ($addons['local_privateai_mobile']['handlers'] as $handler) {
            $this->assertTrue(method_exists(mobile::class, $handler['method']));
            $this->assertTrue(method_exists(mobile::class, $handler['init']));
        }
        \local_privateai\local\policy::set(\local_privateai\local\policy::PAUSE, true, ['reason' => 'Maintenance']);
        $html = mobile::course(['courseid' => $this->course->id])['templates'][0]['html'];
        $this->assertStringNotContainsString("send('ask')", $html);
    }

    /**
     * The app runs the template as code, so a name chosen by a teacher and a message of an administrator must not be part of it.
     */
    public function test_texts_are_no_code(): void {
        $context = \context_course::instance((int)$this->course->id);
        \local_privateai\local\context_settings::save_overrides($context, ['assistantname' => 'Tutor {{1+1}}']);
        $page = mobile::course(['courseid' => (string)$this->course->id]);
        $this->assertSame('Tutor {{1+1}}', $page['otherdata']['name']);
        $this->assertStringNotContainsString('1+1', $page['templates'][0]['html']);
        $this->assertStringContainsString('{{ name }}', $page['templates'][0]['html']);
    }
}
