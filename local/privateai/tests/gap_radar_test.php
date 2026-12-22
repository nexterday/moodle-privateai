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

use local_privateai\local\gap_radar;
use local_privateai\local\index_build;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(gap_radar::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(store\moodle_store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\reindex_item::class)]
/**
 * Gap radar: each kind of gap is found and its action deals with it.
 *
 * @covers     \local_privateai\local\gap_radar
 * @covers     \local_privateai\store\moodle_store
 * @covers     \local_privateai\task\reindex_item
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gap_radar_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Gaps by kind.
     *
     * @return array
     */
    private function gaps(): array {
        return array_column(gap_radar::items(), null, 'kind');
    }

    /**
     * Queued ad hoc tasks of a class.
     *
     * @param string $class Class.
     * @return array Custom data and next run time.
     */
    private function queued(string $class): array {
        global $DB;
        return array_values($DB->get_records('task_adhoc', ['classname' => '\\' . $class], 'id', 'id, customdata, nextruntime'));
    }

    /**
     * Courses without index entries, and courses changed after their last indexing, are queued as a whole.
     */
    public function test_unindexed_and_stale(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $this->setAdminUser();
        [$course] = $this->course_with_page();
        $gaps = $this->gaps();
        $this->assertSame(1, $gaps['unindexed']['count']);
        $this->assertStringContainsString('Grundlagen der Statistik', $gaps['unindexed']['detail']);
        $this->assertArrayNotHasKey('stale', $gaps);

        // Creating the page queued a task of its own.
        $DB->delete_records('task_adhoc');
        gap_radar::act('unindexed');
        $tasks = $this->queued(task\reindex_item::class);
        $this->assertCount(1, $tasks);
        $this->assertEquals(['courseid' => $course->id, 'cmid' => 0, 'full' => true], (array)json_decode($tasks[0]->customdata));

        $this->pai()->create_chunk(['courseid' => $course->id, 'chunktext' => 'Old text', 'timemodified' => time() - 100]);
        $gaps = $this->gaps();
        $this->assertArrayNotHasKey('unindexed', $gaps);
        $this->assertSame(1, $gaps['stale']['count']);

        $this->pai()->create_chunk(['courseid' => $course->id, 'chunktext' => 'New text', 'timemodified' => time() + 10]);
        $this->assertArrayNotHasKey('stale', $this->gaps());
    }

    /**
     * A course with AI switched off is no gap, and nothing shows while Private AI is off.
     */
    public function test_disabled(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $this->setAdminUser();
        [$course] = $this->course_with_page();
        local\context_settings::save_overrides(\context_course::instance($course->id), ['enabled' => 0]);
        $this->assertArrayNotHasKey('unindexed', $this->gaps());
        local\context_settings::save_overrides(\context_course::instance($course->id), ['enabled' => 1]);
        $this->assertArrayHasKey('unindexed', $this->gaps());
        set_config('enabled', 0, 'local_privateai');
        $this->assertSame([], gap_radar::items());
    }

    /**
     * A PDF without chunks in an indexed course is an OCR candidate; reading it again queues its activity.
     */
    public function test_files_without_text(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $this->setAdminUser();
        [$course] = $this->course_with_page();
        $resource = $this->getDataGenerator()->create_module('resource', ['course' => $course->id]);
        $file = get_file_storage()->create_file_from_string(['contextid' => \context_module::instance($resource->cmid)->id,
            'component' => 'mod_resource', 'filearea' => 'content', 'itemid' => 0, 'filepath' => '/',
            'filename' => 'scan.pdf'], '%PDF-1.4 scanned');
        $this->pai()->create_chunk(['courseid' => $course->id, 'chunktext' => 'Course text', 'timemodified' => time() + 10]);

        $gaps = $this->gaps();
        $this->assertSame(1, $gaps['ocr']['count']);
        $this->assertStringContainsString('scan.pdf', $gaps['ocr']['detail']);
        $DB->delete_records('task_adhoc');
        gap_radar::act('ocr');
        $tasks = $this->queued(task\reindex_item::class);
        $this->assertCount(1, $tasks);
        $this->assertEquals($resource->cmid, json_decode($tasks[0]->customdata)->cmid);

        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $resource->cmid, 'sourcetype' => 'file',
            'sourceid' => $file->get_id(), 'chunktext' => 'Recognised text', 'timemodified' => time() + 10]);
        $this->assertArrayNotHasKey('ocr', $this->gaps());
    }

    /**
     * An index that needs a rebuild is fixed by a new build, which removes the gap.
     */
    public function test_embedding_mismatch(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $this->setAdminUser();
        $this->assertArrayNotHasKey('embedmismatch', $this->gaps());
        $this->pai()->create_chunk(['courseid' => SITEID, 'chunktext' => 'Text']);
        set_config('embeddingdims', 32, 'local_privateai');
        $gaps = $this->gaps();
        $this->assertSame('error', $gaps['embedmismatch']['severity']);
        $this->assertNotSame('', $gaps['embedmismatch']['confirm']);
        gap_radar::act('embedmismatch');
        $this->assertNotNull(index_build::pending());
        $this->assertArrayNotHasKey('embedmismatch', $this->gaps());
    }

    /**
     * A model that a purpose needs but the server lacks is downloaded.
     */
    public function test_missing_model(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        $this->setAdminUser();
        set_config('visionmodel', 'llava:7b', 'local_privateai');
        backend\factory::reset();
        $gaps = $this->gaps();
        $this->assertSame(1, $gaps['model']['count']);
        $this->assertStringContainsString('llava:7b', $gaps['model']['confirm']);
        gap_radar::act('model');
        $this->assertTrue($DB->record_exists('local_privateai_modelops', ['model' => 'llava:7b', 'action' => 'pull']));
        $mock->installed[] = 'llava:7b';
        \cache::make('local_privateai', 'models')->purge();
        backend\factory::reset();
        $this->assertArrayNotHasKey('model', $this->gaps());
    }

    /**
     * A knowledge source whose last sync failed opens the connections page.
     */
    public function test_failing_connection(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $DB->insert_record('local_privateai_conns', (object)['name' => 'Library', 'kind' => 'source', 'driver' => 'rest',
            'enabled' => 1, 'config' => '{}', 'laststatus' => get_string('conn:syncfailed', 'local_privateai', 'timeout'),
            'timecreated' => time(), 'timemodified' => time()]);
        $gap = $this->gaps()['connection'];
        $this->assertFalse($gap['serveraction']);
        $this->assertStringEndsWith('/local/privateai/connections.php', $gap['url']);
        $this->assertStringContainsString('Library', $gap['detail']);
        $this->expectException(\invalid_parameter_exception::class);
        gap_radar::act('connection');
    }

    /**
     * Quiet nights without a recent full pass suggest one at night, which is queued once.
     */
    public function test_idle_nights(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $this->setAdminUser();
        $noon = usergetmidnight(time(), \core_date::get_server_timezone()) - DAYSECS + 12 * HOURSECS;
        foreach (range(1, gap_radar::MIN_REQUESTS) as $i) {
            $DB->insert_record('local_privateai_usage', (object)['component' => 'local_privateai', 'purpose' => 'chat',
                'userid' => 2, 'contextid' => 1, 'backend' => 'ollama', 'model' => 'mock-chat', 'timecreated' => $noon + $i]);
        }
        $gaps = $this->gaps();
        $this->assertSame('info', $gaps['overnight']['severity']);
        gap_radar::act('overnight');
        $tasks = $this->queued(task\index_all::class);
        $this->assertCount(1, $tasks);
        $this->assertSame(gap_radar::NIGHT_HOUR, (int)date('G', (int)$tasks[0]->nextruntime));
        $this->assertGreaterThan(time(), (int)$tasks[0]->nextruntime);
        $this->assertArrayNotHasKey('overnight', $this->gaps());
    }

    /**
     * Unknown kinds are refused.
     */
    public function test_unknown(): void {
        $this->expectException(\invalid_parameter_exception::class);
        gap_radar::act('everything');
    }
}
