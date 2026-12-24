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

use local_aivideo\local\files;
use local_aivideo\local\jobs;
use local_aivideo\local\narrations;
use local_aivideo\local\spoken_text;
use local_aivideo\output\listen_bar;
use local_privateai\media\mp3;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\pipeline\narrate::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\narrations::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\output\listen_bar::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\hook_callbacks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\observer::class)]
/**
 * From a Page or chapter to its audio version.
 *
 * @covers     \local_aivideo\pipeline\narrate
 * @covers     \local_aivideo\local\narrations
 * @covers     \local_aivideo\output\listen_bar
 * @covers     \local_aivideo\hook_callbacks
 * @covers     \local_aivideo\observer
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class narrate_test extends \advanced_testcase {
    use testcase_trait;

    /** @var \local_privateai\local\mock_backend Stand-in for the media worker. */
    private \local_privateai\local\mock_backend $mock;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var int Teacher. */
    private int $teacher;

    /** @var int Student. */
    private int $student;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $pai = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $this->mock = $pai->setup_mock();
        $pai->create_speech_connection();
        [$this->course, , $teacher, $student] = $this->course();
        $this->teacher = (int)$teacher->id;
        $this->student = (int)$student->id;
    }

    /**
     * A Page.
     *
     * @param string $content Text.
     * @param array $data Further fields.
     * @return \context_module
     */
    private function page(string $content = '<p>Water evaporates.</p>', array $data = []): \context_module {
        $page = $this->getDataGenerator()->create_module('page', $data + ['course' => $this->course->id,
            'name' => 'Rain & snow', 'content' => $content, 'contentformat' => FORMAT_HTML]);
        return \context_module::instance($page->cmid);
    }

    /**
     * A Book with two chapters and a hidden one.
     *
     * @return array [module context, ids of the chapters]
     */
    private function book(): array {
        $gen = $this->getDataGenerator();
        $book = $gen->create_module('book', ['course' => $this->course->id]);
        $ids = [];
        foreach ([['Clouds', 0], ['Rain', 0], ['Solutions', 1]] as $i => [$title, $hidden]) {
            $ids[] = (int)$gen->get_plugin_generator('mod_book')->create_chapter(['bookid' => $book->id, 'title' => $title,
                'content' => "<p>All about $title.</p>", 'hidden' => $hidden, 'pagenum' => $i + 1])->id;
        }
        return [\context_module::instance($book->cmid), $ids];
    }

    /**
     * Do all steps of the only waiting job.
     *
     * @return \stdClass
     */
    private function finish(): \stdClass {
        do {
            $job = $this->run_task();
        } while (jobs::is_active($job));
        return $job;
    }

    /**
     * Texts the worker was asked to read, with voice.
     *
     * @return array[]
     */
    private function spoken(): array {
        $isspeech = fn(array $request): bool => $request['path'] === '/media/audio/speech';
        return array_map(
            fn(array $request): array => [$request['body']['voice'], $request['body']['input']],
            array_values(array_filter($this->mock->requests, $isspeech))
        );
    }

    /**
     * The sound file of a job.
     *
     * @param \stdClass $job Job.
     * @return \stored_file|null
     */
    private function sound(\stdClass $job): ?\stored_file {
        return get_file_storage()->get_file($job->contextid, 'local_aivideo', 'narrations', $job->id, '/', 'listen.mp3') ?: null;
    }

    /**
     * Data of the bar for a user.
     *
     * @param \context $context Activity.
     * @param int $chapterid Chapter.
     * @param int $userid User.
     * @return array|null Null when there is no bar.
     */
    private function bar(\context $context, int $chapterid, int $userid): ?array {
        global $PAGE;
        $this->setUser($userid);
        $bar = new listen_bar($context, $chapterid, $userid);
        return $bar->is_needed() ? $bar->export_for_template($PAGE->get_renderer('core')) : null;
    }

    /**
     * A long Page is read piece by piece and becomes one file.
     */
    public function test_page(): void {
        global $DB;
        $text = trim(str_repeat('The vapour rises and cools down. ', 60));
        $context = $this->page("<p>$text</p>");
        $id = narrations::start($context, 0, '', $this->teacher);
        $job = $this->run_task();
        $this->assertSame([jobs::SUBMITTING, 'Rain & snow', 'en'], [$job->status, $job->title, $job->language]);
        $this->assertSame([], $this->mock->requests, 'The text is cut before the worker is asked.');
        $first = $this->run_task();
        $second = $this->run_task();
        $this->assertSame([jobs::SUBMITTING, jobs::SUBMITTING], [$first->status, $second->status]);
        $this->assertGreaterThan($first->progress, $second->progress);
        $this->assertSame(jobs::IMPORTING, $this->run_task()->status);
        $job = $this->run_task();
        $this->assertSame([$id, jobs::READY, null], [$job->id, $job->status, $job->contextbundle]);

        $spoken = $this->spoken();
        $this->assertCount(3, $spoken);
        $this->assertSame("Rain & snow. $text", implode(' ', array_column($spoken, 1)));
        $this->assertSame(['heart'], array_unique(array_column($spoken, 0)));
        $file = $this->sound($job);
        $this->assertSame('audio/mp3', $file->get_mimetype());
        $this->assertNull($file->get_userid());
        $this->assertStringNotContainsString('Info', $file->get_content());
        $expected = array_sum(array_map(fn(array $row): float => \core_text::strlen($row[1]) * 0.072, $spoken));
        $this->assertEqualsWithDelta($expected, mp3::read($file->get_content())['duration'], 0.01);
        $sources = ['component' => 'local_aivideo', 'filearea' => 'source'];
        $this->assertSame(0, $DB->count_records('files', $sources), 'The pieces are cleaned up.');
    }

    /**
     * Repeating a step after a crash neither doubles nor loses sound.
     */
    public function test_steps_can_be_repeated(): void {
        global $DB;
        $id = narrations::start($this->page(), 0, '', $this->teacher);
        $pipeline = new pipeline\narrate();
        $run = function (string $status) use ($DB, $id, $pipeline): pipeline\step {
            $DB->update_record(jobs::TABLE, (object)['id' => $id, 'status' => $status, 'claimtoken' => 'mine']);
            $step = $pipeline->run(jobs::get($id));
            foreach ($step->data as $field => $value) {
                $DB->set_field(jobs::TABLE, $field, $value, ['id' => $id]);
            }
            return $step;
        };
        $run(jobs::EXTRACTING);
        $bundle = jobs::get($id)->contextbundle;
        $this->assertSame(jobs::IMPORTING, $run(jobs::SUBMITTING)->status);
        $this->assertSame(jobs::IMPORTING, $run(jobs::SUBMITTING)->status);
        $this->assertCount(1, $this->spoken());
        $this->assertSame(jobs::READY, $run(jobs::IMPORTING)->status);
        $hash = $this->sound(jobs::get($id))->get_contenthash();
        $DB->set_field(jobs::TABLE, 'contextbundle', $bundle, ['id' => $id]);
        $this->assertSame(jobs::READY, $run(jobs::IMPORTING)->status);
        $this->assertSame($hash, $this->sound(jobs::get($id))->get_contenthash());

        $this->sound(jobs::get($id))->delete();
        $DB->set_field(jobs::TABLE, 'contextbundle', $bundle, ['id' => $id]);
        $this->assertSame(jobs::SUBMITTING, $run(jobs::IMPORTING)->status, 'Lost pieces are read again.');
    }

    /**
     * What was spoken is thrown away when the job was cancelled meanwhile.
     */
    public function test_cancelled_while_speaking(): void {
        global $DB;
        $id = narrations::start($this->page(), 0, '', $this->teacher);
        $this->run_task();
        $DB->set_field(jobs::TABLE, 'claimtoken', 'mine', ['id' => $id]);
        $claimed = jobs::get($id);
        jobs::cancel($id);
        (new pipeline\narrate())->run($claimed);
        $this->assertSame(0, $DB->count_records('files', ['component' => 'local_aivideo']));
    }

    /**
     * Only the step that needs the worker waits for Night-Shift, and no second worker starts while it runs.
     */
    public function test_lease(): void {
        $pipeline = new pipeline\narrate();
        $speaking = (object)['status' => jobs::SUBMITTING];
        $this->assertTrue($pipeline->is_heavy($speaking));
        $this->assertGreaterThan(HOURSECS, $pipeline->lease($speaking));
        $this->assertFalse($pipeline->is_heavy((object)['status' => jobs::IMPORTING]));
    }

    /**
     * Texts that cannot be read aloud end the job at once, with a reason.
     */
    public function test_problems(): void {
        global $DB;
        $long = str_repeat('<p>' . str_repeat('word ', 170) . '</p>', pipeline\narrate::MAX_PIECES + 5);
        foreach (['<p><img src="a.png"></p>' => 'notext', $long => 'texttoolong'] as $content => $error) {
            narrations::start($this->page($content), 0, '', $this->teacher);
            $job = $this->run_task();
            $this->assertSame(
                [jobs::FAILED, get_string('error:' . $error, 'local_aivideo')],
                [$job->status, $job->errormessage]
            );
        }
        $context = $this->page();
        narrations::start($context, 0, '', $this->teacher);
        $DB->delete_records('page', ['id' => get_coursemodule_from_id('page', $context->instanceid)->instance]);
        $this->assertSame(get_string('error:textgone', 'local_aivideo'), $this->run_task()->errormessage);
    }

    /**
     * The voice follows the language of the activity, the course, or the choice of the teacher.
     */
    public function test_language(): void {
        global $DB;
        $context = $this->page();
        narrations::start($context, 0, 'de', $this->teacher);
        $this->assertSame('de', $this->finish()->language);
        $this->assertSame('thorsten', $this->spoken()[0][0]);

        $this->assertSame('en', narrations::language($context));
        $DB->set_field('course', 'lang', 'fr', ['id' => $this->course->id]);
        rebuild_course_cache((int)$this->course->id, true);
        $this->assertSame('fr', narrations::language($context));
        $DB->set_field('course_modules', 'lang', 'pt_br', ['id' => $context->instanceid]);
        $this->assertSame('pt_br', narrations::language($context));
        $this->assertSame('en', current_language());
    }

    /**
     * A text is read once. After a change the old sound is not played any more, and a new one replaces it.
     */
    public function test_text_changes(): void {
        global $DB;
        $context = $this->page();
        $id = narrations::start($context, 0, '', $this->teacher);
        $this->assertSame($id, narrations::start($context, 0, '', $this->teacher));
        $job = $this->finish();
        $this->assertSame($id, narrations::start($context, 0, '', $this->teacher));
        $this->assertTrue(files::can_see_result($job, $context, $this->student));
        $path = [(string)$id, 'listen.mp3'];
        $this->assertNotNull(files::find($context, 'narrations', $path, $this->student));

        $pageid = get_coursemodule_from_id('page', $context->instanceid)->instance;
        $DB->set_field('page', 'content', '<p>Water freezes.</p>', ['id' => $pageid]);
        $this->assertNull(files::find($context, 'narrations', $path, $this->student));
        $this->assertNull($this->bar($context, 0, $this->student));
        $bar = $this->bar($context, 0, $this->teacher);
        $this->assertSame([true, true, ''], [$bar['changed'], $bar['canstart'], $bar['audiourl']]);

        $second = narrations::start($context, 0, '', $this->teacher);
        $this->assertNotSame($id, $second);
        $this->finish();
        $this->assertNull(jobs::get($id));
        $this->assertNotSame('', $this->bar($context, 0, $this->student)['audiourl']);
    }

    /**
     * All visible chapters are read, hidden ones stay with those who may see them, and there is one message at the end.
     */
    public function test_book(): void {
        global $DB;
        [$context, [$clouds, $rain, $solutions]] = $this->book();
        $this->assertSame(2, narrations::start_all($context, '', $this->teacher));
        $this->assertSame(2, narrations::start_all($context, '', $this->teacher), 'Nothing is done twice.');
        $sink = $this->redirectMessages();
        ob_start();
        while ($tasks = $this->tasks()) {
            $DB->delete_records('task_adhoc', ['id' => $tasks[0]->get_id()]);
            $tasks[0]->execute();
        }
        ob_end_clean();
        $this->assertSame(0, narrations::start_all($context, '', $this->teacher));
        $this->assertCount(1, $sink->get_messages());
        $this->assertStringContainsString('/mod/book/view.php', $sink->get_messages()[0]->contexturl);
        $this->assertEqualsCanonicalizing(
            [['heart', 'Clouds. All about Clouds.'], ['heart', 'Rain. All about Rain.']],
            $this->spoken()
        );

        $this->assertNotSame('', $this->bar($context, $clouds, $this->student)['audiourl']);
        $DB->set_field('book_chapters', 'hidden', 1, ['id' => $clouds]);
        $this->assertNull($this->bar($context, $clouds, $this->student));
        $this->assertNotSame('', $this->bar($context, $clouds, $this->teacher)['audiourl']);
        $this->assertNull($this->bar($context, $solutions, $this->student));

        $chapter = $DB->get_record('book_chapters', ['id' => $rain]);
        $book = $DB->get_record('book', ['id' => $chapter->bookid]);
        \mod_book\event\chapter_deleted::create_from_chapter($book, $context, $chapter)->trigger();
        $this->assertSame([], narrations::jobs($context, $rain));
        $this->assertCount(1, narrations::jobs($context, $clouds));
    }

    /**
     * Learners cannot start anything, teachers see how far the work is.
     */
    public function test_bar(): void {
        $context = $this->page();
        $this->assertNull($this->bar($context, 0, $this->student));
        $bar = $this->bar($context, 0, $this->teacher);
        $this->assertSame([true, false, null, 0], [$bar['canstart'], $bar['changed'], $bar['job'], $bar['deletejobid']]);
        $this->assertSame(['en'], array_values(array_column(array_filter($bar['languages'], fn($l) => $l['selected']), 'code')));

        $id = narrations::start($context, 0, '', $this->teacher);
        $this->assertSame('queued', $this->bar($context, 0, $this->teacher)['job']['status']);
        $job = $this->finish();
        $this->assertSame($id, $this->bar($context, 0, $this->teacher)['deletejobid']);
        $this->assertSame(0, $this->bar($context, 0, $this->student)['deletejobid']);
        $status = output\job_status::export($job);
        $this->assertStringContainsString('/mod/page/view.php?id=' . $context->instanceid, $status['transcripturl']);

        $this->expectException(\required_capability_exception::class);
        narrations::start($context, 0, '', $this->student);
    }

    /**
     * The bar is added to the page of the text, and to no other.
     */
    public function test_hook(): void {
        global $PAGE;
        $context = $this->page();
        narrations::start($context, 0, '', $this->teacher);
        $this->finish();
        $this->setUser($this->student);
        foreach (['mod-page-view' => true, 'mod-page-index' => false] as $pagetype => $expected) {
            $PAGE = new \moodle_page();
            $PAGE->set_url('/mod/page/view.php', ['id' => $context->instanceid]);
            $PAGE->set_cm(get_fast_modinfo($this->course)->get_cm($context->instanceid));
            $PAGE->set_pagetype($pagetype);
            $hook = new \core\hook\output\before_footer_html_generation($PAGE->get_renderer('core'));
            hook_callbacks::before_footer_html_generation($hook);
            $this->assertSame($expected, str_contains($hook->get_output(), 'listen.mp3'), $pagetype);
        }
    }

    /**
     * Other activities have no text to read, and without a voice nothing is queued.
     */
    public function test_not_possible(): void {
        global $DB;
        [$context] = $this->recording($this->course);
        $this->assertNull(narrations::text($context, 0));
        $this->assertNull(narrations::text(\context_course::instance($this->course->id), 0));
        [$book, $chapters] = $this->book();
        $this->assertNull(narrations::text($book, 0));
        [$other] = $this->book();
        $this->assertNull(narrations::text($other, $chapters[0]), 'A chapter of another book.');

        $DB->delete_records('local_privateai_conns');
        \local_privateai\local\media::reset();
        $this->assertNull($this->bar($book, $chapters[0], $this->teacher));
        $this->expectExceptionMessage(get_string('listen:noworker', 'local_aivideo'));
        narrations::start($book, $chapters[0], '', $this->teacher);
    }
}
