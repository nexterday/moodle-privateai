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
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->libdir . '/filelib.php');
require_once(__DIR__ . '/../lib.php');

use local_privateai\local\companion;
use local_privateai\local\extractor;
use local_privateai\local\ocr;

#[\PHPUnit\Framework\Attributes\CoversClass(companion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(source\companion_provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(extractor::class)]
/**
 * Companion files of SCORM packages and external tools.
 *
 * @covers     \local_privateai\local\companion
 * @covers     \local_privateai\source\companion_provider
 * @covers     \local_privateai\local\extractor
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class companion_test extends \advanced_testcase {
    /** @var string Captions with everything the format allows. */
    private const CAPTIONS = "WEBVTT - Lesson\n\nNOTE not said\n\n1\n00:00:01.000 --> 00:00:03.000 align:start\n"
        . "<v Lena>Magma rises.\n\n00:00:03.000 --> 00:00:05.000\nMagma rises.\nLava &amp; ash follow.\n";

    /**
     * A course with an activity.
     *
     * @param string $modname Activity type.
     * @return array Course and context of the activity.
     */
    private function activity(string $modname = 'scorm'): array {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $course = $this->getDataGenerator()->create_course();
        $module = $this->getDataGenerator()->create_module($modname, ['course' => $course->id, 'name' => 'Volcanoes']);
        return [$course, \context_module::instance($module->cmid)];
    }

    /**
     * A draft area with a file.
     *
     * @param string $name File name.
     * @param string $content Content.
     * @return int Draft item id.
     */
    private function draft(string $name, string $content): int {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($USER->id)->id, 'component' => 'user',
            'filearea' => 'draft', 'itemid' => $draftid, 'filepath' => '/', 'filename' => $name], $content);
        return $draftid;
    }

    /**
     * Submit the settings of an activity.
     *
     * @param \stdClass $course Course.
     * @param \context_module $context Activity.
     * @param string $modname Activity type.
     * @param int $draftid Draft item id.
     */
    private function submit(\stdClass $course, \context_module $context, string $modname, int $draftid): void {
        local_privateai_coursemodule_edit_post_actions((object)['coursemodule' => $context->instanceid, 'modulename' => $modname,
            'local_privateai_enabled' => '', 'local_privateai_includeinindex' => 1, 'local_privateai_defaultmode' => '',
            'local_privateai_instructions' => '', companion::FIELD => $draftid], $course);
    }

    /**
     * A script added in the settings is found by the search, cites the activity and goes away with the file.
     */
    public function test_index(): void {
        global $DB;
        foreach (companion::MODULES as $modname) {
            [$course, $context] = $this->activity($modname);
            $DB->delete_records('task_adhoc');
            $this->submit($course, $context, $modname, $this->draft('script.vtt', self::CAPTIONS));
            $this->assertCount(1, companion::files($context));
            $this->assertCount(1, \core\task\manager::get_adhoc_tasks(task\reindex_item::class));

            (new indexer())->index_cm((int)$context->instanceid);
            $chunk = $DB->get_record('local_privateai_chunks', ['cmid' => $context->instanceid, 'sourcetype' => 'companion']);
            $this->assertStringContainsString("Magma rises.\nLava & ash follow.", $chunk->chunktext);
            $this->assertStringNotContainsString('00:0', $chunk->chunktext);
            $this->assertStringNotContainsString('not said', $chunk->chunktext);
            $this->assertStringContainsString("/mod/$modname/view.php?id={$context->instanceid}", $chunk->sourceurl);
            $this->assertStringContainsString('Volcanoes', $chunk->sourcelabel);

            // The search removes passages that were not written in this run, which it tells by the second.
            $DB->set_field('local_privateai_chunks', 'timemodified', time() - 10);
            $this->submit($course, $context, $modname, file_get_unused_draft_itemid());
            (new indexer())->index_cm((int)$context->instanceid);
            $this->assertFalse($DB->record_exists(
                'local_privateai_chunks',
                ['cmid' => $context->instanceid, 'sourcetype' => 'companion']
            ));
        }
    }

    /**
     * Unchanged files do not cause work, and other activities do not take companion files.
     */
    public function test_save(): void {
        [$course, $context] = $this->activity();
        $this->assertTrue(companion::save($context, $this->draft('script.txt', 'Magma rises.')));
        $this->assertFalse(companion::save($context, $this->draft('script.txt', 'Magma rises.')));
        $this->assertTrue(companion::save($context, $this->draft('script.txt', 'Lava flows.')));

        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $pagecontext = \context_module::instance($page->cmid);
        $this->submit($course, $pagecontext, 'page', $this->draft('script.txt', 'Magma rises.'));
        $this->assertSame([], companion::files($pagecontext));
    }

    /**
     * Numbers and times of SubRip files are left out.
     */
    public function test_subrip(): void {
        [, $context] = $this->activity();
        companion::save($context, $this->draft('a.srt', "1\r\n00:00:01,000 --> 00:00:02,000\r\n<i>In 1902</i>\r\n\r\n"
            . "2\r\n00:00:02,000 --> 00:00:04,000\r\nMont Pelée erupted.\r\n"));
        $this->assertSame("In 1902\nMont Pelée erupted.", extractor::extract(array_values(companion::files($context))[0]));
    }

    /**
     * A scanned script is indexed again once text recognition has read it.
     */
    public function test_scan(): void {
        [, $context] = $this->activity();
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->create_ocr_connection();
        ocr::reset();
        companion::save($context, $this->draft('scan.pdf', '%PDF-1.4 no text'));
        (new indexer())->index_cm((int)$context->instanceid);
        \core\task\manager::clear_static_caches();
        ob_start();
        $this->runAdhocTasks(task\ocr_run::class);
        ob_end_clean();
        $cmids = array_map(
            fn(\core\task\adhoc_task $task): int => (int)$task->get_custom_data()->cmid,
            \core\task\manager::get_adhoc_tasks(task\reindex_item::class)
        );
        $this->assertContains((int)$context->instanceid, $cmids);
    }

    /**
     * A copy of the activity keeps the files. Learners cannot open them.
     */
    public function test_copy_and_access(): void {
        [$course, $context] = $this->activity();
        companion::save($context, $this->draft('script.txt', 'Magma rises.'));
        $cm = get_fast_modinfo($course)->get_cm($context->instanceid);
        $copy = method_exists(\core_courseformat\local\cmactions::class, 'duplicate')
            ? \core_courseformat\formatactions::cm($course)->duplicate($cm->id) : duplicate_module($course, $cm);
        $files = array_values(companion::files(\context_module::instance($copy->id)));
        $this->assertCount(1, $files);
        $this->assertSame('Magma rises.', $files[0]->get_content());
        $this->assertFalse(function_exists('local_privateai_pluginfile'));
    }
}
