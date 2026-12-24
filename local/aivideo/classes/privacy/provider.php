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

namespace local_aivideo\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_aivideo\local\dialogues;
use local_aivideo\local\jobs;
use local_aivideo\local\practices;

/**
 * Privacy provider. A job belongs to the person who started it, in the course or activity it was made for. A dialogue belongs to
 * its learner, a speaking exercise to its author, both in the course.
 *
 * @package    local_aivideo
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
        $collection->add_database_table('local_aivideo_jobs', [
            'userid' => 'privacy:metadata:jobs:userid',
            'title' => 'privacy:metadata:jobs:title',
            'jobkind' => 'privacy:metadata:jobs:jobkind',
            'status' => 'privacy:metadata:jobs:status',
            'teacherprompt' => 'privacy:metadata:jobs:teacherprompt',
            'optionsjson' => 'privacy:metadata:jobs:optionsjson',
            'sourceurls' => 'privacy:metadata:jobs:sourceurls',
            'contextbundle' => 'privacy:metadata:jobs:contextbundle',
            'storyboardjson' => 'privacy:metadata:jobs:storyboardjson',
            'timecreated' => 'privacy:metadata:jobs:timecreated',
            'timemodified' => 'privacy:metadata:jobs:timemodified',
        ], 'privacy:metadata:jobs');
        $collection->add_database_table('local_aivideo_segments', [
            'jobid' => 'privacy:metadata:segments:jobid',
            'segmenttext' => 'privacy:metadata:segments:segmenttext',
        ], 'privacy:metadata:segments');
        $collection->add_database_table('local_aivideo_checkpoints', [
            'jobid' => 'privacy:metadata:segments:jobid',
            'question' => 'privacy:metadata:checkpoints:question',
        ], 'privacy:metadata:checkpoints');
        $collection->add_database_table('local_aivideo_practices', [
            'userid' => 'privacy:metadata:practices:userid',
            'title' => 'privacy:metadata:practices:title',
            'role' => 'privacy:metadata:practices:role',
            'situation' => 'privacy:metadata:practices:situation',
            'goals' => 'privacy:metadata:practices:goals',
            'timecreated' => 'privacy:metadata:practices:timecreated',
        ], 'privacy:metadata:practices');
        $collection->add_database_table('local_aivideo_dialogues', [
            'userid' => 'privacy:metadata:dialogues:userid',
            'practiceid' => 'privacy:metadata:dialogues:practiceid',
            'status' => 'privacy:metadata:dialogues:status',
            'feedback' => 'privacy:metadata:dialogues:feedback',
            'timecreated' => 'privacy:metadata:dialogues:timecreated',
        ], 'privacy:metadata:dialogues');
        $collection->add_database_table('local_aivideo_turns', [
            'dialogueid' => 'privacy:metadata:turns:dialogueid',
            'speaker' => 'privacy:metadata:turns:speaker',
            'turntext' => 'privacy:metadata:turns:turntext',
        ], 'privacy:metadata:turns');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:files');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:message');
        $collection->add_plugintype_link('local', [], 'privacy:metadata:hub');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql('SELECT contextid FROM {local_aivideo_jobs} WHERE userid = :userid', ['userid' => $userid]);
        $courses = 'SELECT ctx.id
                      FROM {context} ctx
                      JOIN {local_aivideo_practices} p ON p.courseid = ctx.instanceid AND ctx.contextlevel = :level
                     WHERE ';
        $list->add_from_sql($courses . 'p.userid = :userid', ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        $list->add_from_sql(
            $courses . 'EXISTS (SELECT 1 FROM {local_aivideo_dialogues} d WHERE d.practiceid = p.id AND d.userid = :userid)',
            ['level' => CONTEXT_COURSE, 'userid' => $userid]
        );
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {local_aivideo_jobs} WHERE contextid = :contextid AND userid > 0',
            ['contextid' => $userlist->get_context()->id]
        );
        if ($userlist->get_context()->contextlevel === CONTEXT_COURSE) {
            $params = ['courseid' => $userlist->get_context()->instanceid];
            $sql = 'SELECT userid FROM {local_aivideo_practices} WHERE courseid = :courseid AND userid > 0';
            $userlist->add_from_sql('userid', $sql, $params);
            $userlist->add_from_sql('userid', 'SELECT d.userid
                                                 FROM {local_aivideo_dialogues} d
                                                 JOIN {local_aivideo_practices} p ON p.id = d.practiceid
                                                WHERE p.courseid = :courseid', $params);
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $jobs = $DB->get_records('local_aivideo_jobs', ['userid' => $userid, 'contextid' => $context->id], 'id');
            foreach ($jobs as $job) {
                $path = [get_string('pluginname', 'local_aivideo'), get_string('privacy:job', 'local_aivideo', $job->id)];
                $transcript = $DB->get_fieldset_select(
                    'local_aivideo_segments',
                    'segmenttext',
                    'jobid = :jobid ORDER BY itemid',
                    ['jobid' => $job->id]
                );
                $writer = writer::with_context($context);
                $writer->export_data($path, (object)[
                    'title' => format_string($job->title, true, ['context' => $context]),
                    'jobkind' => get_string('kind:' . $job->jobkind, 'local_aivideo'),
                    'status' => get_string('status:' . $job->status, 'local_aivideo'),
                    'teacherprompt' => $job->teacherprompt,
                    'optionsjson' => $job->optionsjson,
                    'sourceurls' => json_decode((string)$job->sourceurls, true) ?: [],
                    'contextbundle' => $job->contextbundle,
                    'storyboardjson' => $job->storyboardjson,
                    'transcript' => implode("\n", $transcript),
                    'timecreated' => transform::datetime($job->timecreated),
                    'timemodified' => transform::datetime($job->timemodified),
                ]);
                foreach ([...jobs::FILEAREAS, jobs::MATERIALAREA] as $area) {
                    $writer->export_area_files($path, 'local_aivideo', $area, (int)$job->id);
                }
            }
            if ($context->contextlevel === CONTEXT_COURSE) {
                self::export_practice($context, $userid);
            }
        }
    }

    /**
     * Export the dialogues of a learner, and the speaking exercises a teacher wrote.
     *
     * @param \context $context Course.
     * @param int $userid User.
     */
    private static function export_practice(\context $context, int $userid): void {
        global $DB;
        $writer = writer::with_context($context);
        $path = [get_string('pluginname', 'local_aivideo'), get_string('practice:title', 'local_aivideo')];
        $written = $DB->get_records(practices::TABLE, ['courseid' => $context->instanceid, 'userid' => $userid], 'id');
        foreach ($written as $practice) {
            $writer->export_data([...$path, get_string('privacy:practice', 'local_aivideo', $practice->id)], (object)[
                'title' => format_string($practice->title, true, ['context' => $context]),
                'role' => $practice->role,
                'situation' => $practice->situation,
                'goals' => $practice->goals,
                'timecreated' => transform::datetime($practice->timecreated),
            ]);
        }
        foreach (dialogues::of_user((int)$context->instanceid, $userid) as $dialogue) {
            $writer->export_data([...$path, get_string('privacy:dialogue', 'local_aivideo', $dialogue->id)], (object)[
                'title' => format_string(practices::get($dialogue->practiceid)->title, true, ['context' => $context]),
                'turns' => array_map(static fn(\stdClass $turn): string =>
                    get_string($turn->speaker === dialogues::LEARNER ? 'dialogue:you' : 'dialogue:partner', 'local_aivideo') . ': '
                    . $turn->turntext, dialogues::turns($dialogue->id)),
                'feedback' => $dialogue->feedback,
                'timecreated' => transform::datetime($dialogue->timecreated),
            ]);
        }
    }

    /**
     * Remove the dialogues of a course, and the names of those who wrote its speaking exercises.
     *
     * @param \context $context Context, ignored unless it is a course.
     * @param int|null $userid Only of this user, null for everybody.
     */
    private static function forget_practice(\context $context, ?int $userid = null): void {
        global $DB;
        if ($context->contextlevel !== CONTEXT_COURSE) {
            return;
        }
        $user = $userid === null ? [] : ['userid' => $userid];
        dialogues::delete_where(
            'practiceid IN (SELECT id FROM {local_aivideo_practices} WHERE courseid = :courseid)'
                . ($user ? ' AND userid = :userid' : ''),
            ['courseid' => $context->instanceid] + $user
        );
        $DB->set_field(practices::TABLE, 'userid', 0, ['courseid' => $context->instanceid] + $user);
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        jobs::delete_where('contextid = :contextid', ['contextid' => $context->id]);
        self::forget_practice($context);
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int)$contextlist->get_user()->id;
        jobs::forget_user($userid, array_map('intval', $contextlist->get_contextids()));
        foreach ($contextlist->get_contexts() as $context) {
            self::forget_practice($context, $userid);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        foreach ($userlist->get_userids() as $userid) {
            jobs::forget_user((int)$userid, [(int)$userlist->get_context()->id]);
            self::forget_practice($userlist->get_context(), (int)$userid);
        }
    }
}
