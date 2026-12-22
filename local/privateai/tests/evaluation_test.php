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

global $CFG;
require_once(__DIR__ . '/fixtures/testcase_trait.php');

use local_privateai\local\evaluation;
use local_privateai\local\golden_set;
use local_privateai\task\cleanup;
use local_privateai\task\evaluation_run;

#[\PHPUnit\Framework\Attributes\CoversClass(evaluation::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(golden_set::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(evaluation_run::class)]
/**
 * Test questions and test runs.
 *
 * @covers     \local_privateai\local\evaluation
 * @covers     \local_privateai\local\golden_set
 * @covers     \local_privateai\task\evaluation_run
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class evaluation_test extends \advanced_testcase {
    use testcase_trait;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var int Its page. */
    private int $cmid;

    /** @var local\mock_backend AI server. */
    private local\mock_backend $mock;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->mock = $this->pai()->setup_mock();
        [$this->course, $cm] = $this->course_with_page();
        $this->cmid = (int)$cm->id;
    }

    /**
     * Index the course, add a question and start a run.
     *
     * @return int Run id.
     */
    private function start(): int {
        (new indexer())->index_course($this->course);
        golden_set::save((int)$this->course->id, 'What is the median value of a list?', $this->cmid);
        return evaluation::start((int)$this->course->id, evaluation::current());
    }

    /**
     * Run the background task.
     */
    private function work(): void {
        $this->expectOutputRegex('/.*/s');
        $this->runAdhocTasks(evaluation_run::class);
    }

    /**
     * Questions are checked, changed and deleted.
     */
    public function test_golden_set(): void {
        $courseid = (int)$this->course->id;
        $id = golden_set::save($courseid, '  What is the median? ', $this->cmid);
        $this->assertSame('What is the median?', golden_set::get($id, $courseid)->question);
        $before = golden_set::hash(golden_set::get_all($courseid));
        $this->assertSame($id, golden_set::save($courseid, 'What is an outlier?', 0, $id));
        $this->assertNotSame($before, golden_set::hash(golden_set::get_all($courseid)));
        $this->assertSame(1, (int)golden_set::courses()[$courseid]->questions);

        $other = (int)$this->getDataGenerator()->create_course()->id;
        foreach (
            [fn() => golden_set::save($courseid, ' '), fn() => golden_set::save($other, 'Whose page?', $this->cmid),
            fn() => golden_set::delete($id, $other)] as $wrong
        ) {
            try {
                $wrong();
                $this->fail('An exception was expected.');
            } catch (\moodle_exception $e) {
                $this->assertCount(1, golden_set::get_all($courseid));
            }
        }
        golden_set::delete($id, $courseid);
        $this->assertSame([], golden_set::get_all($courseid));
    }

    /**
     * A course cannot hold more questions than the limit.
     */
    public function test_golden_set_limit(): void {
        for ($i = 0; $i < golden_set::MAX; $i++) {
            golden_set::save((int)$this->course->id, 'Question ' . $i);
        }
        $this->expectExceptionMessage(get_string('error:goldenmax', 'local_privateai', golden_set::MAX));
        golden_set::save((int)$this->course->id, 'One more');
    }

    /**
     * A run asks the chosen model, scores the answers and leaves the settings alone.
     */
    public function test_run(): void {
        global $DB;
        $this->mock->installed = ['better:7b'];
        $this->mock->answer = 'The median is the middle value of an ordered list [1].';
        $first = $this->start();
        $this->assertArrayHasKey('0|better:7b', evaluation::candidates());
        $this->assertArrayNotHasKey('0|mock-embed', evaluation::candidates());
        $id = evaluation::start((int)$this->course->id, '0|better:7b');
        $this->mock->requests = [];
        $this->work();

        $run = evaluation::get($id);
        $this->assertSame(
            [evaluation::DONE, 1, 100, 100],
            [(int)$run->status, (int)$run->done, (int)$run->grounded, (int)$run->citations]
        );
        $models = array_column(
            array_column(array_filter($this->mock->requests, fn($r) => $r['path'] === '/api/chat'), 'body'),
            'model'
        );
        $this->assertSame(['mock-chat', 'better:7b'], array_values($models));
        $this->assertSame('mock-chat', config::chat_model());
        $this->assertTrue($DB->record_exists('local_privateai_traces', ['purpose' => 'evaluate']));

        $page = evaluation::export_run($run);
        $this->assertStringContainsString('middle value', $page['results'][0]['answerhtml']);
        $this->assertTrue($page['results'][0]['hassources']);
        $runs = evaluation::export_runs((int)$this->course->id);
        $this->assertFalse($runs['active']);
        $this->assertTrue($runs['runs'][0]['best']);

        // One run alone is no comparison.
        evaluation::delete($first);
        $this->assertFalse(evaluation::export_runs((int)$this->course->id)['runs'][0]['best']);

        // New questions make earlier runs incomparable.
        golden_set::save((int)$this->course->id, 'What is an outlier?');
        $runs = evaluation::export_runs((int)$this->course->id);
        $this->assertTrue($runs['runs'][0]['otherset']);
        $this->assertFalse($runs['runs'][0]['best']);
    }

    /**
     * Personal passages and passages of a group never reach a test run.
     */
    public function test_only_shared_material(): void {
        global $USER;
        $id = $this->start();
        foreach ([['isprivate' => 1, 'userid' => $USER->id], ['groupid' => 5]] as $restricted) {
            $this->pai()->create_chunk($restricted + ['courseid' => $this->course->id,
                'chunktext' => 'What is the median value of a list? Restricted words.']);
        }
        $this->mock->requests = [];
        $this->work();
        $this->assertSame(evaluation::DONE, (int)evaluation::get($id)->status);
        $this->assertStringNotContainsString('Restricted words', json_encode($this->mock->requests));
        $this->assertStringContainsString('middle value', json_encode($this->mock->requests));
    }

    /**
     * A failure is explained, and a cancelled run asks nothing.
     */
    public function test_failed_and_cancelled(): void {
        $cancelled = $this->start();
        evaluation::cancel($cancelled);
        $failed = evaluation::start((int)$this->course->id, evaluation::current());
        $this->mock->errors['/api/chat'] = 'model runner has unexpectedly stopped';
        $this->mock->requests = [];
        $this->work();
        $this->assertSame(evaluation::CANCELLED, (int)evaluation::get($cancelled)->status);
        $this->assertSame(evaluation::FAILED, (int)evaluation::get($failed)->status);
        $this->assertCount(1, array_filter($this->mock->requests, fn($r) => $r['path'] === '/api/chat'));
        [$first] = evaluation::export_runs((int)$this->course->id)['runs'];
        $this->assertTrue($first['failed']);
        $this->assertNotSame('', $first['message']);
        evaluation::delete($failed);
        $this->assertCount(1, evaluation::export_runs((int)$this->course->id)['runs']);
    }

    /**
     * A run goes on where it was interrupted.
     */
    public function test_resume(): void {
        global $DB;
        golden_set::save((int)$this->course->id, 'What is an outlier?');
        $id = $this->start();
        $first = $DB->get_records(evaluation::RESULTS, ['runid' => $id], 'id');
        $DB->update_record(evaluation::RESULTS, (object)['id' => array_key_first($first), 'scored' => 1, 'answer' => 'Kept']);
        $this->work();
        $this->assertSame('Kept', $DB->get_field(evaluation::RESULTS, 'answer', ['id' => array_key_first($first)]));
        $this->assertSame([evaluation::DONE, 2], [(int)evaluation::get($id)->status, (int)evaluation::get($id)->done]);
    }

    /**
     * While AI is paused or off, a run waits.
     */
    public function test_waits_while_off(): void {
        $id = $this->start();
        set_config('enabled', 0, 'local_privateai');
        $this->work();
        $this->assertSame(evaluation::QUEUED, (int)evaluation::get($id)->status);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(evaluation_run::class));
    }

    /**
     * Runs that cannot work are refused with a reason.
     */
    public function test_refusals(): void {
        $courseid = (int)$this->course->id;
        $reasons = ['error:evalmodel' => [$courseid, '0|gone:1b'], 'error:evalnoquestions' => [$courseid, '0|mock-chat']];
        foreach ($reasons as $code => $args) {
            try {
                evaluation::start(...$args);
                $this->fail('An exception was expected.');
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode);
            }
        }
        golden_set::save($courseid, 'What is the median?');
        $this->expectExceptionMessage(get_string('error:evalnotindexed', 'local_privateai'));
        evaluation::start($courseid, '0|mock-chat');
    }

    /**
     * Runs and questions follow the life of activities, people, courses and the retention time.
     */
    public function test_lifecycle(): void {
        global $DB, $USER;
        // The clean-up runs after the commit, so the test must not run inside a transaction.
        $this->preventResetByRollback();
        $id = $this->start();
        $this->assertEquals($USER->id, evaluation::get($id)->userid);
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($this->course)->delete($this->cmid);
        } else {
            course_delete_module($this->cmid);
        }
        $this->assertEquals(0, $DB->get_field(golden_set::TABLE, 'cmid', ['courseid' => $this->course->id]));

        $manager = $this->getDataGenerator()->create_user();
        $DB->set_field(evaluation::TABLE, 'userid', $manager->id, ['id' => $id]);
        $DB->set_field(golden_set::TABLE, 'usermodified', $manager->id, ['courseid' => $this->course->id]);
        delete_user($manager);
        $this->assertEquals(0, evaluation::get($id)->userid);
        $this->assertEquals(0, $DB->get_field(golden_set::TABLE, 'usermodified', ['courseid' => $this->course->id]));

        $old = evaluation::start((int)$this->course->id, evaluation::current());
        $DB->set_field(evaluation::TABLE, 'timecreated', time() - 5 * YEARSECS, ['id' => $old]);
        set_config('usageretention', 90, 'local_privateai');
        $this->expectOutputRegex('/.*/s');
        (new cleanup())->execute();
        $this->assertFalse($DB->record_exists(evaluation::TABLE, ['id' => $old]));
        $this->assertFalse($DB->record_exists(evaluation::RESULTS, ['runid' => $old]));
        $this->assertTrue($DB->record_exists(evaluation::TABLE, ['id' => $id]));

        delete_course($this->course, false);
        foreach ([golden_set::TABLE, evaluation::TABLE, evaluation::RESULTS] as $table) {
            $this->assertSame(0, $DB->count_records($table));
        }
    }
}
