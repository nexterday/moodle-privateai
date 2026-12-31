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
use local_privateai\local\ocr;
use local_privateai\local\schedule_guard;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(ocr::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\ocr\tesseract_http::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\ocr\vision::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\ocr_run::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(source\file_provider::class)]
/**
 * Text recognition: scans are queued, read once per content, and indexed as normal text.
 *
 * @covers     \local_privateai\local\ocr
 * @covers     \local_privateai\ocr\tesseract_http
 * @covers     \local_privateai\ocr\vision
 * @covers     \local_privateai\task\ocr_run
 * @covers     \local_privateai\source\file_provider
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ocr_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * A File activity holding one file.
     *
     * @param \stdClass $course Course.
     * @param string $filename File name.
     * @param string $content Content.
     * @return array [cmid, stored file]
     */
    private function resource(\stdClass $course, string $filename, string $content = '%PDF-1.4 scanned'): array {
        $resource = $this->getDataGenerator()->create_module('resource', ['course' => $course->id]);
        $context = \context_module::instance($resource->cmid);
        $fs = get_file_storage();
        $fs->delete_area_files($context->id, 'mod_resource', 'content');
        $file = $fs->create_file_from_string(['contextid' => $context->id, 'component' => 'mod_resource',
            'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => $filename], $content);
        return [(int)$resource->cmid, $file];
    }

    /**
     * Run the due ad hoc tasks of a class without printing their log.
     *
     * @param string $class Task class.
     */
    private function run_tasks(string $class): void {
        ob_start();
        try {
            $this->runAdhocTasks($class);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Whether a chunk of a file holds a text.
     *
     * @param \stored_file $file File.
     * @param string $text Text.
     * @return bool
     */
    private function indexed(\stored_file $file, string $text): bool {
        global $DB;
        return $DB->record_exists_select('local_privateai_chunks', 'sourcetype = :t AND sourceid = :id AND '
            . $DB->sql_like('chunktext', ':text'), ['t' => 'file', 'id' => $file->get_id(), 'text' => '%' . $text . '%']);
    }

    /**
     * A scan is queued while indexing, read by the worker, and indexed with its text afterwards.
     */
    public function test_scan_is_read_and_indexed(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $mock = $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        [$cmid, $file] = $this->resource($course, 'scan.pdf');
        (new indexer())->index_cm($cmid);
        $this->assertFalse($DB->record_exists(ocr::TABLE, []), 'Without text recognition nothing is queued.');

        $this->pai()->create_ocr_connection();
        $this->assertContains('ocr', api::get_capabilities()['features']);
        (new indexer())->index_cm($cmid);
        $this->assertFalse($this->indexed($file, 'Recognised'));
        $record = $DB->get_record(ocr::TABLE, ['contenthash' => $file->get_contenthash()]);
        $this->assertSame(ocr::QUEUED, $record->status);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(task\ocr_run::class));

        $DB->delete_records('task_adhoc', ['classname' => '\\' . task\reindex_item::class]);
        $this->run_tasks(task\ocr_run::class);
        $record = $DB->get_record(ocr::TABLE, ['id' => $record->id]);
        $this->assertSame(ocr::DONE, $record->status);
        $this->assertSame('Recognised text of scan.pdf', $record->content);
        $this->assertEquals(2, $record->pages);
        $expected = ['filename' => 'scan.pdf', 'mimetype' => 'application/pdf', 'languages' => 'eng+deu'];
        $this->assertSame($expected, end($mock->requests)['body']);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(task\reindex_item::class));

        $this->run_tasks(task\reindex_item::class);
        $this->assertTrue($this->indexed($file, 'Recognised text of scan.pdf'));

        // The same scan in another course is not read again.
        $requests = count($mock->requests);
        [, $copy] = $this->resource($course, 'copy.pdf');
        $this->assertSame('Recognised text of scan.pdf', ocr::text_for($copy));
        $this->assertSame(1, $DB->count_records(ocr::TABLE));
        $this->assertCount($requests, $mock->requests);
        $this->assertSame(1, ocr::counts()[ocr::DONE]);
    }

    /**
     * A worker that fails is tried three times; the connection shows what went wrong.
     */
    public function test_failure(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $mock = $this->pai()->setup_mock();
        $mock->errors['/ocr'] = 'worker stopped';
        [$course] = $this->course_with_page();
        [, $file] = $this->resource($course, 'scan.pdf');
        $id = $this->pai()->create_ocr_connection();
        ocr::queue([$file]);
        $this->assertSame(['done' => 0, 'empty' => 0, 'failed' => 0, 'left' => 1], ocr::run(60));
        ocr::run(60);
        $this->assertSame(['done' => 0, 'empty' => 0, 'failed' => 1, 'left' => 0], ocr::run(60));
        $record = $DB->get_record(ocr::TABLE, ['contenthash' => $file->get_contenthash()]);
        $this->assertSame(ocr::FAILED, $record->status);
        $this->assertEquals(3, $record->attempts);
        $this->assertStringContainsString('worker stopped', local\connections::get($id)->laststatus);

        // Asking again tries once more.
        $this->assertSame(1, ocr::queue([$file]));
        $this->assertSame(ocr::QUEUED, $DB->get_field(ocr::TABLE, 'status', ['id' => $record->id]));
        $this->assertSame(0, ocr::queue([$file]));
    }

    /**
     * Text recognition waits for Night-Shift.
     */
    public function test_waits_for_night_shift(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        [, $file] = $this->resource($course, 'scan.pdf');
        $this->pai()->create_ocr_connection();
        set_config('nightshift', 1, 'local_privateai');
        $hour = (int)(new \DateTimeImmutable('now', \core_date::get_server_timezone_object()))->format('G');
        set_config('nightshiftstart', ($hour + 2) % 24, 'local_privateai');
        set_config('nightshiftend', ($hour + 3) % 24, 'local_privateai');
        ocr::queue([$file]);
        $this->run_tasks(task\ocr_run::class);
        $this->assertSame(ocr::QUEUED, $DB->get_field(ocr::TABLE, 'status', []));
        $this->assertSame(1, schedule_guard::waiting());
    }

    /**
     * The image model reads a photographed worksheet.
     */
    public function test_vision(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $mock = $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        [, $file] = $this->resource($course, 'worksheet.png', 'PNG bytes');
        $this->pai()->create_ocr_connection('vision');
        $this->assertFalse(ocr::supports($file), 'Without an image model nothing can be read.');
        set_config('visionmodel', 'mock-vision', 'local_privateai');
        \local_privateai\backend\factory::reset();
        $this->assertTrue(ocr::supports($file));
        $mock->answer = 'Solve 2x = 4';
        ocr::queue([$file]);
        $this->assertSame(1, ocr::run(60)['done']);
        $this->assertSame('Solve 2x = 4', $DB->get_field(ocr::TABLE, 'content', []));
        $request = end($mock->requests)['body'];
        $this->assertSame('mock-vision', $request['model']);
        $this->assertSame(base64_encode('PNG bytes'), $request['messages'][0]['images'][0]);
        $this->assertTrue($DB->record_exists('local_privateai_usage', ['purpose' => 'ocr']));
    }

    /**
     * The gap radar offers text recognition for scans, or leads to setting it up.
     */
    public function test_gap_radar(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        [, $file] = $this->resource($course, 'scan.pdf');
        $this->pai()->create_chunk(['courseid' => $course->id, 'chunktext' => 'Course text', 'timemodified' => time() + 10]);
        $gap = array_column(gap_radar::items(), null, 'kind')['ocr'];
        $this->assertFalse($gap['serveraction']);
        $this->assertStringContainsString('kind=ocr', $gap['url']);

        $this->pai()->create_ocr_connection();
        $gap = array_column(gap_radar::items(), null, 'kind')['ocr'];
        $this->assertTrue($gap['serveraction']);
        $this->assertStringContainsString('1', gap_radar::act('ocr'));
        $this->assertSame(ocr::QUEUED, $DB->get_field(ocr::TABLE, 'status', ['contenthash' => $file->get_contenthash()]));
        $this->assertArrayNotHasKey('ocr', array_column(gap_radar::items(), null, 'kind'));
    }

    /**
     * Text of deleted files is forgotten by the nightly clean-up.
     */
    public function test_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        [, $file] = $this->resource($course, 'scan.pdf');
        $this->pai()->create_ocr_connection();
        ocr::queue([$file]);
        $this->assertSame(0, ocr::cleanup());
        $file->delete();
        $this->assertSame(1, ocr::cleanup());
        $this->assertFalse($DB->record_exists(ocr::TABLE, []));
    }
}
