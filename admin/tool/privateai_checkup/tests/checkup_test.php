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

namespace tool_privateai_checkup;

use GuzzleHttp\Psr7\Response;
use local_privateai\local\mock_engine;
use tool_privateai_checkup\local\checkup;
use tool_privateai_checkup\local\page;
use tool_privateai_checkup\local\picture;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\hook_callbacks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\checkup::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\course_scan::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\finding::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\html::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\picture::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\text_store::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\check\reading::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\check\contradictions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\check\dates::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\check\files::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\check\links::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\local\check\sections::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\task\base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\task\check_links::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\task\find_contradictions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\event\checkup_run::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\event\finding_dismissed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_checkup\event\finding_restored::class)]
/**
 * Planted mistakes in a course are found, without AI and with it.
 *
 * @covers     \tool_privateai_checkup\hook_callbacks
 * @covers     \tool_privateai_checkup\observer
 * @covers     \tool_privateai_checkup\local\checkup
 * @covers     \tool_privateai_checkup\local\course_scan
 * @covers     \tool_privateai_checkup\local\finding
 * @covers     \tool_privateai_checkup\local\html
 * @covers     \tool_privateai_checkup\local\page
 * @covers     \tool_privateai_checkup\local\picture
 * @covers     \tool_privateai_checkup\local\text_store
 * @covers     \tool_privateai_checkup\local\check\reading
 * @covers     \tool_privateai_checkup\local\check\contradictions
 * @covers     \tool_privateai_checkup\local\check\dates
 * @covers     \tool_privateai_checkup\local\check\files
 * @covers     \tool_privateai_checkup\local\check\links
 * @covers     \tool_privateai_checkup\local\check\sections
 * @covers     \tool_privateai_checkup\task\base
 * @covers     \tool_privateai_checkup\task\check_links
 * @covers     \tool_privateai_checkup\task\find_contradictions
 * @covers     \tool_privateai_checkup\event\checkup_run
 * @covers     \tool_privateai_checkup\event\finding_dismissed
 * @covers     \tool_privateai_checkup\event\finding_restored
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class checkup_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \local_privateai\local\mock_backend Stand-in server. */
    private \local_privateai\local\mock_backend $mock;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock = $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        // All checks but one work without AI.
        set_config('enabled', 0, 'local_privateai');
        $this->course = $this->getDataGenerator()->create_course(['numsections' => 2, 'startdate' => strtotime('2026-04-13'),
            'enddate' => strtotime('2026-07-10')]);
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($this->teacher);
    }

    /**
     * Add an activity.
     *
     * @param string $module Module.
     * @param string $name Name.
     * @param array $data Other fields.
     * @return int Course module.
     */
    private function add(string $module, string $name, array $data = []): int {
        $data += ['course' => $this->course->id, 'name' => $name, 'section' => 1];
        return (int)$this->getDataGenerator()->create_module($module, $data)->cmid;
    }

    /**
     * Check the course and run what follows in the background.
     *
     * @param bool $hints Whether to ask the model.
     * @return \stdClass The check-up.
     */
    private function check(bool $hints = false): \stdClass {
        global $DB;
        checkup::start(get_course($this->course->id), (int)$this->teacher->id, $hints);
        foreach (\core\task\manager::get_adhoc_tasks(task\check_links::class) as $task) {
            $task->execute();
            $DB->delete_records('task_adhoc', ['id' => $task->get_id()]);
        }
        foreach (\core\task\manager::get_adhoc_tasks(task\find_contradictions::class) as $task) {
            $task->execute();
            $DB->delete_records('task_adhoc', ['id' => $task->get_id()]);
        }
        return checkup::get_run((int)$this->course->id);
    }

    /**
     * What the page shows.
     *
     * @param \stdClass|null $user Who looks at it, the teacher when left out.
     * @return array Template data.
     */
    private function page(?\stdClass $user = null): array {
        $context = \context_course::instance($this->course->id);
        return page::export($context, get_course($this->course->id), (int)($user ?? $this->teacher)->id);
    }

    /**
     * Findings on the page.
     *
     * @return array Lists of places by kind.
     */
    private function found(): array {
        return array_map(
            static fn(array $group): array => array_column($group['findings'], 'place'),
            array_column($this->page()['groups'], null, 'type')
        );
    }

    /**
     * Dates that cannot be right.
     */
    public function test_dates(): void {
        $this->add('assign', 'Old essay', ['duedate' => strtotime('2025-05-12'), 'section' => 1]);
        $this->add('assign', 'Essay', ['duedate' => strtotime('2026-05-12'), 'section' => 2]);
        $this->add('quiz', 'Quiz', ['timeopen' => strtotime('2026-05-12'), 'timeclose' => strtotime('2026-05-11')]);
        $this->add('choice', 'Resit', ['timeopen' => strtotime('2026-09-01'), 'timeclose' => strtotime('2026-09-02')]);
        $this->check();
        $this->assertSame(['closesfirst' => ['Quiz'], 'beforestart' => ['Old essay'], 'afterend' => ['Resit']], $this->found());
        $group = $this->page()['groups'][1];
        $this->assertStringContainsString('12/05/25', $group['findings'][0]['text']);
        $this->assertStringContainsString('/course/modedit.php?update=', $group['findings'][0]['fixurl']);

        global $DB;
        $DB->set_field('course', 'enddate', strtotime('2025-07-10'), ['id' => $this->course->id]);
        $this->check();
        $this->assertSame(['Course settings'], $this->found()['courseends']);
        $this->assertArrayNotHasKey('afterend', $this->found());
    }

    /**
     * Sections without anything for learners.
     */
    public function test_sections(): void {
        $this->check();
        $this->assertCount(2, $this->found()['emptysection']);
        $this->add('page', 'Hidden page', ['visible' => 0]);
        $this->add('page', 'Page', ['section' => 2]);
        $this->check();
        $this->assertCount(1, $this->found()['emptysection']);
        $section = get_fast_modinfo($this->course->id)->get_section_info(1);
        course_update_section($this->course->id, $section, ['summary' => '<p>Read the script.</p>']);
        $this->check();
        $this->assertSame([], $this->found());
        $this->assertTrue($this->page()['nothing']);
    }

    /**
     * Pictures in texts and file activities.
     */
    public function test_files(): void {
        $cmid = $this->add('page', 'Rivers', ['content' => '<img src="@@PLUGINFILE@@/my%20map.png" alt="Map">'
            . '<img src="@@PLUGINFILE@@/a/gone.png" alt="">'
            . '<a href="https://www.example.com/moodle/draftfile.php/5/user/draft/99/old%20plan.pdf">Plan</a>']);
        get_file_storage()->create_file_from_string(['contextid' => \context_module::instance($cmid)->id, 'component' => 'mod_page',
            'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => 'my map.png'], 'x');
        $resource = $this->add('resource', 'Script', ['section' => 2]);
        $this->check();
        $this->assertSame(['missingfile' => ['Rivers', 'Rivers']], $this->found());
        $this->assertSame(
            ['Missing file: a/gone.png', 'Missing file: old plan.pdf'],
            array_column($this->page()['groups'][0]['findings'], 'text')
        );
        get_file_storage()->delete_area_files(\context_module::instance($resource)->id, 'mod_resource');
        $this->check();
        $this->assertSame(['Script'], $this->found()['nofile']);
    }

    /**
     * Texts that are hard to use for people who listen to them.
     */
    public function test_reading(): void {
        $this->add('page', 'Good', ['section' => 2, 'content' => '<h4>One</h4><h5>Two</h5><h4>Three</h4>'
            . '<img src="a.png" alt="A map with alt=x"><img src="b.png" alt=""><img role="presentation" src="c.png">'
            . '<a href="https://example.org/a">Script of week 1</a><a href="b" aria-label="Script">here</a><a name="x">more</a>'
            . '<table><tr><th>A</th><th>B</th></tr><tr><td>1</td><td>2</td></tr><tr><td>1</td><td>2</td></tr></table>'
            . '<table role="presentation"><tr><td>1</td><td>2</td></tr><tr><td>1</td><td>2</td></tr></table>'
            . '<!-- <img src="old.png"> -->']);
        set_config('checklinks', 0, checkup::COMPONENT);
        $this->check();
        $this->assertSame(['emptysection'], array_keys($this->found()));

        $this->add('page', 'Bad', ['content' => '<h3>One</h3><h6>Two &amp; <b>three</b></h6>'
            . '<img src="https://example.org/a%20b.png?x=1" title="a > b"><IMG alt="IMG_01.JPG" src=c.png>'
            . "<a href='https://example.org/a'> Click <b>here</b>.</a><a href=\"b\">hier »</a>"
            . '<table><tr><td>Year</td><td>Rain</td></tr><tr><td>1</td><td>2</td></tr></table>']);
        $this->check();
        $texts = array_map(
            static fn(array $group): array => array_column($group['findings'], 'text'),
            array_column($this->page()['groups'], null, 'type')
        );
        $this->assertSame([
            'noalt' => ['Picture: a b.png', 'Picture: c.png'],
            'headingjump' => ['“Two & three” is a heading of level 6, but the one before has level 3.'],
            'vaguelink' => ['“Click here.” leads to https://example.org/a', '“hier »” leads to b'],
            'noheader' => ['The table begins with “Year Rain 1 2”'],
        ], $texts);
    }

    /**
     * A small picture.
     *
     * @return string
     */
    private static function image(): string {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAA'
            . 'AABJRU5ErkJggg==');
    }

    /**
     * Load the first picture without a description.
     *
     * @param \stdClass|null $user User.
     * @return picture|null
     */
    private function picture(?\stdClass $user = null): ?picture {
        global $DB;
        $id = (int)$DB->get_field(checkup::FINDINGS, 'MIN(id)', ['type' => 'noalt', 'courseid' => $this->course->id]);
        return picture::load(get_course($this->course->id), $id, (int)($user ?? $this->teacher)->id);
    }

    /**
     * A description is saved in every kind of text, and can be taken back.
     */
    public function test_describe(): void {
        global $DB;
        $html = "<p>The sea.</p>\n<img class='x' src=\"@@PLUGINFILE@@/a.png\" />"
            . '<img alt="other" src="@@PLUGINFILE@@/b.png"><br>';
        $done = str_replace('<img class', '<img alt="Water &quot;rises&quot; &amp; falls" class', $html);
        $gen = $this->getDataGenerator();
        $text = ['course' => $this->course->id, 'section' => 2, 'intro' => ''];
        $book = $gen->create_module('book', $text);
        $chapter = $gen->get_plugin_generator('mod_book')->create_chapter(['bookid' => $book->id, 'content' => '-']);
        $lesson = $gen->create_module('lesson', $text);
        $page = $gen->get_plugin_generator('mod_lesson')->create_content($lesson);
        $section = $DB->get_record('course_sections', ['course' => $this->course->id, 'section' => 1]);
        $assign = (int)$gen->create_module('assign', $text)->id;
        $places = [
            ['page', 'content', (int)$gen->create_module('page', $text + ['content' => '-'])->id],
            ['assign', 'intro', $assign],
            ['assign', 'activity', $assign],
            ['book_chapters', 'content', (int)$chapter->id],
            ['lesson_pages', 'contents', (int)$page->id],
            ['course_sections', 'summary', (int)$section->id],
            ['course', 'summary', (int)$this->course->id],
        ];
        $DB->set_field('lesson_pages', 'contents', '');
        $DB->set_field('book_chapters', 'content', '');
        foreach ($places as [$table, $field, $id]) {
            $DB->set_field($table, $field, $html, ['id' => $id]);
            rebuild_course_cache((int)$this->course->id);
            $this->check();
            $picture = $this->picture();
            $this->assertNull($picture->saved(), $table);
            $picture->describe('Water "rises" & falls ');
            $this->assertSame($done, $DB->get_field($table, $field, ['id' => $id]));
            $this->assertSame('Water "rises" & falls', $this->picture()->saved());
            $groups = array_column($this->page()['groups'], null, 'type');
            $this->assertStringContainsString('Now described as', $groups['noalt']['findings'][0]['text']);
            $this->picture()->undo();
            $this->assertSame($html, $DB->get_field($table, $field, ['id' => $id]));
            $this->picture()->describe('');
            $saved = $DB->get_field($table, $field, ['id' => $id]);
            $this->assertStringContainsString('<img alt="" role="presentation" class', $saved);
            $this->picture()->undo();
            $this->assertSame($html, $DB->get_field($table, $field, ['id' => $id]));
            $this->picture()->describe('Water');
            $this->check();
            $this->assertArrayNotHasKey('noalt', $this->found());
            $this->assertNull($this->picture());
        }
        $this->assertSame($this->course->fullname, get_course($this->course->id)->fullname);
        $this->assertSame((int)$this->course->enddate, (int)get_course($this->course->id)->enddate);
    }

    /**
     * Only those who may change a text can load its picture, and a text somebody else changed is not overwritten.
     */
    public function test_describe_access(): void {
        global $DB;
        $cmid = $this->add('page', 'Page', ['content' => '<img alt="a.png" src="@@PLUGINFILE@@/a.png">']);
        $this->check();
        $picture = $this->picture();
        $this->assertSame('', $picture->preview());
        $this->assertFalse($picture->is_readable());
        $DB->set_field('page', 'content', '<p>New</p>', ['id' => get_coursemodule_from_id('page', $cmid)->instance]);
        try {
            $picture->describe('Water');
            $this->fail('A changed text was overwritten');
        } catch (\moodle_exception $e) {
            $this->assertSame('alt:changed', $e->errorcode);
        }
        $this->assertNull($this->picture());
        $other = $this->getDataGenerator()->create_course();
        $this->assertNull(picture::load($other, (int)$picture->finding->id, (int)$this->teacher->id));
        $this->expectException(\required_capability_exception::class);
        $this->picture($this->getDataGenerator()->create_and_enrol($this->course, 'teacher'));
    }

    /**
     * A model sees the picture, and the engine only the words around it.
     */
    public function test_suggest(): void {
        $cmid = $this->add('page', 'Rivers', ['content' => '<p>Rivers <b>carry</b> sand.</p>'
            . '<img src="@@PLUGINFILE@@/my%20map.png"><p>Where does it go?</p>']);
        get_file_storage()->create_file_from_string(['contextid' => \context_module::instance($cmid)->id, 'component' => 'mod_page',
            'filearea' => 'content', 'itemid' => 0, 'filepath' => '/', 'filename' => 'my map.png'], self::image());
        $this->check();
        $context = \context_course::instance($this->course->id);
        $obstacle = checkup::obstacle($context, (int)$this->teacher->id, picture::TASK);
        $this->assertStringContainsString('off here', $obstacle['message']);
        set_config('enabled', 1, 'local_privateai');
        $this->mock->engine = new mock_engine();
        set_config('visionmodel', 'mock-vision', 'local_privateai');
        $this->mock->engine->tasks = [picture::TASK];
        $this->mock->engine->results = [picture::TASK => ['text' => ' A map of <b>rivers</b>. ']];
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->create_engine_connection();
        $this->assertSame('', checkup::obstacle($context, (int)$this->teacher->id, picture::TASK)['message']);
        $picture = $this->picture();
        $this->assertStringStartsWith('data:image/png;base64,', $picture->preview());
        $this->assertSame('A map of rivers.', $picture->suggest($context, (int)$this->teacher->id));
        $requests = array_filter($this->mock->engine->requests, fn(?array $body): bool => isset($body['input']));
        $body = reset($requests);
        $this->assertSame(['Rivers carry sand. Where does it go?', 1], [$body['input']['around'], $body['images']]);

        $this->mock->engine->results = [picture::TASK => ['text' => '']];
        $this->expectException(\moodle_exception::class);
        $picture->suggest($context, (int)$this->teacher->id);
    }

    /**
     * Links inside the site need no request, and links to other sites one each.
     */
    public function test_links(): void {
        global $CFG, $DB;
        $other = $this->getDataGenerator()->create_course();
        $foreign = $this->getDataGenerator()->create_module('page', ['course' => $other->id])->cmid;
        $own = $this->add('page', 'Own', ['section' => 2]);
        $link = static fn(string $url): string => '<a class="x" href="' . s($url) . '">Page</a> ';
        $this->mock->pages = [
            'https://example.org/fine' => new Response(200),
            'https://example.org/gone' => new Response(404),
            'https://example.org/login?a=1&b=2' => new Response(403),
        ];
        $this->add('page', 'Links', ['content' => $link("$CFG->wwwroot/mod/page/view.php?id=$own")
            . $link("$CFG->wwwroot/mod/page/view.php?id=$foreign")
            . $link("$CFG->wwwroot/mod/quiz/view.php?forceview=1&id=999999")
            . $link("$CFG->wwwroot/course/view.php?id=999999")
            . $link('https://example.org/fine#top') . $link('mailto:a@example.org')
            . $link('https://example.org/login?a=1&b=2')]);
        $this->add('url', 'Website', ['externalurl' => 'https://example.org/gone']);
        $run = $this->check();
        $expected = ['deadlink' => ['Website'], 'lostlink' => ['Links', 'Links'], 'othercourse' => ['Links']];
        $this->assertSame($expected, $this->found());
        $this->assertSame([2, 2, 1], [(int)$run->linkstate, (int)$run->linkschecked, (int)$run->linksunknown]);

        // The answers count for a day.
        $this->mock->requests = [];
        $this->check();
        $this->assertSame(['https://example.org/login?a=1&b=2'], array_values(array_unique(
            array_column(array_column($this->mock->requests, 'body'), 'url')
        )));
        set_config('checklinks', 0, checkup::COMPONENT);
        $this->assertSame(0, (int)$this->check()->linkstate);
        $this->assertArrayNotHasKey('deadlink', $this->found());
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => checkup::COMPONENT]));
    }

    /**
     * What was dismissed comes back only when it changes.
     */
    public function test_dismiss(): void {
        global $DB;
        $this->add('page', 'Page', ['section' => 2]);
        $this->add('assign', 'Essay', ['duedate' => strtotime('2025-05-12')]);
        $this->check();
        $context = \context_course::instance($this->course->id);
        $id = $this->page()['groups'][0]['findings'][0]['id'];
        $sink = $this->redirectEvents();
        checkup::dismiss($context, $id, (int)$this->teacher->id, true);
        checkup::dismiss($context, $id, (int)$this->teacher->id, true);
        $this->check();
        $this->assertSame([], $this->found());
        $this->assertSame('Essay', $this->page()['dismissed'][0]['place']);
        checkup::dismiss($context, $id, (int)$this->teacher->id, false);
        $this->assertSame(['beforestart' => ['Essay']], $this->found());
        $events = array_filter($sink->get_events(), static fn($event): bool => $event->component === checkup::COMPONENT);
        $this->assertSame(
            [event\finding_dismissed::class, event\checkup_run::class, event\finding_restored::class],
            array_map(get_class(...), array_values($events))
        );
        foreach ($events as $event) {
            $this->assertNotSame('', $event->get_name() . $event->get_description() . $event->get_url());
        }
        checkup::dismiss($context, $id, (int)$this->teacher->id, true);
        $DB->set_field('assign', 'duedate', strtotime('2025-05-13'), ['course' => $this->course->id]);
        rebuild_course_cache((int)$this->course->id);
        $this->check();
        $this->assertSame(['beforestart' => ['Essay']], $this->found());

        // Findings of another course are out of reach.
        $elsewhere = \context_course::instance($this->getDataGenerator()->create_course()->id);
        $this->expectException(\dml_missing_record_exception::class);
        checkup::dismiss($elsewhere, $id, (int)$this->teacher->id, true);
    }

    /**
     * Who may not see an activity does not see what was found in it, and links are for those who can use them.
     */
    public function test_visibility(): void {
        $this->add('page', 'Page', ['section' => 2]);
        $this->add('assign', 'Secret', ['duedate' => strtotime('2025-05-12'), 'visible' => 0]);
        $this->add('assign', 'Essay', ['duedate' => strtotime('2025-05-12')]);
        $this->check();
        $assistant = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $findings = $this->page($assistant)['groups'][0]['findings'];
        $this->assertSame([['Essay', '']], array_map(static fn(array $row): array => [$row['place'], $row['fixurl']], $findings));
        $this->assertFalse(has_capability(checkup::CAPABILITY, \context_course::instance($this->course->id), $assistant));
        $this->assertTrue(has_capability(checkup::CAPABILITY, \context_course::instance($this->course->id), $this->teacher));
    }

    /**
     * Contradictions come from the engine, and quotations that are not in the course are dropped.
     */
    public function test_contradictions(): void {
        $this->assertStringContainsString('off here', $this->page()['obstacle']);
        set_config('enabled', 1, 'local_privateai');
        $this->mock->engine = new mock_engine();
        $this->mock->engine->tasks = ['find_contradictions'];
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->create_engine_connection();
        $this->add('assign', 'Field report', ['duedate' => strtotime('2026-06-12 18:00'), 'grade' => 40]);
        $this->add('quiz', 'Quiz 1', ['attempts' => 2, 'timelimit' => 1200, 'section' => 2]);
        $this->add('page', 'Welcome', ['content' => '<p>The <b>field report</b> is due on 19 June.</p>']);
        $input = [];
        $this->mock->engine->results = ['find_contradictions' => static function (array $data) use (&$input): array {
            $input = $data;
            $names = array_column($data['texts'], 'name');
            $page = array_key_last(array_filter($names, static fn(string $name): bool => $name === 'Welcome')) + 1;
            $side = static fn(string $quote): array => ['text' => $page, 'quote' => $quote, 'value' => '19 June'];
            $entry = static fn(array $first, array $second): array => ['about' => 'field report', 'meaning' => 'deadline',
                'first' => $first, 'second' => $second];
            return ['cut' => true, 'values' => 3, 'contradictions' => [
                $entry(['fact' => 1, 'value' => '2026-06-12'], $side('The field report is due on 19 June.')),
                $entry(['fact' => 1, 'value' => '2026-06-12'], $side('The field report is due on 1 July.')),
                $entry(['fact' => 99], $side('The field report is due on 19 June.')),
                ['first' => 'x'],
            ]];
        }];
        $this->assertTrue($this->page()['canhint']);
        $run = $this->check(true);
        $this->assertSame([
            ['Field report', 'deadline', '2026-06-12'],
            ['Field report', 'highest points', '40'],
            ['Quiz 1', 'attempts allowed', '2'],
            ['Quiz 1', 'how long it takes', '20 minutes'],
        ], array_map('array_values', $input['facts']));
        $this->assertSame([2, 1], [(int)$run->hintstate, (int)$run->hintscut]);
        $group = array_column($this->page()['groups'], null, 'type')['contradiction'];
        $this->assertTrue($group['ai'] && $group['hint']);
        $this->assertCount(1, $group['findings']);
        [$first, $second] = $group['findings'][0]['quotes'];
        $this->assertSame(['Field report', true], [$first['place'], $first['setting']]);
        $this->assertStringContainsString('12/06/26', $first['text']);
        $this->assertSame(['Welcome', 'The field report is due on 19 June.'], [$second['place'], $second['text']]);

        // Hints stay when the course is checked without AI, and a failure is said openly.
        $this->check();
        $this->assertArrayHasKey('contradiction', $this->found());
        $this->mock->engine->results = ['find_contradictions' => static fn(): array => throw new \moodle_exception('error')];
        $this->assertSame(checkup::FAILED, (int)$this->check(true)->hintstate);
        $this->expectOutputRegex('/no hints/');
    }

    /**
     * One check-up at a time, tasks of an old one do nothing, and deleted courses are forgotten.
     */
    public function test_runs(): void {
        global $DB;
        $first = checkup::start($this->course, (int)$this->teacher->id, false);
        $this->assertTrue(checkup::is_running($first));
        $this->assertTrue($this->page()['running']);
        $this->check();
        $this->assertFalse(checkup::is_running(checkup::get_run((int)$this->course->id)));
        checkup::update($first, ['linkstate' => checkup::FAILED]);
        $this->assertSame(checkup::DONE, (int)checkup::get_run((int)$this->course->id)->linkstate);
        checkup::start($this->course, (int)$this->teacher->id, false);
        delete_course($this->course, false);
        $this->assertSame(0, $DB->count_records(checkup::RUNS) + $DB->count_records(checkup::FINDINGS));
        ob_start();
        foreach (\core\task\manager::get_adhoc_tasks(task\check_links::class) as $task) {
            $task->execute();
        }
        ob_end_clean();
        $this->assertSame(0, $DB->count_records(checkup::RUNS));
    }

    /**
     * Teachers find the check-up in the menu of the course, and administrators find the plugin in the hub.
     */
    public function test_registered(): void {
        global $CFG;
        require_once($CFG->dirroot . '/admin/tool/privateai_checkup/lib.php');
        $context = \context_course::instance($this->course->id);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        foreach ([[$this->teacher, true], [$student, false]] as [$user, $has]) {
            $this->setUser($user);
            $node = new \navigation_node('Course');
            tool_privateai_checkup_extend_navigation_course($node, $this->course, $context);
            $this->assertSame($has, (bool)$node->get('tool_privateai_checkup'));
        }
        $hook = new \local_privateai\hook\register_extensions();
        hook_callbacks::register_extensions($hook);
        $this->assertArrayHasKey(checkup::COMPONENT, $hook->get_clients());
    }
}
