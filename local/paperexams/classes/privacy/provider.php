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

namespace local_paperexams\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_paperexams\local\booklets;
use local_paperexams\local\exam;
use local_paperexams\local\pages;
use local_paperexams\local\reviews;
use local_paperexams\local\suggestions;

/**
 * Privacy provider. Scans are the work of learners, and requests for a second look are theirs too.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[][] Fields that name somebody, by table. */
    private const FIELDS = [booklets::TABLE => ['userid'], reviews::TABLE => ['userid', 'reviewerid'], pages::STACKS => ['userid'],
        suggestions::TABLE => ['userid']];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            booklets::TABLE,
            ['userid' => 'privacy:userid', 'number' => 'privacy:number', 'suggested' => 'reviews:suggested'],
            'privacy:booklet'
        );
        $collection->add_database_table(
            pages::TABLE,
            ['booklet' => 'privacy:number', 'content' => 'privacy:content'],
            'privacy:page'
        );
        $collection->add_database_table(
            pages::STACKS,
            ['userid' => 'privacy:uploader', 'filename' => 'privacy:filename', 'timecreated' => 'privacy:time'],
            'privacy:stack'
        );
        $collection->add_database_table(
            reviews::TABLE,
            ['userid' => 'privacy:userid', 'part' => 'reviews:part',
                'reason' => 'reviews:reason', 'reviewerid' => 'privacy:reviewer', 'answer' => 'review:answer',
                'points' => 'privacy:points', 'maxpoints' => 'privacy:points',
                'timecreated' => 'privacy:time'],
            'privacy:review'
        );
        $collection->add_database_table(
            suggestions::TABLE,
            ['booklet' => 'privacy:number', 'userid' => 'privacy:checker', 'answer' => 'privacy:answer',
                'content' => 'privacy:suggested', 'model' => 'privacy:model',
                'given' => 'privacy:given', 'timecreated' => 'privacy:time'],
            'privacy:draft'
        );
        $collection->add_subsystem_link('core_files', [], 'privacy:files');
        return $collection->add_plugintype_link('local', [], 'privacy:hub');
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (self::FIELDS as $table => $fields) {
            foreach ($fields as $field) {
                $list->add_from_sql(
                    'SELECT ctx.id FROM {context} ctx JOIN {' . $table . '} t ON t.cmid = ctx.instanceid
                      WHERE ctx.contextlevel = :level AND t.' . $field . ' = :userid',
                    ['level' => CONTEXT_MODULE, 'userid' => $userid]
                );
            }
        }
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        foreach ($context instanceof \context_module ? self::FIELDS : [] as $table => $fields) {
            foreach ($fields as $field) {
                $userlist->add_from_sql(
                    $field,
                    'SELECT ' . $field . ' FROM {' . $table . '} WHERE cmid = :cmid AND ' . $field . ' > 0',
                    ['cmid' => $context->instanceid]
                );
            }
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        $path = [get_string('pluginname', exam::COMPONENT)];
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            $key = ['cmid' => $context->instanceid];
            $number = (int)$DB->get_field(booklets::TABLE, 'number', $key + ['userid' => $userid], IGNORE_MULTIPLE);
            $rows = self::pages_of((int)$context->instanceid, $number);
            $draft = $DB->get_record(suggestions::TABLE, $key + ['booklet' => $number], '*', IGNORE_MULTIPLE);
            // As long as the points are not released, neither are those of the model.
            $draft = $draft && $number && reviews::is_visible(exam::open((int)$context->instanceid), $userid) ? $draft : null;
            $writer = writer::with_context($context);
            $writer->export_data($path, (object)[
                'booklet' => $number,
                'pages' => array_values(array_map(static fn(\stdClass $page): array => ['page' => (int)$page->page,
                    'read' => array_column(json_decode((string)$page->content, true) ?: [], 'text')], $rows)),
                'requests' => array_values(array_map(static fn(\stdClass $review): array => ['part' => $review->part,
                    'reason' => $review->reason, 'answer' => $review->answer,
                    // Before the answer, the points are the work of the teacher and not decided.
                    'points' => (int)$review->state === reviews::FINISHED ? $review->points : null,
                    'time' => transform::datetime($review->timecreated),
                ], $DB->get_records(reviews::TABLE, $key + ['userid' => $userid], 'id'))),
                'suggested' => $draft ? ['text' => $draft->answer, 'model' => $draft->model,
                    'points' => array_values(json_decode((string)$draft->content, true) ?: []),
                    'given' => array_values(json_decode((string)$draft->given, true) ?: [])] : null,
                'checked' => $DB->count_records(suggestions::TABLE, $key + ['userid' => $userid]),
                'looked' => $DB->count_records(reviews::TABLE, $key + ['reviewerid' => $userid]),
                'uploads' => array_values(array_map(
                    static fn(\stdClass $stack): array => ['file' => $stack->filename,
                        'time' => transform::datetime($stack->timecreated)],
                    $DB->get_records(pages::STACKS, $key + ['userid' => $userid], 'id')
                )),
            ]);
            foreach ($rows as $page) {
                $writer->export_area_files([...$path, (string)$page->id], exam::COMPONENT, pages::AREA, (int)$page->id);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        if ($context instanceof \context_module) {
            exam::delete((int)$context->instanceid, false);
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
     * Delete the work of some learners, and forget which teachers they were.
     *
     * @param \context $context Context.
     * @param int[] $userids Users.
     */
    private static function remove(\context $context, array $userids): void {
        global $DB;
        if (!$context instanceof \context_module || !$userids) {
            return;
        }
        [$sql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['cmid'] = $context->instanceid;
        $numbers = $DB->get_fieldset_select(booklets::TABLE, 'number', "cmid = :cmid AND userid $sql", $params);
        foreach ($numbers as $number) {
            $DB->delete_records(suggestions::TABLE, ['cmid' => $context->instanceid, 'booklet' => $number]);
            foreach (self::pages_of((int)$context->instanceid, (int)$number) as $page) {
                get_file_storage()->delete_area_files($context->id, exam::COMPONENT, pages::AREA, (int)$page->id);
                $DB->delete_records(pages::TABLE, ['id' => $page->id]);
            }
            // What is left is there twice, and somebody has to find out whose it is.
            $DB->execute('UPDATE {' . pages::TABLE . '} SET booklet = 0, page = 0, placed = 0 WHERE cmid = ? AND booklet = ?', [
                $context->instanceid, $number]);
        }
        $DB->delete_records_select(reviews::TABLE, "cmid = :cmid AND userid $sql", $params);
        foreach (['userid' => booklets::TABLE, 'reviewerid' => reviews::TABLE] as $field => $table) {
            $DB->set_field_select($table, $field, 0, "cmid = :cmid AND $field $sql", $params);
        }
        foreach ([pages::STACKS, suggestions::TABLE] as $table) {
            $DB->set_field_select($table, 'userid', 0, "cmid = :cmid AND userid $sql", $params);
        }
    }

    /**
     * Pages that are certainly those of a booklet. A guess, or one of two scans for the same place, may be from somebody else.
     *
     * @param int $cmid Assignment.
     * @param int $number Number of the booklet, 0 for none.
     * @return \stdClass[]
     */
    private static function pages_of(int $cmid, int $number): array {
        return $number ? pages::of(exam::open($cmid), $number, true) : [];
    }
}
