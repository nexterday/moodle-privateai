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

namespace local_aitranslate\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_aitranslate\local\languages;
use local_aitranslate\local\translations;

/**
 * Privacy provider. Translations are course material, but they name the teachers who asked for them and approved them.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] Fields that name somebody. */
    private const FIELDS = ['userid', 'approvedby'];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        return $collection->add_database_table(translations::ITEMS, [
            'userid' => 'privacy:item:userid',
            'approvedby' => 'privacy:item:approvedby',
            'timecreated' => 'privacy:item:timecreated',
            'timeapproved' => 'privacy:item:timeapproved',
        ], 'privacy:item');
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (self::FIELDS as $field) {
            $list->add_from_sql(
                'SELECT ctx.id FROM {context} ctx JOIN {' . translations::ITEMS . '} i ON i.cmid = ctx.instanceid
                  WHERE ctx.contextlevel = :level AND i.' . $field . ' = :userid',
                ['level' => CONTEXT_MODULE, 'userid' => $userid]
            );
        }
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        foreach ($context instanceof \context_module ? self::FIELDS : [] as $field) {
            $userlist->add_from_sql(
                $field,
                'SELECT ' . $field . ' FROM {' . translations::ITEMS . '} WHERE cmid = :cmid AND ' . $field . ' > 0',
                ['cmid' => $context->instanceid]
            );
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            $items = $DB->get_records_select(
                translations::ITEMS,
                'cmid = :cmid AND (userid = :userid OR approvedby = :approvedby)',
                ['cmid' => $context->instanceid, 'userid' => $userid, 'approvedby' => $userid],
                'id'
            );
            writer::with_context($context)->export_data([get_string('translations', translations::COMPONENT)], (object)[
                'translations' => array_values(array_map(static fn(\stdClass $item): array => [
                    'language' => languages::name($item->lang),
                    'asked' => (int)$item->userid === $userid ? transform::datetime($item->timecreated) : null,
                    'approved' => (int)$item->approvedby === $userid ? transform::datetime($item->timeapproved) : null,
                ], $items)),
            ]);
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        self::remove($context, null);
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
     * Forget who it was. The translations stay, because they belong to the course.
     *
     * @param \context $context Context.
     * @param int[]|null $userids Users, null for everybody.
     */
    private static function remove(\context $context, ?array $userids): void {
        global $DB;
        if (!$context instanceof \context_module || $userids === []) {
            return;
        }
        foreach (self::FIELDS as $field) {
            [$sql, $params] = $userids === null ? ['> 0', []] : $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $params['cmid'] = $context->instanceid;
            $DB->set_field_select(translations::ITEMS, $field, 0, "cmid = :cmid AND $field $sql", $params);
        }
    }
}
