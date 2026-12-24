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

namespace local_paperexams\tests;

use local_paperexams\local\booklets;
use local_paperexams\local\exam;
use local_paperexams\local\marking;
use local_paperexams\local\pages;
use local_paperexams\local\suggestions;
use local_paperexams\task\suggest_points;
use local_privateai\local\mock_engine;

/**
 * An exam whose pages were read, with a stand-in for the engine.
 *
 * @package    local_paperexams
 * @category   test
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait suggestion_exam {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var int Teacher. */
    private int $teacher;

    /** @var int[] Learners. */
    private array $learners = [];

    /** @var mock_engine Stand-in for the engine. */
    private mock_engine $engine;

    /**
     * An exam with a rubric or marking guide, a page for each of two learners, and suggestions switched on.
     *
     * @param string $method rubric, guide or empty for one number.
     * @param array $settings Settings of the assignment.
     * @return exam
     */
    private function make_exam(string $method = 'guide', array $settings = []): exam {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $this->teacher = (int)$gen->create_and_enrol($this->course, 'editingteacher')->id;
        $this->learners = [(int)$gen->create_and_enrol($this->course)->id, (int)$gen->create_and_enrol($this->course)->id];
        $this->setUser($this->teacher);
        $assign = $gen->create_module('assign', $settings + ['course' => $this->course->id, 'grade' => 10]);
        $context = \context_module::instance($assign->cmid);
        if ($method === 'guide') {
            $gen->get_plugin_generator('gradingform_guide')->create_instance($context, 'mod_assign', 'submissions', 'G', '', [
                'Current' => ['description' => '0.3 A', 'descriptionmarkers' => 'With unit', 'maxscore' => 2]]);
        } else if ($method === 'rubric') {
            $gen->get_plugin_generator('gradingform_rubric')->create_instance($context, 'mod_assign', 'submissions', 'R', '', [
                'Way' => ['Full' => 3, 'None' => 0, 'Partly' => 1]]);
        }
        set_config('suggestions', 1, exam::COMPONENT);
        $exam = exam::open((int)$assign->cmid);
        $exam->save(1, 0, suggestions::SHOWN, 'Calculate the current.');
        booklets::prepare($exam, 0);
        foreach ([1, 2] as $number) {
            $DB->insert_record(pages::TABLE, (object)['cmid' => $exam->cm->id, 'stackid' => 0, 'position' => $number,
                'booklet' => $number, 'page' => 1, 'placed' => pages::PERSON, 'state' => pages::READ, 'content' => json_encode([
                    ['text' => 'I = 3 A', 'crossed' => true, 'doubtful' => []],
                    ['text' => 'I = 0.3 A, n<30', 'crossed' => false, 'doubtful' => []]])]);
        }
        $hub = $gen->get_plugin_generator('local_privateai');
        $mock = $hub->setup_mock();
        $this->engine = $mock->engine = new mock_engine();
        $this->engine->tasks = ['suggest_points'];
        $this->engine->results = ['suggest_points' => ['criteria' => [
            ['points' => 1.5, 'level' => 2, 'quote' => 'n<30', 'reason' => 'The unit is there.', 'doubtful' => false]]]];
        $hub->create_engine_connection();
        return $exam;
    }

    /**
     * Run what is queued.
     */
    private function run_tasks(): void {
        ob_start();
        $this->runAdhocTasks(suggest_points::class);
        ob_end_clean();
        $this->setUser($this->teacher);
    }

    /**
     * Give a learner points for the only criterion.
     *
     * @param exam $exam Exam.
     * @param int $number Number of the booklet.
     * @param array $filling What the teacher enters, score or levelid.
     */
    private function give(exam $exam, int $number, array $filling): void {
        $criterion = (int)array_key_first(suggestions::criteria($exam));
        $learner = booklets::writer_of($exam, $number);
        $form = marking::form_of($exam, $this->teacher, $exam->assign->get_user_grade($learner, true));
        $data = (object)['advancedgrading' => ['criteria' => [$criterion => $filling + ['remark' => '']]]];
        marking::save($exam, $this->teacher, $learner, $data, $form);
    }
}
