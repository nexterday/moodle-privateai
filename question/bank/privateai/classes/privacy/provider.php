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

namespace qbank_privateai\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use qbank_privateai\local\jobs;

/**
 * Privacy provider. Saved questions belong to the question bank, which reports them itself.
 *
 * @package    qbank_privateai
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
        $collection->add_database_table(jobs::TABLE, [
            'userid' => 'privacy:metadata:jobs:userid',
            'kind' => 'privacy:metadata:jobs:kind',
            'status' => 'privacy:metadata:jobs:status',
            'params' => 'privacy:metadata:jobs:params',
            'result' => 'privacy:metadata:jobs:result',
            'timecreated' => 'privacy:metadata:jobs:timecreated',
            'timemodified' => 'privacy:metadata:jobs:timemodified',
        ], 'privacy:metadata:jobs');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:message');
        $collection->add_subsystem_link('core_question', [], 'privacy:metadata:question');
        $collection->add_plugintype_link('local', [], 'privacy:metadata:hub');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql('SELECT contextid FROM {' . jobs::TABLE . '} WHERE userid = :userid', ['userid' => $userid]);
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {' . jobs::TABLE . '} WHERE contextid = :contextid',
            ['contextid' => $userlist->get_context()->id]
        );
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $data = [];
            foreach ($DB->get_records(jobs::TABLE, ['contextid' => $context->id, 'userid' => $userid], 'id') as $job) {
                $data[] = [
                    'kind' => $job->kind,
                    'status' => $job->status,
                    'params' => $job->params,
                    'result' => (string)$job->result,
                    'timecreated' => transform::datetime($job->timecreated),
                    'timemodified' => transform::datetime($job->timemodified),
                ];
            }
            if ($data) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'qbank_privateai')],
                    (object)['jobs' => $data]
                );
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        $DB->delete_records(jobs::TABLE, ['contextid' => $context->id]);
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contextids() as $contextid) {
            $DB->delete_records(jobs::TABLE, ['contextid' => $contextid, 'userid' => $contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $userids = $userlist->get_userids();
        if ($userids) {
            [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $params['contextid'] = $userlist->get_context()->id;
            $DB->delete_records_select(jobs::TABLE, "contextid = :contextid AND userid $insql", $params);
        }
    }
}
