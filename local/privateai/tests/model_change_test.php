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

use local_privateai\backend\factory;
use local_privateai\local\connections;
use local_privateai\local\evaluation;
use local_privateai\local\golden_set;
use local_privateai\local\model_change;
use local_privateai\local\model_manager;
use local_privateai\task\evaluation_run;
use local_privateai\task\tell_trial;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(local\model_change::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\tell_trial::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(factory::class)]
/**
 * Changing the chat model step by step.
 *
 * @covers     \local_privateai\local\model_change
 * @covers     \local_privateai\task\tell_trial
 * @covers     \local_privateai\backend\factory
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class model_change_test extends \advanced_testcase {
    use testcase_trait;

    /** @var local\mock_backend AI server. */
    private local\mock_backend $mock;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->mock = $this->pai()->setup_mock();
        $this->mock->installed = ['mock-chat', 'other:7b', 'third:7b'];
    }

    /**
     * Expect a refusal.
     *
     * @param string $code Error code.
     * @param callable $step Step.
     */
    private function assert_refused(string $code, callable $step): void {
        try {
            $step();
            $this->fail('An exception was expected.');
        } catch (\moodle_exception $e) {
            $this->assertSame($code, $e->errorcode);
        }
    }

    /**
     * Chat model that answers in a course.
     *
     * @param int $courseid Course, 0 for none.
     * @param string $component Calling plugin.
     * @return string
     */
    private function model_in(int $courseid, string $component = 'local_privateai'): string {
        return factory::for_purpose('chat', $component, $courseid)->get_model('chat');
    }

    /**
     * Only the chosen courses try the new model, everybody gets it at the switch, and one step leads back.
     */
    public function test_steps(): void {
        [$course, $cm] = $this->course_with_page();
        $trial = (int)$course->id;
        $other = (int)$this->getDataGenerator()->create_course()->id;
        $generation = config::generation();
        $this->assertNull(model_change::get());
        $this->assert_refused('error:evalmodel', fn() => model_change::choose('0|mock-chat'));
        $this->assert_refused('error:evalmodel', fn() => model_change::choose('0|missing:7b'));
        $this->assert_refused('error:changestep', fn() => model_change::switch_all());

        model_change::choose('0|other:7b');
        $this->assertSame('mock-chat', $this->model_in($trial));
        $this->assert_refused('error:changestep', fn() => model_change::choose('0|third:7b'));
        $this->assert_refused('error:changestep', fn() => model_change::go_back());
        $this->assert_refused('error:changecourses', fn() => model_change::share([SITEID, 999999]));

        model_change::share([$trial, $trial]);
        $this->assertSame(['other:7b', 'mock-chat', 'mock-chat'], [$this->model_in($trial), $this->model_in($other),
            $this->model_in(0)]);
        $this->assertSame('mock-embed', factory::for_purpose('embed', 'local_privateai', $trial)->get_model('embed'));

        // Calls of connected plugins follow the course they come from.
        $this->mock->requests = [];
        foreach ([$cm->context, \context_course::instance($other)] as $context) {
            api::complete('Hello', ['context' => $context, 'userid' => 2]);
        }
        $this->assertSame(['other:7b', 'mock-chat'], array_column(array_column(array_values(array_filter(
            $this->mock->requests,
            fn(array $request): bool => $request['path'] === '/api/chat'
        )), 'body'), 'model'));

        // Neither model can be removed until the change is finished.
        foreach (['other:7b', 'mock-chat'] as $model) {
            $this->assert_refused('error:modelinuse', fn() => model_manager::delete($model));
        }
        model_change::switch_all();
        $this->assertSame(['other:7b', 'other:7b'], [$this->model_in($other), $this->model_in(0)]);
        $this->assert_refused('error:modelinuse', fn() => model_manager::delete('mock-chat'));
        model_change::go_back();
        $this->assertSame(['mock-chat', 'mock-chat'], [$this->model_in($trial), $this->model_in(0)]);
        $this->assertNull(model_change::get());
        $this->assertSame($generation, config::generation());

        model_change::choose('0|other:7b');
        model_change::switch_all();
        model_change::finish();
        $this->assertSame('other:7b', $this->model_in(0));
        model_manager::delete('mock-chat');
        $this->assertNotContains('mock-chat', $this->mock->installed);
    }

    /**
     * A choice made elsewhere ends the change, and stopping it ends the trial.
     */
    public function test_ends(): void {
        $courseid = (int)$this->getDataGenerator()->create_course()->id;
        model_change::choose('0|other:7b');
        model_change::share([$courseid]);
        model_change::finish();
        $this->assertSame('mock-chat', $this->model_in($courseid));

        model_change::choose('0|other:7b');
        model_change::switch_all();
        model_manager::use_for('third:7b', 0, 'chat');
        $this->assertNull(model_change::get());
        $this->assertFalse(model_change::keeps('mock-chat', 0));
        $this->assert_refused('error:changestep', fn() => model_change::go_back());
    }

    /**
     * A server outside the network needs a clear yes, and the site stops saying that everything stays local.
     */
    public function test_outside_server(): void {
        $course = (int)$this->getDataGenerator()->create_course()->id;
        $id = connections::save((object)['name' => 'Cloud', 'kind' => 'backend', 'driver' => 'openai', 'enabled' => 1,
            'allowremote' => 1, 'config' => ['endpoint' => 'https://8.8.8.8/v1', 'chatmodel' => 'big']]);
        $this->assertFalse(factory::get($id)->is_local());
        model_change::choose($id . '|big');
        $this->assertSame('', model_change::get()->version);
        $this->assert_refused('error:changeoutside', fn() => model_change::share([$course]));
        $this->assert_refused('error:changeoutside', fn() => model_change::switch_all());
        $this->assertFalse(model_change::sends_outside());
        model_change::share([$course], true);
        $this->assertTrue(model_change::sends_outside());
        $this->assertFalse(api::get_capabilities()['local']);
        $this->assertSame(['big', 'mock-chat'], [$this->model_in($course), $this->model_in(0)]);

        // A plugin with a server of its own keeps it.
        local\clients::set_policy('mod_page', ['enabled' => 1, 'route' => $id]);
        $own = factory::for_purpose('chat', 'mod_page', $course);
        $this->assertSame(factory::get($id), $own);

        // When the server is switched off, the course gets answers from the model in use.
        $GLOBALS['DB']->set_field('local_privateai_conns', 'enabled', 0, ['id' => $id]);
        factory::reset();
        $this->assertSame('mock-chat', $this->model_in($course));
        $this->assert_refused('error:connectiongone', fn() => model_change::switch_all(true));
        $this->assertSame('mock-chat', $this->model_in(0));
    }

    /**
     * Going back also restores the model that the server of the new one used before.
     */
    public function test_back_to_other_server(): void {
        $id = connections::save((object)['name' => 'GPU', 'kind' => 'backend', 'driver' => 'ollama', 'enabled' => 1,
            'config' => ['endpoint' => 'http://10.0.0.7:11434', 'chatmodel' => 'third:7b']]);
        model_change::choose($id . '|other:7b');
        model_change::switch_all();
        $this->assertSame($id . '|other:7b', evaluation::current());
        model_change::go_back();
        $this->assertSame('0|mock-chat', evaluation::current());
        $this->assertSame('third:7b', factory::get($id)->get_model('chat'));
    }

    /**
     * A worse model shows in the comparison, with the answer that differs most first.
     */
    public function test_compare(): void {
        [$course, $cm] = $this->course_with_page();
        $courseid = (int)$course->id;
        (new indexer())->index_course($course);
        golden_set::save($courseid, 'What is the median value of a list?', (int)$cm->id);
        golden_set::save($courseid, 'What does the median describe?');
        model_change::choose('0|other:7b');
        $this->assertNull(model_change::compare($courseid));
        $this->expectOutputRegex('/.*/s');
        $this->mock->answer = 'The median is the middle value of an ordered list [1].';
        evaluation::start($courseid, evaluation::current());
        $this->runAdhocTasks(evaluation_run::class);
        $this->mock->answer = 'Bananas grow in warm countries.';
        model_change::test($courseid);
        $this->runAdhocTasks(evaluation_run::class);
        model_change::test($courseid);
        $this->assertCount(2, evaluation::export_runs($courseid)['runs']);

        $result = model_change::compare($courseid);
        $this->assertSame(['mock-chat', 'other:7b'], [$result['before']['model'], $result['after']['model']]);
        $this->assertStringContainsString('middle value', $result['rows'][0]['before']['answerhtml']);
        $this->assertStringContainsString('Bananas', $result['rows'][0]['after']['answerhtml']);
        $this->assertLessThan(0, $result['rows'][0]['difference']);
        $warnings = implode(' ', $result['warnings']);
        $this->assertStringContainsString('Only 2 test questions', $warnings);
        $this->assertStringContainsString('Fewer sentences', $warnings);

        // After the switch the comparison still shows the old model first.
        model_change::switch_all();
        $this->assertSame('mock-chat', model_change::compare($courseid)['before']['model']);

        // With a new version of the model, the old result no longer counts.
        $this->mock->version = 'new';
        evaluation::start($courseid, '0|other:7b');
        $this->runAdhocTasks(evaluation_run::class);
        $runs = evaluation::export_runs($courseid)['runs'];
        $this->assertSame([false, true], [$runs[0]['otherversion'], $runs[1]['otherversion']]);
        $this->assertFalse($runs[1]['comparable']);
    }

    /**
     * Another version of the model under the same name is noticed once, until somebody hides the notice.
     */
    public function test_watch(): void {
        model_change::watch();
        model_change::watch();
        $this->assertSame('', model_change::notice());
        $this->mock->version = 'new';
        model_change::watch();
        $this->assertStringContainsString('mock-chat', model_change::notice());
        $this->assertContains('modelversion', array_column(local\diagnostics::checks(), 'id'));
        model_change::dismiss_notice();
        model_change::watch();
        $this->assertSame('', model_change::notice());

        // Another model is no new version.
        model_manager::use_for('other:7b', 0, 'chat');
        model_change::watch();
        $this->assertSame('', model_change::notice());
        $this->mock->errors['/api/tags'] = 'busy';
        model_change::watch();
        $this->assertDebuggingCalled();
    }

    /**
     * Teachers of the courses hear about the start and the end, learners and other teachers do not.
     */
    public function test_messages(): void {
        $generator = $this->getDataGenerator();
        [$first, $second, $third] = [$generator->create_course(), $generator->create_course(), $generator->create_course()];
        $teacher = $generator->create_and_enrol($first, 'editingteacher');
        $later = $generator->create_and_enrol($second, 'editingteacher');
        $generator->create_and_enrol($first, 'student');
        $generator->create_and_enrol($third, 'editingteacher');
        $told = function (): array {
            $sink = $this->redirectMessages();
            $this->runAdhocTasks(tell_trial::class);
            return array_map(fn($m): array => [(int)$m->useridto, $m->subject, $m->fullmessage], $sink->get_messages());
        };
        model_change::choose('0|other:7b');
        model_change::share([(int)$first->id]);
        [[$to, $subject, $text]] = $messages = $told();
        $this->assertCount(1, $messages);
        $this->assertSame((int)$teacher->id, $to);
        $this->assertSame(get_string('notify:trialstarted', 'local_privateai', $first->fullname), $subject);
        $this->assertStringContainsString('other:7b', $text);

        // Changing the list tells only those for whom something changed.
        model_change::share([(int)$second->id]);
        $this->assertEqualsCanonicalizing([(int)$teacher->id, (int)$later->id], array_column($told(), 0));
        model_change::finish();
        $messages = $told();
        $this->assertSame([(int)$later->id], array_column($messages, 0));
        $this->assertStringContainsString('mock-chat', $messages[0][2]);
    }
}
