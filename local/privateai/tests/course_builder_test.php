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

namespace local_privateai;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');
require_once(__DIR__ . '/fixtures/testcase_trait.php');

use local_privateai\local\connections;
use local_privateai\local\context_settings;
use local_privateai\local\course_builder;
use local_privateai\local\course_plan;
use local_privateai\local\course_plan_page;
use local_privateai\local\course_planner;
use local_privateai\local\engine;
use local_privateai\local\mock_engine;

#[\PHPUnit\Framework\Attributes\CoversClass(course_plan::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(course_plan_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(course_planner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(course_builder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\save_course_plan::class)]
/**
 * Course builder: from a syllabus to hidden sections.
 *
 * @covers     \local_privateai\local\course_plan
 * @covers     \local_privateai\local\course_plan_page
 * @covers     \local_privateai\local\course_planner
 * @covers     \local_privateai\local\course_builder
 * @covers     \local_privateai\external\save_course_plan
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_builder_test extends \advanced_testcase {
    use testcase_trait;

    /** @var array Results of the engine: two sections and their activities. */
    private const ANSWERS = [
        ['sections' => [['title' => 'Water', 'summary' => 'Where rain comes from.'], ['title' => '', 'summary' => 'No title.'],
            ['title' => 'Wind', 'summary' => 'Why air moves.']]],
        ['activities' => [
            ['kind' => 'page', 'title' => 'The water cycle', 'description' => 'Read <this> first.', 'points' => ['Vapour', 'Rain']],
            ['kind' => 'lesson', 'title' => 'Step by step', 'description' => 'Work through it.', 'points' => ['Look', 'Measure']],
            ['kind' => 'quiz', 'title' => 'Check', 'description' => 'Test yourself.', 'points' => ['Clouds']],
        ]],
        ['activities' => [
            ['kind' => 'assignment', 'title' => 'Wind diary', 'description' => 'Keep a diary.', 'points' => ['Five days']],
            ['kind' => 'forum', 'title' => 'Storms', 'description' => 'Discuss.', 'points' => ['Which was the worst?']],
            ['kind' => 'wiki', 'title' => 'Unknown type', 'description' => '', 'points' => 'none'],
            ['kind' => 'page', 'title' => ' ', 'description' => 'No title.', 'points' => []],
        ]],
    ];

    /** @var mock_engine Stand-in for the engine. */
    private mock_engine $engine;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \context_course Its context. */
    private \context_course $context;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Student. */
    private \stdClass $student;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        $mock->engine = $this->engine = new mock_engine();
        $this->engine->tasks = ['read_syllabus', 'plan_sections', 'plan_activities'];
        $this->engine->results = ['read_syllabus' => static fn(array $input): array => ['text' => $input['text'], 'parts' => 1,
            'cut' => false]];
        $this->answer(self::ANSWERS);
        $this->pai()->create_engine_connection();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['numsections' => 1]);
        $this->context = \context_course::instance($this->course->id);
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $this->student = $gen->create_and_enrol($this->course, 'student');
        $this->setUser($this->teacher);
    }

    /**
     * What the engine finds: first the sections, then the activities of each section.
     *
     * @param array[] $results Results.
     */
    private function answer(array $results): void {
        $this->engine->results['plan_sections'] = array_shift($results);
        $this->engine->results['plan_activities'] = static fn(array $input): array => $results[$input['section']] ?? [];
    }

    /**
     * Inputs of a task so far.
     *
     * @param string $key A key only this task gets.
     * @return array[]
     */
    private function inputs(string $key): array {
        $inputs = array_column($this->engine->requests, 'input');
        return array_values(array_filter($inputs, static fn(array $input): bool => isset($input[$key])));
    }

    /**
     * Run the waiting jobs.
     */
    private function work(): void {
        ob_start();
        try {
            $this->runAdhocTasks(task\batch_worker::class);
        } finally {
            ob_end_clean();
            // The task runner leaves another user behind.
            $this->setUser($this->teacher);
        }
    }

    /**
     * A plan the teacher can change.
     *
     * @return \stdClass
     */
    private function plan(): \stdClass {
        $id = course_plan::start($this->context, 'Weather', 'Week 1: water. Week 2: wind.', 'Two weeks');
        $this->work();
        return course_plan::find($id);
    }

    /**
     * A syllabus becomes a plan with usable sections and activities only.
     */
    public function test_plan(): void {
        $plan = $this->plan();
        $this->assertSame(course_plan::REVIEW, $plan->status);
        $this->assertSame(['Water', 'Wind'], array_column($plan->data['sections'], 'title'));
        $this->assertSame(['page', 'lesson', 'quiz'], array_column($plan->data['sections'][0]['cards'], 'type'));
        $this->assertSame(['assign', 'forum', 'page'], array_column($plan->data['sections'][1]['cards'], 'type'));
        $this->assertArrayNotHasKey('material', $plan->data);
        $inputs = $this->inputs('kinds');
        $this->assertSame([0, 1], array_column($inputs, 'section'));
        $this->assertSame(['Week 1: water. Week 2: wind.', 'Two weeks', 6], [$inputs[1]['syllabus'], $inputs[1]['wishes'],
            $inputs[1]['most']]);
        $this->assertSame([['title' => 'Water', 'summary' => 'Where rain comes from.'], ['title' => 'Wind',
            'summary' => 'Why air moves.']], $inputs[1]['sections']);
        // Flashcards are offered only where their content type is installed.
        $this->assertSame(['page', 'lesson', 'assignment', 'quiz', 'forum'], $inputs[0]['kinds']);

        $data = course_plan_page::export($plan, $this->course);
        $this->assertCount(2, $data['board']['sections']);
        $this->assertSame('', $data['progress']);
        $this->assertTrue(course_plan_page::export_list((int)$this->course->id)['plans'][0]['isready']);
    }

    /**
     * A long syllabus in a file is read in parts, and a file without text is named.
     */
    public function test_long_file(): void {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        $record = ['contextid' => \context_user::instance($USER->id)->id, 'component' => 'user', 'filearea' => 'draft',
            'itemid' => $draftid, 'filepath' => '/'];
        $fs = get_file_storage();
        $fs->create_file_from_string($record + ['filename' => 'long.txt'], str_repeat("Water and wind.\n", 1000));
        $fs->create_file_from_string($record + ['filename' => 'scan.pdf'], '%PDF-1.4');
        $this->engine->results['read_syllabus'] = static fn(array $input): array => ['text' => "Notes {$input['part']}",
            'parts' => 2, 'cut' => true];
        $id = course_plan::start($this->context, 'Long', '', '', $draftid);
        $this->work();
        $plan = course_plan::find($id);
        $this->assertSame(course_plan::REVIEW, $plan->status);
        $this->assertSame(['scan.pdf'], $plan->data['unread']);
        $this->assertTrue($plan->data['cut']);
        $this->assertSame([1, 2], array_column($this->inputs('part'), 'part'));
        $this->assertSame("Notes 1\n\nNotes 2", $this->inputs('kinds')[0]['syllabus']);

        course_plan::delete($plan);
        $this->assertSame([], $fs->get_area_files($this->context->id, 'local_privateai', course_plan::AREA));
    }

    /**
     * A job that fails goes on where it stopped, and a plan that cannot be made says why.
     */
    public function test_failure_and_retry(): void {
        $id = course_plan::start($this->context, 'Weather', 'Water and wind.');
        $plan = course_plan::find($id);
        $this->assertNull(course_plan::failure($plan));
        $this->assertSame(get_string('builder:reading', 'local_privateai'), course_planner::progress($plan));
        $plan->data = ['material' => 'Water', 'sections' => [['title' => 'Water', 'summary' => '', 'cards' => []],
            ['title' => 'Wind', 'summary' => '']]];
        course_plan::store($id, $plan->data);
        $this->assertStringContainsString('1 of 2', course_planner::progress($plan));
        $this->work();
        $this->assertSame([1], array_column($this->inputs('kinds'), 'section'));
        $this->assertSame([], $this->inputs('part'));
        $this->assertCount(3, course_plan::find($id)->data['sections'][1]['cards']);

        // Sections without a title are no plan, and without an engine the job says what is missing.
        $id = course_plan::start($this->context, 'Vague', 'Water.');
        $job = (object)['payload' => ['planid' => $id], 'userid' => $this->teacher->id];
        $this->engine->results['plan_sections'] = ['sections' => [['title' => '']]];
        foreach (['error:structured', 'error:noengine'] as $expected) {
            try {
                course_planner::work($job);
                $this->fail('A plan without sections was made.');
            } catch (\moodle_exception $e) {
                $this->assertSame($expected, $e->errorcode);
            }
            connections::delete(engine::connection()?->id ?? 0);
            engine::reset();
        }

        $id = course_plan::start($this->context, 'Empty', '');
        for ($i = 0; $i < 3; $i++) {
            try {
                course_planner::work((object)['payload' => ['planid' => $id], 'userid' => $this->teacher->id]);
                $this->fail('A plan without text was made.');
            } catch (\moodle_exception $e) {
                $this->assertSame('builder:notext', $e->errorcode);
            }
        }
        $jobid = course_plan::find($id)->jobid;
        global $DB;
        $DB->update_record('local_privateai_jobs', (object)['id' => $jobid, 'status' => api::JOB_FAILED, 'error' => 'No text']);
        $this->assertSame('No text', course_plan::failure(course_plan::find($id)));
        $DB->delete_records('local_privateai_jobs', ['id' => $jobid]);
        $this->assertSame(get_string('builder:failed', 'local_privateai'), course_plan::failure(course_plan::find($id)));
    }

    /**
     * Changes are stored once per version, cleaned, and only for the owner.
     */
    public function test_save(): void {
        $plan = $this->plan();
        $card = ['type' => 'forum', 'title' => "Talk\nabout it", 'description' => 'Say hello.', 'points' => ['', 'One']];
        $args = ['planid' => $plan->id, 'version' => $plan->version, 'name' => 'Storms', 'sections' => [
            ['title' => 'New', 'summary' => 'Sum', 'cards' => [$card]], ['title' => '', 'summary' => '', 'cards' => []]]];
        $response = $this->ws('local_privateai_save_course_plan', $args);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertSame($plan->version + 1, $response['data']['version']);
        $saved = course_plan::find($plan->id);
        $this->assertSame('Storms', $saved->name);
        $this->assertCount(2, $saved->data['sections']);
        $expected = ['title' => 'Talk about it', 'points' => ['One']] + $card;
        ksort($expected);
        $actual = $saved->data['sections'][0]['cards'][0];
        ksort($actual);
        $this->assertSame($expected, $actual);

        // The version is old now, a plan needs a section, and others have no access.
        $this->assertSame('builder:changed', $this->ws('local_privateai_save_course_plan', $args)['exception']->errorcode);
        $args = ['version' => $saved->version, 'sections' => []] + $args;
        $this->assertSame('builder:lastsection', $this->ws('local_privateai_save_course_plan', $args)['exception']->errorcode);
        $this->setAdminUser();
        $this->assertSame('builder:noplan', $this->ws('local_privateai_save_course_plan', $args)['exception']->errorcode);
    }

    /**
     * A plan has limits.
     */
    public function test_limits(): void {
        $card = ['type' => 'page', 'title' => str_repeat('a', 500), 'points' => array_fill(0, 50, 'x')];
        $sections = course_plan::clean_sections(array_fill(0, 30, ['title' => 'S', 'cards' => array_fill(0, 7, $card)]));
        $this->assertCount(course_plan::MAX_SECTIONS, $sections);
        $this->assertSame(course_plan::MAX_CARDS, array_sum(array_map(fn(array $s): int => count($s['cards']), $sections)));
        $this->assertSame(course_plan::MAX['title'], strlen($sections[0]['cards'][0]['title']));
        $this->assertCount(course_plan::MAX_POINTS, $sections[0]['cards'][0]['points']);
        $this->assertSame([], course_plan::clean_sections('nonsense'));
    }

    /**
     * A plan becomes hidden sections with real activities, and learners see them once a section is shown.
     */
    public function test_build(): void {
        global $DB;
        $plan = $this->plan();
        $sink = $this->redirectEvents();
        $this->assertSame(['sections' => 2, 'activities' => 6], course_builder::build($plan->id));
        $built = array_filter($sink->get_events(), fn($event): bool => $event instanceof event\course_built);
        $this->assertCount(1, $built);
        $this->assertNull(course_plan::find($plan->id));

        $modinfo = get_fast_modinfo($this->course);
        $names = fn(int $section): array => array_map(
            fn(int $cmid): string => $modinfo->get_cm($cmid)->modname . ' ' . $modinfo->get_cm($cmid)->name,
            array_map('intval', $modinfo->sections[$section])
        );
        $this->assertSame('Water', $modinfo->get_section_info(2)->name);
        $this->assertEquals(0, $modinfo->get_section_info(2)->visible);
        $this->assertSame(['page The water cycle', 'lesson Step by step', 'quiz Check'], $names(2));
        $this->assertSame(['assign Wind diary', 'forum Storms', 'page Unknown type'], $names(3));

        $page = $DB->get_record('page', ['name' => 'The water cycle']);
        $this->assertStringContainsString('Read &lt;this&gt; first.', $page->content);
        $this->assertStringContainsString('<li>Vapour</li>', $page->content);
        $lesson = $DB->get_record('lesson', ['name' => 'Step by step']);
        $stored = fn(string $table, string $field): array => $DB->get_fieldset_select(
            $table,
            $field,
            'lessonid = ? ORDER BY id',
            [$lesson->id]
        );
        $this->assertSame(['Look', 'Measure'], $stored('lesson_pages', 'title'));
        $this->assertEquals([-1, -9], $stored('lesson_answers', 'jumpto'));
        $this->assertStringContainsString('Five days', $DB->get_field('assign', 'intro', ['name' => 'Wind diary']));

        $visible = fn(): array => array_filter(
            get_fast_modinfo($this->course, $this->student->id)->get_cms(),
            fn(\cm_info $cm): bool => $cm->uservisible
        );
        $this->assertCount(0, $visible());
        course_update_section($this->course, $DB->get_record('course_sections', ['course' => $this->course->id, 'section' => 2]), [
            'visible' => 1]);
        $this->assertCount(3, $visible());
    }

    /**
     * When something goes wrong, the course stays as it was and the plan is kept.
     */
    public function test_build_fails_completely(): void {
        global $DB;
        $this->preventResetByRollback();
        $plan = $this->plan();
        $sections = $DB->count_records('course_sections', ['course' => $this->course->id]);
        $data = $plan->data;
        // A second section that cannot be read stops the work after the first one was added.
        $data['sections'][1]['cards'][0]['points'] = 'broken';
        course_plan::store($plan->id, $data, course_plan::REVIEW);
        try {
            course_builder::build($plan->id);
            $this->fail('A broken plan was built.');
        } catch (\TypeError $e) {
            $this->assertSame($sections, $DB->count_records('course_sections', ['course' => $this->course->id]));
        }
        $this->assertSame(0, $DB->count_records('course_modules', ['course' => $this->course->id]));
        $this->assertNotNull(course_plan::find($plan->id));
    }

    /**
     * Flashcards become an H5P package for the installed content type.
     */
    public function test_flashcards(): void {
        global $DB;
        $DB->insert_record('h5p_libraries', (object)['machinename' => 'H5P.Dialogcards', 'title' => 'Dialog Cards',
            'majorversion' => 1, 'minorversion' => 9, 'patchversion' => 1, 'runnable' => 1, 'enabled' => 1, 'semantics' => '']);
        $this->assertContains('h5pactivity', course_builder::types($this->course, (int)$this->teacher->id));
        $plan = $this->plan();
        $card = ['type' => 'h5pactivity', 'title' => 'Terms', 'description' => 'Learn them.',
            'points' => ['Dew: water <b>', 'Fog']];
        course_plan::save($plan->id, $plan->version, 'Terms', [['title' => 'Terms', 'summary' => '', 'cards' => [$card]]]);
        course_builder::build($plan->id);
        $cms = get_fast_modinfo($this->course)->get_instances_of('h5pactivity');
        $files = get_file_storage()->get_area_files(reset($cms)->context->id, 'mod_h5pactivity', 'package', 0, 'id', false);
        $zip = new \ZipArchive();
        $zip->open(reset($files)->copy_content_to_temp());
        $about = json_decode($zip->getFromName('h5p.json'), true);
        $this->assertSame(9, $about['preloadedDependencies'][0]['minorVersion']);
        $dialogs = json_decode($zip->getFromName('content/content.json'), true)['dialogs'];
        $this->assertStringContainsString('Dew', $dialogs[0]['text']);
        $this->assertStringContainsString('water &lt;b&gt;', $dialogs[0]['answer']);
        $this->assertSame('', $dialogs[1]['answer']);
    }

    /**
     * Learners cannot plan, nor can teachers who may not change the course or where teacher tools are off.
     */
    public function test_access(): void {
        $this->assertTrue(course_plan::is_available($this->context));
        $this->assertFalse(course_plan::is_available($this->context, (int)$this->student->id));
        $plan = $this->plan();
        context_settings::save_overrides($this->context, ['feature_teachertools' => 0]);
        $this->assertFalse(course_plan::is_available($this->context));
        $this->assertSame('error:featureoff', $this->ws('local_privateai_save_course_plan', ['planid' => $plan->id,
            'version' => 1, 'name' => '', 'sections' => []])['exception']->errorcode);
        context_settings::save_overrides($this->context, ['feature_teachertools' => null]);
        assign_capability('moodle/course:manageactivities', CAP_PROHIBIT, $this->teacherrole(), $this->context->id, true);
        $this->assertFalse(course_plan::is_available($this->context));
    }

    /**
     * Role of the teacher.
     *
     * @return int
     */
    private function teacherrole(): int {
        global $DB;
        return (int)$DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
    }

    /**
     * Plans go away with the person, the course, or after a long time without changes.
     */
    public function test_removal(): void {
        global $DB;
        // Our observers wait for the end of a transaction, and databases with rollback put one around each test.
        $this->preventResetByRollback();
        $old = $this->plan();
        $DB->set_field(course_plan::TABLE, 'timemodified', time() - 91 * DAYSECS, ['id' => $old->id]);
        $new = $this->plan();
        $this->assertSame(1, course_plan::cleanup());
        $this->assertNotNull(course_plan::find($new->id));
        $this->setAdminUser();
        delete_user($this->teacher);
        $this->assertNull(course_plan::find($new->id));

        $id = course_plan::start($this->context, 'Admin', 'Text');
        delete_course($this->course, false);
        $this->assertNull(course_plan::find($id));
    }
}
