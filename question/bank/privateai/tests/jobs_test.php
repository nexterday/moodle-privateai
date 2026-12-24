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

namespace qbank_privateai;

use qbank_privateai\event\questions_written;
use qbank_privateai\local\gate;
use qbank_privateai\local\jobs;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\jobs::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\gate::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\messenger::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\task\run_job::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\task\cleanup::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\event\questions_written::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\event\quiz_checked::class)]
/**
 * Work runs in the background and people hear about it.
 *
 * @covers     \qbank_privateai\local\jobs
 * @covers     \qbank_privateai\local\gate
 * @covers     \qbank_privateai\local\messenger
 * @covers     \qbank_privateai\task\run_job
 * @covers     \qbank_privateai\task\cleanup
 * @covers     \qbank_privateai\event\questions_written
 * @covers     \qbank_privateai\event\quiz_checked
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class jobs_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * A finished job is logged and announced.
     */
    public function test_finished(): void {
        $this->mock();
        [$context, $teacher, $page] = $this->bank();
        $job = $this->write_job($context, $teacher, ['cmids' => [(int)$page->cmid]]);
        $messages = $this->redirectMessages();
        $events = $this->redirectEvents();
        $this->run_tasks();
        $this->assertSame(jobs::DONE, jobs::get($job->id)->status);
        $this->assertCount(1, $messages->get_messages());
        $message = $messages->get_messages()[0];
        $this->assertEquals($teacher->id, $message->useridto);
        $this->assertStringContainsString('Exam', $message->subject);
        $this->assertStringContainsString('review.php?id=' . $job->id, $message->contexturl);
        $logged = array_values(array_filter($events->get_events(), static fn($event): bool => $event instanceof questions_written));
        $this->assertCount(1, $logged);
        $this->assertSame([0, true], [$logged[0]->userid, $logged[0]->other['automatic']]);
        $this->assertEquals($teacher->id, $logged[0]->relateduserid);
        $this->assertStringContainsString('review.php', $logged[0]->get_url()->out(false));
        $this->assertNotEmpty($logged[0]->get_description());
    }

    /**
     * A server that fails is asked three times, then the teacher is told.
     */
    public function test_failure(): void {
        $mock = $this->mock();
        [$context, $teacher, $page] = $this->bank();
        $id = $this->write_job($context, $teacher, ['cmids' => [(int)$page->cmid]])->id;
        $mock->errors['/api/chat'] = 'out of memory';
        $messages = $this->redirectMessages();
        $this->expectOutputRegex('/failed/');
        $this->run_tasks();
        $this->run_tasks();
        $this->assertSame([jobs::QUEUED, 2], [jobs::get($id)->status, jobs::get($id)->attempts]);
        $this->assertCount(0, $messages->get_messages());
        $this->run_tasks();
        $this->assertSame(jobs::FAILED, jobs::get($id)->status);
        $this->assertNotEmpty(jobs::get($id)->error);
        $this->assertCount(1, $messages->get_messages());
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(task\run_job::class));
    }

    /**
     * While AI is switched off the work waits without counting as a failure.
     */
    public function test_waits_while_off(): void {
        $this->mock();
        [$context, $teacher] = $this->bank();
        $id = $this->write_job($context, $teacher)->id;
        set_config('enabled', 0, 'local_privateai');
        $this->run_tasks();
        $this->assertSame([jobs::QUEUED, 0], [jobs::get($id)->status, jobs::get($id)->attempts]);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(task\run_job::class));
    }

    /**
     * Who lost the right meanwhile gets nothing, and a deleted job ends quietly.
     */
    public function test_rights_and_deletion(): void {
        global $DB;
        $mock = $this->mock();
        [$context, $teacher, $page] = $this->bank();
        $this->assertTrue(gate::can_write($context, (int)$teacher->id));
        $job = $this->write_job($context, $teacher, ['cmids' => [(int)$page->cmid]]);
        $gone = $this->write_job($context, $teacher);
        jobs::delete($gone->id);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('qbank/privateai:generate', CAP_PROHIBIT, $role, $context->id, true);
        $this->assertFalse(gate::can_write($context, (int)$teacher->id));
        $this->expectOutputRegex('/no longer allowed/');
        $this->run_tasks();
        $this->assertSame(1, jobs::get($job->id)->attempts);
        $this->assertSame([], self::inputs($mock));
    }

    /**
     * A new check replaces the old one. Old jobs and those of deleted quizzes are removed.
     */
    public function test_replace_and_clean_up(): void {
        global $DB;
        $this->mock();
        [$context, $teacher] = $this->bank();
        $first = jobs::start(jobs::CHECK, $context, (int)$teacher->id);
        $second = jobs::start(jobs::CHECK, $context, (int)$teacher->id);
        $this->assertNull(jobs::get($first));
        $this->assertSame($second, jobs::check_of($context)->id);
        $old = $this->write_job($context, $teacher);
        $DB->set_field(jobs::TABLE, 'timemodified', time() - jobs::KEEP - 1, ['id' => $old->id]);
        $lost = $this->write_job($context, $teacher);
        $DB->set_field(jobs::TABLE, 'contextid', 999999, ['id' => $lost->id]);
        $this->expectOutputRegex('/removed 2 old jobs/');
        $task = new task\cleanup();
        $this->assertNotEmpty($task->get_name());
        $task->execute();
        $this->assertSame([$second], array_map('intval', $DB->get_fieldset_select(jobs::TABLE, 'id', '')));
    }

    /**
     * Without an engine that has the task, teachers read whom to ask and administrators get a link.
     */
    public function test_obstacle(): void {
        global $DB;
        $mock = $this->mock();
        [$context, $teacher] = $this->bank();
        $this->assertSame(['message' => '', 'url' => null], gate::obstacle($context, (int)$teacher->id, 'write_questions'));
        $this->assertStringContainsString('update', gate::obstacle($context, (int)$teacher->id, 'unknown')['message']);
        $DB->delete_records('local_privateai_conns', ['kind' => 'engine']);
        \local_privateai\local\engine::reset();
        $obstacle = gate::obstacle($context, (int)$teacher->id, 'write_questions');
        $this->assertStringContainsString('ask your administrator', $obstacle['message']);
        $this->assertSame('', gate::export($obstacle)['obstacleurl']);
        $this->setAdminUser();
        $obstacle = gate::export(gate::obstacle($context, (int)get_admin()->id, 'write_questions'));
        $this->assertStringContainsString('connections.php', $obstacle['obstacleurl']);
        $this->assertSame([], self::inputs($mock));
        set_config('enabled', 0, 'local_privateai');
        $this->assertStringContainsString('not available', gate::obstacle($context, (int)$teacher->id, '')['message']);
    }
}
