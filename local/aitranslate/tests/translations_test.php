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

namespace local_aitranslate;

use core\hook\output\before_http_headers;
use local_aitranslate\local\materials;
use local_aitranslate\local\page;
use local_aitranslate\local\passages;
use local_aitranslate\local\translations;
use local_privateai\local\mock_engine;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aitranslate\local\translations::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aitranslate\local\translator::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aitranslate\local\materials::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aitranslate\local\material::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aitranslate\local\page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aitranslate\task\translate_item::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aitranslate\hook_callbacks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aitranslate\observer::class)]
/**
 * Teachers have texts translated, check them, and learners read them.
 *
 * @covers     \local_aitranslate\local\translations
 * @covers     \local_aitranslate\local\translator
 * @covers     \local_aitranslate\local\materials
 * @covers     \local_aitranslate\local\material
 * @covers     \local_aitranslate\local\page
 * @covers     \local_aitranslate\task\translate_item
 * @covers     \local_aitranslate\hook_callbacks
 * @covers     \local_aitranslate\observer
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class translations_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Learner. */
    private \stdClass $learner;

    /** @var mock_engine Stand-in engine. */
    private mock_engine $engine;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $mock = $generator->setup_mock();
        $this->engine = $mock->engine = new mock_engine();
        $this->engine->tasks = [translations::TASK];
        $this->engine->results[translations::TASK] = static fn(array $input): array => ['translations' => array_map(
            static fn(array $entry): array => ['text' => 'DE ' . $entry['text'], 'problems' => []],
            $input['texts']
        )];
        $generator->create_engine_connection();
        $this->course = $this->getDataGenerator()->create_course();
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->learner = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($this->teacher);
    }

    /**
     * Text of an activity.
     *
     * @param int $cmid Activity.
     * @param int $partid Chapter.
     * @return local\material|null
     */
    private function material(int $cmid, int $partid = 0): ?local\material {
        return materials::get(get_fast_modinfo($this->course)->get_cm($cmid), $partid);
    }

    /**
     * Have a text translated.
     *
     * @param local\material $material Text.
     * @param string|null $notes Wishes.
     * @return \stdClass Translation.
     */
    private function translate(local\material $material, ?string $notes = null): \stdClass {
        global $DB;
        $this->assertTrue(translations::request($material, 'de', (int)$this->teacher->id, $notes));
        foreach (\core\task\manager::get_adhoc_tasks(task\translate_item::class) as $task) {
            $task->execute();
            $DB->delete_records('task_adhoc', ['id' => $task->get_id()]);
        }
        return translations::get((int)$material->cm->id, $material->partid, 'de');
    }

    /**
     * What a learner reads.
     *
     * @param \stdClass $item Translation.
     * @return string HTML
     */
    private function read(\stdClass $item): string {
        return page::read($item, $this->material((int)$item->cmid, (int)$item->partid), false)['html'];
    }

    /**
     * Offers on the page of an activity.
     *
     * @param string $path Page.
     * @param \stdClass $module Activity.
     * @param array $params Parameters.
     * @return int
     */
    private function offers(string $path, \stdClass $module, array $params = []): int {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_url($path, ['id' => $module->cmid] + $params);
        $PAGE->set_cm(get_fast_modinfo($this->course)->get_cm($module->cmid));
        $PAGE->set_pagetype(str_replace(['/', '.php'], ['-', ''], ltrim($path, '/')));
        hook_callbacks::before_http_headers(new before_http_headers($PAGE->get_renderer('core')));
        return count(\core\notification::fetch());
    }

    /**
     * From the request to a changed original.
     */
    public function test_page(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $glossary = $generator->create_module('glossary', ['course' => $this->course->id, 'usedynalink' => 1]);
        $generator->get_plugin_generator('mod_glossary')->create_content($glossary, ['concept' => 'polyp', 'usedynalink' => 1]);
        $module = $generator->create_module('page', ['course' => $this->course->id, 'name' => 'Reefs & <b>corals</b>',
            'content' => '<p>Read <a href="@@PLUGINFILE@@/a.pdf">this</a>.</p><p>Second.</p>']);
        $material = $this->material((int)$module->cmid);
        $messages = $this->redirectMessages();
        $item = $this->translate($material, 'Say du');
        $this->assertSame(translations::DRAFT, $item->status);
        $this->assertCount(1, $messages->get_messages());
        $input = array_column(array_filter($this->engine->requests), 'input')[0];
        $this->assertSame(['German', 'Say du', ['polyp'], 3], [$input['language'], $input['notes'], $input['keep'],
            count($input['texts'])]);
        $this->assertFalse(translations::request($material, 'de', (int)$this->teacher->id));

        // Learners see nothing before it is approved.
        $this->assertSame(0, $this->offers('/mod/page/view.php', $module));
        $this->assertSame([], translations::texts($item));
        $events = $this->redirectEvents();
        translations::approve($item, $material, (int)$this->teacher->id);
        $this->assertInstanceOf(event\translation_shown::class, $events->get_events()[0]);
        $events->close();
        $this->setUser($this->learner);
        $this->assertSame(1, $this->offers('/mod/page/view.php', $module));
        $item = translations::by_id((int)$item->id);
        $html = $this->read($item);
        $this->assertStringContainsString('DE Read <a href="https://www.example.com/moodle/pluginfile.php/', $html);
        $this->assertStringNotContainsString('local-aitranslate-original', $html);
        $this->assertStringContainsString('DE Reefs', page::read($item, $material, false)['title']);

        // A draft changes nothing for learners.
        $this->setUser($this->teacher);
        $hash = passages::hash('Second.');
        translations::save($item, $material, [$hash => 'Zweitens <script>alert(1)</script>']);
        $this->assertStringContainsString('DE Second.', $this->read($item));
        $row = array_column(page::edit($item, $material)['rows'], null, 'hash')[$hash];
        $this->assertTrue($row['unseen']);
        translations::approve($item, $material, (int)$this->teacher->id);
        $this->assertStringContainsString('Zweitens &lt;script&gt;', $this->read($item));

        // A changed passage is shown in the original, and the course page says so.
        $changed = str_replace('Second', 'Third', $module->content);
        $DB->set_field('page', 'content', $changed, ['id' => $module->id]);
        $html = $this->read($item);
        $this->assertStringContainsString('<span class="local-aitranslate-original">Third.</span>', $html);
        $this->assertStringContainsString('DE Read', $html);
        $data = page::course($this->course, 'de');
        $this->assertStringContainsString('Passages without a translation: 1.', $data['rows'][0]['status']);
        $before = count($this->engine->requests);
        $this->translate($this->material((int)$module->cmid));
        $last = array_column(array_filter(array_slice($this->engine->requests, $before)), 'input');
        $this->assertSame([['text' => 'Third.']], $last[0]['texts']);

        translations::withdraw($item, $material->cm->context);
        $this->assertSame(0, $this->offers('/mod/page/view.php', $module));
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($this->course)->delete((int)$module->cmid);
        } else {
            course_delete_module((int)$module->cmid);
        }
        $this->assertSame(0, $DB->count_records(translations::ITEMS) + $DB->count_records(translations::PARTS));
    }

    /**
     * Doubtful passages are flagged, and a mark that a teacher loses too.
     */
    public function test_problems_and_failure(): void {
        global $DB;
        $module = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'A',
            'content' => '<p>Has <b>12</b> arms.</p><p>' . str_repeat('Long ', 1300) . '</p>']);
        $this->engine->results[translations::TASK] = ['translations' => [['text' => 'x', 'problems' => ['figures', 'nonsense']]]];
        $material = $this->material((int)$module->cmid);
        $item = $this->translate($material);
        $rows = page::edit($item, $material)['rows'];
        $this->assertSame([[['text' => get_string('problem:figures', 'local_aitranslate')]],
            [['text' => get_string('problem:missing', 'local_aitranslate')]],
            [['text' => get_string('problem:toolong', 'local_aitranslate')]]], array_column($rows, 'problems'));
        translations::save($item, $material, [$rows[1]['hash'] => 'Hat <1/> Arme.', $rows[0]['hash'] => 'B']);
        $rows = page::edit($item, $material)['rows'];
        $this->assertSame([], $rows[0]['problems']);
        $this->assertSame([], $rows[1]['problems']);

        $this->engine->results[translations::TASK] = static function (): never {
            throw new \RuntimeException('http://10.0.0.5 is down');
        };
        $this->expectOutputRegex('~translation \d+ failed~');
        $module = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'content' => 'Other text.']);
        translations::request($this->material((int)$module->cmid), 'de', (int)$this->teacher->id);
        for ($i = 0; $i < 3; $i++) {
            foreach (\core\task\manager::get_adhoc_tasks(task\translate_item::class) as $task) {
                $task->execute();
                $DB->delete_records('task_adhoc', ['id' => $task->get_id()]);
            }
        }
        $item = translations::get((int)$module->cmid, 0, 'de');
        $this->assertSame(translations::FAILED, $item->status);
        $this->assertStringNotContainsString('10.0.0.5', $item->error);
    }

    /**
     * Chapters, hidden chapters, assignments that are not open yet, and texts for the multi-language filter.
     */
    public function test_other_texts(): void {
        $generator = $this->getDataGenerator();
        $book = $generator->create_module('book', ['course' => $this->course->id, 'name' => 'Q & A']);
        $chapters = $generator->get_plugin_generator('mod_book');
        $one = $chapters->create_chapter(['bookid' => $book->id, 'title' => 'Rain & snow', 'content' => 'First chapter.',
            'pagenum' => 1]);
        $two = $chapters->create_chapter(['bookid' => $book->id, 'title' => 'Two', 'content' => 'x', 'pagenum' => 2,
            'hidden' => 1]);
        $three = $chapters->create_chapter(['bookid' => $book->id, 'title' => 'Three', 'content' => 'x', 'pagenum' => 3]);
        $assign = $generator->create_module('assign', ['course' => $this->course->id, 'name' => 'Report', 'intro' => 'Write it.',
            'alwaysshowdescription' => 0, 'allowsubmissionsfromdate' => time() + DAYSECS]);
        $generator->create_module('page', ['course' => $this->course->id, 'name' => 'Many', 'content' => '{mlang en}Hi{mlang}']);
        $rows = page::course($this->course, 'de')['rows'];
        $this->assertCount(5, $rows);
        $this->assertSame([true, true, true, true, false], array_column($rows, 'canask'));
        // The template escapes the names.
        $this->assertContains('Q & A: Rain & snow', array_column($rows, 'title'));

        $item = $this->translate($this->material((int)$book->cmid, (int)$one->id));
        translations::approve($item, $this->material((int)$book->cmid, (int)$one->id), (int)$this->teacher->id);
        $this->setUser($this->learner);
        $this->assertSame(1, $this->offers('/mod/book/view.php', $book, ['chapterid' => $one->id]));
        $this->assertSame(0, $this->offers('/mod/book/view.php', $book, ['chapterid' => $three->id]));
        $data = page::read(translations::by_id((int)$item->id), $this->material((int)$book->cmid, (int)$one->id), false);
        $this->assertSame('', $data['previousurl']);
        $this->assertStringContainsString('/mod/book/view.php?id=' . $book->cmid . '&chapterid=' . $three->id, $data['nexturl']);
        $modinfo = get_fast_modinfo($this->course);
        $this->assertFalse(materials::can_read($modinfo->get_cm($book->cmid), (int)$two->id));
        $this->assertFalse(materials::can_read($modinfo->get_cm($assign->cmid), 0));
    }

    /**
     * A learner who starts on another day than the class reads the description from that day on.
     */
    public function test_individual_dates(): void {
        global $DB;
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id, 'name' => 'Report',
            'intro' => 'Write it.', 'alwaysshowdescription' => 0, 'allowsubmissionsfromdate' => time() - DAYSECS]);
        $classmate = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $can = function (\stdClass $user) use ($assign): bool {
            $this->setUser($user);
            return materials::can_read(get_fast_modinfo($this->course)->get_cm($assign->cmid), 0);
        };
        $this->assertTrue($can($this->learner));
        $id = $DB->insert_record('assign_overrides', (object)['assignid' => $assign->id, 'userid' => $this->learner->id,
            'allowsubmissionsfromdate' => time() + DAYSECS]);
        \cache::make('mod_assign', 'overrides')->purge();
        $this->assertSame([false, true, true], [$can($this->learner), $can($classmate), $can($this->teacher)]);

        // The other way round: the class waits, and one learner may start.
        $DB->set_field('assign', 'allowsubmissionsfromdate', time() + DAYSECS, ['id' => $assign->id]);
        $DB->set_field('assign_overrides', 'allowsubmissionsfromdate', time() - DAYSECS, ['id' => $id]);
        \cache::make('mod_assign', 'overrides')->purge();
        $this->assertSame([true, false, true], [$can($this->learner), $can($classmate), $can($this->teacher)]);
    }

    /**
     * Captions of a video in a text are translated with it.
     */
    public function test_captions(): void {
        $module = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'Video',
            'content' => '<video controls><source src="@@PLUGINFILE@@/v.mp4"><track src="@@PLUGINFILE@@/my%20words.vtt"></video>']);
        get_file_storage()->create_file_from_string(['contextid' => \context_module::instance($module->cmid)->id,
            'component' => 'mod_page', 'filearea' => 'content', 'itemid' => 0, 'filepath' => '/',
            'filename' => 'my words.vtt'], "WEBVTT\n\n00:01.000 --> 00:02.000\nHello corals\n");
        $material = $this->material((int)$module->cmid);
        $this->assertSame(['Video', 'Hello corals'], array_values($material->passages()));
        $item = $this->translate($material);
        translations::approve($item, $material, (int)$this->teacher->id);
        $html = $this->read($item);
        $this->assertStringContainsString('/local/aitranslate/captions.php?id=' . $item->id . '&amp;file=my%20words.vtt', $html);
        $this->assertStringContainsString('/v.mp4', $html);
    }

    /**
     * Copies of an activity keep their translations.
     */
    public function test_backup(): void {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $book = $generator->create_module('book', ['course' => $this->course->id]);
        $chapter = $generator->get_plugin_generator('mod_book')->create_chapter(['bookid' => $book->id, 'title' => 'One',
            'content' => 'First chapter.']);
        $material = $this->material((int)$book->cmid, (int)$chapter->id);
        $item = $this->translate($material);
        translations::approve($item, $material, (int)$this->teacher->id);
        $copy = method_exists(\core_courseformat\local\cmactions::class, 'duplicate')
            ? \core_courseformat\formatactions::cm($this->course)->duplicate((int)$book->cmid)
            : duplicate_module($this->course, get_fast_modinfo($this->course)->get_cm($book->cmid));
        $material = materials::readable(get_fast_modinfo($this->course)->get_cm($copy->id))[0];
        $this->assertNotSame((int)$chapter->id, $material->partid);
        $new = translations::get((int)$copy->id, $material->partid, 'de');
        $this->assertStringContainsString('DE First chapter.', $this->read($new));
        $this->assertEquals([0, 1], [$new->approvedby, $new->shown]);

        // Backups can be written by hand. A language nobody knows is left out with its passages.
        global $DB;
        $DB->set_field(translations::ITEMS, 'lang', '<b>x', ['id' => $new->id]);
        $count = $DB->count_records('local_aitranslate_part');
        method_exists(\core_courseformat\local\cmactions::class, 'duplicate')
            ? \core_courseformat\formatactions::cm($this->course)->duplicate((int)$copy->id)
            : duplicate_module($this->course, get_fast_modinfo($this->course)->get_cm($copy->id));
        $this->assertSame(1, $DB->count_records(translations::ITEMS, ['lang' => '<b>x']));
        $this->assertSame($count, $DB->count_records('local_aitranslate_part'));
    }
}
