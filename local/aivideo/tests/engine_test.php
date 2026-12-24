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

namespace local_aivideo;

use local_aivideo\local\engine;
use local_aivideo\local\jobs;
use local_aivideo\pipeline\step;
use local_aivideo\task\process_job;
use local_privateai\local\policy;
use local_privateai\local\schedule_guard;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\engine::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\task\process_job::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\pipeline\step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\job_log::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\notifier::class)]
/**
 * Working on jobs step by step.
 *
 * @covers     \local_aivideo\local\engine
 * @covers     \local_aivideo\task\process_job
 * @covers     \local_aivideo\pipeline\step
 * @covers     \local_aivideo\local\job_log
 * @covers     \local_aivideo\local\notifier
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class engine_test extends \advanced_testcase {
    use testcase_trait;

    /** @var scripted_pipeline Pipeline. */
    private scripted_pipeline $pipeline;

    /** @var \stdClass Teacher who starts the jobs. */
    private \stdClass $teacher;

    /** @var \context Context of the jobs. */
    private \context $context;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->pipeline = $this->scripted_pipeline();
        [, $this->context, $this->teacher] = $this->course();
    }

    /**
     * Start a job.
     *
     * @return int Job id.
     */
    private function start(): int {
        return jobs::create('transcribe', $this->context, ['title' => 'Lecture 3'], (int)$this->teacher->id);
    }

    /**
     * Seconds until the only queued task runs.
     *
     * @return int
     */
    private function delay(): int {
        return $this->tasks()[0]->get_next_run_time() - jobs::now();
    }

    /**
     * A job goes through its steps, asks the worker less and less often, and its owner hears about the result.
     */
    public function test_steps(): void {
        global $DB;
        $this->mock_clock_with_frozen();
        $this->pipeline->script = [
            new step(jobs::SUBMITTING, 10, ['language' => 'de']),
            new step(jobs::POLLING, 20, ['externaljobid' => 'w-1']),
            new step(jobs::POLLING, 40),
            new step(jobs::POLLING, 60),
            new step(jobs::IMPORTING, 250),
            new step(jobs::READY, 0),
        ];
        $id = $this->start();
        $job = $this->run_task();
        $this->assertSame([jobs::SUBMITTING, 10, 'de'], [$job->status, $job->progress, $job->language]);
        $this->run_task();
        $this->assertSame(15, $this->delay());
        $this->run_task();
        $this->assertSame(30, $this->delay());
        $this->run_task();
        $this->assertSame(60, $this->delay());
        $job = $this->run_task();
        $this->assertSame([jobs::IMPORTING, 99, null], [$job->status, $job->progress, $job->claimtoken]);

        $messages = $this->redirectMessages();
        $events = $this->redirectEvents();
        $job = $this->run_task();
        $this->assertSame([jobs::READY, 100, 'w-1'], [$job->status, $job->progress, $job->externaljobid]);
        $this->assertSame([], $this->tasks());
        $this->assertSame(
            ['extracting', 'submitting', 'polling', 'polling', 'polling', 'importing'],
            $this->pipeline->calls
        );
        $finished = array_values(array_filter($events->get_events(), fn($e) => $e instanceof event\job_finished));
        $this->assertSame([0, true], [(int)$finished[0]->userid, $finished[0]->other['success']]);
        $this->assertCount(1, $messages->get_messages());
        $message = $messages->get_messages()[0];
        $this->assertSame(['Ready: Lecture 3', (string)$this->teacher->id], [$message->subject, (string)$message->useridto]);
        $this->assertStringContainsString('/local/aivideo/transcript.php?id=' . $id, $message->contexturl);
        $this->assertSame(
            ['created', 'entered', 'entered', 'entered', 'entered'],
            array_values($DB->get_records_menu('local_aivideo_logs', ['jobid' => $id], 'id', 'id, message'))
        );
    }

    /**
     * A failing step is tried three times with growing pauses, then the owner learns why.
     */
    public function test_errors(): void {
        global $DB;
        $this->mock_clock_with_frozen();
        $error = new \moodle_exception('error:nomedia', 'local_privateai');
        $this->pipeline->script = [$error, $error, $error];
        $id = $this->start();
        $job = $this->run_task();
        $this->assertSame([jobs::EXTRACTING, 1, $error->getMessage()], [$job->status, $job->attempts, $job->errormessage]);
        $this->assertSame(MINSECS, $this->delay());
        $this->run_task();
        $this->assertSame(4 * MINSECS, $this->delay());
        $messages = $this->redirectMessages();
        $this->assertSame(jobs::FAILED, $this->run_task()->status);
        $this->assertSame([], $this->tasks());
        $this->assertSame('We could not finish: Lecture 3', $messages->get_messages()[0]->subject);
        $this->assertStringContainsString($error->getMessage(), $messages->get_messages()[0]->fullmessage);
        $this->assertSame(
            3,
            $DB->count_records('local_aivideo_logs', ['jobid' => $id, 'message' => 'local_privateai/error:nomedia'])
        );
    }

    /**
     * A step that works again starts counting anew.
     */
    public function test_attempts_start_again(): void {
        $error = new \moodle_exception('error:nomedia', 'local_privateai');
        $this->pipeline->script = [$error, $error, new step(jobs::PLANNING, 10), $error];
        $this->start();
        $this->run_task();
        $this->run_task();
        $job = $this->run_task();
        $this->assertSame([jobs::PLANNING, 0, null], [$job->status, $job->attempts, $job->errormessage]);
        $this->assertSame([jobs::PLANNING, 1], [$this->run_task()->status, jobs::get($job->id)->attempts]);
    }

    /**
     * Errors that will not go away fail at once. Technical details stay out of sight.
     */
    public function test_permanent_and_technical_errors(): void {
        $this->redirectMessages();
        $this->pipeline->script = [new permanent_exception('error:mediatype', 'local_privateai', '', 'pdf')];
        $this->start();
        $this->assertSame(jobs::FAILED, $this->run_task()->status);

        foreach ([new \TypeError('secret path'), new \dml_exception('dmlreadexception', 'secret table')] as $error) {
            $this->pipeline->script = [$error];
            $id = $this->start();
            $this->assertSame(get_string('error:unexpected', 'local_aivideo'), $this->run_task()->errormessage);
            jobs::cancel($id);
            $this->run_task();
        }
    }

    /**
     * Only one worker does a step. An expired claim can be taken over, and the first worker's result is then ignored.
     */
    public function test_claims(): void {
        $clock = $this->mock_clock_with_frozen();
        $id = $this->start();
        $job = jobs::get($id);
        $first = engine::claim($job, MINSECS);
        $this->assertSame(jobs::EXTRACTING, $first->status);
        $this->assertNull(engine::claim($job, MINSECS), 'The status changed.');
        $this->assertNull(engine::claim($first, MINSECS), 'The claim is still valid.');
        $clock->bump(MINSECS + 1);
        $second = engine::claim(jobs::get($id), MINSECS);
        $this->assertSame(2, $second->attempts);

        engine::fail($first, 'Too late', 'late');
        $job = jobs::get($id);
        $this->assertSame([jobs::EXTRACTING, $second->claimtoken, null], [$job->status, $job->claimtoken, $job->errormessage]);
    }

    /**
     * A job cancelled during a step stays cancelled.
     */
    public function test_cancel_during_step(): void {
        $messages = $this->redirectMessages();
        $this->pipeline->script = [function (\stdClass $job): step {
            jobs::cancel($job->id);
            return new step(jobs::READY, 100);
        }];
        $this->start();
        $this->assertSame(jobs::CANCELLED, $this->run_task()->status);
        $this->assertSame([], $this->tasks());
        $this->assertCount(0, $messages->get_messages());
    }

    /**
     * Jobs whose worker disappeared are picked up again, but not for ever.
     */
    public function test_recover(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $this->redirectMessages();
        $id = $this->start();
        $this->assertSame(0, engine::recover(), 'The job has a task.');
        for ($try = 1; $try <= engine::MAX_ATTEMPTS; $try++) {
            $DB->delete_records('task_adhoc');
            $this->assertNotNull(engine::claim(jobs::get($id), HOURSECS));
            $clock->bump(30 * MINSECS);
            $this->assertSame(0, engine::recover(), 'The worker may still be busy.');
            $clock->bump(HOURSECS);
            $this->assertSame(1, engine::recover());
            $this->assertSame(0, engine::recover());
        }
        $job = $this->run_task();
        $this->assertSame([jobs::FAILED, get_string('error:stalled', 'local_aivideo')], [$job->status, $job->errormessage]);
        $this->assertSame([], $this->pipeline->calls);
    }

    /**
     * A media worker that never finishes does not keep the job for ever.
     */
    public function test_too_many_polls(): void {
        $this->redirectMessages();
        $job = $this->generator()->create_job(['contextid' => $this->context->id, 'status' => jobs::POLLING]);
        $this->pipeline->script = [new step(jobs::POLLING, 50)];
        process_job::queue($job->id, 0, engine::MAX_POLLS - 1);
        $this->assertSame(get_string('error:toolong', 'local_aivideo'), $this->run_task()->errormessage);
    }

    /**
     * Pause All AI holds jobs back, also when it is switched on during a step, and costs no try.
     */
    public function test_pause(): void {
        policy::set('pause', true);
        $this->start();
        $this->assertSame(jobs::QUEUED, $this->run_task()->status);
        $this->assertSame('local_aivideo', $this->tasks()[0]->get_component());
        $this->assertSame([], $this->pipeline->calls);

        policy::set('pause', false);
        $this->pipeline->script = [function (): step {
            policy::set('pause', true);
            policy::require_open(0);
        }];
        $job = $this->run_task();
        $this->assertSame([jobs::EXTRACTING, 0, null], [$job->status, $job->attempts, $job->claimtoken]);
        $this->assertCount(1, $this->tasks());
    }

    /**
     * Heavy steps wait for Night-Shift, and "Run now" of the hub reaches them.
     */
    public function test_night_shift(): void {
        $hour = (int)(new \DateTimeImmutable('now', \core_date::get_server_timezone_object()))->format('G');
        set_config('nightshift', 1, 'local_privateai');
        set_config('nightshiftstart', ($hour + 2) % 24, 'local_privateai');
        set_config('nightshiftend', ($hour + 3) % 24, 'local_privateai');
        $this->pipeline->heavy = true;
        $this->start();
        $this->assertSame(jobs::QUEUED, $this->run_task()->status);
        $this->assertSame(1, schedule_guard::waiting());
        $this->assertSame(1, schedule_guard::run_now());
        $this->pipeline->script = [new step(jobs::PLANNING, 10)];
        $this->assertSame(jobs::PLANNING, $this->run_task()->status);
    }

    /**
     * While Private AI is off, jobs wait.
     */
    public function test_switched_off(): void {
        $this->start();
        set_config('enabled', 0, 'local_privateai');
        $this->assertSame(jobs::QUEUED, $this->run_task()->status);
        $this->assertGreaterThan(50 * MINSECS, $this->delay());
    }

    /**
     * Jobs that lost their pipeline or their activity end cleanly.
     */
    public function test_missing_parts(): void {
        global $DB;
        $this->redirectMessages();
        $DB->set_field(jobs::TABLE, 'jobkind', 'unknown', ['id' => $this->start()]);
        $this->assertSame(get_string('error:nopipeline', 'local_aivideo'), $this->run_task()->errormessage);

        local\pipelines::replace('transcribe', $this->pipeline);
        $id = $this->start();
        $DB->set_field(jobs::TABLE, 'contextid', 999999, ['id' => $id]);
        $this->assertNull($this->run_task());
    }

    /**
     * Steps cannot invent statuses or change fields that belong to the engine.
     */
    public function test_step_checks(): void {
        foreach ([['failed', []], ['queued', []], ['ready', ['userid' => 2]]] as [$status, $data]) {
            try {
                new step($status, 0, $data);
                $this->fail('A wrong step was accepted.');
            } catch (\coding_exception $e) {
                $this->assertStringContainsString('step', $e->getMessage());
            }
        }
    }
}
