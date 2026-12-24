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

namespace tool_privateai_checkup\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_privateai_checkup\local\checkup;

/**
 * Privacy provider of the course check-up.
 *
 * Findings are about courses. Only who started a check-up and who dismissed a finding is personal.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var array<string, string> Tables with the field that names a person. */
    private const TABLES = [checkup::RUNS => 'userid', checkup::FINDINGS => 'dismissedby'];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(checkup::RUNS, [
            'userid' => 'privacy:run:userid',
            'timestarted' => 'privacy:run:timestarted',
        ], 'privacy:run');
        $collection->add_database_table(checkup::FINDINGS, [
            'dismissedby' => 'privacy:finding:dismissedby',
            'timedismissed' => 'privacy:finding:timedismissed',
        ], 'privacy:finding');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (self::TABLES as $table => $field) {
            $list->add_from_sql(
                "SELECT ctx.id FROM {context} ctx JOIN {{$table}} t ON t.courseid = ctx.instanceid
                  WHERE ctx.contextlevel = :level AND t.$field = :userid",
                ['level' => CONTEXT_COURSE, 'userid' => $userid]
            );
        }
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_course) {
            foreach (self::TABLES as $table => $field) {
                $sql = "SELECT $field FROM {{$table}} WHERE courseid = :courseid AND $field > 0";
                $userlist->add_from_sql($field, $sql, ['courseid' => $context->instanceid]);
            }
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_course) {
                continue;
            }
            $started = $DB->get_field(checkup::RUNS, 'timestarted', ['courseid' => $context->instanceid, 'userid' => $userid]);
            $dismissed = $DB->get_records(checkup::FINDINGS, ['courseid' => $context->instanceid, 'dismissedby' => $userid], 'id');
            writer::with_context($context)->export_data([get_string('checkup', checkup::COMPONENT)], (object)[
                'started' => $started ? transform::datetime($started) : '-',
                'dismissed' => array_values(array_map(static fn(\stdClass $finding): array => [
                    'kind' => get_string('type:' . $finding->type, checkup::COMPONENT),
                    'time' => transform::datetime($finding->timedismissed),
                ], $dismissed)),
            ]);
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_course) {
            foreach (self::TABLES as $table => $field) {
                $DB->set_field($table, $field, 0, ['courseid' => $context->instanceid]);
            }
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
     * Forget who did something. What was found stays, because it is about the course.
     *
     * @param \context $context Context.
     * @param int[] $userids Users.
     */
    private static function forget(\context $context, array $userids): void {
        global $DB;
        if (!$context instanceof \context_course || !$userids) {
            return;
        }
        [$sql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        foreach (self::TABLES as $table => $field) {
            $params['courseid'] = $context->instanceid;
            $DB->set_field_select($table, $field, 0, "courseid = :courseid AND $field $sql", $params);
        }
    }
}
