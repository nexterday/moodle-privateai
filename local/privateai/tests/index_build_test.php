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

use local_privateai\local\connections;
use local_privateai\local\diagnostics;
use local_privateai\local\index_build;
use local_privateai\store\moodle_store;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(local\index_build::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\index_rebuild::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\index_drop::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(admin\setting_searchmodel::class)]
/**
 * A new search index is prepared next to the one in use.
 *
 * @covers     \local_privateai\local\index_build
 * @covers     \local_privateai\task\index_rebuild
 * @covers     \local_privateai\task\index_drop
 * @covers     \local_privateai\admin\setting_searchmodel
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class index_build_test extends \advanced_testcase {
    use testcase_trait;

    /** @var local\mock_backend AI server. */
    private local\mock_backend $mock;

    /** @var \stdClass Course with content. */
    private \stdClass $course;

    /** @var \stdClass Student in the course. */
    private \stdClass $student;

    /**
     * An indexed course.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->mock = $this->pai()->setup_mock();
        $this->mock->dims = ['new-embed' => 32];
        [$this->course, , , $this->student] = $this->course_with_page();
        (new indexer())->index_course($this->course);
    }

    /**
     * Run the task of the current build once.
     */
    private function build(): void {
        $task = new task\index_rebuild();
        $task->set_custom_data(['generation' => index_build::get()['generation']]);
        ob_start();
        $task->execute();
        ob_end_clean();
    }

    /**
     * Passages the student finds.
     *
     * @return int
     */
    private function found(): int {
        return count((new context_collector())->collect('median middle value', (int)$this->student->id, (int)$this->course->id));
    }

    /**
     * Answers come from the old index until the new one is complete, then everything changes together.
     */
    public function test_swap(): void {
        global $DB;
        $sink = $this->redirectEvents();
        $this->assertTrue(index_build::change_model('new-embed'));
        $this->assertSame('mock-embed', config::embed_model());
        $this->assertGreaterThan(0, $this->found());
        $tasks = \core\task\manager::get_adhoc_tasks(task\index_rebuild::class);
        $this->assertCount(1, $tasks);
        // Cron only takes tasks that were due before the current second.
        $this->assertLessThan(time(), (int)reset($tasks)->get_next_run_time());

        $this->build();
        $this->assertNull(index_build::get());
        $this->assertSame(['new-embed', 32, 1], [config::embed_model(), config::embedding_dims(), config::generation()]);
        $this->assertGreaterThan(0, $this->found());
        $this->assertFalse((new moodle_store(0))->is_empty());
        $events = array_filter($sink->get_events(), fn($e): bool => $e instanceof event\index_generation_swapped);
        $this->assertCount(1, $events);
        $this->assertSame(0, (int)reset($events)->userid);

        (new task\index_drop())->execute();
        $this->assertTrue((new moodle_store(0))->is_empty());
        $this->assertSame([1], array_map('intval', $DB->get_fieldset_sql(
            'SELECT DISTINCT generation FROM {local_privateai_chunks}'
        )));
    }

    /**
     * An AI server that is down pauses the build. The index in use is not touched.
     */
    public function test_server_down(): void {
        global $DB;
        index_build::change_model('new-embed');
        $this->mock->errors['/api/embed'] = 'model "new-embed" not found, try pulling it first';
        $this->build();
        $this->assertSame([index_build::WAITING, 'modelmissing'], [index_build::get()['status'], index_build::get()['error']]);
        $this->assertStringContainsString(get_string('explain:modelmissing', 'local_privateai'), index_build::export()['message']);
        $this->assertSame(0, config::generation());

        // Cron took the first task, and a second try is planned. The download of the model does not wait for it.
        $DB->set_field('task_adhoc', 'nextruntime', time() + 300, ['classname' => '\\' . task\index_rebuild::class]);
        $this->mock->errors = [];
        index_build::resume('new-embed:latest', 0);
        index_build::resume('new-embed', 0);
        $times = array_map(fn($task): int => (int)$task->get_next_run_time(), \core\task\manager::get_adhoc_tasks(
            task\index_rebuild::class
        ));
        $this->assertCount(2, $times);
        $this->assertLessThanOrEqual(time(), min($times));
        $this->build();
        $this->assertSame('new-embed', config::embed_model());
    }

    /**
     * A build that was cancelled does not come back, and its number is not used again.
     */
    public function test_cancel(): void {
        index_build::change_model('new-embed');
        $generation = index_build::get()['generation'];
        index_build::cancel();
        $this->assertFalse(index_build::update($generation, ['done' => 1]));
        $this->assertFalse(index_build::swap($generation));
        $this->assertNull(index_build::get());
        index_build::start();
        $this->assertGreaterThan($generation, index_build::get()['generation']);
        // Choosing the model in use again also stops a build for another one.
        index_build::change_model('new-embed');
        $this->assertFalse(index_build::change_model('mock-embed:latest'));
        $this->assertNull(index_build::get());
    }

    /**
     * An empty new index never replaces one with content.
     */
    public function test_empty_build(): void {
        index_build::start('new-embed');
        set_config('course_ids', '999999', 'local_privateai');
        $this->build();
        $this->assertSame(index_build::FAILED, index_build::get()['status']);
        $this->assertTrue(index_build::export()['failed']);
        $this->assertStringNotContainsString('[[', index_build::export()['message']);
        $this->assertSame(0, config::generation());
        $this->assertGreaterThan(0, $this->found());
    }

    /**
     * Changes made during a build reach both indexes, and deletions too.
     */
    public function test_changes_during_build(): void {
        global $DB;
        index_build::change_model('new-embed');
        $generation = index_build::get()['generation'];
        index_build::update($generation, ['dims' => 32, 'status' => index_build::RUNNING]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'content' => 'Variance.']);
        $task = new task\reindex_item();
        $task->set_custom_data(['courseid' => $this->course->id, 'cmid' => $page->cmid]);
        ob_start();
        $task->execute();
        ob_end_clean();
        $count = fn(array $conditions): int => $DB->count_records('local_privateai_chunks', $conditions);
        $this->assertGreaterThan(0, $count(['cmid' => $page->cmid, 'generation' => 0]));
        $this->assertGreaterThan(0, $count(['cmid' => $page->cmid, 'generation' => $generation]));
        db_manager::get_store()->delete_where(['cmid' => (int)$page->cmid]);
        $this->assertSame(0, $count(['cmid' => $page->cmid]));
    }

    /**
     * The search moves to a connection together with its index, and back when the connection is deleted.
     */
    public function test_connection(): void {
        $id = connections::save((object)['name' => 'GPU server', 'kind' => 'backend', 'driver' => 'ollama', 'enabled' => 1,
            'config' => ['endpoint' => 'http://10.0.0.7:11434', 'embedmodel' => 'old-embed', 'apikey' => 'secret']]);
        index_build::route($id, true, 'new-embed');
        $this->assertSame(0, (int)config::get('route_embed', 0));
        // Saving the general settings during the move does not stop it.
        $this->assertTrue(index_build::change_main_model('mock-embed'));
        $this->build();
        $this->assertSame($id, (int)config::get('route_embed'));
        $this->assertSame(['new-embed', 'secret'], [connections::get($id)->config['embedmodel'],
            connections::get($id)->config['apikey']]);
        $this->assertSame('mock-embed', config::embed_model());
        $this->assertGreaterThan(0, $this->found());

        connections::delete($id);
        $this->assertSame(0, (int)config::get('route_embed'));
        $this->assertSame(['mock-embed', 0], [index_build::get()['model'], index_build::get()['connectionid']]);
    }

    /**
     * The settings page shows the model that is going to be used and never saves it too early.
     */
    public function test_setting(): void {
        $setting = new admin\setting_searchmodel('embedmodel', 'nomic-embed-text', PARAM_RAW_TRIMMED);
        $dims = new admin\setting_searchmodel('embeddingdims', 768, PARAM_INT);
        $this->assertSame('', $setting->write_setting('new-embed'));
        $this->assertSame('', $dims->write_setting('32'));
        $this->assertSame(['mock-embed', 'new-embed'], [config::embed_model(), $setting->get_setting()]);
        $this->assertSame('', $setting->write_setting('new-embed'));
        $this->assertSame('new-embed', index_build::pending()['model']);
        $this->assertNotSame('', $setting->write_setting(''));
        $this->assertNotSame('', $dims->write_setting('3'));
        $this->build();
        $this->assertSame(['new-embed', '32'], [$setting->get_setting(), $dims->get_setting()]);
    }

    /**
     * Values fixed in config.php are respected.
     */
    public function test_fixed_in_config(): void {
        global $CFG;
        $CFG->forced_plugin_settings['local_privateai']['embedmodel'] = 'mock-embed';
        // Without a change of the model, the index can still be rebuilt.
        index_build::start();
        $this->build();
        $this->assertSame(1, config::generation());
        $this->expectException(\moodle_exception::class);
        index_build::change_model('new-embed');
    }

    /**
     * Interrupted builds go on, and the regular run finds builds without a task.
     */
    public function test_interrupted(): void {
        global $DB;
        index_build::change_model('new-embed');
        $DB->delete_records('task_adhoc');
        index_build::ensure_queued();
        index_build::ensure_queued();
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(task\index_rebuild::class));

        $state = index_build::get();
        index_build::update($state['generation'], ['cursor' => (int)$this->course->id, 'done' => 1, 'total' => 1, 'dims' => 32]);
        $this->assertSame(99, index_build::export()['percent']);
        // A server that suddenly returns other vectors needs a new start.
        $this->mock->dims = ['new-embed' => 16];
        $this->build();
        $this->assertSame([0, 0], [index_build::get()['cursor'], index_build::get()['done']]);
        $this->build();
        $this->assertSame(16, config::embedding_dims());
    }

    /**
     * Vectors that the external database cannot index are refused.
     */
    public function test_storable(): void {
        index_build::require_storable(4096);
        set_config('backend', 'external', 'local_privateai');
        index_build::require_storable(2000);
        try {
            index_build::require_storable(4096);
            $this->fail('Too many dimensions were accepted.');
        } catch (\moodle_exception $e) {
            $this->assertStringNotContainsString('explain:code_other', diagnostics::code($e));
            $this->assertSame(get_string('explain:code_dimsunsupported', 'local_privateai'), diagnostics::explain_code(
                diagnostics::code($e)
            ));
        }
    }
}
