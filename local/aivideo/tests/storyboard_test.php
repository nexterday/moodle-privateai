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

use local_aivideo\local\jobs;
use local_aivideo\local\storyboard;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\storyboard::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\external\save_storyboard::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\output\storyboard_page::class)]
/**
 * Storyboards: shape of scenes, changes by teachers and the page.
 *
 * @covers     \local_aivideo\local\storyboard
 * @covers     \local_aivideo\external\save_storyboard
 * @covers     \local_aivideo\output\storyboard_page
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class storyboard_test extends \advanced_testcase {
    use testcase_trait;

    /** @var array Scene as the editor sends it. */
    private const SCENE = ['id' => 1, 'scene_type' => 'slide', 'title' => 'Rain', 'narration' => 'Rain falls.',
        'points' => ['Drops'], 'visual_prompt' => '', 'asset_refs' => []];

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \stdClass Job with a storyboard of two scenes. */
    private \stdClass $job;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        [$this->course, , $this->teacher, $this->student] = $this->course();
        $this->job = $this->generator()->create_storyboard(['courseid' => $this->course->id, 'userid' => $this->teacher->id]);
    }

    /**
     * Call the web service.
     *
     * @param \stdClass $user User.
     * @param array $scenes Scenes.
     * @param int $version Version.
     * @param string $title Title.
     * @return array Response with error, data and exception.
     */
    private function save(\stdClass $user, array $scenes, int $version = 1, string $title = 'Weather'): array {
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        return \core_external\external_api::call_external_function('local_aivideo_save_storyboard', ['jobid' => $this->job->id,
            'version' => $version, 'title' => $title, 'scenes' => $scenes]);
    }

    /**
     * Whatever a model writes becomes a proper scene.
     */
    public function test_clean(): void {
        $scene = storyboard::clean(['scene_type' => 'movie', 'title' => ['x'], 'narration' => "  Hello \n world ",
            'points' => ['- one', '• two', 3, '', ...array_fill(0, 9, 'more')], 'visual_prompt' => null], 4, []);
        $this->assertSame([4, 'slide', '', ''], [$scene['id'], $scene['scene_type'], $scene['title'], $scene['visual_prompt']]);
        $this->assertSame(['one', 'two', 'more'], array_slice($scene['points'], 0, 3));
        $this->assertCount(storyboard::MAX_POINTS, $scene['points']);
        $this->assertSame([], $scene['asset_refs']);

        $image = ['scene_type' => 'image', 'asset_refs' => ['b.png', 'a.png']];
        $this->assertSame(['a.png'], storyboard::clean($image, 1, ['a.png'])['asset_refs']);
        $this->assertSame('slide', storyboard::clean($image, 1, ['c.png'])['scene_type'], 'Only pictures that exist are shown.');
        $long = storyboard::clean(['narration' => str_repeat('word ', 2000)], 1, []);
        $this->assertLessThanOrEqual(storyboard::MAX_NARRATION, \core_text::strlen($long['narration']));
    }

    /**
     * The length follows from the words, also in languages without spaces.
     */
    public function test_seconds(): void {
        $this->assertSame(4, storyboard::seconds(''));
        $this->assertSame(25, storyboard::seconds(str_repeat('word ', 60)));
        $this->assertSame(10, storyboard::seconds(str_repeat('雨', 45)));
        $this->assertSame(14, storyboard::total([['duration_sec' => 4], ['duration_sec' => 10]]));
    }

    /**
     * Teachers sort, change, add and remove scenes. New scenes get ids that were never used.
     */
    public function test_save(): void {
        $sink = $this->redirectEvents();
        $response = $this->save($this->teacher, [['id' => 2] + self::SCENE, ['id' => 0, 'title' => 'New <b>'] + self::SCENE,
            ['id' => 77] + self::SCENE, ['id' => 2] + self::SCENE]);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertSame([2, 3, 4, 5], array_column($response['data']['scenes'], 'id'));
        $this->assertSame(2, $response['data']['version']);
        $names = array_map(static fn($event) => $event::class, $sink->get_events());
        $this->assertContains(event\storyboard_updated::class, $names);

        $job = jobs::get($this->job->id);
        $storyboard = storyboard::get($job);
        $this->assertSame(['Weather', 'Weather', jobs::REVIEW], [$job->title, $storyboard['title'], $job->status]);
        $this->assertSame([['label' => 'old.pdf', 'reason' => 'No text']], $storyboard['skipped']);

        $this->assertFalse($this->save($this->teacher, [self::SCENE], 2, ' ')['error']);
        $this->assertSame('Weather', jobs::get($this->job->id)->title, 'A video always has a title.');
    }

    /**
     * Changes from an old page do not overwrite newer ones, and nonsense is refused.
     */
    public function test_conflicts(): void {
        $this->assertFalse($this->save($this->teacher, [self::SCENE])['error']);
        $this->assertSame('error:storyboardchanged', $this->save($this->teacher, [self::SCENE])['exception']->errorcode);
        $this->assertSame('error:scenes', $this->save($this->teacher, [], 2)['exception']->errorcode);
        $many = array_fill(0, storyboard::MAX_SCENES + 1, self::SCENE);
        $this->assertSame('error:scenes', $this->save($this->teacher, $many, 2)['exception']->errorcode);
        jobs::restart($this->job->id);
        $this->assertSame('error:nostoryboard', $this->save($this->teacher, [self::SCENE], 2)['exception']->errorcode);
    }

    /**
     * Only the owner and managers may change a storyboard.
     */
    public function test_permissions(): void {
        $gen = $this->getDataGenerator();
        $colleague = $gen->create_and_enrol($this->course, 'editingteacher');
        $manager = $gen->create_and_enrol($this->course, 'manager');
        $outsider = $gen->create_user();
        foreach ([$colleague, $this->student, $outsider] as $user) {
            $this->assertTrue($this->save($user, [self::SCENE])['error']);
        }
        $this->assertFalse($this->save($manager, [self::SCENE])['error']);
        $this->job = $this->generator()->create_job(['courseid' => $this->course->id, 'userid' => $this->teacher->id]);
        $this->assertSame('error:nostoryboard', $this->save($this->teacher, [self::SCENE])['exception']->errorcode);
    }

    /**
     * The page shows the scenes, what is missing and the way on. While the plan is made it shows how far it is.
     */
    public function test_page(): void {
        global $PAGE;
        $this->setUser($this->teacher);
        $PAGE->set_url('/local/aivideo/storyboard.php', ['id' => $this->job->id]);
        $output = $PAGE->get_renderer('core');
        $render = static fn(\stdClass $job): string => $output->render_from_template(
            'local_aivideo/storyboard',
            (new output\storyboard_page($job))->export_for_template($output)
        );
        $html = $render($this->job);
        foreach (['Evaporation', 'Condensation', 'old.pdf', 'Scenes: 2', 'About clouds &lt;b&gt;'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('[[', $html);

        jobs::restart($this->job->id);
        $html = $render(jobs::get($this->job->id));
        $this->assertStringNotContainsString('Evaporation', $html);
        $this->assertStringNotContainsString('lav-storyboard', $html);
        $this->assertStringContainsString('Waiting', $html);
    }
}
