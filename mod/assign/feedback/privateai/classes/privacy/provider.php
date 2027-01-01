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

namespace assignfeedback_privateai\privacy;

use assignfeedback_privateai\local\ai_log;
use assignfeedback_privateai\local\drafts;
use assignfeedback_privateai\local\hints;
use assignfeedback_privateai\local\requests;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider.
 *
 * Works on its own and not through the assignment, which asks its feedback plugins about graded learners only. Drafts and what
 * learners say about AI exist before there is a grade.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var array[] Columns with users by table. */
    private const USERS = [
        drafts::TABLE => ['userid', 'draftedby', 'approvedby'],
        requests::TABLE => ['userid', 'requestedby'],
        ai_log::TABLE => ['userid'],
        hints::TABLE => ['userid'],
    ];

    /** @var string Members of the team a draft is for. */
    private const TEAM = 'JOIN {assign_submission} s ON s.id = t.submission JOIN {groups_members} gm ON gm.groupid = s.groupid';

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(drafts::TABLE, [
            'userid' => 'privacy:metadata:learner',
            'draft' => 'privacy:metadata:drafts:draft',
            'evidence' => 'privacy:metadata:drafts:evidence',
            'suggestedlevel' => 'privacy:metadata:drafts:suggestedlevel',
            'suggestedscore' => 'privacy:metadata:drafts:suggestedscore',
            'status' => 'privacy:metadata:drafts:status',
            'draftedby' => 'privacy:metadata:drafts:draftedby',
            'approvedby' => 'privacy:metadata:drafts:approvedby',
            'timeapproved' => 'privacy:metadata:drafts:timeapproved',
            'timemodified' => 'privacy:metadata:drafts:timemodified',
        ], 'privacy:metadata:drafts');
        $collection->add_database_table(requests::TABLE, [
            'userid' => 'privacy:metadata:learner',
            'requestedby' => 'privacy:metadata:reqs:requestedby',
            'status' => 'privacy:metadata:reqs:status',
            'timecreated' => 'privacy:metadata:reqs:timecreated',
        ], 'privacy:metadata:reqs');
        $collection->add_database_table(ai_log::TABLE, [
            'userid' => 'privacy:metadata:learner',
            'tool' => 'privacy:metadata:log:tool',
            'purpose' => 'privacy:metadata:log:purpose',
            'note' => 'privacy:metadata:log:note',
            'timecreated' => 'privacy:metadata:log:timecreated',
        ], 'privacy:metadata:log');
        $collection->add_database_table(hints::TABLE, [
            'userid' => 'privacy:metadata:learner',
            'content' => 'privacy:metadata:hints:content',
            'marks' => 'privacy:metadata:hints:marks',
            'shared' => 'privacy:metadata:hints:shared',
            'timecreated' => 'privacy:metadata:hints:timecreated',
        ], 'privacy:metadata:hints');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:message');
        $collection->add_plugintype_link('local', [], 'privacy:metadata:hub');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (self::USERS as $table => $columns) {
            foreach ($columns as $column) {
                $list->add_from_sql(
                    "SELECT ctx.id
                       FROM {context} ctx
                       JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                       JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
                       JOIN {{$table}} t ON t.assignment = cm.instance
                      WHERE t.$column = :userid",
                    ['level' => CONTEXT_MODULE, 'userid' => $userid]
                );
            }
        }
        // The draft for a team names nobody.
        $list->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
               JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
               JOIN {" . drafts::TABLE . "} t ON t.assignment = cm.instance AND t.userid = 0
               JOIN {assign_submission} s ON s.id = t.submission
               JOIN {groups_members} gm ON gm.groupid = s.groupid
              WHERE gm.userid = :userid",
            ['level' => CONTEXT_MODULE, 'userid' => $userid]
        );
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $assignmentid = self::assignment($userlist->get_context());
        foreach ($assignmentid ? self::USERS : [] as $table => $columns) {
            foreach ($columns as $column) {
                $userlist->add_from_sql(
                    $column,
                    "SELECT $column FROM {{$table}} WHERE assignment = :id AND $column > 0",
                    ['id' => $assignmentid]
                );
            }
        }
        if ($assignmentid) {
            $userlist->add_from_sql('userid', 'SELECT gm.userid FROM {' . drafts::TABLE . '} t ' . self::TEAM
                . ' WHERE t.assignment = :id AND t.userid = 0', ['id' => $assignmentid]);
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $assignmentid = self::assignment($context);
            if (!$assignmentid) {
                continue;
            }
            $data = [];
            $released = self::is_released($context, $assignmentid, $userid);
            $teams = $DB->get_records_sql(
                'SELECT t.* FROM {' . drafts::TABLE . '} t ' . self::TEAM
                    . ' WHERE t.assignment = :id AND t.userid = 0 AND gm.userid = :userid ORDER BY t.id',
                ['id' => $assignmentid, 'userid' => $userid]
            );
            foreach ($teams as $record) {
                $record->userid = $userid;
                $data[drafts::TABLE][] = self::export_record($record, $userid, $released);
            }
            foreach (self::USERS as $table => $columns) {
                $where = implode(' OR ', array_map(static fn(string $c): string => "$c = :$c", $columns));
                $records = $DB->get_records_select(
                    $table,
                    "assignment = :assignment AND ($where)",
                    ['assignment' => $assignmentid] + array_fill_keys($columns, $userid),
                    'id'
                );
                foreach ($records as $record) {
                    $data[$table][] = self::export_record($record, $userid, $released || $table !== drafts::TABLE);
                }
            }
            if ($data) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'assignfeedback_privateai')],
                    (object)[
                        'drafts' => $data[drafts::TABLE] ?? [],
                        'requests' => $data[requests::TABLE] ?? [],
                        'log' => $data[ai_log::TABLE] ?? [],
                        'hints' => $data[hints::TABLE] ?? [],
                    ]
                );
            }
        }
    }

    /**
     * A record as its person may see it.
     *
     * A teacher gets what they did, but not the words about or by the learner. A learner gets what a draft says once the grade
     * is released. Before, they get only that there is one.
     *
     * @param \stdClass $record Record.
     * @param int $userid Person.
     * @param bool $released Whether the learner may read the text.
     * @return array
     */
    private static function export_record(\stdClass $record, int $userid, bool $released): array {
        $islearner = (int)$record->userid === $userid;
        $data = [];
        foreach ((array)$record as $name => $value) {
            if (in_array($name, ['id', 'assignment', 'submission', 'criterionid', 'attempts', 'incomplete'], true)) {
                continue;
            }
            if (in_array($name, ['userid', 'draftedby', 'approvedby', 'requestedby'], true)) {
                $data[$name] = (int)$value === $userid ? get_string('privacy:you', 'assignfeedback_privateai') : '';
            } else if ($name === 'marks') {
                $data[$name] = $islearner ? implode("\n", hints::marks_in_words($record)) : '';
            } else if (str_starts_with($name, 'time')) {
                $data[$name] = $value ? transform::datetime($value) : '';
            } else if (($islearner && $released) || $name === 'status') {
                $data[$name] = $value;
            }
        }
        return array_filter($data, static fn(mixed $value): bool => $value !== '' && $value !== null);
    }

    /**
     * Whether the learner can see the grade.
     *
     * @param \context $context Assignment.
     * @param int $assignmentid Assignment.
     * @param int $userid Learner.
     * @return bool
     */
    private static function is_released(\context $context, int $assignmentid, int $userid): bool {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        // Moodle passes a grade on only after the names and the marking workflow are released.
        $courseid = (int)$context->get_course_context()->instanceid;
        $grade = grade_get_grades($courseid, 'mod', 'assign', $assignmentid, $userid)->items[0]->grades[$userid] ?? null;
        return $grade && $grade->grade !== null && !$grade->hidden;
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        $assignmentid = self::assignment($context);
        foreach ($assignmentid ? array_keys(self::USERS) : [] as $table) {
            $DB->delete_records($table, ['assignment' => $assignmentid]);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete($context, [(int)$contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::delete($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Delete what belongs to learners, and take the names of graders off the drafts for others.
     *
     * @param \context $context Assignment.
     * @param int[] $userids People.
     */
    private static function delete(\context $context, array $userids): void {
        global $DB;
        $assignmentid = self::assignment($context);
        if (!$assignmentid || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['assignment'] = $assignmentid;
        foreach (array_keys(self::USERS) as $table) {
            $DB->delete_records_select($table, "assignment = :assignment AND userid $insql", $params);
        }
        // The draft for a team is about each member.
        $DB->delete_records_select(drafts::TABLE, "assignment = :assignment AND userid = 0 AND submission IN (
            SELECT s.id FROM {assign_submission} s JOIN {groups_members} gm ON gm.groupid = s.groupid
             WHERE gm.userid $insql)", $params);
        $DB->delete_records_select(requests::TABLE, "assignment = :assignment AND requestedby $insql", $params);
        foreach (['draftedby', 'approvedby'] as $column) {
            $DB->set_field_select(drafts::TABLE, $column, 0, "assignment = :assignment AND $column $insql", $params);
        }
    }

    /**
     * Assignment of a context.
     *
     * @param \context $context Context.
     * @return int 0 when it is something else.
     */
    private static function assignment(\context $context): int {
        $cm = $context instanceof \context_module ? get_coursemodule_from_id('assign', $context->instanceid) : false;
        return $cm ? (int)$cm->instance : 0;
    }
}
