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

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use local_aivideo\local\captions;
use local_aivideo\local\class_media;
use local_aivideo\local\class_recordings;
use local_aivideo\local\class_watcher;
use local_aivideo\local\files;
use local_aivideo\local\jobs;
use local_aivideo\output\recordings_page;
use local_aivideo\output\transcript_page;
use local_aivideo\source\transcript_provider;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\class_recordings::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\class_media::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\class_watcher::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\task\transcribe_classes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\event\automatic_changed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\observer::class)]
/**
 * Transcripts of online classes. No BigBlueButton server is asked: its answers are in the cache of the activity.
 *
 * @covers     \local_aivideo\local\class_recordings
 * @covers     \local_aivideo\local\class_media
 * @covers     \local_aivideo\local\class_watcher
 * @covers     \local_aivideo\task\transcribe_classes
 * @covers     \local_aivideo\event\automatic_changed
 * @covers     \local_aivideo\observer
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class class_recordings_test extends \advanced_testcase {
    use testcase_trait;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \stdClass Activity. */
    private \stdClass $activity;

    /** @var \context_module Its context. */
    private \context_module $context;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $pai = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $pai->setup_mock();
        $pai->create_media_connection();
        [$this->course, , $this->teacher, $this->student] = $this->course();
        $this->activity = $this->getDataGenerator()->create_module('bigbluebuttonbn', ['course' => $this->course->id,
            'name' => 'Live lectures']);
        $this->context = \context_module::instance($this->activity->cmid);
    }

    /**
     * Recording of a class.
     *
     * @param string $name Name.
     * @param array $data See the generator.
     * @return \stdClass
     */
    private function held(string $name = 'Clouds', array $data = []): \stdClass {
        return $this->generator()->create_class_recording($data + ['bigbluebuttonbnid' => $this->activity->id, 'name' => $name]);
    }

    /**
     * Finished transcript of a class.
     *
     * @param \stdClass $record Recording.
     * @return \stdClass Job.
     */
    private function transcript(\stdClass $record): \stdClass {
        $job = $this->generator()->create_job(['contextid' => $this->context->id, 'status' => jobs::READY,
            'title' => 'Clouds', 'bbbrecordingid' => $record->id]);
        captions::save_segments($job, [['start' => 0.0, 'end' => 4.0, 'text' => 'Welcome.'],
            ['start' => 65.0, 'end' => 69.0, 'text' => 'Clouds are water.']]);
        return $job;
    }

    /**
     * Put the class into separate groups, with the student in one of two.
     *
     * @return \stdClass[] Group of the student and the other one.
     */
    private function separate_groups(): array {
        global $DB;
        $gen = $this->getDataGenerator();
        $groups = [$gen->create_group(['courseid' => $this->course->id]), $gen->create_group(['courseid' => $this->course->id])];
        $gen->create_group_member(['groupid' => $groups[0]->id, 'userid' => $this->student->id]);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->activity->cmid]);
        rebuild_course_cache((int)$this->course->id, true);
        return $groups;
    }

    /**
     * Names of the recordings a user gets listed.
     *
     * @param \stdClass $user User.
     * @return string[]
     */
    private function names(\stdClass $user): array {
        return array_column(class_recordings::in_course($this->course, (int)$user->id), 'name');
    }

    /**
     * The sound is fetched, written down and removed again.
     */
    public function test_from_class_to_transcript(): void {
        $record = $this->held();
        $history = [];
        ['mock' => $server] = $this->get_mocked_http_client($history);
        $server->append(
            new Response(404),
            new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], '<p>Player</p>'),
            new Response(200, ['Content-Type' => 'video/webm'], 'sound and picture')
        );
        $id = class_recordings::transcribe((int)$record->id, 'en', (int)$this->teacher->id);
        $this->assertSame($id, class_recordings::transcribe((int)$record->id, 'en', (int)$this->teacher->id));
        $job = $this->run_task();
        $this->assertSame(jobs::SUBMITTING, $job->status);
        $this->assertStringStartsWith('Clouds, ', $job->title);
        $base = 'https://bbb.example.org/presentation/' . $record->recordingid;
        $this->assertSame(
            ["$base/audio/audio.webm", "$base/audio/audio.ogg", "$base/video/webcams.webm"],
            array_map(fn(array $call): string => (string)$call['request']->getUri(), $history)
        );
        $copy = class_media::of_job($job);
        $this->assertSame(['recording.webm', 'sound and picture'], [$copy->get_filename(), $copy->get_content()]);
        $this->assertNull(files::find($this->context, 'source', [$id, 'recording.webm'], (int)$this->teacher->id));

        $this->run_task();
        $job = $this->run_task();
        $this->assertSame(jobs::READY, $job->status);
        $this->assertCount(2, captions::segments($id));
        $this->assertNull(class_media::of_job($job));
    }

    /**
     * Media files are looked for where BigBlueButton publishes them, small ones first.
     */
    public function test_addresses(): void {
        $found = class_media::addresses('ab-1', [
            'video' => ['url' => 'https://b.org/playback/video/ab-1/?x=1'],
            'podcast' => ['url' => 'https://b.org/podcast/ab-1/audio.ogg'],
            'presentation' => ['url' => 'https://b.org:8443/playback/presentation/2.3/ab-1'],
        ]);
        $this->assertSame('https://b.org/podcast/ab-1/audio.ogg', $found[0]);
        $this->assertSame('https://b.org:8443/presentation/ab-1/audio/audio.webm', $found[1]);
        $this->assertSame('https://b.org/playback/video/ab-1/video-0.m4v', $found[5]);
        $this->assertSame([], class_media::addresses('ab-1', ['podcast' => ['url' => 'file:///etc/a.ogg'],
            'presentation' => ['url' => 'ftp://b.org/x'], 'statistics' => ['url' => 'https://b.org/s']]));
    }

    /**
     * Problems of the server are tried again, others end the job with a reason. No copy is left behind.
     */
    public function test_failures(): void {
        ['mock' => $server] = $this->get_mocked_http_client();
        $server->append(new Response(503));
        class_recordings::transcribe((int)$this->held()->id, '', (int)$this->teacher->id);
        $job = $this->run_task();
        $this->assertSame([jobs::EXTRACTING, get_string('error:classserver', 'local_aivideo')], [$job->status, $job->errormessage]);
        $server->append(new ConnectException('No route', new Request('GET', 'x')));
        $this->assertSame(jobs::EXTRACTING, $this->run_task()->status);
        $server->append(...array_fill(0, 4, new Response(404)));
        $job = $this->run_task();
        $this->assertSame([jobs::FAILED, get_string('error:classnomedia', 'local_aivideo')], [$job->status, $job->errormessage]);

        class_recordings::transcribe((int)$this->held('Exam', ['protected' => true])->id, '', (int)$this->teacher->id);
        $this->assertSame(get_string('error:classprotected', 'local_aivideo'), $this->run_task()->errormessage);
    }

    /**
     * The copy goes when somebody cancels the job.
     */
    public function test_cancelled(): void {
        ['mock' => $server] = $this->get_mocked_http_client();
        $server->append(new Response(200, ['Content-Type' => 'audio/webm'], 'sound'));
        $id = class_recordings::transcribe((int)$this->held()->id, '', (int)$this->teacher->id);
        $this->run_task();
        $this->assertNotNull(class_media::of_job(jobs::get($id)));
        jobs::cancel($id);
        $this->assertNull(class_media::of_job(jobs::get($id)));

        // A download that ends after the job was stopped is thrown away.
        $server->append(new Response(200, ['Content-Type' => 'audio/webm'], 'sound'));
        $stopped = jobs::get($id);
        $stopped->claimtoken = 'lost';
        class_media::fetch($stopped);
        $this->assertNull(class_media::of_job($stopped));
    }

    /**
     * The list shows recordings of visible activities and own groups, with their state.
     */
    public function test_list(): void {
        global $DB, $PAGE;
        [$own, $other] = $this->separate_groups();
        $this->held('Mine', ['groupid' => $own->id]);
        $record = $this->held('Theirs', ['groupid' => $other->id]);
        $this->held('Everybody');
        $imported = $this->held('Imported');
        $DB->set_field('bigbluebuttonbn_recordings', 'imported', 1, ['id' => $imported->id]);
        $this->assertSame(['Mine', 'Theirs', 'Everybody'], $this->names($this->teacher));
        $this->assertSame(['Mine'], $this->names($this->student));
        $loner = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->assertSame(['Everybody'], $this->names($loner));
        // A group that is only for messages does not put anybody into a class.
        $chat = $this->getDataGenerator()->create_group(['courseid' => $this->course->id, 'participation' => 0]);
        $this->getDataGenerator()->create_group_member(['groupid' => $chat->id, 'userid' => $loner->id]);
        $this->assertSame(['Everybody'], $this->names($loner));

        $id = class_recordings::transcribe((int)$record->id, '', (int)$this->teacher->id);
        $this->setUser($this->teacher);
        $rows = class_recordings::in_course($this->course, (int)$this->teacher->id);
        $data = (new recordings_page($this->course, $rows, true))->export_for_template($PAGE->get_renderer('core'));
        $this->assertSame([$id, 'classids', (int)$record->id, false], [$data['rows'][1]['job']['jobid'],
            $data['rows'][1]['input'], $data['rows'][1]['value'], $data['rows'][1]['canselect']]);
        $this->assertTrue($data['rows'][0]['canselect']);

        set_coursemodule_visible($this->activity->cmid, 0);
        $this->assertSame([], $this->names($this->student));
        \core\plugininfo\mod::enable_plugin('bigbluebuttonbn', 0);
        $this->assertSame([], $this->names($this->teacher));
    }

    /**
     * Another group's class cannot be started by its number.
     */
    public function test_start_needs_access(): void {
        global $DB;
        [, $other] = $this->separate_groups();
        $record = $this->held('Theirs', ['groupid' => $other->id]);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $role, $this->context->id, true);
        $this->expectExceptionMessage(get_string('error:noclass', 'local_aivideo'));
        class_recordings::transcribe((int)$record->id, '', (int)$this->teacher->id);
    }

    /**
     * Who may watch a recording may read its transcript, nobody else.
     */
    public function test_access(): void {
        global $DB;
        $sees = fn(\stdClass $job, \stdClass $user): bool => files::can_see_result($job, $this->context, (int)$user->id);
        $open = $this->transcript($this->held());
        $this->assertTrue($sees($open, $this->student));
        $hidden = $this->transcript($this->held('Hidden', ['published' => false]));
        $this->assertFalse($sees($hidden, $this->student));
        $this->assertTrue($sees($hidden, $this->teacher));

        $DB->set_field('bigbluebuttonbn', 'type', 1, ['id' => $this->activity->id]);
        $this->assertFalse($sees($open, $this->student), 'The activity shows no recordings.');
        $DB->set_field('bigbluebuttonbn', 'type', 0, ['id' => $this->activity->id]);

        [$own, $other] = $this->separate_groups();
        $this->assertFalse($sees($open, $this->student));
        $this->assertTrue($sees($this->transcript($this->held('Mine', ['groupid' => $own->id])), $this->student));
        $this->assertFalse($sees($this->transcript($this->held('Theirs', ['groupid' => $other->id])), $this->student));

        $DB->set_field('bigbluebuttonbn_recordings', 'status', 5, ['id' => $open->bbbrecordingid]);
        $this->assertFalse($sees($open, $this->teacher));
    }

    /**
     * The search gets published classes, with their group.
     */
    public function test_search(): void {
        $this->transcript($this->held());
        $this->transcript($this->held('Hidden', ['published' => false]));
        $documents = function (): array {
            $cm = get_fast_modinfo($this->course, -1)->get_cm($this->activity->cmid);
            $found = iterator_to_array((new transcript_provider())->get_cm_documents($cm, false), false);
            return array_map(fn($document): array => [$document->label, $document->groupid], $found);
        };
        $this->assertSame([['Clouds, 0:00', 0], ['Clouds, 1:05', 0]], $documents());
        [$own] = $this->separate_groups();
        $this->assertSame([], $documents(), 'A class without a group is for teachers only.');
        $this->transcript($this->held('Mine', ['groupid' => $own->id]));
        $this->assertSame([(int)$own->id, (int)$own->id], array_column($documents(), 1));
    }

    /**
     * The page leads to the recording and marks the sentence somebody looks for.
     */
    public function test_page(): void {
        global $PAGE;
        $PAGE->set_url('/');
        $record = $this->held();
        $job = $this->transcript($record);
        $export = fn(): array => (new transcript_page($job, 66, false))->export_for_template($PAGE->get_renderer('core'));
        $data = $export();
        $this->assertStringContainsString("rid=$record->id&rtype=presentation", $data['watchurl']);
        $this->assertSame(['', '1:06', '', false, false], [$data['player'], $data['foundat'], $data['startat'],
            $data['linked'], $data['gone']]);
        $this->assertSame([false, true], array_column($data['sections'][0]['segments'], 'current'));
    }

    /**
     * A deleted recording takes its transcript along, and a hidden one leaves the search.
     */
    public function test_recording_changes(): void {
        global $DB;
        $record = $this->held();
        $job = $this->transcript($record);
        $kept = $this->transcript($this->held('Rain'));
        $DB->delete_records('task_adhoc');
        $event = ['context' => $this->context, 'objectid' => $this->activity->id, 'other' => (int)$record->id];
        \mod_bigbluebuttonbn\event\recording_unpublished::create($event)->trigger();
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(\local_privateai\task\reindex_item::class));
        \mod_bigbluebuttonbn\event\recording_deleted::create($event)->trigger();
        $this->assertNull(jobs::get($job->id));
        $this->assertNotNull(jobs::get($kept->id));
    }

    /**
     * With the switch on, new recordings are started once. Older, hidden and protected ones are left alone.
     */
    public function test_automatic(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen();
        $this->held('Old', ['timemodified' => $clock->time() - 1]);
        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();
        class_watcher::set((int)$this->course->id, true);
        class_watcher::set((int)$this->course->id, true);
        $events = array_filter($sink->get_events(), fn($event): bool => $event instanceof event\automatic_changed);
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertStringContainsString(' on in the course', reset($events)->get_description());
        $this->assertStringContainsString('recordings.php', reset($events)->get_url()->out());

        $new = $this->held('New');
        $this->held('Hidden', ['published' => false]);
        $this->held('Exam', ['protected' => true]);
        $this->setUser(null);
        $run = function (): string {
            ob_start();
            (new task\transcribe_classes())->execute();
            return ob_get_clean();
        };
        $clock->bump(100);
        $this->assertStringContainsString('started 1 transcripts', $run());
        $jobs = array_values($DB->get_records(jobs::TABLE));
        $this->assertCount(1, $jobs);
        $this->assertEquals([$new->id, 0], [$jobs[0]->bbbrecordingid, $jobs[0]->userid]);

        // A transcript somebody deleted does not come back.
        $DB->delete_records(jobs::TABLE);
        $this->assertStringContainsString('started 0 transcripts', $run());

        class_watcher::set((int)$this->course->id, false);
        $this->held('Later', ['timemodified' => $clock->time() + 50]);
        $this->assertStringContainsString('started 0 transcripts', $run());
        \core\plugininfo\mod::enable_plugin('bigbluebuttonbn', 0);
        $this->assertStringContainsString('not available', $run());
        \core\plugininfo\mod::enable_plugin('bigbluebuttonbn', 1);
        delete_course($this->course, false);
        $this->assertSame(0, $DB->count_records(class_watcher::TABLE));
    }
}
