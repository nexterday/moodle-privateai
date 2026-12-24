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

namespace mod_aisimulator;

use mod_aisimulator\completion\custom_completion;
use mod_aisimulator\local\attempts;
use mod_aisimulator\local\criteria;
use mod_aisimulator\local\simulation;
use mod_aisimulator\local\template;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\template::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\criteria::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\simulation::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\calendar::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\completion\custom_completion::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\dates::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\hook_callbacks::class)]
/**
 * Settings, templates, calendar, completion, reset and deletion.
 *
 * @covers     \mod_aisimulator\local\template
 * @covers     \mod_aisimulator\local\criteria
 * @covers     \mod_aisimulator\local\simulation
 * @covers     \mod_aisimulator\local\calendar
 * @covers     \mod_aisimulator\completion\custom_completion
 * @covers     \mod_aisimulator\dates
 * @covers     \mod_aisimulator\hook_callbacks
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lib_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Every template is complete and can be used as it is.
     */
    public function test_templates(): void {
        $this->assertSame('own', template::clean('unknown'));
        foreach (array_keys(template::names()) as $key) {
            $template = template::get($key);
            $this->assertStringNotContainsString('[[', json_encode($template));
            $this->assertNotEmpty($template['criteria']);
            $this->assertSame($template['criteria'], criteria::clean($template['criteria']));
            $this->assertContains($template['maxturns'], simulation::TURNS);
            foreach (template::TEXTS as $name) {
                $this->assertLessThanOrEqual(simulation::MAX[$name], \core_text::strlen($template[$name]));
            }
            $simulation = $this->simulation(['template' => $key]);
            $this->assertSame($template['criteria'], $simulation->record->criteria);
            $this->assertSame($template['goals'], $simulation->record->goals);
        }
    }

    /**
     * The settings form offers the templates and refuses what cannot work.
     */
    public function test_form(): void {
        global $CFG, $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_course($this->course);
        $PAGE->set_url('/course/modedit.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->dirroot . '/mod/aisimulator/mod_form.php');
        [, , , , $data] = prepare_new_moduleinfo_data($this->course, 'aisimulator', 0);
        $form = new \mod_aisimulator_mod_form($data, 0, null, $this->course);
        $form->set_data($data);
        $html = $form->render();
        $this->assertStringNotContainsString('[[', $html);
        $this->assertStringContainsString('data-region="asim-templates"', $html);
        $this->assertStringContainsString('A friendly and thorough oral examiner', $html);

        $data = ['name' => 'Talk', 'role' => ' ', 'timeopen' => 20, 'timeclose' => 10, 'template' => 'logbook', 'maxturns' => 4,
            'critname' => ['', ' '], 'critpoints' => [10, 10], 'completionentries' => 5, 'grade' => 100, 'cmidnumber' => '',
            'availabilityconditionsjson' => '',
            'course' => $this->course->id, 'coursemodule' => 0, 'instance' => 0, 'modulename' => 'aisimulator'];
        $this->assertEqualsCanonicalizing(
            ['role', 'timeclose', 'critname[0]', 'completionentries'],
            array_keys($form->validation($data, []))
        );
        $data = ['role' => 'A baker', 'timeclose' => 0, 'critname' => ['Greeting', 'Order'], 'critpoints' => [0, 101],
            'completionentries' => 0] + $data;
        $this->assertEqualsCanonicalizing(['critpoints[0]', 'critpoints[1]'], array_keys($form->validation($data, [])));
        $data['critname'] = array_fill(0, 9, 'Greeting');
        $data['critpoints'] = array_fill(0, 9, 10);
        $this->assertSame(['critname[0]'], array_keys($form->validation($data, [])));
    }

    /**
     * Fields of the form become criteria, and unusable values are put right.
     */
    public function test_prepare(): void {
        $data = simulation::prepare((object)['template' => 'patient', 'role' => 'A baker', 'level' => 'X9', 'maxturns' => 999,
            'grademethod' => 'odd', 'critname' => ['Greeting', '', 'Order'], 'critabout' => ['Polite', '', ''],
            'critpoints' => [500, 1, 0]]);
        $this->assertSame([['title' => 'Greeting', 'description' => 'Polite', 'points' => 100],
            ['title' => 'Order', 'description' => '', 'points' => 1]], json_decode($data->criteria, true));
        $this->assertSame(['A baker', '', 100, 'highest'], [$data->role, $data->level, $data->maxturns, $data->grademethod]);
    }

    /**
     * Opening and closing times are in the calendar, and learners see them until they have handed in.
     */
    public function test_calendar(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');
        $now = time();
        $simulation = $this->simulation(['timeopen' => $now - HOURSECS, 'timeclose' => $now + HOURSECS]);
        $conditions = ['modulename' => 'aisimulator', 'instance' => $simulation->record->id];
        $this->assertSame(2, $DB->count_records('event', $conditions));
        $event = \calendar_event::load($DB->get_field('event', 'id', $conditions + ['eventtype' => 'timeclose']));
        $factory = new \core_calendar\action_factory();
        $action = fn(\stdClass $user) => mod_aisimulator_core_calendar_provide_event_action($event, $factory, (int)$user->id);
        $this->assertSame(get_string('attempt:start', 'mod_aisimulator'), $action($this->student)->get_name());
        $this->assertNull($action($this->teacher));
        $attempt = $this->attempt($simulation);
        $this->assertSame(get_string('attempt:continue', 'mod_aisimulator'), $action($this->student)->get_name());
        attempts::submit($simulation, $attempt->id);
        $this->assertNull($action($this->student));

        $dates = \core\activity_dates::get_dates_for_module($simulation->cm, (int)$this->student->id);
        $this->assertSame([$now - HOURSECS, $now + HOURSECS], array_column($dates, 'timestamp'));
        $DB->set_field('aisimulator', 'timeopen', 0);
        aisimulator_refresh_events((int)$this->course->id);
        $this->assertSame(1, $DB->count_records('event', $conditions));
    }

    /**
     * Learners complete a simulation by speaking often enough and handing in.
     */
    public function test_completion(): void {
        $simulation = $this->simulation(['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionfinish' => 1,
            'completionentries' => 2]);
        $state = function (string $rule) use ($simulation): int {
            $cm = get_fast_modinfo($this->course, $this->student->id)->get_cm($simulation->cm->id);
            return (new custom_completion($cm, (int)$this->student->id))->get_state($rule);
        };
        $this->assertSame(COMPLETION_INCOMPLETE, $state('completionfinish'));
        $attempt = $this->attempt($simulation);
        $this->assertSame(COMPLETION_INCOMPLETE, $state('completionentries'));
        $this->setUser($this->student);
        attempts::say($simulation, $attempt->id, 'Where does it hurt?');
        $this->assertSame(COMPLETION_COMPLETE, $state('completionentries'));
        attempts::submit($simulation, $attempt->id);
        $this->assertSame(COMPLETION_COMPLETE, $state('completionfinish'));
        $info = new \completion_info($this->course);
        $this->assertEquals(COMPLETION_COMPLETE, $info->get_data($simulation->cm, false, $this->student->id)->completionstate);
        $this->setAdminUser();
        attempts::delete($simulation, attempts::get($attempt->id));
        $this->assertEquals(COMPLETION_INCOMPLETE, $info->get_data($simulation->cm, false, $this->student->id)->completionstate);

        $completion = new custom_completion($simulation->cm, (int)$this->student->id);
        $this->assertSame(custom_completion::get_defined_custom_rules(), array_keys($completion->get_custom_rule_descriptions()));
        $this->assertCount(2, mod_aisimulator_get_completion_active_rule_descriptions($simulation->cm));
    }

    /**
     * A course reset removes attempts and grades and moves the dates.
     */
    public function test_reset(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $simulation = $this->simulation(['timeclose' => 2000000000]);
        $this->attempt($simulation, attempts::RELEASED);
        $this->assertSame(50.0, $this->grade($simulation));
        $status = aisimulator_reset_userdata((object)['courseid' => $this->course->id, 'reset_aisimulator' => 1,
            'timeshift' => DAYSECS]);
        $this->assertCount(2, $status);
        $this->assertSame(0, $DB->count_records(attempts::TABLE));
        $this->assertNull($this->grade($simulation));
        $this->assertEquals(2000000000 + DAYSECS, $DB->get_field('aisimulator', 'timeclose', ['id' => $simulation->record->id]));
    }

    /**
     * Nothing is left of a deleted simulation.
     */
    public function test_delete(): void {
        global $DB;
        $simulation = $this->simulation(['timeclose' => 2000000000]);
        $this->attempt($simulation, attempts::RELEASED);
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($this->course)->delete((int)$simulation->cm->id);
        } else {
            course_delete_module($simulation->cm->id);
        }
        foreach (['aisimulator', attempts::TABLE, attempts::TURNS] as $table) {
            $this->assertSame(0, $DB->count_records($table));
        }
        $this->assertFalse($DB->record_exists('event', ['modulename' => 'aisimulator']));
        $this->assertFalse($DB->record_exists('grade_items', ['itemmodule' => 'aisimulator']));
        $this->assertFalse(aisimulator_delete_instance(0));
    }

    /**
     * Administrators find the activity among the plugins that use AI, and it can be a graded activity.
     */
    public function test_registration(): void {
        $this->assertArrayHasKey('mod_aisimulator', \local_privateai\local\clients::get_overview()
            ? array_column(\local_privateai\local\clients::get_overview(), null, 'component') : []);
        $this->assertTrue(plugin_supports('mod', 'aisimulator', FEATURE_GRADE_HAS_GRADE));
        $this->assertNull(aisimulator_supports('something'));
    }
}
