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

namespace local_privateai;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

use local_privateai\local\breaker_notice;
use local_privateai\local\context_settings;
use local_privateai\local\policy;

#[\PHPUnit\Framework\Attributes\CoversClass(policy::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(policy_exception::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(breaker_notice::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\breaker_set::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\batch_worker::class)]
/**
 * Site-wide breakers and everything that has to obey them.
 *
 * @covers     \local_privateai\local\policy
 * @covers     \local_privateai\policy_exception
 * @covers     \local_privateai\local\breaker_notice
 * @covers     \local_privateai\external\breaker_set
 * @covers     \local_privateai\task\batch_worker
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class policy_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Assert that a call is refused by a breaker.
     *
     * @param string $breaker Expected breaker.
     * @param callable $call Call.
     */
    private function assert_refused(string $breaker, callable $call): void {
        try {
            $call();
        } catch (policy_exception $e) {
            $this->assertSame($breaker, $e->breaker);
            $this->assertSame($e->getMessage(), local\diagnostics::explain($e));
            return;
        }
        $this->fail("Not refused by $breaker.");
    }

    /**
     * Requests that reached the chat model.
     *
     * @param \local_privateai\local\mock_backend $mock Mock server.
     * @return array[]
     */
    private function chats(\local_privateai\local\mock_backend $mock): array {
        return array_values(array_filter($mock->requests, fn($r) => $r['path'] === '/api/chat'));
    }

    /**
     * Insert a quiz attempt in progress without running the question engine.
     *
     * @param int $courseid Course.
     * @param int $userid User.
     * @return int Attempt id.
     */
    private function open_attempt(int $courseid, int $userid): int {
        global $DB;
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $courseid]);
        return (int)$DB->insert_record('quiz_attempts', (object)['quiz' => $quiz->id, 'userid' => $userid, 'attempt' => 1,
            'uniqueid' => random_int(100000, 999999), 'layout' => '', 'currentpage' => 0, 'preview' => 0,
            'state' => 'inprogress', 'timestart' => time() - 60, 'timefinish' => 0, 'timemodified' => time(),
            'timemodifiedoffline' => 0, 'timecheckstate' => null, 'sumgrades' => null]);
    }

    /**
     * The pause stops every entry point before the AI server is contacted, for people and for automatic work.
     */
    public function test_pause_stops_every_entry_point(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, $cm, $teacher, $student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'chunktext' => 'The median is robust.']);
        $context = \context_course::instance($course->id);
        $this->setUser($student);
        $this->assertFalse(api::get_policy_state($context)['resting']);

        policy::set(policy::PAUSE, true, ['reason' => 'Secret maintenance note']);
        $options = ['component' => 'mod_example'];
        $scope = ['courseid' => $course->id];
        $studentid = (int)$student->id;
        $courseid = (int)$course->id;
        $calls = [
            fn() => api::complete('Hello', $options),
            fn() => api::complete('Hello', $options + ['userid' => 0]),
            fn() => api::complete_structured('Hello', ['type' => 'object'], $options),
            fn() => api::embed(['Hello'], $options),
            fn() => api::search('median', $scope),
            fn() => api::query('What is the median?', $scope),
            fn() => api::stream('What is the median?', fn() => null, $scope),
            fn() => study_tools::run('summary', $studentid, $courseid, 0),
            fn() => quiz_tools::generate((int)$teacher->id, $courseid, 0, '', 3, ['multichoice'], 'easy'),
        ];
        foreach ($calls as $call) {
            $this->assert_refused(policy::PAUSE, $call);
        }
        $this->assertSame([], $mock->requests);

        foreach (
            ['local_privateai_ask' => ['question' => 'What is the median?', 'courseid' => $courseid],
                'local_privateai_study_tool' => ['tool' => 'summary', 'courseid' => $courseid]] as $function => $args
        ) {
            $response = $this->ws($function, $args);
            $this->assertTrue($response['error'], $function);
            $this->assertSame('error:resting_pause', $response['exception']->errorcode, $function);
        }
        $this->assertSame([], $mock->requests);

        $state = api::get_policy_state($context);
        $this->assertTrue($state['resting']);
        $this->assertSame('pause', $state['breaker']);
        $this->assertStringContainsString(get_string('breaker:returnslater', 'local_privateai'), $state['message']);
        $this->assertStringNotContainsString('Secret', $state['message']);

        policy::set(policy::PAUSE, false);
        $this->assertNotSame('', api::query('What is the median?', $scope)['answer']);
    }

    /**
     * Breakers end at their end time, tell learners when AI returns, and the clean-up logs the end.
     */
    public function test_end_time(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $user = $this->getDataGenerator()->create_user();
        $this->setAdminUser();
        $until = time() + HOURSECS;
        policy::set(policy::PAUSE, true, ['until' => $until]);
        $block = policy::get_block((int)$user->id);
        $this->assertSame($until, $block['until']);
        $this->assertStringContainsString(userdate($until), policy::get_state((int)$user->id)['message']);
        $this->assertTrue(policy::is_paused_now());

        set_config('breaker_pause_until', time() - 1, 'local_privateai');
        $this->assertNull(policy::get_block((int)$user->id));
        $this->assertFalse(policy::is_paused_now());
        $this->assertFalse(policy::can_undo(policy::PAUSE));

        $sink = $this->redirectEvents();
        policy::close_ended();
        policy::close_ended();
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\breaker_changed);
        $this->assertCount(1, $events);
        $this->assertTrue(reset($events)->other['automatic']);
        $this->assertEquals(0, get_config('local_privateai', 'breaker_pause'));
    }

    /**
     * A lockdown of the whole site: starts on time, stops people but not automatic work, and can spare teachers.
     */
    public function test_lockdown_site(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, $teacher, $student] = $this->course_with_page();
        $context = \context_module::instance($cm->id);
        $other = $this->getDataGenerator()->create_course();
        $studentid = (int)$student->id;
        $teacherid = (int)$teacher->id;

        policy::set(policy::LOCKDOWN, true, ['from' => time() + HOURSECS, 'until' => time() + DAYSECS]);
        $this->assertFalse(\local_privateai\api::is_exam_lockdown());
        $this->assertNull(policy::get_block($studentid, $context));
        policy::set(policy::LOCKDOWN, true);
        $this->assertTrue(\local_privateai\api::is_exam_lockdown());
        foreach ([null, $context, \context_system::instance()] as $where) {
            $this->assertSame('lockdown', policy::get_block($studentid, $where)['breaker']);
            $this->assertSame('lockdown', policy::get_block($teacherid, $where)['breaker']);
        }
        $this->assertNull(policy::get_block(0, $context));

        policy::set(policy::LOCKDOWN, true, ['teachers' => 1]);
        $this->assertNull(policy::get_block($teacherid, $context));
        $this->assertNull(policy::get_block($teacherid));
        $this->assertNotNull(policy::get_block($studentid, $context));
        $this->assertNotNull(policy::get_block($studentid));
        // Someone who teaches one course and learns in another cannot ask across all courses.
        $this->getDataGenerator()->enrol_user($teacherid, $other->id, 'student');
        \cache::make('local_privateai', 'accesscourses')->purge();
        $this->assertNull(policy::get_block($teacherid, $context));
        $this->assertNotNull(policy::get_block($teacherid, \context_course::instance($other->id)));
        $this->assertNotNull(policy::get_block($teacherid));
    }

    /**
     * A lockdown for exams: chosen categories with their subcategories, and open attempts everywhere.
     */
    public function test_lockdown_exams(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category();
        $sub = $gen->create_category(['parent' => $category->id]);
        $exam = $gen->create_course(['category' => $sub->id]);
        $free = $gen->create_course();
        $examcontext = \context_course::instance($exam->id);
        $freecontext = \context_course::instance($free->id);
        $student = (int)$gen->create_and_enrol($exam, 'student')->id;
        $gen->enrol_user($student, $free->id, 'student');
        $outsider = (int)$gen->create_and_enrol($free, 'student')->id;

        $options = ['scope' => policy::SCOPE_EXAMS, 'categories' => [$category->id]];
        policy::set(policy::LOCKDOWN, true, $options);
        $this->assertNotNull(policy::get_block($student, $examcontext));
        $this->assertNull(policy::get_block($student, $freecontext));
        // Questions across all courses would reach the exam course.
        $this->assertNotNull(policy::get_block($student));
        $this->assertNull(policy::get_block($outsider));

        // Before the start only people with an open attempt are locked, in every course.
        policy::set(policy::LOCKDOWN, true, $options + ['from' => time() + HOURSECS]);
        $this->assertNull(policy::get_block($student, $examcontext));
        $attempt = $this->open_attempt((int)$exam->id, $student);
        $block = policy::get_block($student, $freecontext);
        $this->assertSame(get_string('breaker:afterattempt', 'local_privateai'), $block['returns']);
        $DB->set_field('quiz_attempts', 'state', 'finished', ['id' => $attempt]);
        $this->assertNull(policy::get_block($student, $freecontext));

        // An attempt outside the categories does not count.
        $this->open_attempt((int)$free->id, $outsider);
        $this->assertNull(policy::get_block($outsider, $examcontext));
    }

    /**
     * Options that do not fit together are refused and change nothing.
     */
    public function test_validation(): void {
        $this->resetAfterTest();
        $bad = [
            ['until' => time() - 1],
            ['from' => time() + DAYSECS, 'until' => time() + HOURSECS],
            ['scope' => policy::SCOPE_EXAMS],
        ];
        foreach ($bad as $options) {
            try {
                policy::set(policy::LOCKDOWN, true, $options);
                $this->fail('Accepted: ' . json_encode($options));
            } catch (\moodle_exception $e) {
                $this->assertStringStartsWith('error:breaker', $e->errorcode);
            }
            $this->assertFalse(policy::get(policy::LOCKDOWN)['on']);
        }
        $this->expectException(\invalid_parameter_exception::class);
        policy::set('nope', true);
    }

    /**
     * Undo brings back the state before the last change, with its options, and logs it without the reason.
     */
    public function test_undo(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertFalse(policy::can_undo(policy::LOCKDOWN));
        $sink = $this->redirectEvents();
        policy::set(policy::LOCKDOWN, true, ['reason' => 'Final exams', 'teachers' => 1]);
        policy::set(policy::LOCKDOWN, false);
        $this->assertTrue(policy::can_undo(policy::LOCKDOWN));
        policy::undo(policy::LOCKDOWN);
        $state = policy::get(policy::LOCKDOWN);
        $this->assertTrue($state['on']);
        $this->assertTrue($state['teachers']);
        $this->assertSame('Final exams', $state['reason']);
        policy::undo(policy::LOCKDOWN);
        $this->assertFalse(policy::get(policy::LOCKDOWN)['on']);

        $events = $sink->get_events();
        $this->assertSame([1, 0, 1, 0], array_map(fn($e) => $e->other['active'], $events));
        $this->assertStringNotContainsString('Final exams', json_encode(array_map(fn($e) => $e->get_data(), $events)));
    }

    /**
     * The Grounded-Only Lock overrides the teacher's choice and refuses answers without a source.
     */
    public function test_grounded_only(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, $cm, , $student] = $this->course_with_page();
        $context = \context_course::instance($course->id);
        context_settings::save_overrides($context, ['grounding' => 'open']);
        $this->setUser($student);
        $scope = ['courseid' => $course->id];

        policy::set(policy::GROUNDED, true);
        $this->assertSame('strict', context_settings::resolve($context)['grounding']);
        $this->assertTrue(api::get_policy_state($context)['groundedonly']);
        $this->assertFalse(api::get_policy_state($context)['resting']);

        // No material: the model's own knowledge never reaches the learner, streamed or not.
        $refusal = get_string('notincourse', 'local_privateai');
        $mock->answer = 'General knowledge';
        $this->assertSame($refusal, api::query('Who built the pyramids?', $scope)['answer']);
        $tokens = '';
        api::stream('Who built the pyramids?', function (string $type, $data) use (&$tokens) {
            $tokens .= $type === 'token' ? $data : '';
        }, $scope);
        $this->assertSame($refusal, $tokens);
        $mock->answer = null;

        // Without live tools the model is not even asked.
        set_config('toolsenabled', 0, 'local_privateai');
        $mock->requests = [];
        $this->assertSame($refusal, api::query('Who built the pyramids?', $scope)['answer']);
        $this->assertSame([], $this->chats($mock));
        set_config('toolsenabled', 1, 'local_privateai');

        // The learner's own Moodle data is a source.
        $this->assertStringStartsWith('Based on your deadlines:', api::query('What deadline is next?', $scope)['answer']);

        // Course material is a source.
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'chunktext' => 'The median is robust.']);
        $this->assertStringStartsWith('Mock answer:', api::query('Why is the median robust?', $scope)['answer']);

        // Calls without retrieval carry the rule as their first instruction.
        $mock->requests = [];
        api::complete('Improve this text', ['component' => 'mod_example', 'system' => 'Editor']);
        $messages = $this->chats($mock)[0]['body']['messages'];
        $this->assertSame(prompt_builder::GROUNDED_ONLY, $messages[0]['content']);

        policy::set(policy::GROUNDED, false);
        $this->assertSame('open', context_settings::resolve($context)['grounding']);
        $mock->requests = [];
        api::complete('Improve this text', ['component' => 'mod_example']);
        $this->assertCount(1, $this->chats($mock)[0]['body']['messages']);
    }

    /**
     * Jobs wait for the end of a breaker without using up attempts, then run.
     */
    public function test_jobs_wait(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        policy::set(policy::LOCKDOWN, true);
        $jobid = api::enqueue_job('mod_example', 'complete', ['prompt' => 'Hello']);
        $run = function () use ($jobid): void {
            $task = new task\batch_worker();
            $task->set_custom_data(['jobid' => $jobid]);
            ob_start();
            $task->execute();
            ob_end_clean();
        };
        $before = $DB->count_records('task_adhoc');
        $run();
        $job = api::get_job($jobid);
        $this->assertSame(api::JOB_QUEUED, $job->status);
        $this->assertSame(0, $job->attempts);
        $this->assertSame($before + 1, $DB->count_records('task_adhoc'));
        $this->assertTrue($DB->record_exists_select('task_adhoc', 'nextruntime > :t', ['t' => time() + MINSECS]));

        policy::set(policy::LOCKDOWN, false);
        $run();
        $this->assertSame(api::JOB_DONE, api::get_job($jobid)->status);
    }

    /**
     * The pause also holds indexing: runs are skipped and single updates are queued again.
     */
    public function test_indexing_waits(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        policy::set(policy::PAUSE, true);
        $DB->delete_records('task_adhoc');
        $reindex = new task\reindex_item();
        $reindex->set_custom_data(['courseid' => (int)$course->id, 'cmid' => 0]);
        ob_start();
        (new task\index_content())->execute();
        (new task\sync_sources())->execute();
        (new task\index_all())->execute();
        $reindex->execute();
        ob_end_clean();
        $this->assertSame([], $mock->requests);
        $this->assertFalse(get_config('local_privateai', 'lastindexrun'));
        $this->assertSame(2, $DB->count_records('task_adhoc'));

        policy::set(policy::PAUSE, false);
        ob_start();
        (new task\index_content())->execute();
        ob_end_clean();
        $this->assertNotSame([], $mock->requests);
    }

    /**
     * The web service needs the capability and reports the new state.
     */
    public function test_web_service(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $response = $this->ws('local_privateai_breaker_set', ['breaker' => 'pause', 'active' => 1]);
        $this->assertTrue($response['error']);
        $this->assertFalse(policy::get(policy::PAUSE)['on']);

        $manager = $this->getDataGenerator()->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        role_assign($roleid, $manager->id, \context_system::instance());
        $this->setUser($manager);
        $category = $this->getDataGenerator()->create_category();
        $response = $this->ws('local_privateai_breaker_set', ['breaker' => 'lockdown', 'active' => 1, 'scope' => 'exams',
            'categories' => [$category->id], 'from' => time() + HOURSECS, 'until' => time() + DAYSECS]);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertTrue($response['data']['on']);
        $this->assertFalse($response['data']['active']);
        $this->assertTrue($response['data']['canundo']);
        $this->assertSame([(int)$category->id], policy::get(policy::LOCKDOWN)['categories']);
        $this->assertSame((int)$manager->id, policy::get(policy::LOCKDOWN)['by']);
        $response = $this->ws('local_privateai_breaker_set', ['breaker' => 'lockdown', 'active' => 0]);
        $this->assertFalse($response['data']['on']);
    }

    /**
     * Staff see the notice with the reason, learners do not, and only managers get the link.
     */
    public function test_staff_notice(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        [$course, , $teacher, $student] = $this->course_with_page();
        $context = \context_course::instance($course->id);
        $system = \context_system::instance();
        $this->setAdminUser();
        $this->assertNull(breaker_notice::export($system));
        policy::set(policy::LOCKDOWN, true, ['reason' => 'Final <b>exams</b>']);

        $data = breaker_notice::export($system);
        $this->assertNotSame('', $data['manageurl']);
        $html = $OUTPUT->render_from_template('local_privateai/breaker_notice', $data);
        $this->assertStringContainsString('Final &lt;b&gt;exams&lt;/b&gt;', $html);

        $this->setUser($teacher);
        foreach ([$context, $system] as $where) {
            $this->assertSame('', breaker_notice::export($where)['manageurl']);
        }
        $this->setUser($student);
        foreach ([$context, $system] as $where) {
            $this->assertNull(breaker_notice::export($where));
        }
    }

    /**
     * The drawer stays, says why AI rests and hides its controls.
     */
    public function test_drawer_explains(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        $this->setUser($student);
        $page = new \moodle_page();
        $page->set_course($course);
        $page->set_context(\context_course::instance($course->id));
        $this->assertSame('', hook_callbacks::drawer_data($page, (int)$student->id)['resting']);
        policy::set(policy::PAUSE, true);
        $data = hook_callbacks::drawer_data($page, (int)$student->id);
        $html = $OUTPUT->render_from_template('local_privateai/chat', $data);
        $this->assertStringContainsString(s($data['resting']), $html);
        $this->assertStringContainsString('class="local-privateai-controls" hidden', $html);
    }
}
