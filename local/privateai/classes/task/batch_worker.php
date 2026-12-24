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

namespace local_privateai\task;

use local_privateai\api;
use local_privateai\job\registry;
use local_privateai\local\policy;
use local_privateai\local\schedule_guard;
use local_privateai\node_guard;
use local_privateai\policy_exception;
use local_privateai\server_exception;

/**
 * Runs one queued background job. Custom data: jobid.
 *
 * While a breaker keeps AI from answering, the job stays queued and does not use up an attempt.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class batch_worker extends \core\task\adhoc_task {
    /** @var int Attempts before a job is marked failed. */
    private const MAX_ATTEMPTS = 3;

    #[\Override]
    public function get_name(): string {
        return get_string('task:batchworker', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        if (!node_guard::enforce_or_requeue($this)) {
            return;
        }
        $jobid = (int)(((array)$this->get_custom_data())['jobid'] ?? 0);
        $job = api::get_job($jobid);
        if (!$job || in_array($job->status, [api::JOB_DONE, api::JOB_FAILED], true)) {
            return;
        }
        if (policy::get_block($job->userid, \context::instance_by_id($job->contextid, IGNORE_MISSING) ?: null)) {
            policy::defer($this);
            return;
        }
        $heavy = (string)($job->payload['_heavy'] ?? '');
        if ($heavy !== '' && !schedule_guard::enforce_or_defer($this, $heavy)) {
            return;
        }
        $DB->update_record('local_privateai_jobs', (object)['id' => $jobid, 'status' => api::JOB_RUNNING,
            'attempts' => $job->attempts + 1, 'timemodified' => time()]);
        $handler = registry::get_handler($job->jobtype);
        try {
            if (!$handler) {
                throw new \moodle_exception('error:unknownjob', 'local_privateai', '', s($job->jobtype));
            }
            $result = $handler->handle($job);
            $DB->update_record('local_privateai_jobs', (object)['id' => $jobid, 'status' => api::JOB_DONE,
                'result' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'error' => null,
                'timemodified' => time()]);
            mtrace("local_privateai: job $jobid ({$job->component}/{$job->jobtype}) done.");
            $this->finished($job, true);
        } catch (policy_exception $e) {
            // A breaker was switched on while the job ran.
            $DB->update_record('local_privateai_jobs', (object)['id' => $jobid, 'status' => api::JOB_QUEUED,
                'attempts' => $job->attempts, 'timemodified' => time()]);
            policy::defer($this);
        } catch (\Throwable $e) {
            $final = $job->attempts + 1 >= self::MAX_ATTEMPTS;
            $DB->update_record('local_privateai_jobs', (object)['id' => $jobid,
                'status' => $final ? api::JOB_FAILED : api::JOB_QUEUED,
                'error' => \core_text::substr(server_exception::message_for_user($e), 0, 2000), 'timemodified' => time()]);
            mtrace("local_privateai: job $jobid failed: " . server_exception::detail_of($e));
            if ($final) {
                $this->finished($job, false);
                return;
            }
            // Let the task API retry with its back-off.
            throw $e;
        }
    }

    /**
     * Fire the event and notify the user.
     *
     * @param \stdClass $job Job.
     * @param bool $success Outcome.
     */
    private function finished(\stdClass $job, bool $success): void {
        $context = \context::instance_by_id($job->contextid, IGNORE_MISSING) ?: \context_system::instance();
        \local_privateai\event\job_completed::create([
            'objectid' => $job->id,
            'context' => $context,
            'userid' => 0,
            'relateduserid' => $job->userid ?: null,
            'other' => ['automatic' => true, 'component' => $job->component, 'jobtype' => $job->jobtype,
                'success' => $success],
        ])->trigger();
        if ($job->userid && !empty($job->payload['_notify'])) {
            $message = new \core\message\message();
            $message->component = 'local_privateai';
            $message->name = 'jobfinished';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $job->userid;
            $message->subject = get_string($success ? 'notify:jobdone' : 'notify:jobfailed', 'local_privateai', $job->jobtype);
            $message->fullmessage = $message->subject;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '';
            $message->smallmessage = $message->subject;
            $message->notification = 1;
            $message->contexturl = (new \moodle_url('/local/privateai/index.php'))->out(false);
            $message->contexturlname = get_string('pluginname', 'local_privateai');
            message_send($message);
        }
    }
}
