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
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_privateai_gateway\local\keys;

/**
 * Privacy provider of the campus gateway.
 *
 * Requests name a program and never a person, and their texts are not stored. Only who changed a key last is personal.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(keys::TABLE, [
            'name' => 'privacy:key:name',
            'usermodified' => 'privacy:key:usermodified',
            'timemodified' => 'privacy:key:timemodified',
        ], 'privacy:key');
        $collection->add_plugintype_link('local', [], 'privacy:local_privateai');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        if ($DB->record_exists(keys::TABLE, ['usermodified' => $userid])) {
            $list->add_system_context();
        }
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        if ($userlist->get_context() instanceof \context_system) {
            $sql = 'SELECT usermodified FROM {' . keys::TABLE . '} WHERE usermodified > 0';
            $userlist->add_from_sql('usermodified', $sql, []);
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_system) {
                $where = ['usermodified' => (int)$contextlist->get_user()->id];
                $keys = $DB->get_records(keys::TABLE, $where, 'id', 'id, name, timemodified');
                writer::with_context($context)->export_data([get_string('pluginname', keys::COMPONENT)], (object)[
                    'keys' => array_values(array_map(static fn(\stdClass $key): array => [
                        'name' => format_string($key->name),
                        'time' => transform::datetime($key->timemodified),
                    ], $keys)),
                ]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_system) {
            $DB->set_field(keys::TABLE, 'usermodified', 0);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            self::forget($context, [(int)$contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::forget($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Forget who changed a key. The key itself belongs to the institution.
     *
     * @param \context $context Context.
     * @param int[] $userids Users.
     */
    private static function forget(\context $context, array $userids): void {
        global $DB;
        if ($context instanceof \context_system && $userids) {
            [$sql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $DB->set_field_select(keys::TABLE, 'usermodified', 0, "usermodified $sql", $params);
        }
    }
}
