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

use local_privateai\external\improve_change;
use local_privateai\external\improve_try;
use local_privateai\external\report_answer;
use local_privateai\local\context_settings;
use local_privateai\local\evaluation;
use local_privateai\local\golden_set;
use local_privateai\local\improve;
use local_privateai\local\mock_engine;
use local_privateai\local\teacher_questions;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\improve::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\event\answer_improved::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\external\improve_try::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\external\improve_change::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\external\report_answer::class)]
/**
 * Weak answers are found, changes are tried without saving, and can be undone.
 *
 * @covers     \local_privateai\local\improve
 * @covers     \local_privateai\event\answer_improved
 * @covers     \local_privateai\external\improve_try
 * @covers     \local_privateai\external\improve_change
 * @covers     \local_privateai\external\report_answer
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class improve_test extends \advanced_testcase {
    use testcase_trait;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \context_course Its context. */
    private \context_course $context;

    /** @var int Its page. */
    private int $cmid;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var local\mock_backend AI server. */
    private local\mock_backend $mock;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock = $this->pai()->setup_mock();
        [$this->course, $cm] = $this->course_with_page();
        $this->cmid = (int)$cm->id;
        $this->context = \context_course::instance($this->course->id);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        (new indexer())->index_course($this->course);
        $this->setUser($this->teacher);
    }

    /**
     * Learners ask, and some report the answer.
     *
     * @param int $learners Number of learners.
     */
    private function conversations(int $learners): void {
        global $DB;
        for ($i = 1; $i <= $learners; $i++) {
            $user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
            foreach (['user' => 'Question ' . $i, 'assistant' => 'Wrong'] as $role => $content) {
                $DB->insert_record('local_privateai_messages', (object)['userid' => $user->id, 'courseid' => $this->course->id,
                    'role' => $role, 'content' => $content, 'timecreated' => time(),
                    'sources' => $i === 2 ? '[]' : '[{"index":1}]']);
            }
            $this->setUser($user);
            if ($i === 1) {
                $this->assertTrue(report_answer::execute((int)$this->course->id, ' Question 1 ')['reported']);
                $this->assertFalse(report_answer::execute((int)$this->course->id, 'Question 2')['reported']);
            }
        }
        $this->setUser($this->teacher);
    }

    /**
     * Questions of learners appear only in groups that are large enough, and weak model tests always.
     */
    public function test_questions(): void {
        global $DB;
        $this->conversations(2);
        $this->assertSame([], improve::questions($this->context));
        $this->conversations(1);
        $this->assertSame(['Question 1', 'Question 2'], array_column(improve::questions($this->context), 'question'));
        set_config('insightsquestiontext', 0, 'local_privateai');
        $this->assertSame([], improve::questions($this->context));

        golden_set::save((int)$this->course->id, 'What is the median?', $this->cmid);
        $run = evaluation::start((int)$this->course->id, evaluation::current());
        $DB->set_field(evaluation::TABLE, 'status', evaluation::DONE, ['id' => $run]);
        $DB->set_field(evaluation::RESULTS, 'scored', 1, ['runid' => $run]);
        $found = improve::questions($this->context);
        $this->assertSame(['What is the median?', $this->cmid], [$found[0]['question'], $found[0]['cmid']]);
        $this->assertStringContainsString('last model test', $found[0]['why']);
        $this->assertSame('What is the median?', improve::export($this->context, (int)$this->teacher->id)['tests'][0]['question']);
    }

    /**
     * A try reaches the model with the change, and leaves everything as it was.
     */
    public function test_try(): void {
        global $DB;
        $this->mock->answer = 'The median is the middle value [1].';
        $engine = new mock_engine();
        $engine->tasks = [improve::TASK];
        $engine->results[improve::TASK] = ['cause' => 'overlooked', 'evidence' => [['source' => 1, 'text' => 'It is the middle.']]];
        $this->mock->engine = $engine;
        $this->pai()->create_engine_connection();
        $courseid = (int)$this->course->id;
        $result = improve_try::execute($courseid, 'What is the median value of a list?', 0, '', '', true);
        $result = \core_external\external_api::clean_returnvalue(improve_try::execute_returns(), $result);
        $this->assertSame(['overlooked', ['It is the middle.']], [$result['cause'], $result['evidence']]);
        $this->assertStringContainsString('middle value', $result['answerhtml']);
        $page = static fn(array $result): array => preg_grep('/Lagemaße/', $result['sources']);
        $this->assertNotEmpty($page($result));

        $prompt = fn(): string => json_encode(end($this->mock->requests));
        improve_try::execute($courseid, 'What is the median value of a list?', 0, 'instructions', 'Speak like a pirate');
        $this->assertStringContainsString('Speak like a pirate', $prompt());
        $result = improve_try::execute($courseid, 'Who is Ada?', 0, 'answer', 'Ada is the tutor.');
        $this->assertStringContainsString('Ada is the tutor.', $prompt());
        $this->assertSame('Answered by your teacher: Who is Ada?', $result['sources'][0]);
        $this->assertSame([], context_settings::get_overrides((int)$this->context->id));
        $this->assertSame(0, $DB->count_records(teacher_questions::ANSWERS) + $DB->count_records(improve::TABLE));

        // A hidden activity is no source for learners.
        set_coursemodule_visible($this->cmid, 0);
        \course_modinfo::purge_course_cache($courseid);
        get_fast_modinfo(0, 0, true);
        $result = improve_try::execute($courseid, 'What is the median value of a list?');
        $this->assertEmpty($page($result));
        $this->expectExceptionMessage(get_string('improve:notallowed', 'local_privateai'));
        improve_try::execute($courseid, 'What is the median?', 0, 'model', evaluation::current());
    }

    /**
     * Changes are made and undone, but not when somebody changed the same again.
     */
    public function test_change_and_undo(): void {
        global $DB;
        $courseid = (int)$this->course->id;
        $changes = static fn(array $result): array => json_decode($result['changes'], true)['changes'];
        context_settings::save_overrides($this->context, ['instructions' => 'Old']);
        $events = $this->redirectEvents();
        $id = $changes(improve_change::execute($courseid, 0, 'Q', 'instructions', 'New'))[0]['id'];
        $this->assertSame('New', context_settings::get_overrides((int)$this->context->id)['instructions']);
        $second = $changes(improve_change::execute($courseid, 0, 'Q', 'instructions', 'Newer'))[0]['id'];
        try {
            improve::undo($this->context, (int)$this->teacher->id, $id);
            $this->fail('An exception was expected.');
        } catch (\moodle_exception $e) {
            $this->assertSame('improve:changedsince', $e->errorcode);
        }
        improve_change::execute($courseid, $second);
        $this->assertSame([], $changes(improve_change::execute($courseid, $id)));
        $this->assertSame('Old', context_settings::get_overrides((int)$this->context->id)['instructions']);
        $names = array_map('get_class', $events->get_events());
        $this->assertCount(4, array_keys($names, event\answer_improved::class, true));
        $events->close();

        $id = $changes(improve_change::execute($courseid, 0, 'Who is Ada?', 'answer', 'The tutor.'))[0]['id'];
        $answer = $DB->get_record(teacher_questions::ANSWERS, []);
        $this->assertEquals(['Who is Ada?', 'The tutor.', 1], [$answer->question, $answer->answer, $answer->shared]);
        improve_change::execute($courseid, $id);
        $this->assertSame(0, $DB->count_records(teacher_questions::ANSWERS));

        set_config('teacheroverride', 'features', 'local_privateai');
        $this->expectExceptionMessage(get_string('improve:notallowed', 'local_privateai'));
        improve_change::execute($courseid, 0, 'Q', 'instructions', 'New');
    }

    /**
     * Learners cannot use the page.
     */
    public function test_learners(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->expectException(\required_capability_exception::class);
        improve_try::execute((int)$this->course->id, 'What?');
    }
}
