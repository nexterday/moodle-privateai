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

use local_privateai\local\mock_engine;
use mod_aisimulator\local\attempts;
use mod_aisimulator\local\simulation;
use mod_aisimulator\task\assess_attempt;

/**
 * Shared helpers for mod_aisimulator tests.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait testcase_trait {
    /** @var \local_privateai\local\mock_backend Stand-in for servers. */
    protected \local_privateai\local\mock_backend $mock;

    /** @var \stdClass Course. */
    protected \stdClass $course;

    /** @var \stdClass Teacher. */
    protected \stdClass $teacher;

    /** @var \stdClass Student. */
    protected \stdClass $student;

    /**
     * Course with a teacher and a student, and Private AI with the stand-in server.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $hub = $gen->get_plugin_generator('local_privateai');
        $this->mock = $hub->setup_mock();
        $this->mock->engine = new mock_engine();
        $this->mock->engine->tasks = ['play_role', 'coach_entry', 'assess_practice'];
        $this->mock->engine->results = [
            'play_role' => static fn(array $input): array => ['text' => 'Mock answer: '
                . (end($input['turns'])['text'] ?? 'Good morning.')],
            'coach_entry' => ['text' => 'Mock answer', 'sources' => []],
        ];
        $hub->create_engine_connection();
        $this->course = $gen->create_course(['fullname' => 'Nursing', 'shortname' => 'NUR1', 'enablecompletion' => 1]);
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher', ['firstname' => 'Lena']);
        $this->student = $gen->create_and_enrol($this->course, 'student', ['firstname' => 'Aisha', 'lastname' => 'Khan']);
    }

    /**
     * Plugin generator.
     *
     * @return \mod_aisimulator_generator
     */
    protected function generator(): \mod_aisimulator_generator {
        return $this->getDataGenerator()->get_plugin_generator('mod_aisimulator');
    }

    /**
     * Create a simulation.
     *
     * @param array $data Settings.
     * @return simulation
     */
    protected function simulation(array $data = []): simulation {
        $record = $this->generator()->create_instance($data + ['course' => $this->course->id]);
        return simulation::from_instance((int)$record->id);
    }

    /**
     * Create an attempt of the student.
     *
     * @param simulation $simulation Simulation.
     * @param string $state State.
     * @param array $data Further fields.
     * @return \stdClass
     */
    protected function attempt(simulation $simulation, string $state = attempts::OPEN, array $data = []): \stdClass {
        return $this->generator()->create_attempt($data + ['aisimulator' => $simulation->record->id,
            'userid' => $this->student->id, 'state' => $state]);
    }

    /**
     * Call a web service as a user.
     *
     * @param \stdClass $user User.
     * @param string $name Function without the name of the plugin.
     * @param array $args Arguments.
     * @return array Data, or error with the code of the exception.
     */
    protected function ws(\stdClass $user, string $name, array $args): array {
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        $response = \core_external\external_api::call_external_function('mod_aisimulator_' . $name, $args);
        return $response['error'] ? ['error' => $response['exception']->errorcode] : $response['data'];
    }

    /**
     * What the engine was asked to do.
     *
     * @return array[] Inputs in their order.
     */
    protected function inputs(): array {
        return array_values(array_filter(array_column(array_filter($this->mock->engine->requests), 'input')));
    }

    /**
     * Render something and check that no text is missing.
     *
     * @param \core\output\templatable $page Page.
     * @param string $template Template.
     * @return string HTML.
     */
    protected function html(\core\output\templatable $page, string $template): string {
        global $PAGE;
        $PAGE->set_url('/mod/aisimulator/view.php');
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template("mod_aisimulator/$template", $page->export_for_template($output));
        $this->assertStringNotContainsString('[[', $html);
        return $html;
    }

    /**
     * Queued assessments.
     *
     * @return assess_attempt[]
     */
    protected function tasks(): array {
        return array_values(\core\task\manager::get_adhoc_tasks(assess_attempt::class));
    }

    /**
     * Run the only queued assessment, whatever its time.
     *
     * @return \stdClass|null Attempt.
     */
    protected function assess(): ?\stdClass {
        global $DB;
        $tasks = $this->tasks();
        $this->assertCount(1, $tasks);
        $DB->delete_records('task_adhoc', ['id' => $tasks[0]->get_id()]);
        ob_start();
        try {
            $tasks[0]->execute();
        } finally {
            ob_end_clean();
        }
        return attempts::get((int)$tasks[0]->get_custom_data()->id);
    }

    /**
     * Grade of the student in the gradebook.
     *
     * @param simulation $simulation Simulation.
     * @return float|null
     */
    protected function grade(simulation $simulation): ?float {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $grades = grade_get_grades($this->course->id, 'mod', 'aisimulator', $simulation->record->id, $this->student->id);
        $grade = $grades->items[0]->grades[$this->student->id]->grade ?? null;
        return $grade === null ? null : (float)$grade;
    }

    /**
     * Check that something is refused.
     *
     * @param string $code Error code.
     * @param callable $work What is refused.
     */
    protected function assert_refused(string $code, callable $work): void {
        try {
            $work();
        } catch (\moodle_exception $e) {
            $this->assertSame($code, $e->errorcode);
            return;
        }
        $this->fail("$code was expected.");
    }
}
