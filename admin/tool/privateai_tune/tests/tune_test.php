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

namespace tool_privateai_tune;

use local_privateai\local\connections;
use local_privateai\local\context_settings;
use local_privateai\local\engine;
use local_privateai\local\mock_engine;
use local_privateai\local\teacher_questions;
use tool_privateai_tune\local\page;
use tool_privateai_tune\local\pairs;
use tool_privateai_tune\local\runs;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/privateai/tests/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_tune\local\pairs::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_tune\local\runs::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_tune\local\page::class)]
/**
 * Tests of the tuning studio.
 *
 * @package    tool_privateai_tune
 * @category   test
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_privateai_tune\local\pairs
 * @covers     \tool_privateai_tune\local\runs
 * @covers     \tool_privateai_tune\local\page
 */
final class tune_test extends \advanced_testcase {
    use \local_privateai\testcase_trait;

    /** @var mock_engine Stand-in for the engine. */
    private mock_engine $engine;

    /** @var \local_privateai\local\mock_backend Stand-in for the AI server. */
    private \local_privateai\local\mock_backend $mock;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \context_course Its context. */
    private \context_course $context;

    /** @var \stdClass Teacher with editing rights. */
    private \stdClass $teacher;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        pairs::reset();
        $this->mock = $this->pai()->setup_mock();
        $this->engine = $this->mock->engine = new mock_engine();
        $this->engine->tuning = ['available' => true, 'bases' => ['small-3b', '../x'], 'least' => 3, 'most' => 100];
        $this->pai()->create_engine_connection();
        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'Tides & salt']);
        $this->context = \context_course::instance((int)$this->course->id);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher', [
            'firstname' => 'Lena', 'lastname' => 'Miller']);
        $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['firstname' => 'James', 'lastname' => 'Carter']);
    }

    /**
     * Release examples as the teacher.
     *
     * @param int $count How many.
     */
    private function release(int $count = 3): void {
        $this->setUser($this->teacher);
        for ($i = 1; $i <= $count; $i++) {
            pairs::save($this->context, "Why is there tide number $i?", 'Because of the moon, if n<30.');
        }
        $this->setAdminUser();
    }

    /**
     * What the engine offers is known without a request, and names that are no names are dropped.
     */
    public function test_offer(): void {
        $this->assertSame(['available' => true, 'bases' => ['small-3b'], 'least' => 3, 'most' => 100], engine::tuning());
        $this->setUser($this->teacher);
        $this->assertTrue(pairs::is_offered($this->context));
        $this->engine->tuning = null;
        engine::test(connections::get((int)engine::connection()->id));
        $this->assertFalse(engine::tuning()['available']);
        $this->assertFalse(pairs::is_offered($this->context));
        // Whoever has released examples can still take them back.
        $this->release(1);
        $this->setUser($this->teacher);
        $this->assertTrue(pairs::is_offered($this->context));
    }

    /**
     * Examples with a personal detail are refused, others are saved, changed and taken back.
     */
    public function test_pairs(): void {
        $this->setUser($this->teacher);
        $problems = pairs::problems($this->context, 'Who is James Carter?', 'Write to a@example.com');
        $this->assertSame(['question', 'answer'], array_keys($problems));
        $this->assertSame(['question', 'answer'], array_keys(pairs::problems($this->context, ' ', str_repeat('x', 8001))));
        $id = pairs::save($this->context, ' Why? ', 'So.');
        pairs::save($this->context, 'Why not?', 'So.', $id);
        $this->assertSame('Why not?', pairs::get($this->context, $id)->question);
        $other = \context_course::instance((int)$this->getDataGenerator()->create_course()->id);
        try {
            pairs::get($other, $id);
            $this->fail('An example of another course was opened.');
        } catch (\dml_missing_record_exception $e) {
            $this->assertSame('invalidrecord', $e->errorcode);
        }
        pairs::delete($this->context, $id);
        $this->assertSame([], pairs::of_course((int)$this->course->id));
        $this->expectException(\invalid_parameter_exception::class);
        pairs::save($this->context, 'Who?', 'James Carter.');
    }

    /**
     * Learners and tutors without editing rights cannot release examples.
     */
    public function test_rights(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'teacher'));
        $this->assertFalse(pairs::is_offered($this->context));
        $this->expectException(\required_capability_exception::class);
        pairs::save($this->context, 'Why?', 'So.');
    }

    /**
     * Only answers for the whole course are suggested: not those for a group, for the people who asked, or with a name.
     */
    public function test_suggestions(): void {
        context_settings::save_overrides($this->context, ['feature_askteacher' => 1]);
        $group = (int)$this->getDataGenerator()->create_group(['courseid' => $this->course->id])->id;
        $this->setUser($this->teacher);
        $ids = [];
        $audiences = ['Edition?' => teacher_questions::COURSE, 'Group?' => $group,
            'Is James Carter ill?' => teacher_questions::COURSE];
        foreach ($audiences as $question => $audience) {
            $ids[] = teacher_questions::answer($this->context, (int)$this->teacher->id, (object)['question' => $question,
                'answer' => 'The third.', 'audience' => $audience], []);
        }
        $this->assertSame([$ids[0]], array_map('intval', array_keys(pairs::suggestions($this->context))));
        $this->assertCount(1, page::pairs($this->context)['suggestions']);
        pairs::take($this->context, $ids[0]);
        $this->assertSame([], pairs::suggestions($this->context));
        $this->assertSame($ids[0], (int)current(pairs::of_course((int)$this->course->id))->answerid);
        $this->expectException(\moodle_exception::class);
        pairs::take($this->context, $ids[1]);
    }

    /**
     * From the order to the model on the AI server.
     */
    public function test_run(): void {
        global $DB;
        $this->release();
        $id = runs::order('campus-tutor', 'small-3b', [(int)$this->course->id, 999999], 'Be kind.');
        $this->assertSame('waiting', runs::get($id)->status);
        // A name that joined the course later keeps an example out. Three others are left.
        $this->release(1);
        $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['firstname' => 'Ada', 'lastname' => 'Quill']);
        $newest = max(array_keys(pairs::of_course((int)$this->course->id)));
        $DB->set_field(pairs::TABLE, 'answer', 'Ask Ada Quill.', ['id' => $newest]);
        \cache::make('local_privateai', 'scrubbernames')->purge();
        pairs::reset();
        $this->expectOutputRegex('/^$/');
        (new task\follow_runs())->execute();
        $sent = end($this->engine->requests);
        $this->assertSame(['small-3b', 3, 'Be kind.'], [$sent['base'], count($sent['pairs']), $sent['instruction']]);
        $this->assertStringContainsString('n<30', $sent['pairs'][0]['answer']);
        $run = runs::get($id);
        $this->assertSame(['queued', 1], [$run->status, (int)$run->skipped]);

        $this->engine->trainings[$run->engineid] = ['status' => 'working', 'progress' => 40];
        runs::follow_all();
        $this->assertTrue(page::runs()['runs'][0]['isworking']);
        $this->assertFalse(runs::find_model($id));
        $this->engine->trainings[$run->engineid] = ['status' => 'done', 'progress' => 100, 'folder' => "/data/it's/model",
            'report' => ['learned' => 2, 'held' => 1, 'before' => 2.5, 'after' => 1.5, 'better' => true]];
        runs::follow_all();
        $shown = page::runs()['runs'][0];
        $this->assertSame([true, false, true, 2], [$shown['isfinished'], $shown['isready'], $shown['better'], $shown['learned']]);
        $this->assertSame("cd '/data/it'\\''s/model' && ollama create 'campus-tutor' -f Modelfile", $shown['ollama']);
        $this->assertSame('Tides & salt', $shown['courses']);
        $this->assertFalse(runs::find_model($id));
        $this->mock->installed[] = 'campus-tutor:latest';
        \cache::make('local_privateai', 'models')->purge();
        $this->assertTrue(runs::find_model($id));
        $this->assertSame('ready', runs::get($id)->status);

        runs::delete($id);
        $this->assertSame([[], []], [runs::get_all(), $this->engine->trainings]);
    }

    /**
     * Too few examples and a training the engine has forgotten end with a reason.
     */
    public function test_failures(): void {
        $this->release(2);
        $id = runs::order('campus-tutor', 'small-3b', [(int)$this->course->id]);
        runs::follow_all();
        $this->assertSame('failed', runs::get($id)->status);
        $this->assertStringContainsString('At least 3 examples', page::runs()['runs'][0]['error']);
        $this->release(3);
        $id = runs::order('campus-tutor-2', 'small-3b', [(int)$this->course->id]);
        runs::follow_all();
        $this->engine->trainings = [];
        runs::follow_all();
        $this->assertSame('failed', runs::get($id)->status);
        // The engine knows nothing about it, so it can be deleted.
        runs::delete($id);
        $this->assertCount(1, runs::get_all());
    }

    /**
     * Trainings wait for the night and for the end of a pause.
     */
    public function test_waits(): void {
        $this->release();
        $id = runs::order('campus-tutor', 'small-3b', [(int)$this->course->id]);
        $hour = (int)(new \DateTimeImmutable('now', \core_date::get_server_timezone_object()))->format('G');
        set_config('nightshift', 1, 'local_privateai');
        set_config('nightshiftstart', ($hour + 5) % 24, 'local_privateai');
        set_config('nightshiftend', ($hour + 7) % 24, 'local_privateai');
        runs::follow_all();
        $this->assertSame('waiting', runs::get($id)->status);
        $this->assertNotSame('', page::runs()['runs'][0]['night']);
        set_config('nightshift', 0, 'local_privateai');
        runs::follow_all();
        $this->assertSame('queued', runs::get($id)->status);
    }

    /**
     * Wrong orders are refused, and nobody without the capability can order.
     */
    public function test_order_is_checked(): void {
        $this->release();
        $courses = [(int)$this->course->id];
        runs::order('campus-tutor', 'small-3b', $courses);
        foreach (
            [['campus-tutor', 'small-3b', $courses], ['x; rm', 'small-3b', $courses], ['good', 'unknown', $courses],
                ['good', 'small-3b', []]] as $order
        ) {
            try {
                runs::order(...$order);
                $this->fail('A wrong order was taken.');
            } catch (\invalid_parameter_exception $e) {
                $this->assertCount(1, runs::get_all());
            }
        }
        $this->setUser($this->teacher);
        $this->expectException(\required_capability_exception::class);
        runs::order('good', 'small-3b', $courses);
    }

    /**
     * Examples go with their course.
     */
    public function test_deleted_course(): void {
        global $DB;
        $this->release();
        runs::order('campus-tutor', 'small-3b', [(int)$this->course->id]);
        delete_course($this->course, false);
        $this->assertSame(0, $DB->count_records(pairs::TABLE));
        $this->assertSame('Deleted course', page::runs()['runs'][0]['courses']);
    }

    /**
     * A refusal is final and is shown, a lost connection is not. The other trainings go on.
     */
    public function test_engine_refuses(): void {
        $this->release();
        $ids = [];
        foreach (['one', 'two'] as $name) {
            $ids[] = runs::order($name, 'small-3b', [(int)$this->course->id]);
        }
        $this->engine->refusal = 'busy';
        $this->expectOutputRegex('/error:enginebusy/');
        runs::follow_all();
        $this->assertSame('waiting', runs::get($ids[0])->status);
        $this->engine->refusal = 'full';
        runs::follow_all();
        $this->assertSame(['failed', 'failed'], [runs::get($ids[0])->status, runs::get($ids[1])->status]);
        $this->assertStringContainsString('The engine refuses this', (string)runs::get($ids[0])->error);
    }

    /**
     * Whether a training may still start is looked up at that moment.
     */
    public function test_start_is_checked_again(): void {
        global $DB;
        $this->release();
        $id = runs::order('campus-tutor', 'small-3b', [(int)$this->course->id]);
        set_config('enabled', 0, 'local_privateai');
        runs::follow_all();
        set_config('enabled', 1, 'local_privateai');
        $engine = (int)runs::get($id)->connectionid;
        $DB->set_field(connections::TABLE, 'enabled', 0, ['id' => $engine]);
        $this->expectOutputRegex('/error:noengine/');
        runs::follow_all();
        $this->assertSame(['waiting', []], [runs::get($id)->status, $this->engine->trainings]);
        $DB->set_field(connections::TABLE, 'enabled', 1, ['id' => $engine]);
        $DB->set_field(runs::TABLE, 'usermodified', $this->teacher->id, ['id' => $id]);
        runs::follow_all();
        $this->assertSame(['failed', []], [runs::get($id)->status, $this->engine->trainings]);
    }

    /**
     * When the answer of the engine gets lost, a second try does not order a second training.
     */
    public function test_second_try(): void {
        global $DB;
        $this->release();
        $id = runs::order('campus-tutor', 'small-3b', [(int)$this->course->id]);
        runs::follow_all();
        $DB->set_field(runs::TABLE, 'status', 'waiting', ['id' => $id]);
        runs::follow_all();
        $this->assertCount(1, $this->engine->trainings);
        $this->assertSame('queued', runs::get($id)->status);
    }

    /**
     * The page opens with its own right, without the right to configure the site, and nobody else finds it.
     */
    public function test_page_needs_only_its_right(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $context = \context_system::instance();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->assertFalse((bool)admin_get_root(true, false)->locate('tool_privateai_tune')?->check_access());
        $role = $this->getDataGenerator()->create_role();
        assign_capability('tool/privateai_tune:manage', CAP_ALLOW, $role, $context->id);
        role_assign($role, $user->id, $context->id);
        $this->assertTrue(admin_get_root(true, false)->locate('tool_privateai_tune')->check_access());
        $this->setAdminUser();
        $this->assertTrue(admin_get_root(true, false)->locate('tool_privateai_tune')->check_access());
    }
}
