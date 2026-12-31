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

namespace local_privateai;

use local_privateai\task\batch_worker;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(batch_worker::class)]
/**
 * Work in the background: it is done once, tried again after a fault, and given up in the end.
 *
 * @covers     \local_privateai\task\batch_worker
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class batch_worker_test extends \advanced_testcase {
    use testcase_trait;

    /** @var local\mock_backend Stand-in for the model server. */
    private local\mock_backend $mock;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock = $this->pai()->setup_mock();
        $this->setUser($this->getDataGenerator()->create_user());
    }

    /**
     * Run a job.
     *
     * @param int $id Job.
     * @return \stdClass The job afterwards.
     */
    private function work(int $id): \stdClass {
        $task = new batch_worker();
        $task->set_custom_data((object)['jobid' => $id]);
        ob_start();
        try {
            $task->execute();
        } finally {
            ob_end_clean();
        }
        return api::get_job($id);
    }

    /**
     * Try a job while the model server fails.
     *
     * @param int $id Job.
     * @return bool Whether Moodle will try again.
     */
    private function fails(int $id): bool {
        try {
            $this->work($id);
            return false;
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * Somebody who asked for a message gets one, others do not.
     */
    public function test_done(): void {
        $messages = $this->redirectMessages();
        $events = $this->redirectEvents();
        $quiet = api::enqueue_job('local_privateai', 'complete', ['prompt' => 'Hello']);
        $loud = api::enqueue_job('local_privateai', 'complete', ['prompt' => 'Hello'], null, ['notify' => true]);
        $this->assertSame(api::JOB_DONE, $this->work($quiet)->status);
        $this->assertCount(0, $messages->get_messages());
        $job = $this->work($loud);
        $this->assertSame([api::JOB_DONE, 1], [$job->status, $job->attempts]);
        $this->assertNotEmpty($job->result);
        $this->assertCount(1, $messages->get_messages());
        $done = array_filter($events->get_events(), fn($event): bool => $event instanceof event\job_completed);
        $this->assertCount(2, $done);
        $this->assertTrue(end($done)->other['success']);

        // Cron starts the same task a second time: nothing is asked or sent again.
        $requests = count($this->mock->requests);
        $this->work($loud);
        $this->assertCount($requests, $this->mock->requests);
        $this->assertCount(1, $messages->get_messages());
    }

    /**
     * Three attempts, then the person hears that it did not work. The message does not name the server.
     */
    public function test_given_up(): void {
        $messages = $this->redirectMessages();
        $this->mock->errors['/api/chat'] = 'Connection refused by 10.1.2.3';
        $id = api::enqueue_job('local_privateai', 'complete', ['prompt' => 'Hello'], null, ['notify' => true]);
        $this->assertTrue($this->fails($id));
        $this->assertSame(api::JOB_QUEUED, api::get_job($id)->status);
        $this->assertTrue($this->fails($id));
        $this->assertCount(0, $messages->get_messages());
        $this->assertFalse($this->fails($id), 'Moodle would try for ever');
        $job = api::get_job($id);
        $this->assertSame([api::JOB_FAILED, 3], [$job->status, $job->attempts]);
        $this->assertStringNotContainsString('10.1.2.3', $job->error);
        $this->assertCount(1, $messages->get_messages());
        $this->assertStringContainsString('could not be completed', $messages->get_messages()[0]->subject);
    }

    /**
     * The server is back at the second attempt: the old error is gone.
     */
    public function test_works_the_second_time(): void {
        $this->mock->errors['/api/chat'] = 'Busy';
        $id = api::enqueue_job('local_privateai', 'complete', ['prompt' => 'Hello']);
        $this->assertTrue($this->fails($id));
        $this->mock->errors = [];
        $job = $this->work($id);
        $this->assertSame([api::JOB_DONE, null, 2], [$job->status, $job->error, $job->attempts]);
    }

    /**
     * A job whose plugin was removed, whose course is gone, or which does not exist any more.
     */
    public function test_things_that_are_gone(): void {
        global $DB;
        $id = api::enqueue_job('local_privateai', 'complete', ['prompt' => 'Hello']);
        $DB->set_field('local_privateai_jobs', 'jobtype', 'removed_plugin', ['id' => $id]);
        $this->assertTrue($this->fails($id));

        $course = $this->getDataGenerator()->create_course();
        $id = api::enqueue_job('local_privateai', 'complete', ['prompt' => 'Hi'], \context_course::instance($course->id));
        delete_course($course, false);
        $this->assertSame([true, true, false], [$this->fails($id), $this->fails($id), $this->fails($id)]);
        $this->assertSame(api::JOB_FAILED, api::get_job($id)->status);
        $this->assertSame([], $this->mock->requests);

        $DB->delete_records('local_privateai_jobs');
        $task = new batch_worker();
        $task->set_custom_data((object)['jobid' => $id]);
        $task->execute();
        $task->set_custom_data(null);
        $task->execute();
        $this->assertSame(0, $DB->count_records('local_privateai_jobs'));
    }

    /**
     * Work that is not known, or a kind of heavy work that does not exist, is refused at once and leaves nothing.
     */
    public function test_refused(): void {
        global $DB;
        foreach ([['fly_to_the_moon', []], ['complete', ['heavy' => 'moon']]] as [$type, $options]) {
            try {
                api::enqueue_job('local_privateai', $type, [], null, $options);
                $this->fail($type);
            } catch (\moodle_exception $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $this->assertSame(0, $DB->count_records('local_privateai_jobs'));
    }
}
