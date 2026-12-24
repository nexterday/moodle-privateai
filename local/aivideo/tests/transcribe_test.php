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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\pipeline\transcribe::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\captions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\recordings::class)]
/**
 * From a recording to its captions.
 *
 * @covers     \local_aivideo\pipeline\transcribe
 * @covers     \local_aivideo\local\captions
 * @covers     \local_aivideo\local\recordings
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class transcribe_test extends \advanced_testcase {
    use testcase_trait;

    /** @var \local_privateai\local\mock_backend Stand-in for the media worker. */
    private \local_privateai\local\mock_backend $mock;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $pai = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $this->mock = $pai->setup_mock();
        $pai->create_media_connection();
        [$this->course, , $this->teacher] = $this->course();
    }

    /**
     * Start a transcript.
     *
     * @param \stored_file $file Recording.
     * @param string $language Language.
     * @return int Job id.
     */
    private function start(\stored_file $file, string $language = ''): int {
        return recordings::transcribe((int)$file->get_id(), $language, (int)$this->teacher->id);
    }

    /**
     * The worker listens once, then transcript and captions belong to the activity.
     */
    public function test_transcript_and_captions(): void {
        [$context, $file] = $this->recording($this->course);
        $id = $this->start($file, 'pt');
        $this->assertSame(jobs::SUBMITTING, $this->run_task()->status);
        $this->assertSame([], $this->mock->requests, 'The file is checked before the worker is asked.');
        $this->assertSame(jobs::IMPORTING, $this->run_task()->status);
        $this->assertSame('pt', $this->mock->requests[0]['body']['language']);
        $job = $this->run_task();
        $this->assertSame([jobs::READY, 'pt', 'Lecture 3.mp4'], [$job->status, $job->language, $job->title]);
        $this->assertCount(1, $this->mock->requests);

        $this->assertSame([
            ['start' => 0.0, 'end' => 3.2, 'text' => 'Water evaporates.'],
            ['start' => 3.2, 'end' => 7.5, 'text' => 'Then it rains.'],
        ], captions::segments($id));
        $vtt = get_file_storage()->get_file($context->id, 'local_aivideo', 'captions', $id, '/', 'captions.vtt');
        $this->assertStringStartsWith("WEBVTT\n\n00:00:00.000 --> 00:00:03.200\nWater evaporates.", $vtt->get_content());
        $this->assertSame('text/vtt', $vtt->get_mimetype());
        $this->assertNull($vtt->get_userid());
        $this->assertStringContainsString("/$context->id/local_aivideo/captions/$id/captions.vtt", captions::url($job)->out());
        $this->assertSame($id, recordings::ready_job($file)->id);
        $this->assertTrue(recordings::has_transcripts((int)$this->course->id));
    }

    /**
     * Repeating a step after a crash does not double the transcript.
     */
    public function test_steps_can_be_repeated(): void {
        global $DB;
        [, $file] = $this->recording($this->course);
        $id = $this->start($file);
        $pipeline = new pipeline\transcribe();
        foreach ([jobs::SUBMITTING, jobs::SUBMITTING, jobs::IMPORTING, jobs::IMPORTING] as $status) {
            $DB->set_field(jobs::TABLE, 'status', $status, ['id' => $id]);
            $DB->set_field(jobs::TABLE, 'claimtoken', 'mine', ['id' => $id]);
            $pipeline->run(jobs::get($id));
        }
        $this->assertSame(2, $DB->count_records(jobs::SEGMENTS, ['jobid' => $id]));
        $this->assertSame(1, $DB->count_records_select('files', "component = 'local_aivideo' AND filename <> '.'"));
    }

    /**
     * What was heard is thrown away when the job was cancelled meanwhile.
     */
    public function test_cancelled_while_listening(): void {
        global $DB;
        [, $file] = $this->recording($this->course);
        $id = $this->start($file);
        $DB->set_field(jobs::TABLE, 'status', jobs::SUBMITTING, ['id' => $id]);
        $DB->set_field(jobs::TABLE, 'claimtoken', 'mine', ['id' => $id]);
        $claimed = jobs::get($id);
        jobs::cancel($id);
        (new pipeline\transcribe())->run($claimed);
        $this->assertSame(0, $DB->count_records(jobs::SEGMENTS));
    }

    /**
     * Only the step that needs the AI server waits for Night-Shift, and no second worker starts while it runs.
     */
    public function test_lease(): void {
        $pipeline = new pipeline\transcribe();
        $listening = (object)['status' => jobs::SUBMITTING];
        $this->assertTrue($pipeline->is_heavy($listening));
        $this->assertGreaterThan(HOURSECS, $pipeline->lease($listening));
        $this->assertFalse($pipeline->is_heavy((object)['status' => jobs::IMPORTING]));
    }

    /**
     * Silence ends the job at once, with a reason.
     */
    public function test_no_speech(): void {
        $this->mock->transcript = ['text' => '', 'segments' => [], 'duration' => 60];
        [, $file] = $this->recording($this->course);
        $this->start($file);
        $this->run_task();
        $job = $this->run_task();
        $this->assertSame([jobs::FAILED, get_string('error:nospeech', 'local_aivideo')], [$job->status, $job->errormessage]);
        $this->assertSame([], $this->tasks());
    }

    /**
     * A worker that gives no times still leaves a transcript.
     */
    public function test_no_times(): void {
        $this->mock->transcript = ['text' => 'Water evaporates.'];
        [, $file] = $this->recording($this->course);
        $this->start($file);
        $this->run_task();
        $this->run_task();
        $job = $this->run_task();
        $this->assertSame(jobs::READY, $job->status);
        $this->assertNull(captions::url($job));
        $this->assertCount(1, captions::segments($job->id));
    }

    /**
     * A new id for the same file does not matter, another file does.
     */
    public function test_recording_changes(): void {
        [$context, $file] = $this->recording($this->course);
        $id = $this->start($file);
        $record = ['contextid' => $context->id, 'component' => 'mod_resource', 'filearea' => 'content', 'itemid' => 0,
            'filepath' => '/', 'filename' => 'Lecture 3.mp4'];
        $content = $file->get_content();
        $file->delete();
        $again = get_file_storage()->create_file_from_string($record, $content);
        $this->assertSame((int)$again->get_id(), (int)recordings::of_job(jobs::get($id))->get_id());

        $again->delete();
        $new = get_file_storage()->create_file_from_string($record, 'Another lecture');
        $this->assertNull(recordings::of_job(jobs::get($id)));
        $this->assertNull(recordings::ready_job($new));
        $job = $this->run_task();
        $this->assertSame([jobs::FAILED, get_string('error:recordinggone', 'local_aivideo')], [$job->status, $job->errormessage]);
    }

    /**
     * A recording is done once. After a failure or a deletion it can be done again.
     */
    public function test_no_double_work(): void {
        global $DB;
        [, $file] = $this->recording($this->course);
        $id = $this->start($file);
        $this->assertSame($id, $this->start($file));
        $DB->set_field(jobs::TABLE, 'status', jobs::FAILED, ['id' => $id]);
        $second = $this->start($file);
        $this->assertNotSame($id, $second);

        $this->assertFalse(jobs::delete($second), 'Active jobs are cancelled first.');
        $DB->set_field(jobs::TABLE, 'status', jobs::READY, ['id' => $second]);
        $this->assertSame($second, $this->start($file));
        $sink = $this->redirectEvents();
        $this->assertTrue(jobs::delete($second));
        $this->assertCount(1, array_filter($sink->get_events(), fn($e) => $e instanceof event\job_deleted));
        $this->assertNotSame($second, $this->start($file));
    }

    /**
     * Only teaching material counts, and only what the user can see.
     */
    public function test_in_course(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        [$context, $file] = $this->recording($this->course, 'b.MP4');
        $this->recording($this->course, 'slides.pdf');
        $this->recording($this->course, 'hidden.mp3', ['visible' => 0]);
        $this->recording($gen->create_course(), 'elsewhere.mp4');
        $section = $DB->get_field('course_sections', 'id', ['course' => $this->course->id, 'section' => 0]);
        $coursecontext = \context_course::instance($this->course->id);
        $add = fn(array $record) => get_file_storage()->create_file_from_string($record + ['filepath' => '/'], 'x');
        $add(['contextid' => $coursecontext->id, 'component' => 'course', 'filearea' => 'section', 'itemid' => $section,
            'filename' => 'welcome.webm']);
        $add(['contextid' => $context->id, 'component' => 'mod_resource', 'filearea' => 'intro', 'itemid' => 0,
            'filename' => 'a.wav']);
        $submission = $add(['contextid' => $context->id, 'component' => 'assignsubmission_file',
            'filearea' => 'submission_files', 'itemid' => 1, 'filename' => 'private.mp4']);
        $id = $this->start($file);

        $names = fn(int $userid): array => array_map(
            fn(array $row): string => $row['file']->filename,
            recordings::in_course($this->course, $userid)
        );
        $this->assertSame(['welcome.webm', 'a.wav', 'b.MP4', 'hidden.mp3'], $names((int)$this->teacher->id));
        $student = $gen->create_and_enrol($this->course, 'student');
        $this->assertSame(['welcome.webm', 'a.wav', 'b.MP4'], $names((int)$student->id));
        $rows = recordings::in_course($this->course, (int)$this->teacher->id);
        $this->assertEquals([null, null, $id, null], array_map(fn(array $row) => $row['job']->id ?? null, $rows));
        $this->assertSame('Lecture', $rows[2]['place']);

        $this->expectExceptionMessage(get_string('error:norecording', 'local_aivideo'));
        $this->start($submission);
    }

    /**
     * Players use different addresses for the same file.
     */
    public function test_from_url(): void {
        global $CFG;
        [$context, $file] = $this->recording($this->course, 'Lecture 3 (é).mp4');
        $name = rawurlencode('Lecture 3 (é).mp4');
        $id = (int)$file->get_id();
        $urls = [
            recordings::url($file)->out(false),
            "$CFG->wwwroot/pluginfile.php/$context->id/mod_resource/content/7/$name?forcedownload=1",
            "$CFG->wwwroot/pluginfile.php?file=" . rawurlencode("/$context->id/mod_resource/content/3/Lecture 3 (é).mp4"),
        ];
        foreach ($urls as $url) {
            $this->assertSame($id, (int)recordings::from_url($url)?->get_id(), $url);
        }
        $wrong = ['', 'https://example.com/a.mp4', "$CFG->wwwroot/pluginfile.php", "$CFG->wwwroot/pluginfile.php?file[]=x",
            "$CFG->wwwroot/pluginfile.php/$context->id/mod_resource/content/0/other.mp4",
            "$CFG->wwwroot/pluginfile.php/$context->id/user/private/0/$name"];
        foreach ($wrong as $url) {
            $this->assertNull(recordings::from_url($url), $url);
        }
    }

    /**
     * Without a worker nothing is queued.
     */
    public function test_no_worker(): void {
        global $DB;
        [, $file] = $this->recording($this->course);
        $DB->delete_records('local_privateai_conns');
        \local_privateai\local\media::reset();
        $this->expectExceptionMessage(get_string('notice:noworker', 'local_aivideo'));
        $this->start($file);
    }
}
