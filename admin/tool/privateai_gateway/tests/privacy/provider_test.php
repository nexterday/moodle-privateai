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

namespace tool_privateai_gateway\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use tool_privateai_gateway\local\keys;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Privacy provider of the campus gateway.
 *
 * @covers     \tool_privateai_gateway\privacy\provider
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends provider_testcase {
    /**
     * Who changed a key is found, exported and forgotten. The key stays.
     */
    public function test_provider(): void {
        $this->resetAfterTest();
        $this->assertCount(2, provider::get_metadata(new collection(keys::COMPONENT))->get_collection());
        $context = \context_system::instance();
        $ids = [];
        $users = [];
        foreach (['Library', 'Research'] as $name) {
            $users[] = $user = $this->getDataGenerator()->create_user();
            $this->setUser($user);
            [$ids[]] = keys::save((object)['name' => $name]);
        }
        $this->assertSame([], provider::get_contexts_for_userid((int)get_admin()->id)->get_contextids());
        $this->assertEquals([$context->id], provider::get_contexts_for_userid((int)$users[0]->id)->get_contextids());
        $list = new userlist($context, keys::COMPONENT);
        provider::get_users_in_context($list);
        $this->assertCount(2, $list);

        provider::export_user_data(new approved_contextlist($users[0], keys::COMPONENT, [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', keys::COMPONENT)]);
        $this->assertSame(['Library'], array_column($data->keys, 'name'));

        provider::delete_data_for_user(new approved_contextlist($users[0], keys::COMPONENT, [$context->id]));
        $this->assertSame([0, (int)$users[1]->id], [(int)keys::get($ids[0])->usermodified, (int)keys::get($ids[1])->usermodified]);
        provider::delete_data_for_users(new approved_userlist($context, keys::COMPONENT, [(int)$users[1]->id]));
        $this->assertSame(0, (int)keys::get($ids[1])->usermodified);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertCount(2, keys::get_all());
    }
}
