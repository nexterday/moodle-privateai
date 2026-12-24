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

namespace tool_privateai_workflows\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\writer;
use tool_privateai_workflows\local\items;
use tool_privateai_workflows\local\recipe;
use tool_privateai_workflows\local\rules;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\privacy\provider::class)]
/**
 * Privacy requests of the workflow recipes.
 *
 * @covers     \tool_privateai_workflows\privacy\provider
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * A teacher with a recipe and a learner with a sheet.
     */
    public function test_provider(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $learner = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $rule = rules::switch_on((int)$course->id, recipe::get('sheet'), [], (int)$teacher->id);
        $item = ['ruleid' => $rule->id, 'itemkey' => 'x', 'userid' => $learner->id, 'label' => 'Corals', 'status' => items::DONE,
            'content' => json_encode(['html' => '<p>Sheet</p>']), 'doneby' => $teacher->id, 'timecreated' => time()];
        $DB->insert_record(items::TABLE, (object)$item);

        $collection = new \core_privacy\local\metadata\collection(recipe::COMPONENT);
        $this->assertCount(2, provider::get_metadata($collection)->get_collection());
        foreach ([$teacher, $learner] as $user) {
            $this->assertEquals([$context->id], provider::get_contexts_for_userid((int)$user->id)->get_contextids());
        }
        $list = new \core_privacy\local\request\userlist($context, recipe::COMPONENT);
        provider::get_users_in_context($list);
        $this->assertEqualsCanonicalizing([$teacher->id, $learner->id], $list->get_userids());

        $path = [get_string('recipes', recipe::COMPONENT)];
        $this->export_context_data_for_user((int)$learner->id, $context, recipe::COMPONENT);
        $data = writer::with_context($context)->get_data($path);
        $this->assertSame(['<p>Sheet</p>', 'learner'], [$data->drafts[0]['text'], $data->drafts[0]['you']]);
        writer::reset();
        $this->export_context_data_for_user((int)$teacher->id, $context, recipe::COMPONENT);
        $data = writer::with_context($context)->get_data($path);
        $this->assertSame(['', 1], [$data->drafts[0]['text'], count($data->recipes)]);

        provider::delete_data_for_user(new approved_contextlist($teacher, recipe::COMPONENT, [$context->id]));
        $this->assertSame([0, 0], array_map('intval', [$DB->get_field(rules::TABLE, 'active', []),
            $DB->get_field(items::TABLE, 'doneby', [])]));
        provider::delete_data_for_users(new approved_userlist($context, recipe::COMPONENT, [(int)$learner->id]));
        $this->assertSame(0, $DB->count_records(items::TABLE));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records(rules::TABLE));
    }
}
