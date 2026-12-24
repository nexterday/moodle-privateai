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

namespace tool_privateai_workflows\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use tool_privateai_workflows\local\items;
use tool_privateai_workflows\local\recipe;
use tool_privateai_workflows\local\rules;

/**
 * Privacy provider of the workflow recipes. What a recipe sends to a model is described by the hub.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] All people of a course, one query for each field that names somebody. */
    private const PEOPLE = [
        'SELECT r.userid AS person, r.courseid FROM {' . rules::TABLE . '} r',
        'SELECT i.userid AS person, r.courseid FROM {' . items::TABLE . '} i JOIN {' . rules::TABLE . '} r ON r.id = i.ruleid',
        'SELECT i.doneby AS person, r.courseid FROM {' . items::TABLE . '} i JOIN {' . rules::TABLE . '} r ON r.id = i.ruleid',
    ];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(rules::TABLE, [
            'userid' => 'privacy:rule:userid',
            'timeactive' => 'privacy:rule:timeactive',
        ], 'privacy:rule');
        $collection->add_database_table(items::TABLE, [
            'userid' => 'privacy:item:userid',
            'label' => 'privacy:item:label',
            'content' => 'privacy:item:content',
            'doneby' => 'privacy:item:doneby',
            'timecreated' => 'privacy:item:timecreated',
        ], 'privacy:item');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (self::PEOPLE as $people) {
            $list->add_from_sql(
                "SELECT ctx.id FROM {context} ctx JOIN ($people) p ON p.courseid = ctx.instanceid
                  WHERE ctx.contextlevel = :level AND p.person = :userid",
                ['level' => CONTEXT_COURSE, 'userid' => $userid]
            );
        }
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_course) {
            foreach (self::PEOPLE as $people) {
                $userlist->add_from_sql(
                    'person',
                    "SELECT p.person FROM ($people) p WHERE p.courseid = :courseid AND p.person > 0",
                    ['courseid' => $context->instanceid]
                );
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
            $rules = $DB->get_records(rules::TABLE, ['courseid' => $context->instanceid, 'userid' => $userid], 'id');
            $items = $DB->get_records_sql(
                'SELECT i.*, r.recipe FROM {' . items::TABLE . '} i JOIN {' . rules::TABLE . '} r ON r.id = i.ruleid
                  WHERE r.courseid = :courseid AND (i.userid = :learner OR i.doneby = :teacher) ORDER BY i.id',
                ['courseid' => $context->instanceid, 'learner' => $userid, 'teacher' => $userid]
            );
            writer::with_context($context)->export_data([get_string('recipes', recipe::COMPONENT)], (object)[
                'recipes' => array_values(array_map(static fn(\stdClass $rule): array => [
                    'recipe' => get_string('recipe:' . $rule->recipe, recipe::COMPONENT),
                    'time' => transform::datetime($rule->timeactive),
                ], $rules)),
                'drafts' => array_values(array_map(static fn(\stdClass $item): array => [
                    'recipe' => get_string('recipe:' . $item->recipe, recipe::COMPONENT),
                    'about' => $item->label,
                    'you' => (int)$item->userid === $userid ? 'learner' : 'teacher',
                    // A teacher does not get the text about a learner.
                    'text' => (int)$item->userid === $userid
                        ? (string)(json_decode((string)$item->content, true)['html'] ?? '') : '',
                    'time' => transform::datetime($item->timecreated),
                ], $items)),
            ]);
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context instanceof \context_course) {
            rules::forget((int)$context->instanceid);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            self::remove($context, [(int)$contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::remove($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Delete what is about learners, and forget what teachers did. A recipe without its owner stops.
     *
     * @param \context $context Context.
     * @param int[] $userids Users.
     */
    private static function remove(\context $context, array $userids): void {
        global $DB;
        if (!$context instanceof \context_course || !$userids) {
            return;
        }
        [$sql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['courseid'] = $context->instanceid;
        $course = 'ruleid IN (SELECT id FROM {' . rules::TABLE . '} WHERE courseid = :courseid)';
        $DB->delete_records_select(items::TABLE, "$course AND userid $sql", $params);
        $DB->set_field_select(items::TABLE, 'doneby', 0, "$course AND doneby $sql", $params);
        $DB->set_field_select(rules::TABLE, 'active', 0, "courseid = :courseid AND userid $sql", $params);
        $DB->set_field_select(rules::TABLE, 'userid', 0, "courseid = :courseid AND userid $sql", $params);
    }
}
