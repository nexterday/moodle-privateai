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

namespace local_aivideo;

use GuzzleHttp\Psr7\Response;
use local_aivideo\local\captions;
use local_aivideo\local\files;
use local_aivideo\local\jobs;
use local_aivideo\local\production;
use local_aivideo\local\storyboard;
use local_aivideo\local\video_projects;
use local_aivideo\output\storyboard_page;
use local_aivideo\task\forget_video;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\production::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\jobs::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\video_projects::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\output\storyboard_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\task\forget_video::class)]
/**
 * From the storyboard to the finished video.
 *
 * @covers     \local_aivideo\local\production
 * @covers     \local_aivideo\local\jobs
 * @covers     \local_aivideo\local\video_projects
 * @covers     \local_aivideo\output\storyboard_page
 * @covers     \local_aivideo\task\forget_video
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class production_test extends \advanced_testcase {
    use testcase_trait;

    /** @var \local_privateai\local\mock_backend Stand-in for servers. */
    private \local_privateai\local\mock_backend $mock;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \stdClass Video whose storyboard is ready. */
    private \stdClass $job;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $hub = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $this->mock = $hub->setup_mock();
        $this->connect_engine($this->mock);
        $hub->create_speech_connection();
        $hub->create_video_connection();
        [$this->course, , $this->teacher, $this->student] = $this->course();
        $this->setUser($this->teacher);
        $this->job = $this->generator()->create_storyboard(['courseid' => $this->course->id, 'userid' => $this->teacher->id,
            'title' => 'Why: rain/snow?', 'language' => 'de']);
    }

    /**
     * Do steps until the job has a status or ends.
     *
     * @param string $status Status to stop at.
     * @return \stdClass Job.
     */
    private function run_until(string $status = ''): \stdClass {
        $steps = 0;
        do {
            $job = $this->run_task();
            $this->assertLessThan(30, ++$steps);
        } while (jobs::is_active($job) && $job->status !== $status);
        return $job;
    }

    /**
     * Requests to a path.
     *
     * @param string $path Path of the stand-in.
     * @return array[]
     */
    private function requests(string $path): array {
        return array_values(array_filter($this->mock->requests, static fn(array $request): bool => $request['path'] === $path));
    }

    /**
     * Data of the page.
     *
     * @return array
     */
    private function page(): array {
        global $PAGE;
        $PAGE->set_url('/local/aivideo/storyboard.php');
        $output = $PAGE->get_renderer('core');
        $data = (new storyboard_page(jobs::get($this->job->id)))->export_for_template($output);
        $this->assertStringNotContainsString('[[', $output->render_from_template('local_aivideo/storyboard', $data));
        return $data;
    }

    /**
     * A storyboard becomes a video with captions, and the teacher is told.
     */
    public function test_video(): void {
        $this->assertSame('', $this->page()['obstacle']);
        $events = $this->redirectEvents();
        $messages = $this->redirectMessages();
        $this->assertTrue(jobs::make_video($this->job->id));
        $this->assertFalse(jobs::make_video($this->job->id), 'Once is enough.');
        $this->mock->video = ['status' => 'queued'];
        $job = $this->run_until(jobs::POLLING);
        $this->assertSame(jobs::POLLING, $job->status);
        $this->assertCount(2, $this->requests('/media/audio/speech'));
        $this->assertCount(1, $this->inputs('plan_drawing'), 'One drawing.');
        $this->assertSame(['title' => 'Condensation', 'narration' => 'High up the vapour cools and forms drops.',
            'visual' => 'Arrows from the sea to a cloud'], $this->inputs('plan_drawing')[0]['scene']);

        ['storyboard' => $sent, 'files' => $files] = $this->requests('/video/videos')[0]['body'];
        $this->assertSame(['sound0', 'sound1'], $files);
        $this->assertSame(['Why: rain/snow?', 'de', 'ltr'], [$sent['title'], $sent['language'], $sent['direction']]);
        $this->assertSame(['slide', 'diagram'], array_column($sent['scenes'], 'type'));
        $this->assertSame(['Sun', 'Sea', 'Vapour'], $sent['scenes'][0]['points']);
        $this->assertSame([null, 'flow'], [$sent['scenes'][0]['drawing'], $sent['scenes'][1]['drawing']['kind']]);
        $this->assertStringNotContainsString(fullname($this->teacher), json_encode($sent));

        $this->assertSame(jobs::POLLING, $this->run_task()->status);
        $this->mock->video = ['status' => 'working', 'progress' => 40];
        $job = $this->run_task();
        $this->assertSame([jobs::POLLING, 68], [$job->status, $job->progress]);
        $this->mock->video = ['status' => 'done'];
        $job = $this->run_until();
        $this->assertSame([jobs::READY, null, null], [$job->status, $job->contextbundle, $job->externaljobid]);

        $fs = get_file_storage();
        $this->assertTrue($fs->is_area_empty($job->contextid, 'local_aivideo', jobs::SOURCEAREA, $job->id));
        $vtt = $fs->get_file($job->contextid, 'local_aivideo', captions::AREA, $job->id, '/', captions::FILENAME)->get_content();
        $this->assertStringContainsString('00:00:00.400 -->', $vtt);
        $this->assertStringContainsString('High up the vapour cools', $vtt);
        $length = array_sum(array_column($sent['scenes'], 'duration'));
        $this->assertEqualsWithDelta($length, storyboard::get($job)['length'], 0.001);
        $args = [(string)$job->id, production::FILENAME];
        $context = \context::instance_by_id($job->contextid);
        $this->assertNotNull(files::find($context, production::AREA, $args, (int)$this->teacher->id));

        $video = $this->page()['video'];
        $this->assertStringContainsString('/videos/', $video['url']);
        $this->assertStringContainsString(captions::FILENAME, $video['captionsurl']);
        $this->assertSame(['de', 'German'], [$video['language'], $video['label']]);
        $names = array_map(static fn($event) => $event::class, $events->get_events());
        $this->assertContains(event\video_requested::class, $names);
        $this->assertContains(event\job_finished::class, $names);
        $message = $messages->get_messages()[0];
        $this->assertSame('Ready: Why: rain/snow?', $message->subject);
        $this->assertStringContainsString('storyboard.php?id=' . $job->id, $message->contexturl);

        ob_start();
        $this->runAdhocTasks(forget_video::class);
        ob_end_clean();
        $this->assertSame('DELETE', end($this->mock->requests)['method']);
    }

    /**
     * A finished video can be changed. Drawings that still fit are not made again.
     */
    public function test_change_and_make_again(): void {
        jobs::make_video($this->job->id);
        $this->run_until();
        $this->assertTrue($this->page()['canreopen']);
        $this->assertTrue(jobs::reopen($this->job->id));
        $this->assertFalse(jobs::reopen($this->job->id));
        $scenes = storyboard::get(jobs::get($this->job->id))['scenes'];
        $scenes[0]['narration'] = 'Now it is short.';
        storyboard::save($this->job->id, 1, 'Rain', $scenes);
        $this->asked = [];
        jobs::make_video($this->job->id);
        $this->assertSame(jobs::READY, $this->run_until()->status);
        $this->assertSame([], $this->asked);

        jobs::reopen($this->job->id);
        $scenes[1]['visual_prompt'] = 'A curve of the temperature';
        storyboard::save($this->job->id, 2, 'Rain', $scenes);
        $curve = ['kind' => 'plot', 'items' => [], 'points' => [[1, 5], [2, 1.5]], 'xlabel' => 'Height', 'ylabel' => 'Temperature'];
        $this->answer($this->mock, 'plan_drawing', ['drawing' => $curve]);
        jobs::make_video($this->job->id);
        $this->assertSame(jobs::READY, $this->run_until()->status);
        $this->assertSame($curve, storyboard::get(jobs::get($this->job->id))['scenes'][1]['drawing']);
        $files = get_file_storage()->get_area_files($this->job->contextid, 'local_aivideo', production::AREA, false, 'id', false);
        $this->assertCount(1, $files);
    }

    /**
     * A cancelled video keeps its storyboard, and the worker stops.
     */
    public function test_cancel(): void {
        jobs::make_video($this->job->id);
        $this->mock->video = ['status' => 'working'];
        $this->run_until(jobs::POLLING);
        $this->assertTrue(jobs::cancel($this->job->id));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(forget_video::class));
        $this->assertTrue(jobs::reopen($this->job->id));
        $this->assertCount(2, storyboard::get(jobs::get($this->job->id))['scenes']);
        $this->assertTrue($this->page()['isready']);
    }

    /**
     * Problems of the worker end with an explanation, and the storyboard can be opened again.
     *
     * @param array $answer State of the video.
     * @param string $error Expected message.
     * @dataProvider problem_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('problem_provider')]
    public function test_problems(array $answer, string $error): void {
        $this->redirectMessages();
        jobs::make_video($this->job->id);
        $this->mock->video = $answer;
        $this->run_until(jobs::POLLING);
        $clock = $this->mock_clock_with_frozen(jobs::now() + 2 * HOURSECS);
        $job = $this->run_until();
        $this->assertNotNull($clock);
        $this->assertSame([jobs::FAILED, get_string($error, 'local_aivideo')], [$job->status, $job->errormessage]);
        $this->assertTrue($this->page()['canreopen']);
        $this->assertTrue(jobs::reopen($job->id));
    }

    /**
     * Problems of the video worker.
     *
     * @return array[]
     */
    public static function problem_provider(): array {
        return [
            'gives up' => [['status' => 'failed', 'error' => 'ffmpeg'], 'error:videofailed'],
            'loses it twice' => [[], 'error:videolost'],
            'too slow' => [['status' => 'working', 'progress' => 5], 'error:toolong'],
        ];
    }

    /**
     * A video the worker lost once is handed in again without speaking and drawing.
     */
    public function test_lost_once(): void {
        jobs::make_video($this->job->id);
        $this->mock->video = [];
        $this->run_until(jobs::POLLING);
        $this->assertSame(jobs::SUBMITTING, $this->run_task()->status);
        $this->mock->video = ['status' => 'done'];
        $this->assertSame(jobs::READY, $this->run_until()->status);
        $this->assertCount(2, $this->requests('/video/videos'));
        $this->assertCount(2, $this->requests('/media/audio/speech'));
    }

    /**
     * What the site lacks is said before the work starts. A video without a narrator needs no voice.
     */
    public function test_obstacles(): void {
        global $DB;
        $this->redirectMessages();
        \local_privateai\local\connections::delete(\local_privateai\local\media::connection('speak')->id);
        $this->assertSame(get_string('make:novoice', 'local_aivideo'), $this->page()['obstacle']);
        $this->assertSame('', production::obstacle([['narration' => '']]));
        jobs::make_video($this->job->id);
        $job = $this->run_task();
        $this->assertSame([jobs::FAILED, get_string('make:novoice', 'local_aivideo')], [$job->status, $job->errormessage]);

        jobs::reopen($job->id);
        storyboard::save($job->id, 1, 'Silent', [['title' => 'Only a picture', 'scene_type' => 'slide']]);
        jobs::make_video($job->id);
        $job = $this->run_until();
        $this->assertSame(jobs::READY, $job->status);
        $this->assertSame('', $this->page()['video']['captionsurl']);
        $this->assertSame([], $this->requests('/video/videos')[0]['body']['files']);

        \local_privateai\local\connections::delete(\local_privateai\local\media::connection('render')->id);
        $this->assertSame('make:noworker', production::obstacle([]));
        $this->assertSame(0, $DB->count_records(jobs::SEGMENTS), 'Search and recordings do not know videos.');
    }

    /**
     * Pictures of the teacher are sent without their names.
     */
    public function test_picture(): void {
        global $CFG;
        $record = ['contextid' => $this->job->contextid, 'component' => 'local_aivideo',
            'filearea' => jobs::MATERIALAREA, 'itemid' => $this->job->id, 'filepath' => '/', 'filename' => 'Ada.png'];
        get_file_storage()->create_file_from_pathname($record, $CFG->libdir . '/tests/fixtures/gd-logo.png');
        storyboard::save($this->job->id, 1, 'Rain', [['title' => 'Cloud', 'scene_type' => 'image', 'asset_refs' => ['Ada.png'],
            'narration' => 'A cloud.']]);
        jobs::make_video($this->job->id);
        $this->assertSame(jobs::READY, $this->run_until()->status);
        $body = $this->requests('/video/videos')[0]['body'];
        $this->assertSame(['sound0', 'image0'], $body['files']);
        $this->assertSame('image0', $body['storyboard']['scenes'][0]['image']);
        $this->assertStringNotContainsString('Ada', json_encode($body));
    }

    /**
     * Teachers find finished videos and copy them into a text. Learners see nothing before that.
     */
    public function test_use(): void {
        $context = \context_course::instance($this->course->id);
        $this->assertSame([], video_projects::finished($context, (int)$this->teacher->id));
        jobs::make_video($this->job->id);
        $this->run_until();
        $args = [(string)$this->job->id, production::FILENAME];
        $this->assertNull(files::find($context, production::AREA, $args, (int)$this->student->id));
        $this->assertSame([], video_projects::finished($context, (int)$this->student->id));
        $videos = video_projects::finished($context, (int)$this->teacher->id);
        $this->assertSame([$this->job->id], array_keys($videos));

        $draftid = file_get_unused_draft_itemid();
        $first = video_projects::copy_to_draft($videos[$this->job->id], $draftid);
        $second = video_projects::copy_to_draft($videos[$this->job->id], $draftid);
        $this->assertNotSame($first['video'], $second['video']);
        $this->assertStringContainsString("/draftfile.php/", $first['video']);
        $this->assertSame(['de', 'German'], [$first['language'], $first['label']]);
        $names = array_column(file_get_drafarea_files($draftid)->list, 'filename');
        sort($names);
        $names = array_map(static fn(string $name): string => str_replace('?', '', $name), $names);
        $this->assertSame(['Why rainsnow (1).mp4', 'Why rainsnow (1).vtt', 'Why rainsnow.mp4', 'Why rainsnow.vtt'], $names);
    }

    /**
     * A drawing the model cannot plan is named, and without the engine a video with a new drawing does not start.
     */
    public function test_no_drawing(): void {
        $this->redirectMessages();
        $this->refuse($this->mock, 'plan_drawing');
        jobs::make_video($this->job->id);
        $job = $this->run_until();
        $this->assertSame(
            [jobs::FAILED, get_string('error:nodrawing', 'local_aivideo', 'Condensation')],
            [$job->status, $job->errormessage]
        );
        $this->disconnect_engine();
        $this->assertSame('make:noengine', production::obstacle(storyboard::get($job)['scenes']));
        $drawn = ['narration' => '', 'scene_type' => 'diagram', 'drawing' => ['kind' => 'flow']];
        $this->assertSame('', production::obstacle([$drawn]));
    }

    /**
     * Captions follow the sentences, also in languages without spaces.
     */
    public function test_segments(): void {
        $scenes = [['id' => 1, 'narration' => 'It is 3.5 degrees. Rain!', 'duration_sec' => 4],
            ['id' => 2, 'narration' => '', 'duration_sec' => 4], ['id' => 3, 'narration' => '下雨了。很冷。', 'duration_sec' => 4]];
        $segments = production::segments($scenes, [1 => 2.3, 3 => 1.0]);
        $this->assertSame(['It is 3.5 degrees.', 'Rain!', '下雨了。', '很冷。'], array_column($segments, 'text'));
        $this->assertSame([0.4, 2.2, 7.92], [$segments[0]['start'], $segments[0]['end'], $segments[2]['start']]);
        $this->assertSame(8.92, end($segments)['end']);
    }
}
