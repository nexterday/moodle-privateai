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
use local_aivideo\local\files;
use local_aivideo\local\jobs;
use local_aivideo\local\recordings;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\external\create_job::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\external\get_job_status::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\external\get_captions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(files::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(recordings::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\output\job_status::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\output\recordings_page::class)]
/**
 * Web services and the page of recordings.
 *
 * @covers     \local_aivideo\external\create_job
 * @covers     \local_aivideo\external\get_job_status
 * @covers     \local_aivideo\external\get_captions
 * @covers     \local_aivideo\local\files
 * @covers     \local_aivideo\local\recordings
 * @covers     \local_aivideo\output\job_status
 * @covers     \local_aivideo\output\recordings_page
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class external_test extends \advanced_testcase {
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
        [$this->course, , $this->teacher, $this->student] = $this->course();
    }

    /**
     * Call a web service as a user.
     *
     * @param \stdClass $user User.
     * @param string $name Function without the name of the plugin.
     * @param array $args Arguments.
     * @return array Response with error, data and exception.
     */
    private function ws(\stdClass $user, string $name, array $args): array {
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        return \core_external\external_api::call_external_function('local_aivideo_' . $name, $args);
    }

    /**
     * A finished transcript of a recording.
     *
     * @param \context $context Context.
     * @param \stored_file $file Recording.
     * @return \stdClass Job.
     */
    private function ready(\context $context, \stored_file $file): \stdClass {
        $job = $this->generator()->create_job(['contextid' => $context->id, 'status' => jobs::READY, 'progress' => 100,
            'language' => 'de', 'sourcefileid' => $file->get_id(), 'sourcehash' => $file->get_contenthash()]);
        $this->generator()->create_result($job);
        return $job;
    }

    /**
     * Teachers start a transcript and follow it; students can do neither.
     */
    public function test_create_and_follow(): void {
        [, $file] = $this->recording($this->course);
        $args = ['kind' => 'transcribe', 'fileid' => (int)$file->get_id(), 'language' => 'de'];
        $this->assertSame('nopermissions', $this->ws($this->student, 'create_job', $args)['exception']->errorcode);

        $response = $this->ws($this->teacher, 'create_job', $args);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertSame('queued', $response['data']['status']);
        $jobid = $response['data']['jobid'];
        $this->assertSame('de', jobs::get($jobid)->language);

        $data = $this->ws($this->teacher, 'get_job_status', ['jobid' => $jobid])['data'];
        $this->assertSame([true, false, 'Waiting', ''], [$data['active'], $data['ready'], $data['label'], $data['transcripturl']]);
        $response = $this->ws($this->student, 'get_job_status', ['jobid' => $jobid]);
        $this->assertSame('error:nojob', $response['exception']->errorcode);
        $this->assertTrue($this->ws($this->teacher, 'get_job_status', ['jobid' => 0])['error']);

        $wrong = [['kind' => 'dance'] + $args, ['fileid' => 0] + $args];
        foreach ($wrong as $other) {
            $this->assertTrue($this->ws($this->teacher, 'create_job', $other)['error']);
        }
    }

    /**
     * A job is followed by its owner and by teachers.
     */
    public function test_status_of_others(): void {
        $job = $this->generator()->create_job(['courseid' => $this->course->id, 'userid' => $this->teacher->id,
            'jobkind' => 'narrate', 'status' => jobs::FAILED, 'errormessage' => 'No <sound>']);
        $data = $this->ws($this->teacher, 'get_job_status', ['jobid' => $job->id])['data'];
        $this->assertTrue($data['failed']);
        $this->assertTrue($this->ws($this->student, 'get_job_status', ['jobid' => $job->id])['error']);
    }

    /**
     * Players get the captions of recordings their user can see.
     */
    public function test_get_captions(): void {
        [$context, $file] = $this->recording($this->course);
        [$hidden, $secret] = $this->recording($this->course, 'secret.mp4', ['visible' => 0]);
        $job = $this->ready($context, $file);
        $this->ready($hidden, $secret);
        $args = ['courseid' => (int)$this->course->id, 'urls' => ['https://example.com/a.mp4',
            recordings::url($secret)->out(false), recordings::url($file)->out(false)]];

        $response = $this->ws($this->student, 'get_captions', $args);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertSame([[
            'index' => 2,
            'captionsurl' => captions::url($job)->out(false),
            'language' => 'de',
            'label' => 'German (automatic)',
            'transcripturl' => (new \moodle_url('/local/aivideo/transcript.php', ['id' => $job->id]))->out(false),
        ]], $response['data']);
        $this->assertSame([1, 2], array_column($this->ws($this->teacher, 'get_captions', $args)['data'], 'index'));
        $this->assertTrue($this->ws($this->getDataGenerator()->create_user(), 'get_captions', $args)['error']);
    }

    /**
     * A transcript is for those who can play the recording: not in hidden sections and chapters, and not in a lesson page the
     * learner has not had open.
     */
    public function test_places(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $student = (int)$this->student->id;
        $teacher = (int)$this->teacher->id;
        $readable = fn(\stdClass $job, int $userid): bool
            => files::can_see_result($job, \context::instance_by_id($job->contextid), $userid);
        $section = $DB->get_record('course_sections', ['course' => $this->course->id, 'section' => 1], '*', MUST_EXIST);
        $job = $this->stored(\context_course::instance($this->course->id), 'course', 'section', (int)$section->id);
        $this->assertTrue($readable($job, $student));
        course_update_section($this->course, $section, ['visible' => 0]);
        $this->assertFalse($readable($job, $student));
        $this->assertTrue($readable($job, $teacher));

        $book = $generator->create_module('book', ['course' => $this->course->id]);
        $chapter = $generator->get_plugin_generator('mod_book')->create_chapter(['bookid' => $book->id]);
        $job = $this->stored(\context_module::instance($book->cmid), 'mod_book', 'chapter', (int)$chapter->id);
        $this->assertTrue($readable($job, $student));
        $DB->set_field('book_chapters', 'hidden', 1, ['id' => $chapter->id]);
        $this->assertFalse($readable($job, $student));
        $this->assertTrue($readable($job, $teacher));

        $this->setAdminUser();
        $lesson = $generator->create_module('lesson', ['course' => $this->course->id]);
        $page = $generator->get_plugin_generator('mod_lesson')->create_content($lesson);
        $job = $this->stored(\context_module::instance($lesson->cmid), 'mod_lesson', 'page_contents', (int)$page->id);
        $this->setUser($student);
        $this->assertFalse($readable($job, $student));
        $this->assertTrue($readable($job, $teacher));
        $args = ['courseid' => (int)$this->course->id, 'urls' => [recordings::url(recordings::of_job($job))->out(false)]];
        $this->assertCount(1, $this->ws($this->student, 'get_captions', $args)['data']);
        $this->assertTrue($readable($job, $student));
        $this->assertFalse($readable($job, (int)$generator->create_and_enrol($this->course, 'student')->id));
        set_coursemodule_visible($lesson->cmid, 0);
        $this->assertSame([], $this->ws($this->student, 'get_captions', $args)['data']);
    }

    /**
     * A recording somewhere in the course, with a finished transcript.
     *
     * @param \context $context Context.
     * @param string $component Component.
     * @param string $area File area.
     * @param int $itemid Item.
     * @return \stdClass Job.
     */
    private function stored(\context $context, string $component, string $area, int $itemid): \stdClass {
        $file = get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => $component,
            'filearea' => $area, 'itemid' => $itemid, 'filepath' => '/', 'filename' => 'talk.mp4'], $component . $itemid);
        return $this->ready($context, $file);
    }

    /**
     * The page offers what is not done yet, and only when a worker is there.
     */
    public function test_page(): void {
        global $PAGE;
        [$context, $file] = $this->recording($this->course);
        $this->ready($context, $file);
        $this->recording($this->course, 'New.mp3', ['name' => 'Sun & rain']);
        $this->setUser($this->teacher);
        $PAGE->set_url('/local/aivideo/recordings.php', ['courseid' => $this->course->id]);
        $list = recordings::in_course($this->course, (int)$this->teacher->id);
        $renderer = $PAGE->get_renderer('core');
        $data = (new output\recordings_page($this->course, $list, output\recordings_page::worker_ready()))
            ->export_for_template($renderer);
        $this->assertSame([false, true], array_column($data['rows'], 'canselect'));
        $html = $renderer->render_from_template('local_aivideo/recordings', $data);
        $this->assertStringContainsString('Captions ready', $html);
        $this->assertStringContainsString('>Choose New.mp3</label>', $html);
        $this->assertStringContainsString('Sun &amp; rain</a>', $html);
        $this->assertSame(1, substr_count($html, 'name="fileids[]"'));

        $data = (new output\recordings_page($this->course, $list, false))->export_for_template($renderer);
        $this->assertFalse($data['canstart']);
        $this->assertStringNotContainsString('fileids', $renderer->render_from_template('local_aivideo/recordings', $data));
    }

    /**
     * Course pages load the script for players only when there is a transcript.
     */
    public function test_footer(): void {
        global $PAGE;
        [$context, $file] = $this->recording($this->course);
        $this->setUser($this->student);
        $load = function (): string {
            global $PAGE;
            $PAGE = new \moodle_page();
            $PAGE->set_url('/course/view.php', ['id' => $this->course->id]);
            $PAGE->set_context(\context_course::instance($this->course->id));
            hook_callbacks::before_footer_html_generation(
                new \core\hook\output\before_footer_html_generation($PAGE->get_renderer('core'))
            );
            return $PAGE->requires->get_end_code();
        };
        $this->assertStringNotContainsString('local_aivideo/captions', $load());
        $this->ready($context, $file);
        $this->assertStringContainsString('local_aivideo/captions', $load());
    }
}
