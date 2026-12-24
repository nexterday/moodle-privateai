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

namespace tool_privateai_tune\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use tool_privateai_tune\local\pairs;
use tool_privateai_tune\local\runs;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Privacy provider of the tuning studio.
 *
 * @package    tool_privateai_tune
 * @category   test
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_privateai_tune\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * Who released and who ordered is found, exported and forgotten. Examples and trainings stay.
     */
    public function test_provider(): void {
        global $DB;
        $this->resetAfterTest();
        $this->assertCount(3, provider::get_metadata(new collection(pairs::COMPONENT))->get_collection());
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $context = \context_course::instance((int)$course->id);
        $system = \context_system::instance();
        $users = [$gen->create_user(), $gen->create_user()];
        foreach ($users as $i => $user) {
            $DB->insert_record(pairs::TABLE, (object)['courseid' => $course->id, 'question' => "Why $i?", 'answer' => 'So.',
                'usermodified' => $user->id]);
            $DB->insert_record(runs::TABLE, (object)['name' => "model$i", 'base' => 'small', 'courses' => '[]', 'status' => 'done',
                'usermodified' => $user->id]);
        }
        $this->assertEqualsCanonicalizing(
            [$context->id, $system->id],
            provider::get_contexts_for_userid((int)$users[0]->id)->get_contextids()
        );
        foreach ([$context, $system] as $place) {
            $list = new userlist($place, pairs::COMPONENT);
            provider::get_users_in_context($list);
            $this->assertCount(2, $list);
        }
        $approved = new approved_contextlist($users[0], pairs::COMPONENT, [$context->id, $system->id]);
        provider::export_user_data($approved);
        $path = [get_string('pluginname', pairs::COMPONENT)];
        $this->assertSame(['Why 0?'], array_column(writer::with_context($context)->get_data($path)->examples, 'question'));
        $this->assertSame(['model0'], array_column(writer::with_context($system)->get_data($path)->trainings, 'name'));

        $left = static fn(string $table): int => $DB->count_records_select($table, 'usermodified > 0');
        provider::delete_data_for_user($approved);
        $this->assertSame([1, 1], [$left(pairs::TABLE), $left(runs::TABLE)]);
        provider::delete_data_for_users(new approved_userlist($context, pairs::COMPONENT, [(int)$users[1]->id]));
        $this->assertSame([0, 1], [$left(pairs::TABLE), $left(runs::TABLE)]);
        provider::delete_data_for_all_users_in_context($system);
        $this->assertSame([0, 2, 2], [$left(runs::TABLE), $DB->count_records(pairs::TABLE), $DB->count_records(runs::TABLE)]);
    }
}
