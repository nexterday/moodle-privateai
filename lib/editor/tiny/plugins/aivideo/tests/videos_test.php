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

namespace tiny_aivideo;

use core_external\external_api;
use local_aivideo\local\jobs;

#[\PHPUnit\Framework\Attributes\CoversClass(external\get_videos::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\insert_video::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(plugininfo::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(videos::class)]
/**
 * Finding and inserting videos.
 *
 * @covers     \tiny_aivideo\external\get_videos
 * @covers     \tiny_aivideo\external\insert_video
 * @covers     \tiny_aivideo\plugininfo
 * @covers     \tiny_aivideo\videos
 * @package    tiny_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class videos_test extends \advanced_testcase {
    /**
     * Call a web service as a browser does.
     *
     * @param string $name Function without the name of the plugin.
     * @param array $args Arguments.
     * @return array
     */
    private function call(string $name, array $args): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function('tiny_aivideo_' . $name, $args);
    }

    /**
     * A teacher finds a finished video of the course and gets a copy with captions. Nobody else does.
     */
    public function test_insert(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $hub = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $mock = $hub->setup_mock();
        $mock->engine = new \local_privateai\local\mock_engine();
        $mock->engine->tasks = ['plan_drawing'];
        $mock->engine->results = ['plan_drawing' => ['drawing' => ['kind' => 'flow', 'items' => [], 'points' => []]]];
        $hub->create_engine_connection();
        $hub->create_speech_connection();
        $hub->create_video_connection();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $context = \context_module::instance($page->cmid);
        $this->setUser($teacher);
        $result = $this->call('get_videos', ['contextid' => $context->id]);
        $this->assertSame([], $result['data']['videos']);
        $this->assertStringContainsString('/local/aivideo/create.php?courseid=' . $course->id, $result['data']['makeurl']);

        $job = $this->getDataGenerator()->get_plugin_generator('local_aivideo')->create_storyboard([
            'courseid' => $course->id, 'userid' => $teacher->id, 'title' => 'Rain & "snow"', 'language' => 'de']);
        jobs::make_video($job->id);
        for ($i = 0; $i < 20 && jobs::get($job->id)->status !== jobs::READY; $i++) {
            ob_start();
            $this->runAdhocTasks();
            ob_end_clean();
        }
        $this->setUser($teacher);
        $video = $this->call('get_videos', ['contextid' => $context->id])['data']['videos'][0];
        $this->assertSame([$job->id, 'Rain & "snow"', ''], [$video['id'], $video['title'], $video['problem']]);
        $this->assertMatchesRegularExpression('/^\d+:\d\d minutes, /', $video['about']);
        $video = $this->call('get_videos', ['contextid' => $context->id, 'maxbytes' => 1])['data']['videos'][0];
        $this->assertStringContainsString('Too large', $video['problem']);

        $draftid = file_get_unused_draft_itemid();
        $args = ['contextid' => $context->id, 'id' => $job->id, 'draftitemid' => $draftid];
        $sink = $this->redirectEvents();
        $result = $this->call('insert_video', $args);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertStringEndsWith('.mp4', $result['data']['video']);
        $this->assertStringEndsWith('.vtt', $result['data']['captions']);
        $this->assertSame(['de', 'German'], [$result['data']['language'], $result['data']['label']]);
        $this->assertCount(2, file_get_drafarea_files($draftid)->list);
        $events = array_filter($sink->get_events(), static fn($event): bool => $event instanceof event\video_inserted);
        $this->assertCount(1, $events);
        $this->assertStringContainsString("'$job->id'", reset($events)->get_description());
        $this->assertSame('error:gone', $this->call('insert_video', ['id' => $job->id + 1] + $args)['exception']->errorcode);

        // A course that the teacher does not teach.
        $other = $this->getDataGenerator()->create_course();
        $result = $this->call('insert_video', ['contextid' => \context_course::instance($other->id)->id] + $args);
        $this->assertTrue($result['error']);

        $this->setUser($student);
        foreach (['get_videos' => ['contextid' => $context->id], 'insert_video' => $args] as $name => $data) {
            $this->assertSame('error:notallowed', $this->call($name, $data)['exception']->errorcode);
        }
    }

    /**
     * The button is there only where a video can go.
     */
    public function test_button(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $files = ['maxfiles' => -1];
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $this->assertTrue(plugininfo::is_enabled($context, $files, []));
        $this->assertFalse(plugininfo::is_enabled($context, ['maxfiles' => 0], []));
        $this->assertFalse(plugininfo::is_enabled(\context_system::instance(), $files, []));
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->assertFalse(plugininfo::is_enabled($context, $files, []));
        $this->setAdminUser();
        $this->assertFalse(plugininfo::is_enabled(\context_course::instance(SITEID), $files, []));

        $limit = static function (array $options) use ($context): int {
            return plugininfo::get_plugin_configuration_for_context($context, $options, [])['maxbytes'];
        };
        $this->assertSame([0, 0, 500, 200], [$limit([]), $limit(['maxbytes' => -1, 'areamaxbytes' => -1]),
            $limit(['maxbytes' => 500, 'areamaxbytes' => -1]), $limit(['maxbytes' => 500, 'areamaxbytes' => 200])]);
    }
}
