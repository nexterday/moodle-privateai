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

namespace local_privateai;

use local_privateai\local\desk;
use local_privateai\local\stated_facts;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\desk::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\desk\deadlines::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\desk\news::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\desk\places::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\desk\question_facts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\desk\requirements::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\tool\whats_new::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\tool\activity_requirements::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\tool\find_place::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\agent_tools::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\observer::class)]
/**
 * The desk: deadlines, what is new and where things are, without a model and without anything that is hidden.
 *
 * @covers     \local_privateai\local\desk
 * @covers     \local_privateai\local\desk\deadlines
 * @covers     \local_privateai\local\desk\news
 * @covers     \local_privateai\local\desk\places
 * @covers     \local_privateai\local\desk\question_facts
 * @covers     \local_privateai\local\desk\requirements
 * @covers     \local_privateai\tool\whats_new
 * @covers     \local_privateai\tool\activity_requirements
 * @covers     \local_privateai\tool\find_place
 * @covers     \local_privateai\agent_tools
 * @covers     \local_privateai\observer
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class desk_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Learner. */
    private \stdClass $student;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['fullname' => 'Harbour Ecology', 'enablecompletion' => 1]);
        $this->student = $gen->create_and_enrol($this->course, 'student', ['firstname' => 'James', 'lastname' => 'Carter']);
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher', ['firstname' => 'Lena', 'lastname' => 'Müller']);
    }

    /**
     * Add an assignment.
     *
     * @param string $name Name.
     * @param int $due Seconds from now until it is due.
     * @param array $settings More settings.
     * @return \stdClass
     */
    private function assignment(string $name, int $due, array $settings = []): \stdClass {
        return $this->getDataGenerator()->create_module('assign', $settings + ['course' => $this->course->id, 'name' => $name,
            'duedate' => time() + $due, 'assignsubmission_onlinetext_enabled' => 1, 'submissiondrafts' => 1]);
    }

    /**
     * Hand in work or save a draft. The events of the assignment must be enough to read the desk again.
     *
     * @param \stdClass $assignment Assignment.
     * @param string $status Status.
     */
    private function submit(\stdClass $assignment, string $status): void {
        $this->getDataGenerator()->get_plugin_generator('mod_assign')->create_submission(['cmid' => $assignment->cmid,
            'userid' => $this->student->id, 'onlinetext' => 'My text']);
        if ($status === ASSIGN_SUBMISSION_STATUS_SUBMITTED) {
            $this->setUser($this->student);
            $assign = new \assign(\context_module::instance($assignment->cmid), null, null);
            $notices = [];
            $assign->submit_for_grading((object)['userid' => $this->student->id], $notices);
        }
    }

    /**
     * The desk of the learner.
     *
     * @return array
     */
    private function desk(): array {
        $this->setUser($this->student);
        return desk::export();
    }

    /**
     * Deadlines in order, with the state of the work.
     */
    public function test_deadlines(): void {
        // Our observers wait for the end of a transaction, and databases with rollback put one around each test.
        $this->preventResetByRollback();
        $first = $this->assignment('Diary', 2 * DAYSECS + 3 * HOURSECS);
        $second = $this->assignment('Report', 4 * DAYSECS);
        $this->assignment('Essay', 20 * DAYSECS);
        $this->assignment('Old work', -DAYSECS);
        $this->assignment('Closed work', -DAYSECS, ['cutoffdate' => time() - HOURSECS]);
        $this->assignment('Secret', DAYSECS, ['visible' => 0]);
        $data = $this->desk();
        $this->assertSame('Diary', $data['next']['name']);
        $this->assertStringStartsWith('2 days', $data['next']['left']);
        $this->assertSame('Not handed in', $data['next']['state']);
        $this->assertSame(['Report'], array_column($data['week'], 'name'));
        $this->assertSame(['Old work'], array_column($data['late'], 'name'));
        $this->assertStringNotContainsString('Secret', json_encode($data));

        $this->submit($second, ASSIGN_SUBMISSION_STATUS_SUBMITTED);
        $this->submit($first, ASSIGN_SUBMISSION_STATUS_DRAFT);
        $data = $this->desk();
        $this->assertSame(['Diary', 'Started, not handed in'], [$data['next']['name'], $data['next']['state']]);
        $this->assertSame([true, ''], [$data['week'][0]['isdone'], $data['week'][0]['left']]);

        $this->submit($first, ASSIGN_SUBMISSION_STATUS_SUBMITTED);
        $this->assertSame('Essay', $this->desk()['next']['name']);
    }

    /**
     * What an assignment and a quiz ask for.
     */
    public function test_requirements(): void {
        $assignment = $this->assignment('Lab report', 4 * DAYSECS, ['assignsubmission_onlinetext_wordlimit_enabled' => 1,
            'assignsubmission_onlinetext_wordlimit' => 2500, 'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 2, 'assignsubmission_file_maxsizebytes' => 1048576,
            'assignsubmission_file_filetypes' => '.pdf', 'cutoffdate' => time() + 6 * DAYSECS]);
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id, 'name' => 'Final quiz',
            'timeclose' => time() + 5 * DAYSECS, 'timelimit' => 2700, 'attempts' => 1]);
        $modinfo = get_fast_modinfo($this->course->id, $this->student->id);
        $rows = desk\requirements::of($modinfo->get_cm($assignment->cmid), (int)$this->student->id);
        $this->assertSame('At most 2500 words', $rows['Length of the text']);
        $this->assertSame(['2', display_size(1048576)], [$rows['Most files'], $rows['Largest file']]);
        $this->assertStringContainsString('.pdf', $rows['File types']);
        $this->assertArrayHasKey('Accepted until', $rows);
        $this->assertArrayNotHasKey('Your extension', $rows);
        $rows = desk\requirements::of($modinfo->get_cm($quiz->cmid), (int)$this->student->id);
        $this->assertSame(['45 mins', '1'], [$rows['Time limit'], $rows['Attempts']]);

        $assign = new \assign(\context_module::instance($assignment->cmid), null, null);
        $flags = $assign->get_user_flags($this->student->id, true);
        $flags->extensionduedate = time() + 5 * DAYSECS;
        $assign->update_user_flags($flags);
        $rows = desk\requirements::of($modinfo->get_cm($assignment->cmid), (int)$this->student->id);
        $this->assertArrayHasKey('Your extension', $rows);
    }

    /**
     * News since the last visit, without anything that is hidden.
     */
    public function test_news(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $old = $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Week 1']);
        $changed = $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Week 2']);
        $DB->set_field('course_modules', 'added', time() - WEEKSECS, ['course' => $this->course->id]);
        $DB->set_field('page', 'timemodified', time() - WEEKSECS, ['id' => $old->id]);
        $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Week 3']);
        $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Secret page', 'visible' => 0]);
        rebuild_course_cache((int)$this->course->id, true);
        $group = $gen->create_group(['courseid' => $this->course->id]);
        $forum = $gen->create_module('forum', ['course' => $this->course->id, 'type' => 'news', 'groupmode' => SEPARATEGROUPS]);
        $forums = $gen->get_plugin_generator('mod_forum');
        foreach (['Room changed' => -1, 'Secret for a group' => $group->id] as $name => $groupid) {
            $forums->create_discussion(['course' => $this->course->id, 'forum' => $forum->id, 'userid' => $this->teacher->id,
                'name' => $name, 'groupid' => $groupid]);
        }
        foreach (['Report' => 0, 'Secret grade' => 1] as $name => $hidden) {
            $item = \grade_item::fetch(['id' => $gen->create_grade_item(['courseid' => $this->course->id, 'itemname' => $name,
                'itemtype' => 'manual'])->id]);
            $item->set_hidden($hidden);
            $item->update_final_grade($this->student->id, 77);
        }
        $this->setUser($this->student);
        $GLOBALS['USER']->lastcourseaccess = [$this->course->id => time() - DAYSECS];
        desk::forget((int)$this->student->id);
        $data = desk::export();
        $found = array_column($data['news'], 'kind', 'name');
        ksort($found);
        $this->assertSame(['Report' => 'Grade or feedback', 'Room changed' => 'Announcement', 'Week 2' => 'Changed',
            'Week 3' => 'New'], array_diff_key($found, [$forum->name => 0]));
        // Ids in the addresses may contain any number.
        foreach (['name', 'course', 'kind', 'when'] as $field) {
            $this->assertStringNotContainsString('77', implode(' ', array_column($data['news'], $field)));
        }

        set_user_preference(desk::NEWS, 0);
        $this->assertFalse(desk::export()['shownews']);
        set_user_preference(desk::SIMPLE, 1);
        $this->assertFalse(desk::export()['full']);
    }

    /**
     * Run a tool as the learner.
     *
     * @param string $name Tool.
     * @param array $arguments Arguments.
     * @return array Result and links.
     */
    private function run_tool(string $name, array $arguments): array {
        $userid = (int)$this->student->id;
        $this->setUser($this->student);
        $tools = agent_tools::get_available($userid, 0);
        $done = agent_tools::execute($tools, $name, $arguments, $userid, 0, new stated_facts([], []));
        return [json_decode($done['content'], true), $done['links']];
    }

    /**
     * The tools of the assistant find the same things.
     */
    public function test_tools(): void {
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $report = $this->assignment('Lab report', 4 * DAYSECS);
        $this->assignment('Lab report of the staff', 4 * DAYSECS, ['visible' => 0]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id, 'name' => 'Tuesday']);
        groups_add_member($group, $this->student);
        [$result, $links] = $this->run_tool('get_requirements', ['name' => 'the lab reports']);
        $this->assertSame(['Lab report'], array_column($result['activities'], 'name'));
        $this->assertSame('not handed in', $result['activities'][0]['state']);
        $this->assertSame([['label' => 'Lab report', 'url' => (new \moodle_url('/mod/assign/view.php', ['id' => $report->cmid]))
            ->out(false)]], $links);
        $this->assertArrayHasKey('error', $this->run_tool('get_requirements', ['name' => 'swimming'])[0]);
        $this->assertSame([], $this->run_tool('find_place', ['what' => 'activity', 'name' => 'staff'])[0]['activities']);
        $this->assertSame('Tuesday', $this->run_tool('find_place', ['what' => 'group'])[0]['groups'][0]['name']);
        $this->assertSame('Lena Müller', $this->run_tool('find_place', ['what' => 'teacher'])[0]['teachers'][0]['name']);
        $this->assertGreaterThan(0, $this->run_tool('get_whats_new', [])[0]['count']);
    }

    /**
     * Settings of an activity the question names are added to the material.
     */
    public function test_question_facts(): void {
        $this->assignment('Lab protocol 3: Dissolved oxygen', 4 * DAYSECS);
        $this->assignment('Lab protocol 2: Salinity', DAYSECS, ['visible' => 0]);
        $courses = [(int)$this->course->id];
        $find = fn(string $question): array => array_column(
            desk\question_facts::find($question, (int)$this->student->id, $courses),
            'chunktext',
            'sourcelabel'
        );
        $this->setUser($this->student);
        $found = $find('Kann ich Lab Protocol 3 in der Gruppe abgeben?');
        $this->assertSame(['Settings of Lab protocol 3: Dissolved oxygen in Moodle'], array_keys($found));
        $this->assertStringContainsString("Handed in as a group: No", reset($found));
        $this->assertStringContainsString("Your work: Not handed in", reset($found));
        $this->assertSame([], $find('What is salinity?'));
        $this->assertSame([], $find('What is a lab?'));
    }

    /**
     * Questions about a total are recognised in several languages, others are not.
     *
     * @dataProvider total_provider
     * @param string $question Question.
     * @param bool $expected Whether it asks about the total.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('total_provider')]
    public function test_asks_about_total(string $question, bool $expected): void {
        $this->assertSame($expected, desk\question_facts::asks_about_total($question));
    }

    /**
     * Questions.
     *
     * @return array[]
     */
    public static function total_provider(): array {
        return [
            ['Why is my total 64?', true],
            ['How is my grade in Harbour Ecology calculated?', true],
            ['Explain my course total', true],
            ['Warum ist meine Gesamtnote 50?', true],
            ['Wie wird meine Note berechnet?', true],
            ['Comment ma note finale est-elle obtenue ?', true],
            ['¿Cómo se calcula mi nota?', true],
            ['What do I need in the exam to get a course total of 60?', false],
            ['How do I calculate a mean?', false],
            ['Why is the sky blue?', false],
            ['What are my grades?', false],
        ];
    }

    /**
     * The desk needs no AI server, and only shows courses of the user.
     */
    public function test_fragments(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/privateai/lib.php');
        $this->assignment('Lab report', DAYSECS);
        set_config('enabled', 1, 'local_privateai');
        set_config('ollamaurl', 'http://127.0.0.1:1', 'local_privateai');
        $this->setUser($this->student);
        $this->assertStringContainsString('Lab report', local_privateai_output_fragment_desk([]));
        $this->assertStringContainsString('cannot be explained', local_privateai_output_fragment_gradecard([
            'courseid' => $this->course->id]));
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertStringNotContainsString('Lab report', local_privateai_output_fragment_desk([]));
        $this->expectException(\moodle_exception::class);
        local_privateai_output_fragment_gradecard(['courseid' => $this->course->id]);
    }

    /**
     * Names reach templates and models as plain text, so that an "&" is not shown as "&amp;amp;".
     */
    public function test_names_are_escaped_once(): void {
        global $PAGE;
        $PAGE->set_url('/');
        $gen = $this->getDataGenerator();
        $gen->create_grade_item(['courseid' => $this->course->id, 'itemname' => 'Talk & poster']);
        update_course((object)['id' => $this->course->id, 'fullname' => 'Rivers & Lakes']);
        $group = $gen->create_group(['courseid' => $this->course->id, 'name' => 'Mon & Wed']);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $this->student->id]);
        $assign = $this->assignment('Maps & charts, p < 0.05', DAYSECS);
        $this->setUser($this->student);

        $html = $PAGE->get_renderer('core')->render_from_template('local_privateai/desk', desk::export());
        $this->assertStringContainsString('Rivers &amp; Lakes', $html);
        $this->assertStringContainsString('Maps &amp; charts, p &lt; 0.05', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertStringNotContainsString('&amp;lt;', $html);

        $groups = local\desk\places::groups((int)$this->student->id, [(int)$this->course->id]);
        $this->assertSame([['name' => 'Mon & Wed', 'course' => 'Rivers & Lakes']], $groups);
        $found = local\desk\places::activities('maps charts', (int)$this->student->id, [(int)$this->course->id]);
        $this->assertSame([(int)$assign->cmid], array_map(static fn(\cm_info $cm): int => (int)$cm->id, array_values($found)));
    }

    /**
     * Titles of sources are plain text, also those that an older index holds escaped.
     */
    public function test_source_labels_are_plain(): void {
        foreach (['Rivers & Lakes', 'Rivers &amp; Lakes'] as $label) {
            $source = ['index' => 1, 'label' => $label, 'url' => 'https://example.com/'];
            $this->assertSame('Rivers & Lakes', local\passages::clean([$source])[0]['label']);
        }
        $this->assertSame('p < 0.05', helper::source_label('p &lt; 0.05'));
        $this->assertSame('Ann', helper::name('<b>Ann</b>'));
    }
}
