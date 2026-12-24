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

use GuzzleHttp\Psr7\Response;
use local_aivideo\local\jobs;
use local_aivideo\local\planner;
use local_aivideo\local\storyboard;
use local_aivideo\local\video_projects;
use local_aivideo\output\notices;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\pipeline\create::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\planner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\video_projects::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\form\video_form::class)]
/**
 * From the request of a teacher to the storyboard.
 *
 * @covers     \local_aivideo\pipeline\create
 * @covers     \local_aivideo\local\planner
 * @covers     \local_aivideo\local\video_projects
 * @covers     \local_aivideo\form\video_form
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class create_test extends \advanced_testcase {
    use testcase_trait;

    /** @var string A picture with one pixel. */
    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==';

    /** @var \local_privateai\local\mock_backend Stand-in for servers. */
    private \local_privateai\local\mock_backend $mock;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \context Page in the course. */
    private \context $page;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Student. */
    private \stdClass $student;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock = $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $this->connect_engine($this->mock);
        [$this->course, $this->page, $this->teacher, $this->student] = $this->course();
        $this->setUser($this->teacher);
    }

    /**
     * Start a video.
     *
     * @param array $data Fields that differ from the default.
     * @param string[] $files Content of files by name.
     * @return int Job id.
     */
    private function start(array $data = [], array $files = []): int {
        $draftid = file_get_unused_draft_itemid();
        $record = ['contextid' => \context_user::instance($this->teacher->id)->id, 'component' => 'user',
            'filearea' => 'draft', 'itemid' => $draftid, 'filepath' => '/'];
        foreach ($files as $name => $content) {
            get_file_storage()->create_file_from_string($record + ['filename' => $name], $content);
        }
        return video_projects::start(\context_course::instance($this->course->id), (object)($data + ['title' => '',
            'prompt' => 'Why does it rain?', 'audience' => 'First year', 'cmids' => [], 'urls' => '', 'files' => $draftid,
            'style' => 'story', 'minutes' => 1, 'videotype' => 'auto', 'language' => 'de']), (int)$this->teacher->id);
    }

    /**
     * Do all steps of the only job.
     *
     * @return \stdClass Job.
     */
    private function finish(): \stdClass {
        $steps = 0;
        do {
            $job = $this->run_task();
            $this->assertLessThan(60, ++$steps);
        } while (jobs::is_active($job));
        return $job;
    }

    /**
     * All kinds of material end in a storyboard that waits for the teacher.
     */
    public function test_storyboard(): void {
        $this->setAdminUser();
        $rain = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id,
            'content' => 'Drops grow in clouds.']);
        $this->setUser($this->teacher);
        $id = $this->start(
            ['cmids' => [$rain->cmid], 'urls' => "https://example.org/rain\n\nhttps://example.org/rain"],
            ['notes.txt' => 'Vapour condenses.', 'cloud.gif' => base64_decode(self::GIF)]
        );
        $job = jobs::get($id);
        $this->assertSame(['de', 'auto'], [$job->language, $job->videotype]);
        $this->assertSame([[(int)$rain->cmid], ['https://example.org/rain']], [$job->sourcecmids, $job->sourceurls]);
        $this->assertSame(['audience' => 'First year', 'minutes' => 1, 'style' => 'story', 'named' => false], $job->optionsjson);

        $this->answer($this->mock, 'plan_video', ['title' => "Rain for\n beginners", 'scenes' => [
            ['title' => 'Vapour', 'goal' => 'Knows vapour', 'type' => 'slide', 'image' => ''],
            ['title' => 'A cloud', 'goal' => 'Has seen one', 'type' => 'image', 'image' => 'cloud.gif'],
            ['title' => 'Drops', 'goal' => 'Knows drops', 'type' => 'diagram', 'image' => ''],
            ['title' => ' '],
        ]]);
        // The model manages two scenes at first.
        $this->answer($this->mock, 'write_scenes', static fn(array $input): array => ['scenes' => array_map(
            static fn(array $scene): array =>
                $scene + ['narration' => 'About ' . $scene['title'], 'points' => [], 'visual' => 'Drops'],
            array_slice($input['outline'], $input['written'], 2)
        )]);
        $events = $this->redirectEvents();
        $messages = $this->redirectMessages();
        $job = $this->finish();
        $this->assertSame([jobs::REVIEW, 'Rain for beginners', null], [$job->status, $job->title, $job->contextbundle]);
        $this->assertSame([], $this->tasks(), 'Nothing happens until the teacher goes on.');

        $storyboard = storyboard::get($job);
        $this->assertSame([1, []], [$storyboard['version'], $storyboard['skipped']]);
        $this->assertSame([1, 2, 3], array_column($storyboard['scenes'], 'id'));
        $this->assertSame(['slide', 'image', 'diagram'], array_column($storyboard['scenes'], 'scene_type'));
        $this->assertSame(['About Vapour', 'About A cloud', 'About Drops'], array_column($storyboard['scenes'], 'narration'));
        $this->assertSame([[], ['cloud.gif'], []], array_column($storyboard['scenes'], 'asset_refs'));
        $this->assertSame('Drops', $storyboard['scenes'][2]['visual_prompt']);

        [$input] = $this->inputs('plan_video');
        $wanted = ['request' => 'Why does it rain?', 'title' => '', 'audience' => 'First year', 'minutes' => 1, 'style' => 'story',
            'language' => 'German', 'kind' => 'auto', 'clips' => 10, 'images' => ['cloud.gif']];
        $this->assertSame($wanted, array_diff_key($input, ['material' => 1]));
        foreach (['Vapour condenses.', 'Drops grow in clouds.', 'example.org'] as $text) {
            $this->assertStringContainsString($text, json_encode($input['material'], JSON_UNESCAPED_SLASHES));
        }
        $this->assertSame([[0, ''], [2, 'About A cloud']], array_map(
            static fn(array $input): array => [$input['written'], $input['before']],
            $this->inputs('write_scenes')
        ));
        $names = array_map(static fn($event) => $event::class, $events->get_events());
        $this->assertContains(event\storyboard_ready::class, $names);
        $this->assertNotContains(event\job_finished::class, $names);
        $this->assertCount(1, $messages->get_messages());
        $message = $messages->get_messages()[0];
        $this->assertSame('Storyboard ready: Rain for beginners', $message->subject);
        $this->assertStringContainsString('storyboard.php?id=' . $id, $message->contexturl);
    }

    /**
     * A title and a kind the teacher chose are kept.
     */
    public function test_choices(): void {
        $this->start(['title' => 'My rain', 'videotype' => 'slides', 'minutes' => 5]);
        $job = $this->finish();
        $this->assertSame([jobs::REVIEW, 'My rain'], [$job->status, $job->title]);
        $scenes = storyboard::get($job)['scenes'];
        $this->assertSame(['slide'], array_unique(array_column($scenes, 'scene_type')));
        $this->assertGreaterThan(5, count($scenes));
    }

    /**
     * What cannot be read is named, and the rest is used.
     */
    public function test_skipped_material(): void {
        global $DB;
        $this->mock->pages['https://example.org/gone'] = new Response(404);
        $cmid = (int)$this->page->instanceid;
        $id = $this->start(
            ['cmids' => [$cmid], 'urls' => "https://example.org/gone\nhttp://10.0.0.1/"],
            ['empty.txt' => ' ', 'a.txt' => 'Rain']
        );
        $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $cmid]);
        rebuild_course_cache((int)$this->course->id, true);
        $job = $this->finish();
        $this->assertSame([$id, jobs::REVIEW], [$job->id, $job->status]);
        $skipped = storyboard::get($job)['skipped'];
        $labels = ['empty.txt', 'https://example.org/gone', 'http://10.0.0.1/', 'The water cycle'];
        $this->assertSame($labels, array_column($skipped, 'label'));
        $this->assertNotContains('', array_column($skipped, 'reason'));
    }

    /**
     * Long material is turned into notes, and every source gets its turn.
     */
    public function test_long_material(): void {
        $long = str_repeat('Rain falls on the hills. ', 9000);
        $this->start([], ['a.txt' => $long, 'b.txt' => 'Short but important.']);
        $job = $this->finish();
        $this->assertSame(jobs::REVIEW, $job->status);
        $skipped = [['label' => 'a.txt', 'reason' => get_string('storyboard:partly', 'local_aivideo')]];
        $this->assertSame($skipped, storyboard::get($job)['skipped']);
        $notes = $this->inputs('take_notes');
        $this->assertCount(pipeline\create::MAX_PIECES, $notes);
        $this->assertContains('Short but important.', array_column($notes, 'text'));
        $material = array_column($this->inputs('plan_video')[0]['material'], 'text');
        $this->assertSame(array_fill(0, count($notes), 'Mock notes'), $material);
    }

    /**
     * Also a single long text is cut, and the teacher is told.
     */
    public function test_one_long_text(): void {
        $this->start([], ['a.txt' => str_repeat('Rain falls. ', 15000)]);
        $this->assertSame(['a.txt'], array_column(storyboard::get($this->finish())['skipped'], 'label'));
    }

    /**
     * A scan waits for the text recognition, and not for ever.
     */
    public function test_waits_for_scans(): void {
        global $DB;
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->create_ocr_connection();
        $id = $this->start([], ['scan.pdf' => '%PDF-1.4 no text']);
        $this->assertSame(jobs::EXTRACTING, $this->run_task()->status);
        $this->assertSame(1, json_decode(jobs::get($id)->contextbundle)->waits);
        ob_start();
        $this->runAdhocTasks(\local_privateai\task\ocr_run::class);
        ob_end_clean();
        $this->assertSame(jobs::PLANNING, $this->run_task()->status);
        $this->assertStringContainsString('Recognised text of scan.pdf', jobs::get($id)->contextbundle);
        jobs::delete($id);
        $DB->delete_records('task_adhoc');

        $this->setUser($this->teacher);
        $id = $this->start([], ['late.pdf' => '%PDF-1.4 still no text']);
        $this->run_task();
        $DB->set_field(jobs::TABLE, 'contextbundle', json_encode(['waits' => pipeline\create::MAX_WAITS]), ['id' => $id]);
        $job = $this->finish();
        $this->assertSame([jobs::REVIEW, null], [$job->status, $job->errormessage]);
        $this->assertSame(['late.pdf'], array_column(storyboard::get($job)['skipped'], 'label'));
    }

    /**
     * Answers that are no plan fail after a few tries with a message, and the job can start again.
     */
    public function test_no_plan(): void {
        $this->redirectMessages();
        $this->refuse($this->mock, 'plan_video');
        $id = $this->start();
        $job = $this->finish();
        $this->assertCount(3, $this->inputs('plan_video'));
        $this->assertSame([jobs::FAILED, get_string('error:noplan', 'local_aivideo')], [$job->status, $job->errormessage]);
        $this->answer($this->mock, 'plan_video', ['title' => 'x', 'scenes' => [['title' => 'Rain', 'type' => 'movie']]]);
        $this->assertTrue(jobs::restart($id));
        $job = $this->finish();
        $this->assertSame([jobs::REVIEW, 'slide'], [$job->status, storyboard::get($job)['scenes'][0]['scene_type']]);
    }

    /**
     * Without the engine nothing starts, and the notice helps those who can connect one.
     */
    public function test_no_engine(): void {
        $context = \context_course::instance($this->course->id);
        $this->assertSame('', notices::html($context, planner::TASK));
        $this->disconnect_engine();
        $this->assertStringContainsString('ask your administrator', notices::html($context, planner::TASK));
        $this->assertStringNotContainsString('connections.php', notices::html($context, planner::TASK));
        $this->assertSame('', notices::html($context));
        $this->setAdminUser();
        $this->assertStringContainsString('connections.php', notices::html($context, planner::TASK));
        $this->setUser($this->teacher);
        $this->expectExceptionMessage(get_string('engine:missing', 'local_privateai'));
        $this->start();
    }

    /**
     * Planning again starts from the material and forgets the storyboard.
     */
    public function test_restart(): void {
        $id = $this->start([], ['a.txt' => 'Rain']);
        $this->finish();
        $this->assertTrue(jobs::restart($id));
        $job = jobs::get($id);
        $this->assertSame([jobs::QUEUED, null, null], [$job->status, $job->storyboardjson, $job->contextbundle]);
        $this->asked = [];
        $this->assertSame(jobs::REVIEW, $this->finish()->status);
        $this->assertSame('Rain', $this->inputs('plan_video')[0]['material'][0]['text']);
        $this->assertTrue(jobs::delete($id));
    }

    /**
     * Students plan no videos, and nobody does while AI is off in the course.
     */
    public function test_permission(): void {
        $context = \context_course::instance($this->course->id);
        $this->assertTrue(video_projects::is_possible($context, (int)$this->teacher->id));
        $this->assertFalse(video_projects::is_possible($context, (int)$this->student->id));
        $this->assertFalse(video_projects::is_possible(\context_course::instance(SITEID), (int)get_admin()->id));
        \local_privateai\local\context_settings::save_overrides($context, ['enabled' => 0]);
        $this->assertFalse(video_projects::is_possible($context, (int)$this->teacher->id));
        $this->expectExceptionMessage(get_string('error:novideo', 'local_aivideo'));
        $this->start();
    }

    /**
     * Only activities the teacher can open and that hold material are offered, and others are ignored.
     */
    public function test_activities(): void {
        $gen = $this->getDataGenerator();
        $gen->create_module('forum', ['course' => $this->course->id]);
        $other = $gen->create_module('page', ['course' => $gen->create_course()->id]);
        $list = video_projects::activities(\context_course::instance($this->course->id), (int)$this->teacher->id);
        $this->assertSame([(int)$this->page->instanceid], array_keys($list));
        $this->assertStringContainsString('The water cycle', reset($list));
        $job = jobs::get($this->start(['cmids' => [$other->cmid, $this->page->instanceid], 'minutes' => 99, 'style' => 'x',
            'videotype' => 'x']));
        $this->assertSame([[(int)$this->page->instanceid], 'auto'], [$job->sourcecmids, $job->videotype]);
        $this->assertSame([3, 'explainer'], [$job->optionsjson['minutes'], $job->optionsjson['style']]);
    }

    /**
     * The wizard shows its steps and refuses wrong addresses and too much material.
     */
    public function test_form(): void {
        global $PAGE;
        $PAGE->set_url('/local/aivideo/create.php');
        $data = ['context' => \context_course::instance($this->course->id), 'userid' => (int)$this->teacher->id];
        $form = new form\video_form(null, $data);
        $html = $form->render();
        foreach (form\video_form::STEPS as $step) {
            $this->assertStringContainsString('data-step="' . $step . '"', $html);
        }
        $this->assertStringContainsString('The water cycle', $html);
        $this->assertStringNotContainsString('[[', $html);

        $this->assertSame([], $form->validation(['urls' => "https://example.org/a?b=1\n", 'cmids' => []], []));
        foreach (['example.org', 'ftp://example.org', 'https://', 'javascript:alert(1)'] as $url) {
            $this->assertArrayHasKey('urls', $form->validation(['urls' => $url], []), $url);
        }
        $many = implode("\n", array_map(static fn(int $i): string => "https://example.org/$i", range(1, 6)));
        $this->assertSame(['cmids', 'urls'], array_keys($form->validation(['urls' => $many, 'cmids' => range(1, 21)], [])));
    }
}
