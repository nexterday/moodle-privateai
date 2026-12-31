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

namespace local_privateai\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_privateai\db_manager;
use local_privateai\local\course_plan;
use local_privateai\local\desk;
use local_privateai\local\teacher_questions;

/**
 * Privacy provider.
 *
 * Conversations are stored per course (course context) or for "all my courses" (user context). Jobs and usage
 * records are stored in the context they were made in. Index chunks linked to a user (private grade summaries,
 * forum discussions they started) are stored per course.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string[] Tables of the model tests and research papers with the field that names a person. */
    private const COURSE_TABLES = ['local_privateai_evalq' => 'usermodified', 'local_privateai_evalruns' => 'userid',
        'local_privateai_paperuse' => 'usermodified', teacher_questions::ANSWERS => 'usermodified',
        'local_privateai_fixes' => 'usermodified'];

    /** @var string[] Tables with content that belongs to one person in a course, with the field that names the person. */
    private const PERSONAL_TABLES = [course_plan::TABLE => 'userid', teacher_questions::TABLE => 'userid'];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_user_preference(desk::SIMPLE, 'privacy:metadata:desksimple');
        $collection->add_user_preference(desk::NEWS, 'privacy:metadata:desknews');
        $collection->add_database_table('local_privateai_messages', [
            'userid' => 'privacy:metadata:messages:userid',
            'courseid' => 'privacy:metadata:messages:courseid',
            'role' => 'privacy:metadata:messages:role',
            'mode' => 'privacy:metadata:messages:mode',
            'content' => 'privacy:metadata:messages:content',
            'sources' => 'privacy:metadata:messages:sources',
            'cards' => 'privacy:metadata:messages:cards',
            'reported' => 'privacy:metadata:messages:reported',
            'timecreated' => 'privacy:metadata:messages:timecreated',
        ], 'privacy:metadata:messages');
        $collection->add_database_table('local_privateai_jobs', [
            'userid' => 'privacy:metadata:jobs:userid',
            'component' => 'privacy:metadata:jobs:component',
            'jobtype' => 'privacy:metadata:jobs:jobtype',
            'payload' => 'privacy:metadata:jobs:payload',
            'result' => 'privacy:metadata:jobs:result',
            'timecreated' => 'privacy:metadata:jobs:timecreated',
        ], 'privacy:metadata:jobs');
        $collection->add_database_table('local_privateai_usage', [
            'userid' => 'privacy:metadata:usage:userid',
            'component' => 'privacy:metadata:usage:component',
            'purpose' => 'privacy:metadata:usage:purpose',
            'model' => 'privacy:metadata:usage:model',
            'timecreated' => 'privacy:metadata:usage:timecreated',
        ], 'privacy:metadata:usage');
        $collection->add_database_table('local_privateai_traces', [
            'userid' => 'privacy:metadata:traces:userid',
            'component' => 'privacy:metadata:traces:component',
            'purpose' => 'privacy:metadata:traces:purpose',
            'status' => 'privacy:metadata:traces:status',
            'spans' => 'privacy:metadata:traces:spans',
            'timecreated' => 'privacy:metadata:traces:timecreated',
        ], 'privacy:metadata:traces');
        $collection->add_database_table('local_privateai_modelops', [
            'userid' => 'privacy:metadata:modelops:userid',
            'model' => 'privacy:metadata:modelops:model',
            'timecreated' => 'privacy:metadata:modelops:timecreated',
        ], 'privacy:metadata:modelops');
        $collection->add_database_table('local_privateai_evalq', [
            'usermodified' => 'privacy:metadata:evalq:usermodified',
            'question' => 'privacy:metadata:evalq:question',
            'timemodified' => 'privacy:metadata:evalq:timemodified',
        ], 'privacy:metadata:evalq');
        $collection->add_database_table('local_privateai_fixes', [
            'usermodified' => 'privacy:metadata:fixes:usermodified',
            'question' => 'privacy:metadata:fixes:question',
            'newvalue' => 'privacy:metadata:fixes:newvalue',
            'timecreated' => 'privacy:metadata:fixes:timecreated',
        ], 'privacy:metadata:fixes');
        $collection->add_database_table('local_privateai_evalruns', [
            'userid' => 'privacy:metadata:evalruns:userid',
            'model' => 'privacy:metadata:evalruns:model',
            'timecreated' => 'privacy:metadata:evalruns:timecreated',
        ], 'privacy:metadata:evalruns');
        $collection->add_database_table('local_privateai_paperuse', [
            'usermodified' => 'privacy:metadata:paperuse:usermodified',
            'paperid' => 'privacy:metadata:paperuse:paperid',
            'timecreated' => 'privacy:metadata:paperuse:timecreated',
        ], 'privacy:metadata:paperuse');
        $collection->add_database_table('local_privateai_chunks', [
            'userid' => 'privacy:metadata:chunks:userid',
            'courseid' => 'privacy:metadata:chunks:courseid',
            'sourcelabel' => 'privacy:metadata:chunks:sourcelabel',
            'chunktext' => 'privacy:metadata:chunks:chunktext',
        ], 'privacy:metadata:chunks');
        $collection->add_database_table('local_privateai_ctxcfg', [
            'usermodified' => 'privacy:metadata:ctxcfg:usermodified',
            'timemodified' => 'privacy:metadata:ctxcfg:timemodified',
        ], 'privacy:metadata:ctxcfg');
        $collection->add_database_table('local_privateai_conns', [
            'usermodified' => 'privacy:metadata:conns:usermodified',
            'timemodified' => 'privacy:metadata:conns:timemodified',
        ], 'privacy:metadata:conns');
        $collection->add_database_table('local_privateai_plans', [
            'userid' => 'privacy:metadata:plans:userid',
            'name' => 'privacy:metadata:plans:name',
            'wishes' => 'privacy:metadata:plans:wishes',
            'syllabus' => 'privacy:metadata:plans:syllabus',
            'planjson' => 'privacy:metadata:plans:planjson',
            'timemodified' => 'privacy:metadata:plans:timemodified',
        ], 'privacy:metadata:plans');
        $collection->add_database_table('local_privateai_asked', [
            'userid' => 'privacy:metadata:asked:userid',
            'question' => 'privacy:metadata:asked:question',
            'answerid' => 'privacy:metadata:asked:answerid',
            'timecreated' => 'privacy:metadata:asked:timecreated',
        ], 'privacy:metadata:asked');
        $collection->add_database_table('local_privateai_answers', [
            'usermodified' => 'privacy:metadata:answers:usermodified',
            'question' => 'privacy:metadata:answers:question',
            'answer' => 'privacy:metadata:answers:answer',
            'timemodified' => 'privacy:metadata:answers:timemodified',
        ], 'privacy:metadata:answers');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:messaging');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:files');
        $collection->add_external_location_link('aiserver', [
            'question' => 'privacy:metadata:aiserver:question',
            'history' => 'privacy:metadata:aiserver:history',
            'material' => 'privacy:metadata:aiserver:material',
        ], 'privacy:metadata:aiserver');
        $collection->add_external_location_link('mediaworker', [
            'recording' => 'privacy:metadata:mediaworker:recording',
            'text' => 'privacy:metadata:mediaworker:text',
            'video' => 'privacy:metadata:mediaworker:video',
        ], 'privacy:metadata:mediaworker');
        $collection->add_external_location_link('engine', [
            'material' => 'privacy:metadata:engine:material',
            'answer' => 'privacy:metadata:engine:answer',
        ], 'privacy:metadata:engine');
        return $collection;
    }

    #[\Override]
    public static function export_user_preferences(int $userid): void {
        foreach ([desk::SIMPLE => 'privacy:metadata:desksimple', desk::NEWS => 'privacy:metadata:desknews'] as $name => $about) {
            $value = get_user_preferences($name, null, $userid);
            if ($value !== null) {
                writer::export_user_preference(
                    'local_privateai',
                    $name,
                    transform::yesno($value),
                    get_string($about, 'local_privateai')
                );
            }
        }
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        $params = ['u1' => $userid, 'u2' => $userid, 'u3' => $userid, 'u4' => $userid, 'u5' => $userid, 'u6' => $userid,
            'u7' => $userid, 'u8' => $userid, 'system' => CONTEXT_SYSTEM,
            'course' => CONTEXT_COURSE, 'course2' => CONTEXT_COURSE, 'user' => CONTEXT_USER, 'site' => (int)SITEID];
        $list->add_from_sql("SELECT ctx.id FROM {context} ctx
            JOIN {local_privateai_messages} m ON m.courseid = ctx.instanceid AND ctx.contextlevel = :course
            WHERE m.userid = :u1 AND m.courseid <> :site", $params);
        $list->add_from_sql("SELECT ctx.id FROM {context} ctx
            JOIN {local_privateai_messages} m ON m.userid = ctx.instanceid AND ctx.contextlevel = :user
            WHERE m.userid = :u2 AND (m.courseid = 0 OR m.courseid = :site)", $params);
        $list->add_from_sql('SELECT contextid FROM {local_privateai_jobs} WHERE userid = :u3', $params);
        $list->add_from_sql('SELECT contextid FROM {local_privateai_usage} WHERE userid = :u4 AND contextid > 0', $params);
        $list->add_from_sql('SELECT contextid FROM {local_privateai_traces} WHERE userid = :u7 AND contextid > 0', $params);
        $list->add_from_sql("SELECT ctx.id FROM {context} ctx
            JOIN {local_privateai_chunks} c ON c.courseid = ctx.instanceid AND ctx.contextlevel = :course2
            WHERE c.userid = :u5", $params);
        // The index can be in a database of its own, where a join is not possible.
        $courseids = array_unique(array_column(db_manager::get_store()->get_user_chunks($userid), 'courseid'));
        if ($courseids) {
            [$insql, $inparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
            $list->add_from_sql(
                "SELECT id FROM {context} WHERE contextlevel = :level AND instanceid $insql",
                $inparams + ['level' => CONTEXT_COURSE]
            );
        }
        foreach (['local_privateai_usage', 'local_privateai_traces'] as $table) {
            // Requests outside every page are kept with the person.
            $list->add_from_sql("SELECT id FROM {context} WHERE contextlevel = :level AND instanceid = :instanceid
                AND EXISTS (SELECT 1 FROM {{$table}} WHERE userid = :userid AND contextid = 0)", ['level' => CONTEXT_USER,
                'instanceid' => $userid, 'userid' => $userid]);
        }
        $list->add_from_sql('SELECT contextid FROM {local_privateai_ctxcfg} WHERE usermodified = :u6', $params);
        $list->add_from_sql('SELECT ctx.id FROM {context} ctx
            JOIN {local_privateai_modelops} o ON o.userid = :u8
            WHERE ctx.contextlevel = :system', $params);
        $list->add_from_sql('SELECT ctx.id FROM {context} ctx
            JOIN {local_privateai_conns} n ON n.usermodified = :u1
            WHERE ctx.contextlevel = :system', $params);
        foreach (self::COURSE_TABLES + self::PERSONAL_TABLES as $table => $field) {
            $list->add_from_sql("SELECT ctx.id FROM {context} ctx
                JOIN {{$table}} e ON e.courseid = ctx.instanceid AND ctx.contextlevel = :level
                WHERE e.$field = :userid", ['level' => CONTEXT_COURSE, 'userid' => $userid]);
        }
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_COURSE) {
            $params = ['courseid' => $context->instanceid];
            $userlist->add_from_sql('userid', 'SELECT userid FROM {local_privateai_messages} WHERE courseid = :courseid', $params);
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_privateai_chunks} WHERE courseid = :courseid AND userid > 0',
                $params
            );
            $userlist->add_users(db_manager::get_store()->get_linked_users((int)$context->instanceid));
            foreach (self::COURSE_TABLES + self::PERSONAL_TABLES as $table => $field) {
                $userlist->add_from_sql($field, "SELECT $field FROM {{$table}} WHERE courseid = :courseid AND $field > 0", $params);
            }
        } else if ($context->contextlevel == CONTEXT_USER) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {local_privateai_messages}
                WHERE userid = :userid AND (courseid = 0 OR courseid = :site)',
                ['userid' => $context->instanceid, 'site' => (int)SITEID]
            );
            foreach (['local_privateai_usage', 'local_privateai_traces'] as $table) {
                $userlist->add_from_sql('userid', "SELECT userid FROM {{$table}} WHERE userid = :userid AND contextid = 0", [
                    'userid' => $context->instanceid]);
            }
        } else if ($context->contextlevel == CONTEXT_SYSTEM) {
            $userlist->add_from_sql('userid', 'SELECT userid FROM {local_privateai_modelops} WHERE userid > 0', []);
            $userlist->add_from_sql(
                'usermodified',
                'SELECT usermodified FROM {local_privateai_conns} WHERE usermodified > 0',
                []
            );
        }
        $params = ['contextid' => $context->id];
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_privateai_jobs} WHERE contextid = :contextid', $params);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_privateai_usage} WHERE contextid = :contextid', $params);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_privateai_traces} WHERE contextid = :contextid', $params);
        $userlist->add_from_sql(
            'usermodified',
            'SELECT usermodified FROM {local_privateai_ctxcfg} WHERE contextid = :contextid',
            $params
        );
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        $subcontext = [get_string('pluginname', 'local_privateai')];
        foreach ($contextlist->get_contexts() as $context) {
            $courseid = self::courseid_for($context, $userid);
            if ($courseid !== null) {
                $select = 'userid = :userid AND ' . ($courseid ? 'courseid = :courseid' : '(courseid = 0 OR courseid = :courseid)');
                $messages = $DB->get_records_select(
                    'local_privateai_messages',
                    $select,
                    ['userid' => $userid, 'courseid' => $courseid ?: (int)SITEID],
                    'timecreated, id'
                );
                if ($messages) {
                    writer::with_context($context)->export_data(array_merge(
                        $subcontext,
                        [get_string('privacy:conversation', 'local_privateai')]
                    ), (object)['messages' => array_map(
                        fn($m) => [
                        'role' => $m->role, 'mode' => $m->mode, 'content' => $m->content,
                        'sources' => json_decode((string)$m->sources, true) ?: [],
                        'calculations' => json_decode((string)$m->cards, true) ?: [],
                        'reported' => \core_privacy\local\request\transform::yesno($m->reported),
                        'timecreated' => \core_privacy\local\request\transform::datetime($m->timecreated)],
                        array_values($messages)
                    )]);
                }
                if ($courseid) {
                    $chunks = array_filter(
                        db_manager::get_store()->get_user_chunks($userid),
                        fn($c) => (int)$c->courseid === $courseid
                    );
                    if ($chunks) {
                        writer::with_context($context)->export_data(array_merge(
                            $subcontext,
                            [get_string('privacy:index', 'local_privateai')]
                        ), (object)['chunks' => array_map(fn($c) => [
                                'source' => $c->sourcelabel,
                                // A discussion holds the posts of other people too.
                                'text' => $c->sourcetype === 'forum_discussion' ? '' : $c->chunktext], array_values($chunks))]);
                    }
                }
            }
            $jobs = $DB->get_records('local_privateai_jobs', ['userid' => $userid, 'contextid' => $context->id], 'id');
            if ($jobs) {
                writer::with_context($context)->export_data(
                    array_merge($subcontext, [get_string('privacy:jobs', 'local_privateai')]),
                    (object)['jobs' => array_map(
                        fn($j) => ['component' => $j->component, 'jobtype' => $j->jobtype,
                        'payload' => $j->payload, 'result' => $j->result,
                        'timecreated' => \core_privacy\local\request\transform::datetime($j->timecreated)],
                        array_values($jobs)
                    )]
                );
            }
            [$where, $params] = self::requests_in($context, $userid);
            $usage = $DB->get_records_select(
                'local_privateai_usage',
                $where,
                $params,
                'id',
                'id, component, purpose, model, timecreated'
            );
            if ($usage) {
                writer::with_context($context)->export_data(
                    array_merge($subcontext, [get_string('privacy:usage', 'local_privateai')]),
                    (object)['usage' => array_map(
                        fn($u) => ['component' => $u->component, 'purpose' => $u->purpose,
                        'model' => $u->model, 'timecreated' => \core_privacy\local\request\transform::datetime($u->timecreated)],
                        array_values($usage)
                    )]
                );
            }
            self::export_traces($context, $userid, $subcontext);
            if ($context->contextlevel == CONTEXT_COURSE) {
                self::export_evaluation($context, $userid, $subcontext);
                self::export_papers($context, $userid, $subcontext);
                self::export_plans($context, $userid, $subcontext);
                self::export_teacher_questions($context, $userid, $subcontext);
            }
            if ($context->contextlevel == CONTEXT_SYSTEM) {
                self::export_modelops($context, $userid, $subcontext);
                self::export_connections($context, $userid, $subcontext);
            }
        }
    }

    /**
     * Export the model downloads and removals a user asked for.
     *
     * @param \context $context System context.
     * @param int $userid User id.
     * @param string[] $subcontext Path of the plugin in the export.
     */
    private static function export_modelops(\context $context, int $userid, array $subcontext): void {
        global $DB;
        $operations = $DB->get_records('local_privateai_modelops', ['userid' => $userid], 'id');
        if (!$operations) {
            return;
        }
        writer::with_context($context)->export_data(
            array_merge($subcontext, [get_string('privacy:modelops', 'local_privateai')]),
            (object)['modelops' => array_map(
                fn($o) => ['model' => $o->model, 'action' => $o->action,
                    'timecreated' => \core_privacy\local\request\transform::datetime($o->timecreated)],
                array_values($operations)
            )]
        );
    }

    /**
     * Export which connections a user changed last. Addresses and keys belong to the site and stay out.
     *
     * @param \context $context System context.
     * @param int $userid User id.
     * @param string[] $subcontext Path of the plugin in the export.
     */
    private static function export_connections(\context $context, int $userid, array $subcontext): void {
        global $DB;
        $connections = $DB->get_records('local_privateai_conns', ['usermodified' => $userid], 'id', 'id, name, timemodified');
        if (!$connections) {
            return;
        }
        writer::with_context($context)->export_data(
            array_merge($subcontext, [get_string('conn:title', 'local_privateai')]),
            (object)['connections' => array_map(
                fn($c) => ['name' => $c->name,
                    'timemodified' => \core_privacy\local\request\transform::datetime($c->timemodified)],
                array_values($connections)
            )]
        );
    }

    /**
     * Export the test questions a user wrote and the test runs they started in a course.
     *
     * @param \context $context Course context.
     * @param int $userid User id.
     * @param string[] $subcontext Path of the plugin in the export.
     */
    private static function export_evaluation(\context $context, int $userid, array $subcontext): void {
        global $DB;
        $courseid = $context->instanceid;
        $time = fn($value) => \core_privacy\local\request\transform::datetime($value);
        $questions = $DB->get_records('local_privateai_evalq', ['usermodified' => $userid, 'courseid' => $courseid], 'id');
        $runs = $DB->get_records('local_privateai_evalruns', ['userid' => $userid, 'courseid' => $courseid], 'id');
        $fixes = $DB->get_records('local_privateai_fixes', ['usermodified' => $userid, 'courseid' => $courseid], 'id');
        if (!$questions && !$runs && !$fixes) {
            return;
        }
        writer::with_context($context)->export_data(
            array_merge($subcontext, [get_string('privacy:evaluation', 'local_privateai')]),
            (object)[
                'questions' => array_map(
                    fn($q) => ['question' => $q->question, 'timemodified' => $time($q->timemodified)],
                    array_values($questions)
                ),
                'runs' => array_map(fn($r) => ['model' => $r->model, 'timecreated' => $time($r->timecreated)], array_values($runs)),
                'changes' => array_map(fn($f) => ['question' => $f->question, 'value' => $f->newvalue,
                    'timecreated' => $time($f->timecreated)], array_values($fixes)),
            ]
        );
    }

    /**
     * Export the research papers a user approved in a course.
     *
     * @param \context $context Course context.
     * @param int $userid User id.
     * @param string[] $subcontext Path of the plugin in the export.
     */
    private static function export_papers(\context $context, int $userid, array $subcontext): void {
        global $DB;
        $papers = $DB->get_records_sql('SELECT u.id, p.title, u.timecreated
                                          FROM {local_privateai_paperuse} u
                                          JOIN {local_privateai_papers} p ON p.id = u.paperid
                                         WHERE u.usermodified = ? AND u.courseid = ?
                                      ORDER BY u.id', [$userid, $context->instanceid]);
        if (!$papers) {
            return;
        }
        writer::with_context($context)->export_data(
            array_merge($subcontext, [get_string('library:title', 'local_privateai')]),
            (object)['papers' => array_map(
                fn($p) => ['title' => $p->title,
                    'timecreated' => \core_privacy\local\request\transform::datetime($p->timecreated)],
                array_values($papers)
            )]
        );
    }

    /**
     * Export the course plans of a user, with their syllabus files.
     *
     * @param \context $context Course context.
     * @param int $userid User id.
     * @param string[] $subcontext Path of the plugin in the export.
     */
    private static function export_plans(\context $context, int $userid, array $subcontext): void {
        global $DB;
        $plans = $DB->get_records(course_plan::TABLE, ['userid' => $userid, 'courseid' => $context->instanceid], 'id');
        foreach ($plans as $plan) {
            $path = [...$subcontext, get_string('builder:plans', 'local_privateai'), $plan->name . ' (' . $plan->id . ')'];
            writer::with_context($context)->export_data($path, (object)['name' => $plan->name, 'wishes' => $plan->wishes,
                'syllabus' => $plan->syllabus, 'plan' => json_decode($plan->planjson, true),
                'timemodified' => \core_privacy\local\request\transform::datetime($plan->timemodified)])
                ->export_area_files($path, 'local_privateai', course_plan::AREA, $plan->id);
        }
    }

    /**
     * Export what a user asked their teachers, and what they answered as a teacher.
     *
     * @param \context $context Course context.
     * @param int $userid User id.
     * @param string[] $subcontext Path of the plugin in the export.
     */
    private static function export_teacher_questions(\context $context, int $userid, array $subcontext): void {
        global $DB;
        $time = fn($value) => \core_privacy\local\request\transform::datetime($value);
        $asked = $DB->get_records_sql('SELECT q.id, q.question, q.timecreated, a.answer
                                         FROM {' . teacher_questions::TABLE . '} q
                                    LEFT JOIN {' . teacher_questions::ANSWERS . '} a ON a.id = q.answerid
                                        WHERE q.userid = ? AND q.courseid = ?
                                     ORDER BY q.id', [$userid, $context->instanceid]);
        $answers = $DB->get_records(
            teacher_questions::ANSWERS,
            ['usermodified' => $userid, 'courseid' => $context->instanceid],
            'id'
        );
        if (!$asked && !$answers) {
            return;
        }
        writer::with_context($context)->export_data(
            array_merge($subcontext, [get_string('asked:title', 'local_privateai')]),
            (object)[
                'asked' => array_map(fn($q) => ['question' => $q->question, 'answer' => (string)$q->answer,
                    'timecreated' => $time($q->timecreated)], array_values($asked)),
                'answered' => array_map(fn($a) => ['question' => $a->question, 'answer' => $a->answer,
                    'timemodified' => $time($a->timemodified)], array_values($answers)),
            ]
        );
    }

    /**
     * Export the request traces of a user in a context.
     *
     * @param \context $context Context.
     * @param int $userid User id.
     * @param string[] $subcontext Path of the plugin in the export.
     */
    private static function export_traces(\context $context, int $userid, array $subcontext): void {
        global $DB;
        [$where, $params] = self::requests_in($context, $userid);
        $traces = $DB->get_records_select('local_privateai_traces', $where, $params, 'id');
        if (!$traces) {
            return;
        }
        writer::with_context($context)->export_data(
            array_merge($subcontext, [get_string('privacy:traces', 'local_privateai')]),
            (object)['traces' => array_map(
                fn($t) => ['component' => $t->component, 'purpose' => $t->purpose, 'status' => $t->status,
                    'stages' => json_decode((string)$t->spans, true) ?: [],
                    'timecreated' => \core_privacy\local\request\transform::datetime($t->timecreated)],
                array_values($traces)
            )]
        );
    }

    /**
     * Requests of a person that belong to a context. Those outside every page belong to the context of the person.
     *
     * @param \context $context Context.
     * @param int $userid User id.
     * @return array [SQL condition, parameters]
     */
    private static function requests_in(\context $context, int $userid): array {
        $own = $context->contextlevel == CONTEXT_USER && (int)$context->instanceid === $userid;
        return ['userid = :userid AND contextid IN (:contextid, :none)', ['userid' => $userid, 'contextid' => $context->id,
            'none' => $own ? 0 : $context->id]];
    }

    /**
     * Course id whose conversation belongs to a context: course id, 0 for the user's own context, null otherwise.
     *
     * @param \context $context Context.
     * @param int $userid User id.
     * @return int|null
     */
    private static function courseid_for(\context $context, int $userid): ?int {
        if ($context->contextlevel == CONTEXT_COURSE) {
            return (int)$context->instanceid;
        }
        if ($context->contextlevel == CONTEXT_USER && (int)$context->instanceid === $userid) {
            return 0;
        }
        return null;
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel == CONTEXT_COURSE) {
            $DB->delete_records('local_privateai_messages', ['courseid' => $context->instanceid]);
            self::delete_chunks(['courseid' => (int)$context->instanceid], true);
            course_plan::delete_where(['courseid' => $context->instanceid]);
            teacher_questions::delete_questions('courseid = ?', [$context->instanceid]);
            // Test questions, runs, approved papers and shared answers belong to the course. Only the names are removed.
            foreach (self::COURSE_TABLES as $table => $field) {
                $DB->set_field($table, $field, 0, ['courseid' => $context->instanceid]);
            }
        } else if ($context->contextlevel == CONTEXT_USER) {
            $DB->delete_records_select(
                'local_privateai_messages',
                'userid = :u AND (courseid = 0 OR courseid = :s)',
                ['u' => $context->instanceid, 's' => (int)SITEID]
            );
            [$where, $params] = self::requests_in($context, (int)$context->instanceid);
            $DB->delete_records_select('local_privateai_usage', $where, $params);
            $DB->delete_records_select('local_privateai_traces', $where, $params);
        } else if ($context->contextlevel == CONTEXT_SYSTEM) {
            $DB->set_field_select('local_privateai_modelops', 'userid', 0, 'userid > 0');
            $DB->set_field_select('local_privateai_conns', 'usermodified', 0, 'usermodified > 0');
        }
        $DB->delete_records('local_privateai_jobs', ['contextid' => $context->id]);
        $DB->delete_records('local_privateai_usage', ['contextid' => $context->id]);
        $DB->delete_records('local_privateai_traces', ['contextid' => $context->id]);
        $DB->set_field('local_privateai_ctxcfg', 'usermodified', 0, ['contextid' => $context->id]);
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_user_in_context($context, $userid);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        foreach ($userlist->get_userids() as $userid) {
            self::delete_user_in_context($context, (int)$userid);
        }
    }

    /**
     * Delete one user's data in one context.
     *
     * @param \context $context Context.
     * @param int $userid User id.
     */
    private static function delete_user_in_context(\context $context, int $userid): void {
        global $DB;
        $courseid = self::courseid_for($context, $userid);
        if ($courseid) {
            $DB->delete_records('local_privateai_messages', ['userid' => $userid, 'courseid' => $courseid]);
            self::delete_chunks(['courseid' => $courseid, 'userid' => $userid], false);
            course_plan::delete_where(['courseid' => $courseid, 'userid' => $userid]);
            teacher_questions::delete_questions('courseid = ? AND userid = ?', [$courseid, $userid]);
            foreach (self::COURSE_TABLES as $table => $field) {
                $DB->set_field($table, $field, 0, ['courseid' => $courseid, $field => $userid]);
            }
        } else if ($courseid === 0) {
            $DB->delete_records_select(
                'local_privateai_messages',
                'userid = :u AND (courseid = 0 OR courseid = :s)',
                ['u' => $userid, 's' => (int)SITEID]
            );
        } else if ($context->contextlevel == CONTEXT_SYSTEM) {
            // A running download goes on, but nobody can see any more who asked for it.
            $DB->set_field('local_privateai_modelops', 'userid', 0, ['userid' => $userid]);
            $DB->set_field('local_privateai_conns', 'usermodified', 0, ['usermodified' => $userid]);
        }
        $DB->delete_records('local_privateai_jobs', ['userid' => $userid, 'contextid' => $context->id]);
        [$where, $params] = self::requests_in($context, $userid);
        $DB->delete_records_select('local_privateai_usage', $where, $params);
        $DB->delete_records_select('local_privateai_traces', $where, $params);
        $DB->set_field('local_privateai_ctxcfg', 'usermodified', 0, ['contextid' => $context->id, 'usermodified' => $userid]);
    }

    /**
     * Delete user-linked chunks from the store.
     *
     * @param array $conditions Conditions with courseid and optionally userid.
     * @param bool $alllinked Delete chunks linked to any person in the course; course content without a person stays.
     */
    private static function delete_chunks(array $conditions, bool $alllinked): void {
        $store = db_manager::get_store();
        if ($alllinked) {
            $store->delete_user_linked((int)$conditions['courseid']);
            return;
        }
        $store->delete_where($conditions);
    }
}
