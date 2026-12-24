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

use local_aivideo\local\clips;
use local_aivideo\local\jobs;
use local_aivideo\local\storyboard;
use local_aivideo\local\video_projects;
use local_aivideo\task\forget_video;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\clips::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\production::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\planner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\video_projects::class)]
/**
 * Film clips in videos.
 *
 * @covers     \local_aivideo\local\clips
 * @covers     \local_aivideo\local\production
 * @covers     \local_aivideo\local\planner
 * @covers     \local_aivideo\local\video_projects
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class clips_test extends \advanced_testcase {
    use testcase_trait;

    /** @var \local_privateai\local\mock_backend Stand-in for servers. */
    private \local_privateai\local\mock_backend $mock;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var int Connection to ComfyUI. */
    private int $connection;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $hub = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $this->mock = $hub->setup_mock();
        $this->connect_engine($this->mock);
        $hub->create_speech_connection();
        $hub->create_video_connection();
        $this->connection = $hub->create_clip_connection();
        [$this->course, , $this->teacher] = $this->course();
        $this->setUser($this->teacher);
        $this->redirectMessages();
    }

    /**
     * A storyboard with clips that is being made.
     *
     * @param int $count Number of clips.
     * @return int Job id.
     */
    private function start(int $count = 1): int {
        $scenes = [];
        for ($i = 1; $i <= $count; $i++) {
            $scenes[] = storyboard::clean(['scene_type' => 'clip', 'title' => "Sea $i", 'narration' => 'The sun warms the sea.',
                'visual_prompt' => 'Waves at sunrise'], $i, []);
        }
        $job = $this->generator()->create_storyboard(['courseid' => $this->course->id, 'userid' => $this->teacher->id,
            'storyboardjson' => storyboard::encode(['version' => 1, 'title' => 'Sea', 'skipped' => [], 'scenes' => $scenes])]);
        $this->assertTrue(jobs::make_video($job->id));
        return $job->id;
    }

    /**
     * Do a number of steps.
     *
     * @param int $count Steps.
     * @return \stdClass Job.
     */
    private function steps(int $count): \stdClass {
        for ($i = 0; $i < $count; $i++) {
            $job = $this->run_task();
        }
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
     * Clips are made one after the other and handed to the video worker, marked as made by AI.
     */
    public function test_video_with_clips(): void {
        $this->answer($this->mock, 'describe_clip', ['text' => 'Calm waves at sunrise, the camera glides over the water.']);
        $id = $this->start(2);
        for ($i = 0; $i < 25 && jobs::is_active(jobs::get($id)); $i++) {
            $this->run_task();
        }
        $job = jobs::get($id);
        $this->assertSame([jobs::READY, null], [$job->status, $job->externaljobid], (string)$job->errormessage);
        $this->assertCount(2, $this->requests('/clip/prompt'));
        $this->assertStringContainsString('Calm waves at sunrise', json_encode($this->requests('/clip/prompt')[0]['body']));
        $this->assertSame('Waves at sunrise', $this->inputs('describe_clip')[0]['scene']['visual']);
        ['storyboard' => $sent, 'files' => $files] = $this->requests('/video/videos')[0]['body'];
        $this->assertSame(['sound0', 'clip0', 'sound1', 'clip1'], $files);
        $this->assertSame(['clip', 'clip0', 'Film clip made by AI'], [$sent['scenes'][0]['type'], $sent['scenes'][0]['clip'],
            $sent['scenes'][0]['label']]);

        // A second version keeps the clip that still fits.
        $this->mock->requests = [];
        jobs::reopen($id);
        $scenes = storyboard::get(jobs::get($id))['scenes'];
        $scenes[1]['visual_prompt'] = 'A boat';
        storyboard::save($id, 1, 'Sea', $scenes);
        jobs::make_video($id);
        for ($i = 0; $i < 25 && jobs::is_active(jobs::get($id)); $i++) {
            $this->run_task();
        }
        $this->assertCount(1, $this->requests('/clip/prompt'));
        $files = get_file_storage()->get_area_files($job->contextid, 'local_aivideo', clips::AREA, $id, 'id', false);
        $this->assertCount(2, $files);
        jobs::delete($id);
        $this->assertTrue(get_file_storage()->is_area_empty($job->contextid, 'local_aivideo', clips::AREA, $id));
    }

    /**
     * A cancelled job does not leave ComfyUI working.
     */
    public function test_cancel(): void {
        $this->mock->clip = 'working';
        $id = $this->start();
        $job = $this->steps(3);
        $this->assertNotEmpty($job->externaljobid);
        jobs::cancel($id, (int)$this->teacher->id);
        ob_start();
        $this->runAdhocTasks(forget_video::class);
        ob_end_clean();
        $this->assertNotEmpty($this->requests('/clip/interrupt'));
    }

    /**
     * What goes wrong at ComfyUI is told in plain words.
     *
     * @dataProvider trouble_provider
     * @param string $state What ComfyUI says.
     * @param int $later Seconds that pass.
     * @param string $error Expected string, empty when the job goes on.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('trouble_provider')]
    public function test_trouble(string $state, int $later, string $error): void {
        $clock = $this->mock_clock_with_frozen();
        $this->mock->clip = 'queued';
        $id = $this->start();
        $this->steps(3);
        $clock->bump($later);
        $this->mock->clip = $state;
        $this->steps($state === '' ? 2 : 1);
        $job = jobs::get($id);
        $this->assertSame($error === '' ? jobs::SUBMITTING : jobs::FAILED, $job->status);
        if ($error !== '') {
            $this->assertSame(get_string($error, 'local_aivideo', 'Sea 1'), $job->errormessage);
        }
    }

    /**
     * States of ComfyUI.
     *
     * @return array[]
     */
    public static function trouble_provider(): array {
        return [
            'failed' => ['failed', 30, 'error:clipfailed'],
            'lost twice' => ['', 30, 'error:clipfailed'],
            'too slow' => ['working', DAYSECS, 'error:cliptoolong'],
            'in line for a day' => ['queued', DAYSECS, ''],
            'in line for ever' => ['queued', 3 * DAYSECS, 'error:cliptoolong'],
        ];
    }

    /**
     * Without ComfyUI, and with too many clips, the storyboard says what to do.
     */
    public function test_obstacles(): void {
        $scene = ['scene_type' => 'clip'];
        $this->assertSame('', clips::obstacle([$scene]));
        $this->assertSame('make:toomanyclips', clips::obstacle(array_fill(0, clips::MAX + 1, $scene)));
        $this->assertContains('broll', video_projects::types());
        \local_privateai\local\connections::delete($this->connection);
        $this->assertSame('make:noclips', clips::obstacle([$scene]));
        $this->assertSame('', clips::obstacle([['scene_type' => 'slide']]));
        $this->assertSame(['auto', 'slides', 'diagram'], video_projects::types());
    }

    /**
     * A clip the model cannot describe is named.
     */
    public function test_no_description(): void {
        $this->refuse($this->mock, 'describe_clip');
        $id = $this->start();
        for ($i = 0; $i < 9 && jobs::is_active(jobs::get($id)); $i++) {
            $this->run_task();
        }
        $this->assertSame(get_string('error:clipfailed', 'local_aivideo', 'Sea 1'), jobs::get($id)->errormessage);
    }
}
