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

namespace local_aivideo\local;

use local_aivideo\event\job_cancelled;
use local_aivideo\event\job_created;
use local_aivideo\event\job_deleted;
use local_aivideo\event\job_restarted;
use local_aivideo\event\storyboard_reopened;
use local_aivideo\event\video_requested;
use local_aivideo\task\forget_video;
use local_aivideo\task\process_job;
use local_privateai\api;

/**
 * Creates, reads, stops and removes jobs. The work itself is done by the engine.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class jobs {
    /** @var string Table. */
    public const TABLE = 'local_aivideo_jobs';

    /** @var string Table of transcripts. */
    public const SEGMENTS = 'local_aivideo_segments';

    /** @var string Status: waiting for the first step. */
    public const QUEUED = 'queued';
    /** @var string Status: collecting the material. */
    public const EXTRACTING = 'extracting';
    /** @var string Status: writing the plan. */
    public const PLANNING = 'planning';
    /** @var string Status: handing the work to the media worker. */
    public const SUBMITTING = 'submitting';
    /** @var string Status: waiting for the media worker. */
    public const POLLING = 'polling';
    /** @var string Status: storing the result. */
    public const IMPORTING = 'importing';
    /** @var string Status: a person has to look at the plan before the work goes on. */
    public const REVIEW = 'review';
    /** @var string Status: done. */
    public const READY = 'ready';
    /** @var string Status: given up after an error. */
    public const FAILED = 'failed';
    /** @var string Status: stopped by a person. */
    public const CANCELLED = 'cancelled';

    /** @var string[] Statuses in which a step is done. */
    public const WORKING = [self::EXTRACTING, self::PLANNING, self::SUBMITTING, self::POLLING, self::IMPORTING];

    /** @var string[] Statuses of unfinished jobs. */
    public const ACTIVE = [self::QUEUED, ...self::WORKING];

    /** @var string[] All statuses. */
    public const STATUSES = [...self::ACTIVE, self::REVIEW, self::READY, self::FAILED, self::CANCELLED];

    /** @var string[] Permission needed for each kind of job. */
    public const KINDS = [
        'transcribe' => 'local/aivideo:transcribe',
        'chapters' => 'local/aivideo:transcribe',
        'create' => 'local/aivideo:generate',
        'narrate' => 'local/aivideo:generate',
    ];

    /** @var string[] File areas with results; the item id is the job id. */
    public const FILEAREAS = ['captions', 'narrations', 'videos'];

    /** @var string File area for what a job works with: a recording that was fetched, or the pieces of a narration.
     *             Never served, and emptied when the job ends. */
    public const SOURCEAREA = 'source';

    /** @var string File area for what a teacher adds to a video. Stays with the job, only its owner sees the pictures in it. */
    public const MATERIALAREA = 'material';

    /** @var string[] Fields that hold JSON. */
    private const JSON = ['optionsjson', 'sourcecmids', 'sourceurls'];

    /** @var string[] Fields a caller of create() may set. */
    private const INPUT = ['title', 'videotype', 'language', 'sourcefileid', 'sourcehash', 'bbbrecordingid', 'parentid',
        'chapterid', 'teacherprompt', 'optionsjson', 'sourcecmids', 'sourceurls'];

    /**
     * Queue a new job.
     *
     * @param string $kind Kind of job, see KINDS.
     * @param \context $context Course or activity the result belongs to.
     * @param array $data Fields of the job, see INPUT.
     * @param int $userid Who asks for it, 0 for automatic work.
     * @return int Job id.
     * @throws \moodle_exception When this kind of job is not possible, or not allowed for the user.
     */
    public static function create(string $kind, \context $context, array $data, int $userid): int {
        global $DB;
        $coursecontext = $context->get_course_context(false);
        if (!isset(self::KINDS[$kind]) || !$coursecontext || array_diff(array_keys($data), self::INPUT)) {
            throw new \coding_exception('A job needs a known kind, a course or activity, and known fields.');
        }
        if ($userid) {
            require_capability(self::KINDS[$kind], $context, $userid);
        }
        foreach (self::JSON as $field) {
            if (isset($data[$field])) {
                $value = $field === 'optionsjson' ? $data[$field] : array_values($data[$field]);
                $data[$field] = json_encode($value, JSON_UNESCAPED_UNICODE);
            }
        }
        $title = trim((string)($data['title'] ?? ''));
        $data['title'] = \core_text::substr($title === '' ? get_string('kind:' . $kind, 'local_aivideo') : $title, 0, 255);
        $now = self::now();
        $jobid = (int)$DB->insert_record(self::TABLE, (object)($data + [
            'courseid' => $coursecontext->instanceid,
            'contextid' => $context->id,
            'userid' => $userid,
            'jobkind' => $kind,
            'status' => self::QUEUED,
            'timecreated' => $now,
            'timemodified' => $now,
        ]));
        process_job::queue($jobid);
        job_log::add($jobid, self::QUEUED, 'created');
        job_created::create_from_job(self::get($jobid), self::actor())->trigger();
        return $jobid;
    }

    /**
     * A job with numbers as integers and lists decoded.
     *
     * @param int $jobid Job id.
     * @return \stdClass|null
     */
    public static function get(int $jobid): ?\stdClass {
        global $DB;
        $job = $DB->get_record(self::TABLE, ['id' => $jobid]);
        if (!$job) {
            return null;
        }
        $numbers = ['id', 'courseid', 'contextid', 'userid', 'claimexpires', 'sourcefileid', 'bbbrecordingid', 'parentid',
            'chapterid', 'progress', 'attempts', 'timecreated', 'timemodified'];
        foreach ($numbers as $field) {
            $job->$field = (int)$job->$field;
        }
        foreach (self::JSON as $field) {
            $job->$field = json_decode((string)$job->$field, true) ?: [];
        }
        return $job;
    }

    /**
     * Whether a job is still being worked on.
     *
     * @param \stdClass $job Job.
     * @return bool
     */
    public static function is_active(\stdClass $job): bool {
        return in_array($job->status, self::ACTIVE, true);
    }

    /**
     * Whether a user may cancel or restart a job: their own, or any with the permission to manage jobs.
     *
     * @param \stdClass $job Job, or a record with contextid, userid and jobkind.
     * @param int $userid User.
     * @return bool
     */
    public static function can_control(\stdClass $job, int $userid): bool {
        $context = \context::instance_by_id((int)$job->contextid, IGNORE_MISSING);
        if (!$context) {
            return false;
        }
        return has_capability('local/aivideo:manage', $context, $userid)
            || ((int)$job->userid === $userid && has_capability(self::KINDS[$job->jobkind], $context, $userid));
    }

    /**
     * Have the video made from a storyboard that waits for its teacher.
     *
     * @param int $jobid Job id.
     * @return bool False when no storyboard is waiting.
     */
    public static function make_video(int $jobid): bool {
        if (!self::switch_status($jobid, [self::REVIEW], self::SUBMITTING, true)) {
            return false;
        }
        process_job::queue($jobid);
        job_log::add($jobid, self::SUBMITTING, 'requested');
        video_requested::create_from_job(self::get($jobid), self::actor())->trigger();
        return true;
    }

    /**
     * Go back to the storyboard of a video that is finished, was cancelled or could not be made. Copies of a finished video that
     * are used in the course stay as they are.
     *
     * @param int $jobid Job id.
     * @return bool False when the job is active or has no complete storyboard.
     */
    public static function reopen(int $jobid): bool {
        $job = self::get($jobid);
        $from = [self::READY, self::FAILED, self::CANCELLED];
        if (!$job || !storyboard::is_complete($job) || !self::switch_status($jobid, $from, self::REVIEW, true)) {
            return false;
        }
        job_log::add($jobid, self::REVIEW, 'reopened');
        storyboard_reopened::create_from_job($job, self::actor())->trigger();
        return true;
    }

    /**
     * Stop a job. A step that is running right now finishes, but its result is thrown away. A storyboard is kept.
     *
     * @param int $jobid Job id.
     * @return bool False when the job had finished already.
     */
    public static function cancel(int $jobid): bool {
        $before = self::get($jobid);
        if (!$before || !self::switch_status($jobid, self::ACTIVE, self::CANCELLED, storyboard::is_complete($before))) {
            return false;
        }
        self::drop_external($before);
        $job = self::get($jobid);
        self::drop_source($job);
        job_log::add($jobid, self::CANCELLED, 'cancelled');
        job_cancelled::create_from_job($job, self::actor())->trigger();
        return true;
    }

    /**
     * Start a failed or cancelled job again from the beginning, or throw a plan away and make a new one.
     *
     * @param int $jobid Job id.
     * @return bool False when the job is active or ready.
     */
    public static function restart(int $jobid): bool {
        if (!self::switch_status($jobid, [self::REVIEW, self::FAILED, self::CANCELLED], self::QUEUED)) {
            return false;
        }
        process_job::queue($jobid);
        job_log::add($jobid, self::QUEUED, 'restarted');
        job_restarted::create_from_job(self::get($jobid), self::actor())->trigger();
        return true;
    }

    /**
     * Remove a job that is not being worked on, with its transcript and files.
     *
     * @param int $jobid Job id.
     * @return bool False when the job is active or gone.
     */
    public static function delete(int $jobid): bool {
        $job = self::get($jobid);
        if (!$job || self::is_active($job)) {
            return false;
        }
        self::delete_where('id = :id', ['id' => $jobid]);
        job_deleted::create_from_job($job, self::actor())->trigger();
        return true;
    }

    /**
     * Change the status of a job only when it still has one of the expected statuses. What it worked out so far is dropped, except
     * for the storyboard when it is to be kept.
     *
     * @param int $jobid Job id.
     * @param string[] $from Expected statuses.
     * @param string $to New status.
     * @param bool $keepstoryboard Whether the storyboard stays.
     * @return bool Whether this call changed it.
     */
    private static function switch_status(int $jobid, array $from, string $to, bool $keepstoryboard = false): bool {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('local_aivideo')->get_lock('status' . $jobid, 10);
        if (!$lock) {
            return false;
        }
        try {
            [$insql, $params] = $DB->get_in_or_equal($from, SQL_PARAMS_NAMED, 'from');
            $params += ['id' => $jobid];
            if (!$DB->record_exists_select(self::TABLE, "id = :id AND status $insql", $params)) {
                return false;
            }
            $drop = $keepstoryboard ? '' : 'storyboardjson = NULL,';
            // Without the claim, a worker that is busy with the job cannot store anything any more.
            $DB->execute(
                'UPDATE {' . self::TABLE . "}
                    SET status = :newstatus, claimtoken = NULL, claimexpires = 0, attempts = 0, progress = 0,
                        errormessage = NULL, externaljobid = NULL, contextbundle = NULL, $drop
                        timemodified = :now
                  WHERE id = :id AND status $insql",
                $params + ['newstatus' => $to, 'now' => self::now()]
            );
            return $DB->record_exists(self::TABLE, ['id' => $jobid, 'status' => $to]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Remove the files a job worked with.
     *
     * @param \stdClass $job Job.
     */
    public static function drop_source(\stdClass $job): void {
        get_file_storage()->delete_area_files($job->contextid, 'local_aivideo', self::SOURCEAREA, $job->id);
    }

    /**
     * Let the video worker or ComfyUI stop the work on a video or one of its clips.
     *
     * @param \stdClass $job Job.
     */
    public static function drop_external(\stdClass $job): void {
        if ($job->jobkind === 'create' && (string)$job->externaljobid !== '') {
            forget_video::queue($job->externaljobid);
        }
    }

    /**
     * Remove jobs with their transcripts, chapters, notes and files, and with the jobs that built on them.
     *
     * @param string $select Condition on the job table.
     * @param array $params Named parameters.
     * @return int Number of jobs removed.
     */
    public static function delete_where(string $select, array $params): int {
        global $DB;
        $jobs = $DB->get_records_select_menu(self::TABLE, $select, $params, 'id', 'id, contextid');
        $rendering = "($select) AND externaljobid IS NOT NULL AND jobkind = 'create'";
        foreach ($DB->get_records_select(self::TABLE, $rendering, $params, 'id', 'id, jobkind, externaljobid') as $job) {
            self::drop_external($job);
        }
        $searched = $DB->get_fieldset_select(
            self::TABLE,
            'contextid',
            "($select) AND status = :searchstatus AND jobkind = :searchkind",
            $params + ['searchstatus' => self::READY, 'searchkind' => 'transcribe']
        );
        $fs = get_file_storage();
        foreach ($jobs as $jobid => $contextid) {
            foreach ([...self::FILEAREAS, self::SOURCEAREA, self::MATERIALAREA, clips::AREA] as $area) {
                $fs->delete_area_files((int)$contextid, 'local_aivideo', $area, (int)$jobid);
            }
            self::delete_where('parentid = :parentid', ['parentid' => $jobid]);
            $DB->delete_records(self::SEGMENTS, ['jobid' => $jobid]);
            $DB->delete_records(chapters::TABLE, ['jobid' => $jobid]);
            $DB->delete_records(job_log::TABLE, ['jobid' => $jobid]);
            $DB->delete_records(self::TABLE, ['id' => $jobid]);
        }
        self::refresh_search(array_map('intval', $searched));
        return count($jobs);
    }

    /**
     * Have the search read places again whose transcripts changed. Places that are gone are cleaned up by the hub.
     *
     * @param int[] $contextids Activities and courses.
     */
    public static function refresh_search(array $contextids): void {
        foreach (array_unique($contextids) as $contextid) {
            $context = \context::instance_by_id($contextid, IGNORE_MISSING);
            if ($context) {
                api::refresh_index($context);
            }
        }
    }

    /**
     * Take a person out of the jobs. Unfinished work is removed. Finished transcripts and videos
     * belong to the course: they stay, without the person and what they wrote.
     *
     * @param int $userid User.
     * @param int[]|null $contextids Only in these contexts, null for everywhere.
     */
    public static function forget_user(int $userid, ?array $contextids = null): void {
        global $DB;
        if ($contextids === []) {
            return;
        }
        $select = 'userid = :userid';
        $params = ['userid' => $userid];
        if ($contextids !== null) {
            [$insql, $inparams] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED, 'ctx');
            $select .= " AND contextid $insql";
            $params += $inparams;
        }
        self::delete_where($select . ' AND status <> :ready', $params + ['ready' => self::READY]);
        $DB->execute('UPDATE {' . self::TABLE . "}
                         SET userid = 0, teacherprompt = NULL, optionsjson = NULL, contextbundle = NULL
                       WHERE $select", $params);
    }

    /**
     * The current time.
     *
     * @return int
     */
    public static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * Who does something right now, for events. Cron and command line scripts are recorded as 0.
     *
     * @return int
     */
    public static function actor(): int {
        global $USER;
        $cli = CLI_SCRIPT && !(defined('PHPUNIT_TEST') && PHPUNIT_TEST);
        return isloggedin() && !isguestuser() && !$cli ? (int)$USER->id : 0;
    }
}
