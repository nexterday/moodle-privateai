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

namespace local_aivideo;

use local_aivideo\local\captions;
use local_aivideo\local\jobs;
use local_aivideo\local\recordings;
use local_aivideo\output\transcript_page;
use local_aivideo\source\transcript_provider;
use local_privateai\api;
use local_privateai\indexer;
use local_privateai\source\registry;
use local_privateai\task\reindex_item;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\source\transcript_provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\recordings::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\output\transcript_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\observer::class)]
/**
 * The assistant finds what is said in recordings, and cites the time.
 *
 * @covers     \local_aivideo\source\transcript_provider
 * @covers     \local_aivideo\local\recordings
 * @covers     \local_aivideo\output\transcript_page
 * @covers     \local_aivideo\observer
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class transcript_search_test extends \advanced_testcase {
    use testcase_trait;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Student. */
    private \stdClass $student;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $pai = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $pai->setup_mock();
        $pai->create_media_connection();
        \local_privateai\hook\register_extensions::reset();
        registry::reset();
        [$this->course, , $this->teacher, $this->student] = $this->course();
    }

    /**
     * A finished transcript with a sentence at the beginning and one after 18:45.
     *
     * @param \context $context Activity or course.
     * @param \stored_file $file Recording.
     * @return \stdClass Job.
     */
    private function transcript(\context $context, \stored_file $file): \stdClass {
        $job = $this->generator()->create_job(['contextid' => $context->id, 'status' => jobs::READY,
            'title' => $file->get_filename(), 'sourcefileid' => $file->get_id(), 'sourcehash' => $file->get_contenthash()]);
        captions::save_segments($job, [
            ['start' => 0.0, 'end' => 4.0, 'text' => 'Welcome to this lecture.'],
            ['start' => 1125.6, 'end' => 1131.0, 'text' => 'Cumulonimbus clouds bring thunderstorms.'],
        ]);
        return $job;
    }

    /**
     * Put a recording into any file area.
     *
     * @param \context $context Context.
     * @param string $component Component.
     * @param string $area File area.
     * @param int $itemid Item id.
     * @return \stored_file
     */
    private function store(\context $context, string $component, string $area, int $itemid): \stored_file {
        return get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => $component,
            'filearea' => $area, 'itemid' => $itemid, 'filepath' => '/', 'filename' => 'clip.mp4'], "$component $itemid");
    }

    /**
     * Do the queued work of the search index.
     *
     * @return int Number of tasks.
     */
    private function read_changes(): int {
        global $DB;
        $this->waitForSecond();
        $tasks = \core\task\manager::get_adhoc_tasks(reindex_item::class);
        foreach ($tasks as $task) {
            $DB->delete_records('task_adhoc', ['id' => $task->get_id()]);
            ob_start();
            $task->execute();
            ob_end_clean();
        }
        return count($tasks);
    }

    /**
     * Labels of the transcript passages in the index.
     *
     * @return string[]
     */
    private function indexed(): array {
        global $DB;
        $select = 'sourcetype = ? ORDER BY id';
        return $DB->get_fieldset_select('local_privateai_chunks', 'sourcelabel', $select, [transcript_provider::TYPE]);
    }

    /**
     * From the media worker to an answer, and away again when the transcript is deleted.
     */
    public function test_from_recording_to_answer(): void {
        [, $file] = $this->recording($this->course);
        $this->read_changes();
        $id = recordings::transcribe((int)$file->get_id(), '', (int)$this->teacher->id);
        $this->run_task();
        $this->run_task();
        $this->assertSame(0, $this->read_changes());
        $this->run_task();
        $this->assertSame(1, $this->read_changes());

        $this->setUser($this->student);
        $answer = api::query('When does water evaporate and rain?', ['courseid' => (int)$this->course->id]);
        $sources = array_column($answer['sources'], 'url', 'label');
        $url = (new \moodle_url('/local/aivideo/transcript.php', ['id' => $id, 't' => 0]))->out(false);
        $this->assertSame($url, $sources['Lecture, 0:00']);

        $this->assertTrue(jobs::delete($id));
        $this->assertSame(1, $this->read_changes());
        $this->assertSame([], $this->indexed());
    }

    /**
     * The passage that fits is cited with its own time, only for people who may see the activity.
     */
    public function test_times_and_access(): void {
        [$context, $file] = $this->recording($this->course);
        $job = $this->transcript($context, $file);
        (new indexer())->index_course($this->course);
        $this->assertSame(['Lecture, 0:00', 'Lecture, 18:45'], $this->indexed());

        $search = fn(\stdClass $user): array => array_column(
            api::search('Which clouds bring thunderstorms?', ['courseid' => (int)$this->course->id, 'userid' => (int)$user->id]),
            'url',
            'label'
        );
        $url = (new \moodle_url('/local/aivideo/transcript.php', ['id' => $job->id, 't' => 1125]))->out(false);
        $this->assertSame($url, $search($this->student)['Lecture, 18:45']);
        $this->assertSame('Lecture, 18:45', array_key_first($search($this->student)));

        set_coursemodule_visible($context->instanceid, 0);
        $this->assertArrayNotHasKey('Lecture, 18:45', $search($this->student));
    }

    /**
     * A recording that was replaced is not cited any more.
     */
    public function test_replaced_recording(): void {
        [$context, $file] = $this->recording($this->course);
        $this->transcript($context, $file);
        $this->assertCount(1, recordings::searchable($context));
        $file->delete();
        $this->store($context, 'mod_resource', 'content', 0);
        $this->assertSame([], recordings::searchable($context));
    }

    /**
     * What an activity shows to some people only is left out: hidden chapters and lesson pages.
     */
    public function test_hidden_places(): void {
        global $DB;
        $this->setAdminUser();
        $book = $this->getDataGenerator()->create_module('book', ['course' => $this->course->id, 'name' => 'Weather']);
        $chapters = $this->getDataGenerator()->get_plugin_generator('mod_book');
        $context = \context_module::instance($book->cmid);
        foreach ([0, 1] as $hidden) {
            $chapter = $chapters->create_chapter(['bookid' => $book->id, 'pagenum' => $hidden + 1, 'hidden' => $hidden]);
            $DB->set_field('book_chapters', 'hidden', $hidden, ['id' => $chapter->id]);
            $this->transcript($context, $this->store($context, 'mod_book', 'chapter', (int)$chapter->id));
        }
        $lesson = $this->getDataGenerator()->create_module('lesson', ['course' => $this->course->id]);
        $lessoncontext = \context_module::instance($lesson->cmid);
        $this->transcript($lessoncontext, $this->store($lessoncontext, 'mod_lesson', 'page_contents', 1));
        (new indexer())->index_course($this->course);
        $this->assertSame(['Weather: clip.mp4, 0:00', 'Weather: clip.mp4, 18:45'], $this->indexed());
    }

    /**
     * Recordings in course sections are found while everybody can see the section. An edit of the course keeps them.
     */
    public function test_sections(): void {
        $context = \context_course::instance($this->course->id);
        $sections = get_fast_modinfo($this->course)->get_section_info_all();
        $this->transcript($context, $this->store($context, 'course', 'section', (int)$sections[1]->id));
        (new indexer())->index_course($this->course);
        $this->assertCount(2, $this->indexed());
        $this->assertStringEndsWith(': clip.mp4, 18:45', $this->indexed()[1]);

        $this->waitForSecond();
        (new indexer())->index_course_level($this->course);
        $this->assertCount(2, $this->indexed());

        foreach ([['visible' => 0], ['visible' => 1, 'availability' => '{"op":"&","c":[],"showc":[]}']] as $change) {
            course_update_section($this->course, get_fast_modinfo($this->course)->get_section_info(1), $change);
            $this->waitForSecond();
            (new indexer())->index_course_level($this->course);
            $this->assertSame([], $this->indexed());
        }
    }

    /**
     * Administrators and teachers can keep transcripts out of the answers.
     */
    public function test_switched_off(): void {
        [$context, $file] = $this->recording($this->course);
        $this->transcript($context, $file);
        \local_privateai\local\clients::set_policy('local_aivideo', ['enabled' => 0]);
        (new indexer())->index_course($this->course);
        $this->assertSame([], $this->indexed());
        \local_privateai\local\clients::set_policy('local_aivideo', ['enabled' => 1]);
        \local_privateai\local\context_settings::save_overrides($context, ['includeinindex' => 0]);
        (new indexer())->index_course($this->course);
        $this->assertSame([], $this->indexed());
    }

    /**
     * The page opens the recording at the time of a citation.
     */
    public function test_transcript_page(): void {
        global $PAGE;
        $PAGE->set_url('/');
        [$context, $file] = $this->recording($this->course);
        $job = $this->transcript($context, $file);
        $output = $PAGE->get_renderer('core');
        $export = fn(?int $time): array => (new transcript_page($job, $time, false))->export_for_template($output);
        $sentences = fn(?int $time, string $key): array => array_column($export($time)['sections'][0]['segments'], $key);

        $data = $export(1125);
        $this->assertSame(['18:45', 1125, true], [$data['startat'], $data['startseconds'], $data['linked']]);
        $this->assertSame([false, true], $sentences(1125, 'current'));
        $this->assertSame(['0:00', '18:45'], $sentences(1125, 'time'));
        $this->assertStringEndsWith("transcript.php?id=$job->id&t=1125", $sentences(1125, 'url')[1]);
        $this->assertSame([true, false], $sentences(1124, 'current'));
        $this->assertSame(['', [false, false]], [$export(null)['startat'], $sentences(null, 'current')]);

        captions::save_segments($job, [['start' => 0.0, 'end' => 0.0, 'text' => 'No times at all.']]);
        $data = $export(5);
        $this->assertSame([false, '', ''], [$data['linked'], $data['startat'], $sentences(5, 'time')[0]]);

        $file->delete();
        $this->assertSame(['', false], [$export(5)['player'], $export(5)['linked']]);
    }
}
