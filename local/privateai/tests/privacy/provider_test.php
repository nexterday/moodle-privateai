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
}
