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

namespace tool_privateai_checkup\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\writer;
use tool_privateai_checkup\local\checkup;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\privacy\provider::class)]
/**
 * Who started a check-up and who dismissed something is exported and forgotten.
 *
 * @covers     \tool_privateai_checkup\privacy\provider
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Two teachers of one course.
     */
    public function test_provider(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('checklinks', 0, checkup::COMPONENT);
        $course = $this->getDataGenerator()->create_course(['numsections' => 2]);
        $context = \context_course::instance($course->id);
        $one = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $two = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $run = checkup::start($course, (int)$one->id, false);
        checkup::dismiss($context, (int)array_key_first(checkup::get_findings($run)), (int)$two->id, true);

        $collection = new \core_privacy\local\metadata\collection(checkup::COMPONENT);
        $this->assertCount(2, provider::get_metadata($collection)->get_collection());
        $this->assertEquals([$context->id], provider::get_contexts_for_userid((int)$one->id)->get_contextids());
        $list = new \core_privacy\local\request\userlist($context, checkup::COMPONENT);
        provider::get_users_in_context($list);
        $this->assertEqualsCanonicalizing([$one->id, $two->id], $list->get_userids());

        $this->export_context_data_for_user((int)$two->id, $context, checkup::COMPONENT);
        $data = writer::with_context($context)->get_data([get_string('checkup', checkup::COMPONENT)]);
        $this->assertSame('-', $data->started);
        $this->assertSame('Empty sections', $data->dismissed[0]['kind']);

        provider::delete_data_for_users(new approved_userlist($context, checkup::COMPONENT, [(int)$two->id]));
        $this->assertSame(0, $DB->count_records(checkup::FINDINGS, ['dismissedby' => $two->id]));
        // The finding stays dismissed.
        $this->assertSame(1, $DB->count_records_select(checkup::FINDINGS, 'timedismissed > 0'));
        provider::delete_data_for_user(new approved_contextlist($one, checkup::COMPONENT, [$context->id]));
        $this->assertSame(0, (int)checkup::get_run((int)$course->id)->userid);
        checkup::start($course, (int)$one->id, false);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame([], provider::get_contexts_for_userid((int)$one->id)->get_contextids());
    }
}
