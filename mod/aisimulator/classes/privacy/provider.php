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

namespace mod_aisimulator\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_aisimulator\local\attempts;

/**
 * Privacy provider.
 *
 * @package    mod_aisimulator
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
        $fields = static fn(string $table, array $names): array => array_combine($names, array_map(
            static fn(string $name): string => "privacy:metadata:$table:$name",
            $names
        ));
        $collection->add_database_table(attempts::TABLE, $fields('attempts', ['userid', 'attempt', 'state', 'assessment', 'result',
            'finalpercent', 'gradedby', 'timecreated', 'timesubmitted', 'timereleased']), 'privacy:metadata:attempts');
        $collection->add_database_table(
            attempts::TURNS,
            $fields('turns', ['speaker', 'turntext', 'spoken', 'sources', 'timecreated']),
            'privacy:metadata:turns'
        );
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:message');
        $collection->add_subsystem_link('core_grades', [], 'privacy:metadata:grades');
        $collection->add_plugintype_link('local', [], 'privacy:metadata:hub');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql(
            "SELECT ctx.id
               FROM {context} ctx
               JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
               JOIN {modules} m ON m.id = cm.module AND m.name = 'aisimulator'
               JOIN {" . attempts::TABLE . "} a ON a.aisimulator = cm.instance
              WHERE a.userid = :userid OR a.gradedby = :graderid",
            ['level' => CONTEXT_MODULE, 'userid' => $userid, 'graderid' => $userid]
        );
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $id = self::instance($userlist->get_context());
        foreach ($id ? ['userid', 'gradedby'] : [] as $column) {
            $userlist->add_from_sql(
                $column,
                "SELECT $column FROM {" . attempts::TABLE . "} WHERE aisimulator = :id AND $column > 0",
                ['id' => $id]
            );
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            $id = self::instance($context);
            if (!$id) {
                continue;
            }
            writer::with_context($context)->export_data([], helper::get_context_data($context, $user));
            foreach ($DB->get_records(attempts::TABLE, ['aisimulator' => $id, 'userid' => $user->id], 'attempt') as $record) {
                writer::with_context($context)->export_data(
                    [get_string('attempts', 'mod_aisimulator'), $record->attempt],
                    self::export_attempt(attempts::cast($record))
                );
            }
            // Of what others did, graders only get the dates of their own work.
            $graded = $DB->get_fieldset_select(
                attempts::TABLE,
                'timereleased',
                'aisimulator = :id AND gradedby = :graderid AND userid <> :userid',
                ['id' => $id, 'graderid' => $user->id, 'userid' => $user->id]
            );
            if ($graded) {
                writer::with_context($context)->export_data(
                    [get_string('privacy:graded', 'mod_aisimulator')],
                    (object)['graded' => array_map(transform::datetime(...), $graded)]
                );
            }
        }
    }

    /**
     * An attempt for its learner.
     *
     * @param \stdClass $attempt Attempt.
     * @return \stdClass
     */
    private static function export_attempt(\stdClass $attempt): \stdClass {
        // What the model suggested or a teacher has not released yet is no mark of this learner.
        $isreleased = $attempt->state === attempts::RELEASED;
        $data = [
            'state' => get_string('state:' . $attempt->state, 'mod_aisimulator'),
            'turns' => array_map(static fn(\stdClass $turn): array => ['speaker' => $turn->speaker, 'text' => $turn->turntext,
                'spoken' => transform::yesno($turn->spoken), 'sources' => array_column($turn->sources, 'label'),
                'time' => transform::datetime($turn->timecreated)], attempts::turns($attempt->id)),
            'assessment' => $isreleased ? $attempt->assessment : null,
            'result' => $isreleased ? $attempt->result : null,
            'percent' => $isreleased ? $attempt->finalpercent : null,
        ];
        foreach (['timecreated', 'timesubmitted', 'timereleased'] as $name) {
            $data[$name] = $attempt->$name ? transform::datetime($attempt->$name) : null;
        }
        return (object)$data;
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        $id = self::instance($context);
        if ($id) {
            attempts::delete_where('aisimulator = :id', ['id' => $id]);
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
     * Delete the attempts of learners, and take the names of graders off the attempts of others.
     *
     * @param \context $context Simulation.
     * @param int[] $userids People.
     */
    private static function delete(\context $context, array $userids): void {
        global $DB;
        $id = self::instance($context);
        if (!$id || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['id'] = $id;
        attempts::delete_where("aisimulator = :id AND userid $insql", $params);
        $DB->set_field_select(attempts::TABLE, 'gradedby', 0, "aisimulator = :id AND gradedby $insql", $params);
    }

    /**
     * Simulation of a context.
     *
     * @param \context $context Context.
     * @return int 0 when it is something else.
     */
    private static function instance(\context $context): int {
        $cm = $context instanceof \context_module ? get_coursemodule_from_id('aisimulator', $context->instanceid) : false;
        return $cm ? (int)$cm->instance : 0;
    }
}
