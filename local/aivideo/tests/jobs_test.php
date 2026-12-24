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

use local_aivideo\local\jobs;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\jobs::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\pipelines::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\observer::class)]
/**
 * Creating, stopping, restarting and removing jobs.
 *
 * @covers     \local_aivideo\local\jobs
 * @covers     \local_aivideo\local\pipelines
 * @covers     \local_aivideo\observer
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class jobs_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * A new job is queued, logged and stored with its material.
     */
    public function test_create(): void {
        global $DB;
        $this->scripted_pipeline();
        [$course, $context, $teacher] = $this->course();
        $this->setUser($teacher);
        $sink = $this->redirectEvents();
        $id = jobs::create('transcribe', $context, ['title' => ' Lecture 3 ', 'sourcecmids' => [5 => 7]], (int)$teacher->id);
        $job = jobs::get($id);
        $this->assertSame(
            ['Lecture 3', 'queued', (int)$course->id, (int)$context->id, (int)$teacher->id, [7], []],
            [$job->title, $job->status, $job->courseid, $job->contextid, $job->userid, $job->sourcecmids, $job->sourceurls]
        );
        $this->assertCount(1, $this->tasks());
        $this->assertSame('local_aivideo', $this->tasks()[0]->get_component());
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\job_created);
        $this->assertCount(1, $events);
        $this->assertEquals($teacher->id, reset($events)->userid);
        $this->assertSame('created', $DB->get_field('local_aivideo_logs', 'message', ['jobid' => $id]));

        $automatic = jobs::get(jobs::create('transcribe', $context, [], 0));
        $this->assertSame('Transcript and captions', $automatic->title);
    }

    /**
     * Every kind of job needs its permission.
     */
    public function test_create_needs_permission(): void {
        $this->scripted_pipeline();
        [, $context, , $student] = $this->course();
        $this->expectException(\required_capability_exception::class);
        jobs::create('transcribe', $context, [], (int)$student->id);
    }

    /**
     * Unknown kinds are refused before anything is stored.
     */
    public function test_create_without_pipeline(): void {
        global $DB;
        $this->resetAfterTest();
        [, $context] = $this->course();
        try {
            jobs::create('unknown', $context, [], 0);
            $this->fail('A job without a pipeline was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('codingerror', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records(jobs::TABLE));
    }

    /**
     * Callers cannot set internal fields, and jobs always belong to a course.
     */
    public function test_create_checks_input(): void {
        $this->scripted_pipeline();
        [, $context] = $this->course();
        $wrong = [['transcribe', $context, ['status' => 'ready']], ['dance', $context, []],
            ['transcribe', \context_system::instance(), []]];
        foreach ($wrong as [$kind, $place, $data]) {
            try {
                jobs::create($kind, $place, $data, 0);
                $this->fail('Wrong input was accepted.');
            } catch (\coding_exception $e) {
                $this->assertStringContainsString('known', $e->getMessage());
            }
        }
    }

    /**
     * Active jobs can be cancelled, unsuccessful ones started again, and nothing else.
     */
    public function test_cancel_and_restart(): void {
        $this->scripted_pipeline();
        [$course] = $this->course();
        $job = $this->generator()->create_job(['courseid' => $course->id, 'status' => jobs::POLLING, 'progress' => 40]);
        $sink = $this->redirectEvents();
        $this->assertFalse(jobs::restart($job->id));
        $this->assertTrue(jobs::cancel($job->id));
        $this->assertFalse(jobs::cancel($job->id));
        $this->assertSame([], $this->tasks());
        $this->assertTrue(jobs::restart($job->id));
        $this->assertFalse(jobs::restart($job->id));
        $this->assertCount(1, $this->tasks());
        $job = jobs::get($job->id);
        $this->assertSame([jobs::QUEUED, 0], [$job->status, $job->progress]);
        $this->assertSame(
            [event\job_cancelled::class, event\job_restarted::class],
            array_map('get_class', $sink->get_events())
        );
        $ready = $this->generator()->create_job(['courseid' => $course->id, 'status' => jobs::READY]);
        $this->assertFalse(jobs::cancel($ready->id));
        $this->assertFalse(jobs::restart($ready->id));
    }

    /**
     * People control their own jobs, managers all of them.
     */
    public function test_can_control(): void {
        $this->resetAfterTest();
        [$course, , $teacher, $student] = $this->course();
        $manager = $this->getDataGenerator()->create_and_enrol($course, 'manager');
        $job = $this->generator()->create_job(['courseid' => $course->id, 'userid' => $teacher->id]);
        $this->assertTrue(jobs::can_control($job, (int)$teacher->id));
        $this->assertTrue(jobs::can_control($job, (int)$manager->id));
        $this->assertFalse(jobs::can_control($job, (int)$student->id));
        $other = $this->generator()->create_job(['courseid' => $course->id, 'userid' => $manager->id]);
        $this->assertFalse(jobs::can_control($other, (int)$teacher->id));
    }

    /**
     * Results go with the activity or course they belong to.
     */
    public function test_deleted_with_activity_and_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $context] = $this->course();
        $inmodule = $this->generator()->create_job(['contextid' => $context->id, 'status' => jobs::READY]);
        $this->generator()->create_result($inmodule);
        $incourse = $this->generator()->create_job(['courseid' => $course->id, 'status' => jobs::READY]);
        $this->generator()->create_result($incourse);

        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($course)->delete((int)$context->instanceid);
        } else {
            course_delete_module($context->instanceid);
        }
        $this->assertNull(jobs::get($inmodule->id));
        $this->assertNotNull(jobs::get($incourse->id));
        $this->assertSame(1, $DB->count_records(jobs::SEGMENTS));

        delete_course($course, false);
        $this->assertSame(0, $DB->count_records(jobs::TABLE));
        $this->assertSame(0, $DB->count_records(jobs::SEGMENTS));
        $this->assertSame(0, $DB->count_records('files', ['component' => 'local_aivideo']));
    }

    /**
     * A deleted user leaves finished course material behind, without a name.
     */
    public function test_user_deleted(): void {
        $this->resetAfterTest();
        [$course, , $teacher] = $this->course();
        $data = ['courseid' => $course->id, 'userid' => $teacher->id, 'teacherprompt' => 'For my class'];
        $ready = $this->generator()->create_job($data + ['status' => jobs::READY]);
        $queued = $this->generator()->create_job($data);
        delete_user($teacher);
        $this->assertNull(jobs::get($queued->id));
        $ready = jobs::get($ready->id);
        $this->assertSame([0, null], [$ready->userid, $ready->teacherprompt]);
    }
}
