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

namespace local_privateai\privacy;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testcase_trait.php');

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_privateai\local\teacher_questions;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Privacy provider.
 *
 * @covers     \local_privateai\privacy\provider
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends provider_testcase {
    use \local_privateai\testcase_trait;

    /**
     * Contexts, export and deletion of conversations and private passages.
     */
    public function test_export_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , , $student] = $this->course_with_page();
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $coursectx = \context_course::instance($course->id);
        $this->pai()->create_message(['userid' => $student->id, 'courseid' => $course->id, 'content' => 'Was ist der Median?']);
        $this->pai()->create_message(['userid' => $other->id, 'courseid' => $course->id]);
        $this->pai()->create_chunk(['courseid' => $course->id, 'userid' => $student->id, 'isprivate' => 1,
            'sourcetype' => 'grades', 'chunktext' => 'Your grade is 7.']);
        foreach ([$student, $other] as $user) {
            $DB->insert_record('local_privateai_traces', (object)['traceid' => md5((string)$user->id),
                'component' => 'local_privateai', 'purpose' => 'chat', 'userid' => $user->id, 'contextid' => $coursectx->id,
                'status' => 'ok', 'spans' => '[{"stage":"infer","ms":12}]', 'timecreated' => time()]);
        }

        $contextlist = provider::get_contexts_for_userid((int)$student->id);
        $this->assertContains((int)$coursectx->id, array_map('intval', $contextlist->get_contextids()));

        $userlist = new userlist($coursectx, 'local_privateai');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([(int)$student->id, (int)$other->id], array_map('intval', $userlist->get_userids()));

        $this->export_context_data_for_user((int)$student->id, $coursectx, 'local_privateai');
        $this->assertTrue(writer::with_context($coursectx)->has_any_data());
        $traces = writer::with_context($coursectx)->get_data([get_string('pluginname', 'local_privateai'),
            get_string('privacy:traces', 'local_privateai')]);
        $this->assertCount(1, $traces->traces);
        $this->assertSame('infer', $traces->traces[0]['stages'][0]['stage']);

        provider::delete_data_for_user(new approved_contextlist($student, 'local_privateai', [$coursectx->id]));
        $this->assertSame(0, $DB->count_records('local_privateai_messages', ['userid' => $student->id]));
        $this->assertSame(0, $DB->count_records('local_privateai_chunks', ['userid' => $student->id]));
        $this->assertSame(0, $DB->count_records('local_privateai_traces', ['userid' => $student->id]));
        $this->assertSame(1, $DB->count_records('local_privateai_traces', ['userid' => $other->id]));
        $this->assertSame(1, $DB->count_records('local_privateai_messages', ['userid' => $other->id]));

        provider::delete_data_for_users(new approved_userlist($coursectx, 'local_privateai', [(int)$other->id]));
        $this->assertSame(0, $DB->count_records('local_privateai_messages', ['userid' => $other->id]));
        $this->assertSame(0, $DB->count_records('local_privateai_traces', ['userid' => $other->id]));

        $this->pai()->create_message(['userid' => $other->id, 'courseid' => $course->id]);
        provider::delete_data_for_all_users_in_context($coursectx);
        $this->assertSame(0, $DB->count_records('local_privateai_messages', ['courseid' => $course->id]));
    }

    /**
     * Requests that belong to no page are found, exported and deleted with the person. The search index is asked as well.
     */
    public function test_requests_without_a_page(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , , $student] = $this->course_with_page();
        $DB->insert_record('local_privateai_traces', (object)['traceid' => 'x', 'component' => 'local_privateai',
            'purpose' => 'chat', 'userid' => $student->id, 'contextid' => 0, 'status' => 'ok', 'spans' => '[]',
            'timecreated' => time()]);
        $store = new class ((int)$course->id, (int)$student->id) extends \local_privateai\store\moodle_store {
            /**
             * Store with one passage that is not in this database.
             *
             * @param int $courseid Course.
             * @param int $userid Person.
             */
            public function __construct(
                /** @var int Course. */
                private readonly int $courseid,
                /** @var int Person. */
                private readonly int $userid
            ) {
                parent::__construct();
            }

            #[\Override]
            public function get_user_chunks(int $userid): array {
                return $userid === $this->userid ? [(object)['courseid' => $this->courseid]] : [];
            }

            #[\Override]
            public function get_linked_users(int $courseid): array {
                return $courseid === $this->courseid ? [$this->userid] : [];
            }
        };
        \local_privateai\db_manager::set_store($store);
        $own = \context_user::instance($student->id);
        $coursectx = \context_course::instance($course->id);
        $contexts = array_map('intval', provider::get_contexts_for_userid((int)$student->id)->get_contextids());
        $this->assertEqualsCanonicalizing([(int)$own->id, (int)$coursectx->id], $contexts);
        foreach ([$own, $coursectx] as $context) {
            $userlist = new userlist($context, 'local_privateai');
            provider::get_users_in_context($userlist);
            $this->assertSame([(int)$student->id], array_map('intval', $userlist->get_userids()));
        }
        $this->export_context_data_for_user((int)$student->id, $own, 'local_privateai');
        $this->assertTrue(writer::with_context($own)->has_any_data());
        provider::delete_data_for_user(new approved_contextlist($student, 'local_privateai', [$own->id]));
        $this->assertSame(0, $DB->count_records('local_privateai_traces'));
        \local_privateai\db_manager::set_store(null);
    }

    /**
     * Model downloads belong to the site. Deleting a person's data keeps the operation without its name.
     */
    public function test_model_operations(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $system = \context_system::instance();
        $admins = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        foreach ($admins as $i => $admin) {
            $this->setUser($admin);
            \local_privateai\local\model_manager::pull('model' . $i);
        }
        $this->assertSame([(int)$system->id], array_map('intval', provider::get_contexts_for_userid((int)$admins[0]->id)
            ->get_contextids()));
        $userlist = new userlist($system, 'local_privateai');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing(array_column($admins, 'id'), $userlist->get_userids());
        $this->export_context_data_for_user((int)$admins[0]->id, $system, 'local_privateai');
        $data = writer::with_context($system)->get_data([get_string('pluginname', 'local_privateai'),
            get_string('privacy:modelops', 'local_privateai')]);
        $this->assertSame(['model0'], array_column($data->modelops, 'model'));

        provider::delete_data_for_user(new approved_contextlist($admins[0], 'local_privateai', [$system->id]));
        $this->assertSame([0, (int)$admins[1]->id], array_map('intval', array_values($DB->get_records_menu(
            'local_privateai_modelops',
            null,
            'id',
            'id, userid'
        ))));
        provider::delete_data_for_all_users_in_context($system);
        $this->assertSame(2, $DB->count_records('local_privateai_modelops', ['userid' => 0]));
    }

    /**
     * Course plans belong to one teacher and are exported and deleted with their syllabus.
     */
    public function test_course_plans(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , $teacher] = $this->course_with_page();
        $context = \context_course::instance($course->id);
        $other = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        foreach ([$teacher, $other] as $user) {
            $this->setUser($user);
            $id = \local_privateai\local\course_plan::start($context, 'Weather', 'Water and wind.');
        }
        $userlist = new userlist($context, 'local_privateai');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$teacher->id, $other->id], $userlist->get_userids());
        $this->assertContains((int)$context->id, array_map('intval', provider::get_contexts_for_userid((int)$other->id)
            ->get_contextids()));
        $this->export_context_data_for_user((int)$other->id, $context, 'local_privateai');
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'local_privateai'),
            get_string('builder:plans', 'local_privateai'), "Weather ($id)"]);
        $this->assertSame('Water and wind.', $data->syllabus);

        provider::delete_data_for_user(new approved_contextlist($other, 'local_privateai', [$context->id]));
        $this->assertSame([(int)$teacher->id], array_map('intval', $DB->get_fieldset('local_privateai_plans', 'userid')));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records('local_privateai_plans'));
    }

    /**
     * Test questions and test runs belong to the course. Deleting a person's data keeps them without the name.
     */
    public function test_evaluation(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, , $teacher] = $this->course_with_page();
        $context = \context_course::instance($course->id);
        $admin = $this->getDataGenerator()->create_user();
        $this->setUser($teacher);
        \local_privateai\local\golden_set::save((int)$course->id, 'What is the median?');
        $DB->insert_record('local_privateai_evalruns', (object)['courseid' => $course->id, 'connectionid' => 0,
            'model' => 'mock-chat', 'sethash' => sha1(''), 'userid' => $admin->id, 'timecreated' => time(),
            'timemodified' => time()]);

        $userlist = new userlist($context, 'local_privateai');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([(int)$teacher->id, (int)$admin->id], array_map('intval', $userlist->get_userids()));
        $path = [get_string('pluginname', 'local_privateai'), get_string('privacy:evaluation', 'local_privateai')];
        foreach ([[$teacher, 'questions', 'question', 'What is the median?'], [$admin, 'runs', 'model', 'mock-chat']] as $case) {
            [$user, $list, $field, $expected] = $case;
            $contexts = array_map('intval', provider::get_contexts_for_userid((int)$user->id)->get_contextids());
            $this->assertContains((int)$context->id, $contexts);
            writer::reset();
            $this->export_context_data_for_user((int)$user->id, $context, 'local_privateai');
            $this->assertSame([$expected], array_column(writer::with_context($context)->get_data($path)->$list, $field));
        }

        provider::delete_data_for_user(new approved_contextlist($teacher, 'local_privateai', [$context->id]));
        $this->assertSame(1, $DB->count_records('local_privateai_evalq', ['usermodified' => 0]));
        $this->assertSame(1, $DB->count_records('local_privateai_evalruns', ['userid' => $admin->id]));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(1, $DB->count_records('local_privateai_evalruns', ['userid' => 0]));
    }

    /**
     * Questions to the teacher belong to the learner. Shared answers belong to the course and lose the name of the teacher.
     */
    public function test_teacher_questions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , $teacher, $student] = $this->course_with_page();
        $context = \context_course::instance($course->id);
        $id = teacher_questions::ask($context, (int)$student->id, 'When is it due?');
        teacher_questions::answer($context, (int)$teacher->id, (object)['question' => 'When?', 'answer' => 'On Friday.',
            'audience' => teacher_questions::COURSE, 'timeend' => 0], [$id]);

        $userlist = new userlist($context, 'local_privateai');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([(int)$teacher->id, (int)$student->id], array_map('intval', $userlist->get_userids()));
        $path = [get_string('pluginname', 'local_privateai'), get_string('asked:title', 'local_privateai')];
        foreach ([[$student, 'asked', 'When is it due?'], [$teacher, 'answered', 'When?']] as [$user, $list, $question]) {
            $contexts = array_map('intval', provider::get_contexts_for_userid((int)$user->id)->get_contextids());
            $this->assertContains((int)$context->id, $contexts);
            writer::reset();
            $this->export_context_data_for_user((int)$user->id, $context, 'local_privateai');
            $rows = writer::with_context($context)->get_data($path)->$list;
            $this->assertSame([[$question, 'On Friday.']], array_map(fn($r) => [$r['question'], $r['answer']], $rows));
        }

        provider::delete_data_for_user(new approved_contextlist($teacher, 'local_privateai', [$context->id]));
        $this->assertSame(1, $DB->count_records(teacher_questions::ANSWERS, ['usermodified' => 0]));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records(teacher_questions::TABLE));
        $this->assertSame(1, $DB->count_records(teacher_questions::ANSWERS));
    }

    /**
     * Approved papers belong to the course. Deleting a person's data keeps them without the name.
     */
    public function test_papers(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , $teacher] = $this->course_with_page();
        $context = \context_course::instance($course->id);
        $this->pai()->import_library($this->pai()->create_library());
        $this->setUser($teacher);
        $paperid = (int)array_key_first(\local_privateai\library\papers::search((int)$course->id, 'reservoir', false)['papers']);
        \local_privateai\library\papers::approve((int)$course->id, $paperid);

        $userlist = new userlist($context, 'local_privateai');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$teacher->id], $userlist->get_userids());
        $this->assertEquals([$context->id], provider::get_contexts_for_userid((int)$teacher->id)->get_contextids());
        $this->export_context_data_for_user((int)$teacher->id, $context, 'local_privateai');
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'local_privateai'),
            get_string('library:title', 'local_privateai')]);
        $this->assertStringContainsString('reservoir', $data->papers[0]['title']);

        provider::delete_data_for_user(new approved_contextlist($teacher, 'local_privateai', [$context->id]));
        $this->assertEquals(0, $DB->get_field('local_privateai_paperuse', 'usermodified', ['courseid' => $course->id]));
    }

    /**
     * Somebody leaves the university: after their data is deleted, no table of the plugin names them any more, and the
     * rows of a colleague are as they were. The list comes from the database file, so a new table is part of the test.
     */
    public function test_nothing_names_a_person_who_left(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        [$course, , $teacher] = $this->course_with_page();
        $colleague = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $file = new \xmldb_file($CFG->dirroot . '/local/privateai/db/install.xml');
        $this->assertTrue($file->loadXMLStructure());
        $people = [];
        foreach ($file->getStructure()->getTables() as $table) {
            foreach ($table->getFields() as $field) {
                if (in_array($field->getName(), ['userid', 'usermodified'], true)) {
                    $people[$table->getName()] = $field->getName();
                    $this->fill($table, $field->getName(), $course, $teacher);
                    $this->fill($table, $field->getName(), $course, $colleague);
                }
            }
        }
        $this->assertGreaterThan(10, count($people));
        $rows = fn(\stdClass $user): array => array_map(
            fn(string $table, string $field): int => $DB->count_records($table, [$field => $user->id]),
            array_combine(array_keys($people), array_keys($people)),
            $people
        );
        $before = $rows($colleague);

        $contexts = provider::get_contexts_for_userid((int)$teacher->id)->get_contextids();
        $approved = new approved_contextlist($teacher, 'local_privateai', $contexts);
        provider::export_user_data($approved);
        provider::delete_data_for_user($approved);
        $left = [];
        foreach ($people as $table => $field) {
            if ($DB->record_exists($table, [$field => $teacher->id])) {
                $left[] = $table;
            }
        }
        $this->assertSame([], $left, 'Tables that still name the person');
        $this->assertSame($before, $rows($colleague));

        // The same when a course, or the whole site, is cleaned up by context.
        foreach (provider::get_contexts_for_userid((int)$colleague->id) as $context) {
            $userlist = new userlist($context, 'local_privateai');
            provider::get_users_in_context($userlist);
            $this->assertContains((int)$colleague->id, array_map('intval', $userlist->get_userids()));
            provider::delete_data_for_users(new approved_userlist($context, 'local_privateai', [(int)$colleague->id]));
        }
        $this->assertSame(0, array_sum($rows($colleague)));
    }

    /**
     * Put one row about somebody into a table.
     *
     * @param \xmldb_table $table Table.
     * @param string $person Field that names the person.
     * @param \stdClass $course Course.
     * @param \stdClass $user Person.
     */
    private function fill(\xmldb_table $table, string $person, \stdClass $course, \stdClass $user): void {
        global $DB;
        $row = [];
        foreach ($table->getFields() as $field) {
            $name = $field->getName();
            $unique = $name === 'traceid' ? md5((string)$user->id) : null;
            $row[$name] = match (true) {
                $name === $person => $user->id,
                $name === 'courseid' => $course->id,
                // Settings exist once per place, so the colleague changed those of their own activity.
                $name === 'contextid' => $table->getName() === 'local_privateai_ctxcfg'
                    ? \context_module::instance(
                        $this->getDataGenerator()->create_module('label', ['course' => $course->id])->cmid
                    )->id
                    : \context_course::instance($course->id)->id,
                $name === 'paperid' => $user->id,
                $unique !== null => $unique,
                !$field->getNotNull() || $field->getDefault() !== null => null,
                in_array($field->getType(), [XMLDB_TYPE_INTEGER, XMLDB_TYPE_NUMBER, XMLDB_TYPE_FLOAT], true) => 1,
                default => '[]',
            };
        }
        unset($row['id']);
        $DB->insert_record($table->getName(), (object)array_filter($row, fn($value): bool => $value !== null));
    }
}
