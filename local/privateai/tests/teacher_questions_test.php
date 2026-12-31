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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

use local_privateai\local\context_settings;
use local_privateai\local\mock_engine;
use local_privateai\local\teacher_questions;
use local_privateai\local\teacher_questions_page;
use local_privateai\task\group_questions;

#[\PHPUnit\Framework\Attributes\CoversClass(teacher_questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(teacher_questions_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(source\answer_provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(group_questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\ask_teacher::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(form\teacher_answer_form::class)]
/**
 * Questions to the teacher, and answers that are used again.
 *
 * @covers     \local_privateai\local\teacher_questions
 * @covers     \local_privateai\local\teacher_questions_page
 * @covers     \local_privateai\source\answer_provider
 * @covers     \local_privateai\task\group_questions
 * @covers     \local_privateai\external\ask_teacher
 * @covers     \local_privateai\form\teacher_answer_form
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teacher_questions_test extends \advanced_testcase {
    use testcase_trait;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \context_course Its context. */
    private \context_course $context;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass First learner. */
    private \stdClass $james;

    /** @var \stdClass Second learner. */
    private \stdClass $emma;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $this->context = \context_course::instance($this->course->id);
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $this->james = $gen->create_and_enrol($this->course, 'student', ['firstname' => 'James', 'lastname' => 'Carter']);
        $this->emma = $gen->create_and_enrol($this->course, 'student', ['firstname' => 'Emma', 'lastname' => 'Jones']);
    }

    /**
     * Answer questions as the teacher.
     *
     * @param int[] $ids Questions.
     * @param int $audience Who can see it.
     * @param array $more More fields.
     * @return int Answer.
     */
    private function answer(array $ids, int $audience, array $more = []): int {
        return teacher_questions::answer($this->context, (int)$this->teacher->id, (object)($more + ['question' => 'When is it due?',
            'answer' => 'On **Friday**.', 'audience' => $audience, 'timeend' => 0]), $ids);
    }

    /**
     * Index the course and search as a user.
     *
     * @param \stdClass $user User.
     * @return string[] Labels of the answers found.
     */
    private function found(\stdClass $user): array {
        (new indexer())->index_course_level($this->course);
        $chunks = db_manager::get_store()->search(
            (new context_collector())->embed_query('When is it due?'),
            'When is it due?',
            [(int)$this->course->id],
            0,
            10
        );
        $seen = (new context_collector())->filter_visible($chunks, (int)$user->id);
        return array_values(array_map(
            fn($c) => $c->sourcelabel,
            array_filter($seen, fn($c) => $c->sourcetype === teacher_questions::SOURCE)
        ));
    }

    public function test_ask_and_answer_one(): void {
        global $DB;
        $sink = $this->redirectMessages();
        $this->setUser($this->james);
        $result = external\ask_teacher::execute((int)$this->course->id, ' When is <b>the report</b> due? ');
        $row = $DB->get_record(teacher_questions::TABLE, ['id' => $result['id']]);
        // Kept as typed, and escaped where it is shown.
        $this->assertSame('When is <b>the report</b> due?', $row->question);
        // Sent twice.
        $this->assertSame($result['id'], external\ask_teacher::execute((int)$this->course->id, $row->question)['id']);
        $emma = teacher_questions::ask($this->context, (int)$this->emma->id, 'Is there a second try?');
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages, 'One message, although two questions wait');
        $this->assertSame((int)$this->teacher->id, (int)$messages[0]->useridto);
        $this->assertStringNotContainsString('James', $messages[0]->subject . $messages[0]->fullmessage);
        $sink->clear();

        $this->answer([$result['id']], teacher_questions::ASKERS, ['question' => null, 'timeend' => null]);
        $this->assertSame([(int)$this->james->id], array_map('intval', array_column($sink->get_messages(), 'useridto')));
        $this->assertSame([$emma], array_keys(teacher_questions::open($this->context, (int)$this->teacher->id)));
        $this->assertSame([], teacher_questions::visible((int)$this->course->id, (int)$this->emma->id));
        $this->assertSame([], $this->found($this->james));
        $page = teacher_questions_page::learner($this->context, (int)$this->james->id);
        $this->assertStringContainsString('<strong>Friday</strong>', $page['questions'][0]['answer']);
        $this->assertFalse($page['hasanswers']);
        $this->assertSame('', teacher_questions_page::learner($this->context, (int)$this->emma->id)['questions'][0]['answer']);
        $this->expectExceptionMessage(get_string('error:alreadyanswered', 'local_privateai'));
        $this->answer([$result['id']], teacher_questions::COURSE);
    }

    public function test_shared_answer_is_found_until_withdrawn(): void {
        global $DB;
        $id = $this->answer([teacher_questions::ask($this->context, (int)$this->james->id, 'When is it due, asks James?')], -1);
        $label = get_string('asked:sourcelabel', 'local_privateai', 'When is it due?');
        $this->assertSame([$label], $this->found($this->emma));
        $this->assertCount(1, teacher_questions_page::learner($this->context, (int)$this->emma->id)['answers']);
        // Its day has passed, though the index still holds it.
        $DB->set_field(teacher_questions::ANSWERS, 'timeend', time() - 1, ['id' => $id]);
        $this->assertSame([], teacher_questions::visible((int)$this->course->id, (int)$this->emma->id));
        $this->assertSame(1, teacher_questions::remove_ended());
        $this->assertSame(0, teacher_questions::remove_ended());
        $DB->set_field(teacher_questions::ANSWERS, 'timeend', 0, ['id' => $id]);
        $this->assertSame([$label], $this->found($this->emma));
        // Switched off in the course.
        context_settings::save_overrides($this->context, ['feature_askteacher' => 0]);
        $this->assertSame([], $this->found($this->emma));
        context_settings::save_overrides($this->context, ['feature_askteacher' => 1]);

        teacher_questions::withdraw($this->context, (int)$this->teacher->id, $id);
        $this->assertSame(0, $DB->count_records('local_privateai_chunks', ['sourcetype' => teacher_questions::SOURCE]));
        $this->assertSame([], $this->found($this->emma));
        $this->assertNotSame('', teacher_questions_page::learner($this->context, (int)$this->james->id)['questions'][0]['answer']);
    }

    public function test_separate_groups(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $this->course->id]);
        rebuild_course_cache((int)$this->course->id, true);
        $this->course = get_course($this->course->id, false);
        $group = $gen->create_group(['courseid' => $this->course->id, 'name' => 'Lab A']);
        $assistant = $gen->create_and_enrol($this->course, 'teacher');
        foreach ([$assistant, $this->james] as $user) {
            groups_add_member($group, $user);
        }
        $james = teacher_questions::ask($this->context, (int)$this->james->id, 'When is it due?');
        $emma = teacher_questions::ask($this->context, (int)$this->emma->id, 'When is it due?');
        // Everybody is in a group that is only for messages.
        $chat = $gen->create_group(['courseid' => $this->course->id, 'name' => 'Chat', 'participation' => 0]);
        foreach ([$assistant, $this->james, $this->emma] as $user) {
            groups_add_member($chat, $user);
        }
        $this->assertSame([$james], array_keys(teacher_questions::open($this->context, (int)$assistant->id)));
        $this->assertSame([0, (int)$group->id], array_keys(teacher_questions::audiences($this->context, (int)$assistant->id)));
        $this->assertSame(0, teacher_questions::close($this->context, (int)$assistant->id, [$emma]));

        $data = (object)['question' => 'When is it due?', 'answer' => 'Monday.', 'audience' => (int)$group->id, 'timeend' => 0];
        teacher_questions::answer($this->context, (int)$assistant->id, $data, [$james, $emma]);
        $this->assertSame('open', $DB->get_field(teacher_questions::TABLE, 'status', ['id' => $emma]));
        $this->assertCount(1, $this->found($this->james));
        $this->assertSame([], $this->found($this->emma));
        $this->assertCount(1, $this->found($this->teacher));

        $course = $this->answer([$emma], teacher_questions::COURSE);
        $this->expectExceptionMessage(get_string('error:notyouranswer', 'local_privateai'));
        teacher_questions::withdraw($this->context, (int)$assistant->id, $course);
    }

    public function test_an_audience_outside_the_own_groups_is_refused(): void {
        $id = teacher_questions::ask($this->context, (int)$this->james->id, 'When is it due?');
        $this->expectException(\invalid_parameter_exception::class);
        $this->answer([$id], 987654);
    }

    public function test_limits(): void {
        for ($i = 0; $i < teacher_questions::MAX_OPEN; $i++) {
            teacher_questions::ask($this->context, (int)$this->james->id, "Question $i?");
        }
        $this->assertFalse(teacher_questions::can_ask($this->context, (int)$this->teacher->id));
        $this->expectExceptionMessage(get_string('error:toomanyasked', 'local_privateai', teacher_questions::MAX_OPEN));
        teacher_questions::ask($this->context, (int)$this->james->id, 'One more?');
    }

    public function test_similar_questions_are_shown_together(): void {
        global $DB;
        $ids = [];
        foreach ([$this->james, $this->emma, $this->james] as $i => $user) {
            $ids[] = teacher_questions::ask($this->context, (int)$user->id, "Question $i?");
        }
        $page = fn(): array => teacher_questions_page::teacher($this->context, (int)$this->teacher->id);
        $list = fn(): array => array_column($page()['open'], 'ids');
        $task = new group_questions();
        $task->set_custom_data(['courseid' => $this->course->id]);
        // Without an engine they are listed one by one.
        $task->execute();
        $this->assertSame(array_map('strval', $ids), $list());

        $mock = $this->pai()->setup_mock();
        $mock->engine = new mock_engine();
        $mock->engine->tasks = [group_questions::TASK];
        $mock->engine->results = [group_questions::TASK => ['groups' => [[1, 3], [2], 'nonsense', [99]]]];
        $this->pai()->create_engine_connection();
        $task->execute();
        $this->assertSame(["{$ids[0]},{$ids[2]}", (string)$ids[1]], $list());
        // The first one is answered, the other one stays.
        $this->answer([$ids[0]], teacher_questions::ASKERS);
        $this->assertSame([(string)$ids[1], (string)$ids[2]], $list());
        $this->assertSame(1, $DB->count_records(teacher_questions::TABLE, ['status' => 'answered']));
    }

    public function test_form_asks_before_a_name_is_shared(): void {
        $this->setUser($this->teacher);
        $id = teacher_questions::ask($this->context, (int)$this->james->id, 'When is it due?');
        $form = teacher_questions_page::form($this->context, (int)$this->teacher->id, [$id], 0);
        $data = ['answer' => 'JAMES, on Friday.', 'question' => 'When?', "use$id" => 1, 'audience' => teacher_questions::COURSE];
        $this->assertSame(['namesok'], array_keys($form->validation($data, [])));
        $this->assertSame([], $form->validation(['namesok' => 1] + $data, []));
        $this->assertSame([], $form->validation(['answer' => 'See the Jamestown page.'] + $data, []));
        $this->assertSame([], $form->validation(['audience' => teacher_questions::ASKERS] + $data, []));
        $this->assertSame(["use$id", 'timeend'], array_keys($form->validation(['answer' => 'Yes.', "use$id" => 0, 'timeend' => 5]
            + $data, [])));
        teacher_questions::close($this->context, (int)$this->teacher->id, [$id]);
        $this->assertNull(teacher_questions_page::form($this->context, (int)$this->teacher->id, [$id], 0));
    }

    public function test_deleted_learner(): void {
        global $DB;
        // Our observers wait for the end of a transaction, and databases with rollback put one around each test.
        $this->preventResetByRollback();
        $james = teacher_questions::ask($this->context, (int)$this->james->id, 'When is it due?');
        $emma = teacher_questions::ask($this->context, (int)$this->emma->id, 'Only for me?');
        $shared = $this->answer([$james], teacher_questions::COURSE);
        $this->answer([$emma], teacher_questions::ASKERS);
        delete_user($this->james);
        delete_user($this->emma);
        $this->assertSame(0, $DB->count_records(teacher_questions::TABLE));
        $this->assertSame([$shared], array_map('intval', $DB->get_fieldset_select(teacher_questions::ANSWERS, 'id', '1 = 1')));
    }
}
