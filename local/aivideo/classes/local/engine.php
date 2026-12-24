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

use local_aivideo\event\job_finished;
use local_aivideo\event\storyboard_ready;
use local_aivideo\permanent_exception;
use local_aivideo\pipeline\pipeline_interface;
use local_aivideo\pipeline\step;
use local_aivideo\task\process_job;
use local_privateai\policy_exception;

/**
 * Does one step of a job at a time, safely on several servers.
 *
 * A worker claims the job with a random token before a step and can store the result only while the token is still its
 * own. Every claim counts as a try, so a step that kills its process is not repeated for ever.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class engine {
    /** @var int Tries of one step before the job fails. */
    public const MAX_ATTEMPTS = 3;

    /** @var int Times the media worker is asked for a result before the job fails, about a day and a half. */
    public const MAX_POLLS = 500;

    /** @var int Longest wait between two questions to the media worker. */
    public const MAX_POLL_DELAY = 5 * MINSECS;

    /** @var int Wait after a safety control stopped a step. */
    public const RESTING_DELAY = 5 * MINSECS;

    /** @var int A job without a waiting task is picked up again when nothing happened for this long. */
    public const LOST_AFTER = 10 * MINSECS;

    /**
     * Do the next step of a job.
     *
     * @param \stdClass $job Job from jobs::get().
     * @param pipeline_interface $pipeline Pipeline for its kind.
     * @param int $polls How often the media worker was asked already.
     */
    public static function run(\stdClass $job, pipeline_interface $pipeline, int $polls = 0): void {
        $job = self::claim($job, max(MINSECS, $pipeline->lease($job)));
        if (!$job) {
            mtrace('local_aivideo: another worker has this job.');
            return;
        }
        if ($job->attempts > self::MAX_ATTEMPTS) {
            // The worker disappeared during the last tries without reporting an error.
            self::fail($job, get_string('error:stalled', 'local_aivideo'), 'stalled');
            return;
        }
        try {
            $step = $pipeline->run($job);
        } catch (policy_exception $e) {
            // Not the fault of the job: wait and do not count the try.
            if (self::store($job, ['attempts' => $job->attempts - 1])) {
                job_log::add($job->id, $job->status, 'resting');
                process_job::queue($job->id, self::RESTING_DELAY, $polls);
            }
            return;
        } catch (\Throwable $e) {
            self::handle_error($job, $e, $polls);
            return;
        }
        self::finish_step($job, $step, $polls);
    }

    /**
     * Claim a job for one step.
     *
     * @param \stdClass $job Job as read before.
     * @param int $lease Seconds the claim is valid.
     * @return \stdClass|null The claimed job, null when another worker has it or it changed meanwhile.
     */
    public static function claim(\stdClass $job, int $lease): ?\stdClass {
        global $DB;
        $token = random_string(40);
        $now = jobs::now();
        $DB->execute(
            'UPDATE {' . jobs::TABLE . '}
                SET claimtoken = :token, claimexpires = :expires, attempts = attempts + 1, status = :newstatus,
                    timemodified = :now
              WHERE id = :id AND status = :oldstatus AND (claimtoken IS NULL OR claimexpires < :now2)',
            ['token' => $token, 'expires' => $now + $lease, 'now' => $now, 'now2' => $now, 'id' => $job->id,
                'oldstatus' => $job->status,
                'newstatus' => $job->status === jobs::QUEUED ? jobs::EXTRACTING : $job->status]
        );
        $claimed = jobs::get($job->id);
        return $claimed && $claimed->claimtoken === $token ? $claimed : null;
    }

    /**
     * Whether a worker still holds its claim, to check before it stores the result of long work.
     *
     * @param \stdClass $job Claimed job.
     * @return bool False when the job was stopped, removed or taken over.
     */
    public static function owns(\stdClass $job): bool {
        global $DB;
        return $DB->record_exists(jobs::TABLE, ['id' => $job->id, 'claimtoken' => $job->claimtoken]);
    }

    /**
     * Pick up jobs whose worker disappeared and that have no task waiting.
     *
     * @return int Number of jobs queued again.
     */
    public static function recover(): int {
        global $DB;
        $waiting = process_job::waiting_jobs();
        $now = jobs::now();
        [$insql, $params] = $DB->get_in_or_equal(jobs::ACTIVE, SQL_PARAMS_NAMED, 'status');
        $jobids = $DB->get_fieldset_select(
            jobs::TABLE,
            'id',
            "status $insql AND timemodified < :lost AND (claimtoken IS NULL OR claimexpires < :now)",
            $params + ['lost' => $now - self::LOST_AFTER, 'now' => $now]
        );
        $lost = array_diff(array_map('intval', $jobids), $waiting);
        foreach ($lost as $jobid) {
            process_job::queue($jobid);
        }
        return count($lost);
    }

    /**
     * Give a job up, tell its owner why.
     *
     * @param \stdClass $job Claimed job.
     * @param string $message Plain explanation for the owner.
     * @param string $code Code for the notes.
     */
    public static function fail(\stdClass $job, string $message, string $code): void {
        $changes = ['status' => jobs::FAILED, 'errormessage' => \core_text::substr($message, 0, 2000)];
        if (self::store($job, $changes)) {
            jobs::drop_source($job);
            jobs::drop_external($job);
            job_log::add($job->id, $job->status, $code, 'error');
            self::finished($job->id, false);
        }
    }

    /**
     * Store the outcome of a step and plan the next one.
     *
     * @param \stdClass $job Claimed job.
     * @param step $step Outcome.
     * @param int $polls How often the media worker was asked already.
     */
    private static function finish_step(\stdClass $job, step $step, int $polls): void {
        $polls = $step->status === jobs::POLLING && $job->status === jobs::POLLING ? $polls + 1 : 0;
        if ($polls >= self::MAX_POLLS) {
            self::fail($job, get_string('error:toolong', 'local_aivideo'), 'toolong');
            return;
        }
        $changes = ['status' => $step->status, 'progress' => $step->progress, 'attempts' => 0, 'errormessage' => null];
        if (!self::store($job, $changes + $step->data)) {
            mtrace('local_aivideo: the job was stopped or taken over, the result of this step is not used.');
            return;
        }
        if ($step->status !== $job->status) {
            job_log::add($job->id, $step->status, 'entered');
        }
        if ($step->status === jobs::READY) {
            self::finished($job->id, true);
            return;
        }
        if ($step->status === jobs::REVIEW) {
            // No task is queued: the job waits until a person goes on.
            $waiting = jobs::get($job->id);
            storyboard_ready::create_from_job($waiting, 0)->trigger();
            notifier::storyboard_ready($waiting);
            return;
        }
        $usual = $step->status === jobs::POLLING ? min(self::MAX_POLL_DELAY, 15 * 2 ** min($polls, 10)) : 0;
        process_job::queue($job->id, $step->delay ?? $usual, $polls);
    }

    /**
     * Try a step again later, or give the job up.
     *
     * @param \stdClass $job Claimed job.
     * @param \Throwable $e Error.
     * @param int $polls How often the media worker was asked already.
     */
    private static function handle_error(\stdClass $job, \Throwable $e, int $polls): void {
        $code = job_log::code($e);
        mtrace('local_aivideo: step ' . $job->status . ' failed: ' . $code);
        // Only errors written for people are shown to people.
        $message = $e instanceof \moodle_exception && !$e instanceof \coding_exception && !$e instanceof \dml_exception
            ? $e->getMessage() : get_string('error:unexpected', 'local_aivideo');
        if ($e instanceof permanent_exception || $job->attempts >= self::MAX_ATTEMPTS) {
            self::fail($job, $message, $code);
            return;
        }
        if (self::store($job, ['errormessage' => \core_text::substr($message, 0, 2000)])) {
            job_log::add($job->id, $job->status, $code, 'warning');
            process_job::queue($job->id, $job->attempts ** 2 * MINSECS, $polls);
        }
    }

    /**
     * Store changes and give the claim back, unless the job was stopped or taken over.
     *
     * @param \stdClass $job Claimed job.
     * @param array $changes Values by field.
     * @return bool Whether the claim was still valid.
     */
    private static function store(\stdClass $job, array $changes): bool {
        global $DB;
        $claim = ['id' => $job->id, 'claimtoken' => $job->claimtoken];
        $changes['timemodified'] = jobs::now();
        $set = implode(', ', array_map(fn(string $field): string => "$field = :set$field", array_keys($changes)));
        $params = [];
        foreach ($changes as $field => $value) {
            $params['set' . $field] = $value;
        }
        $DB->execute('UPDATE {' . jobs::TABLE . "} SET $set WHERE id = :id AND claimtoken = :claimtoken", $params + $claim);
        // The token tells whether the update found the job, and is given back afterwards.
        if (!$DB->record_exists(jobs::TABLE, $claim)) {
            return false;
        }
        $DB->set_field(jobs::TABLE, 'claimtoken', null, $claim);
        return true;
    }

    /**
     * Fire the event and notify the owner.
     *
     * @param int $jobid Job id.
     * @param bool $success Outcome.
     */
    private static function finished(int $jobid, bool $success): void {
        $job = jobs::get($jobid);
        if (!$job) {
            return;
        }
        job_finished::create_from_job($job, 0, ['success' => $success])->trigger();
        notifier::job_finished($job, $success);
    }
}
