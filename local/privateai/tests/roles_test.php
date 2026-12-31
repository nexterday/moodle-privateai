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

use local_privateai\local\context_settings;
use local_privateai\local\course_plan;
use local_privateai\local\improve;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/testcase_trait.php');
require_once($CFG->dirroot . '/local/privateai/lib.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * What each person of a site can ask of the plugin, and what they get to see of it.
 *
 * @coversNothing
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class roles_test extends \advanced_testcase {
    use testcase_trait;

    /** @var string[] What everybody with an account may ask: nothing in it concerns other people. */
    private const OWN = ['stop_answer', 'stream_poll', 'waiting'];

    /** @var string[] What everybody who takes part in the course may ask. */
    private const COURSE = ['ask', 'study_tool', 'ask_teacher', 'report_answer', 'clear_conversation'];

    /** @var string[] What people need who shape the course. */
    private const SHAPE = ['generate_quiz_xml', 'improve_try', 'improve_change'];

    /** @var string[] What people need who look after the service. */
    private const SERVICE = ['model_status', 'model_action', 'gap_action', 'admin_check', 'breaker_set', 'get_job', 'replay'];

    /** @var string[] What only an administrator may do. */
    private const SITE = ['probe', 'settings_review', 'settings_save', 'setup_fix'];

    /**
     * People and the web services that answer them.
     *
     * @return array[]
     */
    public static function people_provider(): array {
        $course = array_merge(self::OWN, array_diff(self::COURSE, ['ask_teacher']));
        $shape = array_merge($course, self::SHAPE);
        $service = array_merge($shape, self::SERVICE);
        return [
            'somebody with an account and no place in the course' => ['', self::OWN],
            'a guest' => ['guest', self::OWN],
            'a learner' => ['student', array_merge($course, ['ask_teacher'])],
            'an assistant who only marks' => ['teacher', $course],
            'the teacher of the course' => ['editingteacher', $shape],
            'the manager of the site' => ['manager', $service],
            'the administrator' => ['admin', array_merge($service, self::SITE)],
        ];
    }

    /**
     * Log in as somebody.
     *
     * @param string $role Short name of the role, empty for nobody in the course.
     * @param \stdClass $course Course.
     */
    private function become(string $role, \stdClass $course): void {
        global $DB;
        $generator = $this->getDataGenerator();
        if ($role === 'manager') {
            $user = $generator->create_user(['firstname' => 'Ines', 'lastname' => 'Okafor']);
            role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $user->id, \context_system::instance());
            $this->setUser($user);
            return;
        }
        match ($role) {
            'admin' => $this->setAdminUser(),
            'guest' => $this->setGuestUser(),
            '' => $this->setUser($generator->create_user()),
            default => $this->setUser($generator->create_and_enrol($course, $role)),
        };
    }

    /**
     * Every web service with arguments that work for somebody who has the right.
     *
     * @param \stdClass $course Course.
     * @param \stdClass $learner Another learner of the course.
     * @return array<string, array>
     */
    private function calls(\stdClass $course, \stdClass $learner): array {
        $courseid = (int)$course->id;
        $jobid = api::enqueue_job('local_privateai', 'plan_course', ['planid' => 0], \context_course::instance($courseid));
        return [
            'stop_answer' => ['pollid' => str_repeat('a', 32)],
            'stream_poll' => ['pollid' => str_repeat('a', 32)],
            'waiting' => [],
            'ask' => ['question' => 'What is the median?', 'courseid' => $courseid],
            'study_tool' => ['tool' => 'summary', 'courseid' => $courseid],
            'ask_teacher' => ['courseid' => $courseid, 'question' => 'Is the median part of the exam?'],
            'report_answer' => ['courseid' => $courseid, 'question' => 'What is the median?'],
            'clear_conversation' => ['courseid' => $courseid],
            'generate_quiz_xml' => ['courseid' => $courseid, 'count' => 1],
            'improve_try' => ['courseid' => $courseid, 'question' => 'What is the median?'],
            'improve_change' => ['courseid' => $courseid, 'question' => 'What is the mean?', 'kind' => improve::ANSWER,
                'value' => 'The sum divided by the number of values.'],
            'model_status' => [],
            'model_action' => ['action' => 'cancelbuild'],
            'gap_action' => ['kind' => 'unindexed'],
            'admin_check' => ['action' => 'ping'],
            'get_job' => ['jobid' => $jobid],
            'replay' => ['question' => 'What is the median?', 'userid' => (int)$learner->id, 'courseid' => $courseid],
            'settings_review' => ['section' => 'privacy'],
            'settings_save' => ['changes' => [], 'preview' => true],
            'setup_fix' => ['action' => 'planserver', 'value' => 'http://127.0.0.1:11434'],
            'probe' => [],
            // Last, because it changes what the others answer.
            'breaker_set' => ['breaker' => 'grounded', 'active' => true, 'reason' => 'Test'],
        ];
    }

    /**
     * What a refused call must not touch.
     *
     * @return array
     */
    private function traces(): array {
        global $DB;
        $state = ['tasks' => $DB->count_records('task_adhoc'),
            'settings' => $DB->get_records_menu('config_plugins', ['plugin' => 'local_privateai'], 'name', 'name, value')];
        foreach (['messages', 'jobs', 'conns', 'ctxcfg', 'usage', 'asked', 'answers', 'fixes', 'plans', 'modelops'] as $table) {
            $state[$table] = $DB->count_records('local_privateai_' . $table);
        }
        return $state;
    }

    /**
     * Each person gets the answers of their role. Everything else is refused and leaves nothing behind.
     *
     * @dataProvider people_provider
     * @param string $role Role.
     * @param string[] $allowed Web services that answer.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('people_provider')]
    public function test_web_services(string $role, array $allowed): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , , $learner] = $this->course_with_page();
        set_config('feature_askteacher', 1, 'local_privateai');
        $this->setAdminUser();
        (new indexer())->index_course($course);
        $calls = $this->calls($course, $learner);
        $this->become($role, $course);
        foreach ($calls as $name => $args) {
            $before = $this->traces();
            $response = $this->ws('local_privateai_' . $name, $args);
            $why = $name . ': ' . ($response['exception']->message ?? 'answered');
            $this->assertSame(!in_array($name, $allowed, true), $response['error'], $why);
            if ($response['error']) {
                $this->assertContains(
                    $response['exception']->errorcode,
                    ['nopermissions', 'requireloginerror', 'error:jobnotfound', 'error:featureoff'],
                    $why
                );
                $this->assertEquals($before, $this->traces(), "{$name} was refused, but changed something");
            }
        }
    }

    /**
     * No web service is missing in the list above, so a new one cannot come without a decision who may call it.
     */
    public function test_every_web_service_is_looked_at(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $this->setAdminUser();
        [$course, , , $learner] = $this->course_with_page();
        $functions = [];
        include($CFG->dirroot . '/local/privateai/db/services.php');
        $known = array_merge(array_keys($this->calls($course, $learner)), [
            // Tests of their own: they need an attempt, a plan, a passage or a trace.
            'explain_attempt', 'save_course_plan', 'get_passage', 'trace_get',
        ]);
        $names = array_map(fn(string $name): string => substr($name, strlen('local_privateai_')), array_keys($functions));
        $this->assertEqualsCanonicalizing($names, $known);
        foreach ($functions as $name => $function) {
            $this->assertNotSame(false, $function['loginrequired'] ?? true, $name);
        }
    }

    /**
     * Links in the course menu for each role, with every feature on.
     *
     * @return array[]
     */
    public static function menu_provider(): array {
        $assistant = ['assistant', 'questions'];
        $marks = array_merge($assistant, ['insights', 'grades']);
        $all = array_merge($marks, ['settings', 'golden', 'improve', 'quizgen', 'coursebuilder']);
        return [
            'somebody with an account and no place in the course' => ['', []],
            'a guest' => ['guest', []],
            'a learner' => ['student', $assistant],
            'an assistant who only marks' => ['teacher', $marks],
            'the teacher of the course' => ['editingteacher', $all],
            'the administrator' => ['admin', $all],
        ];
    }

    /**
     * The course menu offers nobody a page that then refuses them.
     *
     * @dataProvider menu_provider
     * @param string $role Role.
     * @param string[] $expected Links.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('menu_provider')]
    public function test_course_menu(string $role, array $expected): void {
        global $SITE;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        $this->become($role, $course);
        $links = function (\stdClass $course): array {
            context_settings::reset();
            $node = new \navigation_node(['text' => 'Course', 'key' => 'courseadmin']);
            local_privateai_extend_navigation_course($node, $course, \context_course::instance($course->id));
            return array_map(fn(string $key): string => substr($key, strlen('local_privateai_')), $node->get_children_key_list());
        };
        $this->assertEqualsCanonicalizing($expected, $links($course));
        $this->assertSame([], $links($SITE), 'The front page has no course menu');

        // Switched off for the site, nothing is left of it.
        set_config('enabled', 0, 'local_privateai');
        $this->assertSame([], $links($course));
    }

    /**
     * An assistant that the teacher switched off in the course leaves only the way to switch it on again.
     */
    public function test_course_menu_of_a_course_without_the_assistant(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        $context = \context_course::instance($course->id);
        $this->setAdminUser();
        context_settings::save_overrides($context, ['enabled' => 0]);
        context_settings::reset();
        foreach (['student' => false, 'editingteacher' => true] as $role => $configures) {
            $this->become($role, $course);
            $node = new \navigation_node(['text' => 'Course', 'key' => 'courseadmin']);
            local_privateai_extend_navigation_course($node, $course, $context);
            $keys = $node->get_children_key_list();
            $this->assertNotContains('local_privateai_assistant', $keys, $role);
            $this->assertNotContains('local_privateai_insights', $keys, $role);
            $this->assertSame($configures, in_array('local_privateai_settings', $keys, true), $role);
        }
    }

    /**
     * Parts of pages that load later ask for the same rights as the page they belong to.
     *
     * @dataProvider people_provider
     * @param string $role Role.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('people_provider')]
    public function test_page_parts(string $role): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        $this->become($role, $course);
        $parts = [
            'topology' => local_privateai_output_fragment_topology(...),
            'gaps' => local_privateai_output_fragment_gaps(...),
            'evaluationruns' => fn() => local_privateai_output_fragment_evaluationruns(['courseid' => $course->id]),
            'models' => fn() => local_privateai_output_fragment_models(['connectionid' => 0]),
        ];
        foreach ($parts as $name => $part) {
            $html = null;
            try {
                $html = $part([]);
            } catch (\required_capability_exception $e) {
                $this->assertNotContains($role, ['manager', 'admin'], $name);
                continue;
            }
            $this->assertContains($role, ['manager', 'admin'], $name);
            $this->assertNotEmpty(trim($html), $name);
        }
    }

    /**
     * The assistant appears on pages of the course for people who take part, and for nobody during a quiz.
     */
    public function test_where_the_assistant_appears(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, , $learner] = $this->course_with_page();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $quizcm = get_fast_modinfo($course)->get_cm($quiz->cmid);
        $appears = function (string $pagetype, ?\cm_info $cm = null, string $layout = 'incourse') use ($course): bool {
            global $PAGE;
            context_settings::reset();
            $PAGE = new \moodle_page();
            $PAGE->set_url('/');
            $cm ? $PAGE->set_cm($cm) : $PAGE->set_course($course);
            $PAGE->set_pagetype($pagetype);
            $PAGE->set_pagelayout($layout);
            $hook = new \core\hook\output\before_footer_html_generation($PAGE->get_renderer('core'));
            hook_callbacks::before_footer_html_generation($hook);
            return str_contains($hook->get_output(), 'data-region="panel"');
        };
        $this->setUser($learner);
        $this->assertTrue($appears('course-view-topics'));
        $this->assertTrue($appears('mod-page-view', $cm));
        $this->assertTrue($appears('mod-quiz-view', $quizcm));
        foreach (['mod-quiz-attempt', 'mod-quiz-summary', 'mod-quiz-startattempt'] as $exam) {
            $this->assertFalse($appears($exam, $quizcm), $exam);
        }
        foreach (['secure', 'embedded', 'popup', 'print', 'maintenance'] as $layout) {
            $this->assertFalse($appears('mod-page-view', $cm, $layout), $layout);
        }
        foreach (['', 'guest'] as $role) {
            $this->become($role, $course);
            $this->assertFalse($appears('mod-page-view', $cm), "'{$role}'");
        }
        $this->setUser($learner);
        set_config('showdrawer', 0, 'local_privateai');
        $this->assertFalse($appears('mod-page-view', $cm));
        set_config('showdrawer', 1, 'local_privateai');
        set_config('enabled', 0, 'local_privateai');
        $this->assertFalse($appears('mod-page-view', $cm));
    }

    /**
     * A plan of a course belongs to the teacher who started it. A colleague cannot read or change it.
     */
    public function test_a_plan_belongs_to_one_teacher(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $this->pai()->create_engine_connection();
        set_config('feature_coursebuilder', 1, 'local_privateai');
        [$course, , $teacher] = $this->course_with_page();
        $this->setUser($teacher);
        $planid = course_plan::start(\context_course::instance($course->id), 'Statistics A & B', 'Averages, spread');
        $before = $DB->get_record('local_privateai_plans', ['id' => $planid]);
        foreach (['editingteacher', 'teacher', 'student', 'admin', 'guest', ''] as $role) {
            $this->become($role, $course);
            $response = $this->ws('local_privateai_save_course_plan', ['planid' => $planid, 'version' => 1, 'name' => 'Mine now',
                'sections' => [['title' => 'One', 'summary' => '', 'cards' => []]]]);
            $this->assertTrue($response['error'], "'{$role}'");
            $this->assertSame('builder:noplan', $response['exception']->errorcode, "'{$role}'");
        }
        $this->assertEquals($before, $DB->get_record('local_privateai_plans', ['id' => $planid]));
    }

    /**
     * The mistakes of an attempt are explained to the person who made them, and only once the quiz lets them see the result.
     */
    public function test_mistakes_are_explained_to_their_owner_only(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, , $teacher, $learner] = $this->course_with_page();
        $generator = $this->getDataGenerator();
        $classmate = $generator->create_and_enrol($course, 'student');
        [$quiz, $attemptid] = $this->finished_attempt($course, $learner);
        $explain = fn(): array => $this->ws('local_privateai_explain_attempt', ['attemptid' => $attemptid]);

        foreach ([$classmate, $teacher, get_admin()] as $other) {
            $this->setUser($other);
            $this->assertSame('error:reviewnotallowed', $explain()['exception']->errorcode);
        }
        foreach (['', 'guest'] as $role) {
            $this->become($role, $course);
            $this->assertSame('requireloginerror', $explain()['exception']->errorcode, "'{$role}'");
        }
        $asked = count($mock->requests);
        $this->setUser($learner);
        $response = $explain();
        $this->assertFalse($response['error'], $response['exception']->message ?? '');
        $this->assertNotSame('', $response['data']['answerhtml']);
        $this->assertGreaterThan($asked, count($mock->requests));
        $sent = json_encode(end($mock->requests));
        $this->assertStringContainsString('frog', $sent);
        $this->assertStringContainsString('Student answer', $sent);

        // The quiz shows no results until it closes. Neither does the assistant.
        $DB->update_record('quiz', (object)['id' => $quiz->id, 'timeclose' => time() + DAYSECS, 'reviewattempt' => 0,
            'reviewcorrectness' => 0, 'reviewmarks' => 0, 'reviewrightanswer' => 0]);
        $asked = count($mock->requests);
        $this->assertSame('error:reviewnotallowed', $explain()['exception']->errorcode);
        $this->assertCount($asked, $mock->requests, 'A hidden result was sent to the model');
    }

    /**
     * An attempt with a wrong answer, handed in.
     *
     * @param \stdClass $course Course.
     * @param \stdClass $learner Learner.
     * @return array Quiz and id of the attempt.
     */
    private function finished_attempt(\stdClass $course, \stdClass $learner): array {
        $generator = $this->getDataGenerator();
        $quiz = $generator->get_plugin_generator('mod_quiz')->create_instance(['course' => $course->id, 'sumgrades' => 1,
            'grade' => 10, 'questionsperpage' => 0]);
        $questions = $generator->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $question = $questions->create_question('shortanswer', 'frogtoad', ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);
        $this->setUser($learner);
        $attempt = $generator->get_plugin_generator('mod_quiz')->create_attempt($quiz->id, $learner->id);
        $attemptobj = \mod_quiz\quiz_attempt::create($attempt->id);
        $attemptobj->process_submitted_actions(time(), false, [1 => ['answer' => 'salamander']]);
        $attemptobj = \mod_quiz\quiz_attempt::create($attempt->id);
        if (method_exists($attemptobj, 'process_submit')) {
            $attemptobj->process_submit(time(), false);
            $attemptobj->process_grade_submission(time());
        } else {
            $attemptobj->process_finish(time(), false);
        }
        return [$quiz, (int)$attempt->id];
    }
}
