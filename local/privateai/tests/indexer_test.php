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

#[\PHPUnit\Framework\Attributes\CoversClass(indexer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(store\moodle_store::class)]
/**
 * Indexing of course content.
 *
 * @covers     \local_privateai\indexer
 * @covers     \local_privateai\store\moodle_store
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class indexer_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Chunks overlap and respect the size.
     */
    public function test_chunk_text(): void {
        $text = str_repeat('Der Median teilt die geordnete Liste in zwei Hälften. ', 60);
        $chunks = indexer::chunk_text($text, 600, 100);
        $this->assertGreaterThan(3, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(720, \core_text::strlen($chunk));
        }
        $this->assertSame([], indexer::chunk_text('   '));
    }

    /**
     * A course is indexed, a second run reuses everything, and deleted content disappears.
     */
    public function test_index_course_and_stale_removal(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm] = $this->course_with_page();

        $stats = (new indexer())->index_course($course);
        $this->assertGreaterThan(0, $stats['chunks']);
        $this->assertSame(0, $stats['errors']);
        $this->assertTrue($DB->record_exists('local_privateai_chunks', ['courseid' => $course->id, 'cmid' => $cm->id,
            'sourcetype' => 'page']));

        $this->waitForSecond();
        $again = (new indexer())->index_course($course);
        $this->assertSame(0, $again['embedded']);
        $this->assertGreaterThan(0, $again['unchanged']);

        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($course->id)->delete((int)$cm->id);
        } else {
            course_delete_module($cm->id);
        }
        $this->waitForSecond();
        (new indexer())->index_course(get_course($course->id));
        $this->assertFalse($DB->record_exists('local_privateai_chunks', ['cmid' => $cm->id]));
    }

    /**
     * Indexing a course keeps the passages of connected sources, which only their own sync refreshes.
     *
     * Sources that are switched off, papers and everything else that is out of date still go.
     */
    public function test_connected_sources_stay(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        $types = [];
        foreach (['rest' => 1, 'sql' => 1, 'off' => 0] as $name => $enabled) {
            $id = local\connections::save((object)['name' => $name, 'kind' => 'source', 'enabled' => $enabled,
                'driver' => $name === 'sql' ? 'sql' : 'rest', 'config' => [], 'mapping' => []]);
            $types[$name] = local\connections::sourcetype($id);
        }
        $old = time() - DAYSECS;
        $left = function (callable $index) use ($DB, $course, $types, $old): array {
            $DB->delete_records('local_privateai_chunks');
            foreach ([...array_values($types), 'paper', 'course'] as $type) {
                $this->pai()->create_chunk(['courseid' => $course->id, 'sourcetype' => $type, 'sourceid' => 7,
                    'chunktext' => 'Old passage', 'timemodified' => $old]);
            }
            $index(new indexer());
            return $DB->get_fieldset_select('local_privateai_chunks', 'sourcetype', 'timemodified = ?', [$old]);
        };
        $expected = [$types['rest'], $types['sql']];
        $this->assertEqualsCanonicalizing($expected, $left(fn(indexer $indexer) => $indexer->index_course($course)));
        $this->assertEqualsCanonicalizing($expected, $left(fn(indexer $indexer) => $indexer->index_course_level($course)));
    }

    /**
     * Activities excluded by the teacher are not indexed.
     */
    public function test_excluded_activity_is_not_indexed(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm] = $this->course_with_page();
        local\context_settings::save_overrides(\context_module::instance($cm->id), ['includeinindex' => 0]);
        (new indexer())->index_course($course);
        $this->assertFalse($DB->record_exists('local_privateai_chunks', ['cmid' => $cm->id]));
    }

    /**
     * The scheduled task indexes, records its stats and fires its event.
     */
    public function test_index_task(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $this->course_with_page();
        $sink = $this->redirectEvents();
        ob_start();
        (new task\index_content())->execute();
        ob_end_clean();
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\index_run_completed);
        $this->assertCount(1, $events);
        $event = reset($events);
        $this->assertSame(0, (int)$event->userid);
        $this->assertNotEmpty($event->get_description());
        $this->assertNotEmpty(get_config('local_privateai', 'lastindexstats'));
    }
}
