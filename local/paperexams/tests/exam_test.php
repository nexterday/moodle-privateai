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

namespace local_paperexams;

use local_paperexams\local\booklets;
use local_paperexams\local\exam;
use local_paperexams\local\marking;
use local_paperexams\local\pages;
use local_paperexams\local\reader;
use local_paperexams\local\reviews;
use local_paperexams\local\sheet;
use local_paperexams\local\stack;
use local_paperexams\local\view;
use local_paperexams\task\import_stack;
use local_paperexams\task\read_pages;
use local_privateai\local\mock_engine;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\local\booklets::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\local\exam::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\local\marking::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\local\pages::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\local\reader::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\local\reviews::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\local\sheet::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\local\stack::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\local\view::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\task\import_stack::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\task\read_pages::class)]
/**
 * Tests of exams on paper: from the answer sheet to the answer after a second look.
 *
 * @package    local_paperexams
 * @category   test
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_paperexams\local\booklets
 * @covers     \local_paperexams\local\exam
 * @covers     \local_paperexams\local\marking
 * @covers     \local_paperexams\local\pages
 * @covers     \local_paperexams\local\reader
 * @covers     \local_paperexams\local\reviews
 * @covers     \local_paperexams\local\sheet
 * @covers     \local_paperexams\local\stack
 * @covers     \local_paperexams\local\view
 * @covers     \local_paperexams\observer
 * @covers     \local_paperexams\task\import_stack
 * @covers     \local_paperexams\task\read_pages
 */
final class exam_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher who prepares the exam. */
    private \stdClass $teacher;

    /** @var \stdClass[] Learners. */
    private array $learners = [];

    /**
     * An exam with two pages for each booklet.
     *
     * @param array $settings Settings of the assignment.
     * @param int $count Learners.
     * @return exam
     */
    private function make_exam(array $settings = [], int $count = 2): exam {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        for ($i = 0; $i < $count; $i++) {
            $this->learners[$i] = $gen->create_and_enrol($this->course, 'student', ['firstname' => 'Anna', 'lastname' => "L$i"]);
        }
        $assign = $gen->create_module('assign', $settings + ['course' => $this->course->id, 'name' => 'Physics', 'grade' => 10]);
        $this->setUser($this->teacher);
        $exam = exam::open((int)$assign->cmid);
        $exam->save(2, time() + DAYSECS);
        booklets::prepare($exam, 1);
        return $exam;
    }

    /**
     * A picture of a page.
     *
     * @return string
     */
    private function picture(): string {
        $image = imagecreatetruecolor(60, 80);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        ob_start();
        imagepng($image);
        return (string)ob_get_clean();
    }

    /**
     * Upload files as the teacher and take them apart.
     *
     * @param exam $exam Exam.
     * @param array $files Contents by name.
     * @param bool $reading Whether to have them read.
     */
    private function upload(exam $exam, array $files, bool $reading = false): void {
        $draftid = file_get_unused_draft_itemid();
        foreach ($files as $name => $content) {
            get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($this->teacher->id)->id,
                'component' => 'user', 'filearea' => 'draft', 'itemid' => $draftid, 'filepath' => '/',
                'filename' => $name], $content);
        }
        stack::add($exam, $draftid, (int)$this->teacher->id, $reading);
        ob_start();
        $this->runAdhocTasks(import_stack::class);
        $this->runAdhocTasks(read_pages::class);
        ob_end_clean();
        $this->setUser($this->teacher);
    }

    /**
     * Put a page of every learner into the booklet and give points.
     *
     * @param exam $exam Exam.
     * @return int[] Pages by number of the learner.
     */
    private function mark_all(exam $exam): array {
        global $DB;
        $names = array_map(static fn(int $i): string => "p$i.png", array_keys($this->learners));
        $this->upload($exam, array_fill_keys($names, $this->picture()));
        $ids = array_map('intval', array_values($DB->get_fieldset_select(pages::TABLE, 'id', '1 = 1 ORDER BY id')));
        foreach ($this->learners as $i => $learner) {
            pages::place($exam, $ids[$i], booklets::number_of($exam, (int)$learner->id), 1);
            marking::save($exam, (int)$this->teacher->id, (int)$learner->id, (object)['grade' => '7'], null);
        }
        return $ids;
    }

    /**
     * Connect a stand-in for the engine and a model for pictures.
     *
     * @return mock_engine
     */
    private function connect(): mock_engine {
        $gen = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $mock = $gen->setup_mock();
        set_config('visionmodel', 'mock-vision', 'local_privateai');
        $mock->engine = new mock_engine();
        $mock->engine->tasks = ['read_page', 'sort_pages'];
        $gen->create_engine_connection();
        return $mock->engine;
    }

    /**
     * Everybody has a number that stays, and the code on a page finds typing mistakes.
     */
    public function test_booklets(): void {
        global $DB;
        $exam = $this->make_exam();
        $all = booklets::all($exam, (int)$this->teacher->id);
        $this->assertSame([1, 2, 3], array_keys($all));
        $late = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->assertSame(1, booklets::prepare($exam, 1));
        $again = booklets::all($exam, (int)$this->teacher->id);
        $this->assertEquals($all, array_slice($again, 0, 3, true));
        $this->assertSame(4, booklets::number_of($exam, (int)$late->id));

        $spare = (int)$DB->get_field(booklets::TABLE, 'number', ['userid' => 0]);
        booklets::assign($exam, $spare, (int)$late->id);
        $this->assertSame($spare, booklets::number_of($exam, (int)$late->id));
        $this->assertEquals(0, $DB->get_field(booklets::TABLE, 'userid', ['number' => 4]));
        $this->assertSame('012-3-4', sheet::code(12, 3));
        $this->expectException(\moodle_exception::class);
        booklets::assign($exam, 4, (int)$this->teacher->id);
    }

    /**
     * The sheets have a page for every number, and are taken apart again as a scan.
     */
    public function test_sheets_as_scan(): void {
        global $DB;
        $exam = $this->make_exam();
        $pdf = sheet::send($exam, [1, 2, 3], 'S');
        $this->assertStringStartsWith('%PDF', $pdf);
        if (!\local_privateai\api::can_render_pdf()) {
            $this->markTestSkipped('No program for PDF pages.');
        }
        $this->upload($exam, ['scan.pdf' => $pdf]);
        $this->assertEquals(1, $DB->get_field(pages::STACKS, 'state', []));
        $this->assertSame(6, $DB->count_records(pages::TABLE));
        $files = get_file_storage()->get_area_files($exam->context->id, exam::COMPONENT, pages::AREA, false, 'id', false);
        $this->assertCount(6, $files);
        $this->assertTrue(get_file_storage()->is_area_empty($exam->context->id, exam::COMPONENT, pages::UPLOADS));

        // Six pages in order go into three booklets.
        $stack = (int)$DB->get_field(pages::STACKS, 'id', []);
        $this->assertSame(6, pages::place_in_order($exam, $stack, 1));
        $found = pages::overview($exam);
        $this->assertSame([1 => [1, 2], 2 => [1, 2], 3 => [1, 2]], $found['booklets']);
        $this->assertSame([], $found['loose']);
        pages::delete_stack($exam, $stack);
        $this->assertSame(0, $DB->count_records(pages::TABLE));
        $this->assertTrue(get_file_storage()->is_area_empty($exam->context->id, exam::COMPONENT, pages::AREA));
    }

    /**
     * A file that is no picture is refused and leaves nothing behind.
     */
    public function test_broken_file(): void {
        global $DB;
        $exam = $this->make_exam();
        $this->upload($exam, ['scan.png' => 'no picture']);
        $this->assertEquals(2, $DB->get_field(pages::STACKS, 'state', []));
        $this->assertSame(0, $DB->count_records(pages::TABLE));
    }

    /**
     * Pages with a code go to their place, others get a guess that somebody has to check.
     */
    public function test_reading(): void {
        global $DB;
        $exam = $this->make_exam();
        $engine = $this->connect();
        $line = ['text' => 'F = 12 N', 'crossed' => false, 'doubtful' => [[4, 6]]];
        $sheets = [['booklet' => 1, 'page' => 1], null, ['booklet' => 99, 'page' => 1]];
        $engine->results = [
            'read_page' => static function () use (&$sheets, $line): array {
                return ['lines' => [$line], 'sheet' => array_shift($sheets), 'second' => 'F = 17 N'];
            },
            'sort_pages' => ['pages' => [['booklet' => 1, 'page' => 1, 'state' => 'sure'],
                ['booklet' => 1, 'page' => 2, 'state' => 'guess'], ['booklet' => 77, 'page' => 1, 'state' => 'guess']],
                'missing' => [], 'unused' => []],
        ];
        $this->assertSame('', reader::obstacle($exam)['message']);
        $this->upload($exam, ['a.png' => $this->picture(), 'b.png' => $this->picture(), 'c.png' => $this->picture()], true);
        $rows = array_values($DB->get_records(pages::TABLE, null, 'id'));
        $this->assertEquals([pages::CODE, pages::GUESS, pages::NOWHERE], array_column($rows, 'placed'));
        $this->assertEquals([1, 1, 0], array_column($rows, 'booklet'));
        $this->assertEquals([$line], json_decode($rows[0]->content, true));
        $this->assertCount(2, pages::overview($exam)['loose']);
        // Only the page with a code is shown next to the points.
        $this->assertSame([1], array_map('intval', array_column(pages::of($exam, 1), 'page')));
        $this->assertSame(['F = ', '12', ' N'], array_column(view::line($line)['parts'], 'text'));

        // What a person says stays when the page is read again.
        $this->assertFalse(pages::place($exam, (int)$rows[1]->id, 99, 1));
        $this->assertTrue(pages::place($exam, (int)$rows[1]->id, 2, 2));
        $DB->set_field(pages::TABLE, 'state', pages::FAILED, ['id' => $rows[1]->id]);
        $sheets = [['booklet' => 1, 'page' => 2]];
        reader::start($exam, (int)$this->teacher->id);
        $this->runAdhocTasks(read_pages::class);
        $this->assertEquals(2, $DB->get_field(pages::TABLE, 'booklet', ['id' => $rows[1]->id]));
    }

    /**
     * Without rights at the time the task runs, nothing is sent.
     */
    public function test_reading_needs_rights(): void {
        global $DB;
        $exam = $this->make_exam();
        $this->upload($exam, ['a.png' => $this->picture()]);
        $engine = $this->connect();
        reader::start($exam, (int)$this->teacher->id);
        role_unassign_all(['userid' => $this->teacher->id]);
        $before = count($engine->requests);
        $this->runAdhocTasks(read_pages::class);
        $this->assertCount($before, $engine->requests);
        $this->assertEquals(pages::UNREAD, $DB->get_field(pages::TABLE, 'state', []));
    }

    /**
     * Nothing leaves the institution when the model changed after somebody asked for pages to be read.
     */
    public function test_reading_needs_consent(): void {
        global $DB;
        $exam = $this->make_exam();
        $this->upload($exam, ['a.png' => $this->picture()]);
        $engine = $this->connect();
        $engine->results = ['read_page' => ['lines' => [], 'sheet' => null, 'second' => ''],
            'sort_pages' => ['pages' => [], 'missing' => [], 'unused' => []]];
        reader::start($exam, (int)$this->teacher->id);
        $DB->set_field('local_privateai_conns', 'config', json_encode(['url' => 'https://8.8.8.8']), ['kind' => 'engine']);
        \local_privateai\local\engine::reset();
        $this->assertTrue(reader::sends_outside());
        $this->assertSame('', reader::obstacle($exam)['message']);
        $before = count($engine->requests);
        $this->runAdhocTasks(read_pages::class);
        $this->assertCount($before, $engine->requests);
        $this->assertEquals(pages::UNREAD, $DB->get_field(pages::TABLE, 'state', []));
    }

    /**
     * When two scans claim the same place, one is from somebody else. Learners see neither before a person has sorted them.
     */
    public function test_page_that_is_there_twice(): void {
        $exam = $this->make_exam();
        $ids = $this->mark_all($exam);
        [$one, $two] = array_map(static fn(\stdClass $user): int => (int)$user->id, $this->learners);
        $number = booklets::number_of($exam, $one);
        pages::place($exam, $ids[1], $number, 1);
        foreach ($ids as $id) {
            $this->assertFalse(pages::may_see($exam, pages::get($id, $exam), $one));
            $this->assertTrue(pages::may_see($exam, pages::get($id, $exam), (int)$this->teacher->id));
        }
        $this->assertSame([], view::booklet($exam, $number, false, true)['pages']);
        $this->assertSame([true, true], array_column(view::booklet($exam, $number, false)['pages'], 'double'));
        pages::place($exam, $ids[1], booklets::number_of($exam, $two), 1);
        $this->assertTrue(pages::may_see($exam, pages::get($ids[0], $exam), $one));
    }

    /**
     * Nothing is left when the course is deleted.
     */
    public function test_course_deleted(): void {
        global $DB;
        $exam = $this->make_exam();
        $this->mark_all($exam);
        delete_course($this->course->id, false);
        foreach ([exam::TABLE, pages::TABLE, pages::STACKS, booklets::TABLE, reviews::TABLE] as $table) {
            $this->assertSame(0, $DB->count_records($table), $table);
        }
        $this->assertSame(0, $DB->count_records('files', ['component' => exam::COMPONENT]));
    }

    /**
     * Learners see only their own pages, and only when the points are released.
     */
    public function test_who_sees_pages(): void {
        global $DB;
        $exam = $this->make_exam();
        $ids = $this->mark_all($exam);
        [$one, $two] = array_map(static fn(\stdClass $user): int => (int)$user->id, $this->learners);
        $page = pages::get($ids[0], $exam);
        $this->assertTrue(pages::may_see($exam, $page, (int)$this->teacher->id));
        $this->assertTrue(pages::may_see($exam, $page, $one));
        $this->assertFalse(pages::may_see($exam, $page, $two));
        $this->assertSame('reviews', exam::page_for($exam->context, $one));

        $item = \grade_item::fetch(['itemmodule' => 'assign', 'iteminstance' => $exam->cm->instance]);
        $item->set_hidden(1);
        $this->assertFalse(pages::may_see($exam, $page, $one));
        $this->assertSame('', exam::page_for($exam->context, $one));
        $item->set_hidden(0);

        // A guess may be the page of somebody else.
        $DB->set_field(pages::TABLE, 'placed', pages::GUESS, ['id' => $ids[0]]);
        $this->assertFalse(pages::may_see($exam, pages::get($ids[0], $exam), $one));
        $other = $this->getDataGenerator()->create_module('assign', ['course' => $this->course->id]);
        $this->assertNull(pages::get($ids[0], exam::open((int)$other->cmid)));
    }

    /**
     * Points under anonymous marking or a workflow are not shown before they are released.
     *
     * @dataProvider unreleased
     * @param array $settings Settings of the assignment.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unreleased')]
    public function test_not_released(array $settings): void {
        $exam = $this->make_exam($settings);
        $ids = $this->mark_all($exam);
        $this->assertNotNull(marking::current($exam, (int)$this->learners[0]->id));
        $this->assertFalse(reviews::is_visible($exam, (int)$this->learners[0]->id));
        $this->assertFalse(pages::may_see($exam, pages::get($ids[0], $exam), (int)$this->learners[0]->id));
        $names = array_filter(array_column(view::index($exam, (int)$this->teacher->id)['rows'], 'name'));
        $this->assertCount(empty($settings['blindmarking']) ? 2 : 0, $names);
    }

    /**
     * Settings that hold points back.
     *
     * @return array[]
     */
    public static function unreleased(): array {
        return [['settings' => ['blindmarking' => 1]], ['settings' => ['markingworkflow' => 1]]];
    }

    /**
     * Separate groups: a teacher sees only learners of the own groups, and nobody without a group.
     */
    public function test_groups(): void {
        global $DB;
        $exam = $this->make_exam(['groupmode' => SEPARATEGROUPS]);
        $ids = $this->mark_all($exam);
        $gen = $this->getDataGenerator();
        $tutor = (int)$gen->create_and_enrol($this->course, 'teacher')->id;
        $this->assertSame([], booklets::all($exam, $tutor));
        $this->assertFalse($exam->may_manage($tutor));
        $this->assertFalse(pages::may_see($exam, pages::get($ids[0], $exam), $tutor));
        $group = $gen->create_group(['courseid' => $this->course->id]);
        foreach ([$tutor, $this->learners[0]->id] as $userid) {
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $userid]);
        }
        $exam = exam::open((int)$exam->cm->id);
        $number = booklets::number_of($exam, (int)$this->learners[0]->id);
        $this->assertSame([$number], array_keys(booklets::all($exam, $tutor)));
        $this->assertTrue(pages::may_see($exam, pages::get($ids[0], $exam), $tutor));
        $this->assertFalse(pages::may_see($exam, pages::get($ids[1], $exam), $tutor));
        $this->assertNotSame('', marking::obstacle($exam, $tutor, (int)$this->learners[1]->id));
        foreach ($this->learners as $learner) {
            $DB->insert_record(reviews::TABLE, (object)['cmid' => $exam->cm->id, 'userid' => $learner->id, 'part' => 'A',
                'reason' => 'B']);
        }
        $this->assertCount(1, reviews::all($exam, $tutor));
        $this->assertCount(2, reviews::all($exam, (int)$this->teacher->id));
    }

    /**
     * Points that are out of range or locked are refused.
     */
    public function test_marking(): void {
        $exam = $this->make_exam();
        $this->mark_all($exam);
        [$teacher, $learner] = [(int)$this->teacher->id, (int)$this->learners[0]->id];
        $this->assertStringStartsWith('7', marking::released($exam, $learner));
        $this->assertEquals($teacher, marking::current($exam, $learner)->grader);
        $grade = \grade_grade::fetch(['userid' => $learner, 'itemid' => \grade_item::fetch(['itemmodule' => 'assign',
            'iteminstance' => $exam->cm->instance])->id]);
        try {
            marking::save($exam, $teacher, $learner, (object)['grade' => '11'], null);
            $this->fail('Too many points.');
        } catch (\moodle_exception $e) {
            $this->assertSame('mark:refused', $e->errorcode);
        }
        $grade->set_locked(1);
        $this->assertSame(get_string('mark:locked', exam::COMPONENT), marking::obstacle($exam, $teacher, $learner));
    }

    /**
     * From the request of a learner to the answer.
     */
    public function test_second_look(): void {
        $exam = $this->make_exam();
        [$teacher, $learner] = [(int)$this->teacher->id, (int)$this->learners[0]->id];
        $this->assertNotSame('', reviews::obstacle($exam, $learner));
        $this->mark_all($exam);
        $this->assertSame('', reviews::obstacle($exam, $learner));
        $id = reviews::ask($exam, $learner, 'Task 2', 'The unit <b>is</b> there.');
        $review = reviews::all($exam, $teacher)[$id];
        $this->assertTrue(reviews::is_same_person($exam, $review, $teacher));
        try {
            reviews::finish($exam, $review, $teacher, 'Too early');
            $this->fail('Nobody has looked yet.');
        } catch (\moodle_exception $e) {
            $this->assertSame('review:noanswer', $e->errorcode);
        }
        reviews::look($exam, $review, $teacher, 2.5, 3);
        $this->assertSame('', view::requests($exam, $learner)[0]['answer']);
        $sink = $this->redirectMessages();
        reviews::finish($exam, reviews::all($exam, $teacher)[$id], $teacher, 'You are right.');
        $this->assertCount(1, $sink->get_messages());
        $this->assertSame('You are right.', view::requests($exam, $learner)[0]['answer']);
        $exam->save(2, time() - 1);
        $this->assertSame(get_string('reviews:over', exam::COMPONENT), reviews::obstacle($exam, $learner));
        $this->expectException(\moodle_exception::class);
        reviews::ask($exam, $learner, 'Task 3', 'Late');
    }

    /**
     * Nothing stays when the assignment is deleted.
     */
    public function test_deleted_activity(): void {
        global $DB;
        $exam = $this->make_exam();
        $this->mark_all($exam);
        reviews::ask($exam, (int)$this->learners[0]->id, 'Task 2', 'Look');
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($this->course)->delete((int)$exam->cm->id);
        } else {
            course_delete_module((int)$exam->cm->id);
        }
        foreach ([exam::TABLE, booklets::TABLE, pages::TABLE, pages::STACKS, reviews::TABLE] as $table) {
            $this->assertSame(0, $DB->count_records($table), $table);
        }
        $this->assertSame(0, $DB->count_records('files', ['component' => exam::COMPONENT]));
    }

    /**
     * A course that starts again loses the exams of its learners but keeps the settings.
     */
    public function test_reset_course(): void {
        global $DB;
        $exam = $this->make_exam();
        $this->mark_all($exam);
        $this->setAdminUser();
        reset_course_userdata((object)['id' => $this->course->id, 'courseid' => $this->course->id, 'reset_assign_submissions' => 1,
            'timeshift' => 0]);
        $this->assertSame(0, $DB->count_records(pages::TABLE));
        $this->assertSame(1, $DB->count_records(exam::TABLE));
    }

    /**
     * An exam that the plugin cannot handle is refused.
     */
    public function test_team_submission(): void {
        $this->assertNotSame('', $this->make_exam(['teamsubmission' => 1])->problem());
    }
}
