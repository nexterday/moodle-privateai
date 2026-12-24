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
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_privateai_tune\local\pairs;
use tool_privateai_tune\local\runs;

/**
 * Privacy provider of the tuning studio.
 *
 * Examples belong to the course and hold no name of a learner. Who released them and who ordered a training is personal.
 *
 * @package    tool_privateai_tune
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
        $collection->add_database_table(pairs::TABLE, [
            'question' => 'privacy:pair:question',
            'answer' => 'privacy:pair:answer',
            'usermodified' => 'privacy:pair:usermodified',
            'timemodified' => 'privacy:pair:timemodified',
        ], 'privacy:pair');
        $collection->add_database_table(runs::TABLE, [
            'name' => 'privacy:run:name',
            'instruction' => 'privacy:run:instruction',
            'usermodified' => 'privacy:run:usermodified',
            'timecreated' => 'privacy:run:timecreated',
        ], 'privacy:run');
        $collection->add_external_location_link('engine', [
            'question' => 'privacy:pair:question',
            'answer' => 'privacy:pair:answer',
            'instruction' => 'privacy:run:instruction',
        ], 'privacy:engine');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        $list->add_from_sql(
            'SELECT c.id FROM {context} c JOIN {' . pairs::TABLE . '} p ON p.courseid = c.instanceid
              WHERE c.contextlevel = :level AND p.usermodified = :userid',
            ['level' => CONTEXT_COURSE, 'userid' => $userid]
        );
        if ($DB->record_exists(runs::TABLE, ['usermodified' => $userid])) {
            $list->add_system_context();
        }
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_course) {
            $sql = 'SELECT usermodified FROM {' . pairs::TABLE . '} WHERE usermodified > 0 AND courseid = :courseid';
            $userlist->add_from_sql('usermodified', $sql, ['courseid' => $context->instanceid]);
        } else if ($context instanceof \context_system) {
            $userlist->add_from_sql('usermodified', 'SELECT usermodified FROM {' . runs::TABLE . '} WHERE usermodified > 0', []);
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        $path = [get_string('pluginname', pairs::COMPONENT)];
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_course) {
                $pairs = $DB->get_records(pairs::TABLE, ['courseid' => $context->instanceid, 'usermodified' => $userid], 'id');
                writer::with_context($context)->export_data($path, (object)['examples' => array_values(array_map(
                    static fn(\stdClass $pair): array => ['question' => $pair->question, 'answer' => $pair->answer,
                        'time' => transform::datetime($pair->timemodified)],
                    $pairs
                ))]);
            } else if ($context instanceof \context_system) {
                $runs = $DB->get_records(runs::TABLE, ['usermodified' => $userid], 'id', 'id, name, instruction, timecreated');
                writer::with_context($context)->export_data($path, (object)['trainings' => array_values(array_map(
                    static fn(\stdClass $run): array => ['name' => $run->name, 'instruction' => (string)$run->instruction,
                        'time' => transform::datetime($run->timecreated)],
                    $runs
                ))]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        self::forget($context, null);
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
     * Forget who released an example or ordered a training. The examples themselves belong to the course.
     *
     * @param \context $context Context.
     * @param int[]|null $userids Users, null for everybody.
     */
    private static function forget(\context $context, ?array $userids): void {
        global $DB;
        [$table, $where] = match (true) {
            $context instanceof \context_course => [pairs::TABLE, ['courseid' => $context->instanceid]],
            $context instanceof \context_system => [runs::TABLE, []],
            default => ['', []],
        };
        if ($table === '' || $userids === []) {
            return;
        }
        foreach ($userids ?? [null] as $userid) {
            $DB->set_field($table, 'usermodified', 0, $where + ($userid === null ? [] : ['usermodified' => $userid]));
        }
    }
}
