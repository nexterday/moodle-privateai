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

namespace assignfeedback_privateai;

use assignfeedback_privateai\local\criterion;
use assignfeedback_privateai\local\gate;
use local_privateai\local\mock_backend;
use local_privateai\local\mock_engine;

/**
 * Assignments and submissions for the tests.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait testcase_trait {
    /**
     * Switch Private AI on with a stand-in server and a stand-in engine, which drafts feedback and grading forms in one step.
     *
     * @return mock_backend
     */
    protected function mock(): mock_backend {
        $generator = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $mock = $generator->setup_mock();
        $mock->engine = new mock_engine();
        $mock->engine->tasks = ['draft_feedback', 'draft_grading_form', 'give_hints', 'word_notes'];
        $mock->engine->results = ['draft_feedback' => self::feedback(), 'draft_grading_form' => ['criteria' => [], 'missing' => 0],
            'give_hints' => ['gaps' => true, 'hints' => [['hint' => 'Mock hint', 'quote' => 'rivers move sand']], 'left_out' => 0],
            'word_notes' => ['missing' => [],
                'sentences' => [['note' => 'good', 'text' => 'Your work is good.', 'check' => false]]]];
        $generator->create_engine_connection();
        return $mock;
    }

    /**
     * Replace the connected engine by one from before notes could be put into sentences.
     *
     * @param mock_backend $mock Stand-in server.
     */
    protected function connect_older_engine(mock_backend $mock): void {
        global $DB;
        $DB->delete_records('local_privateai_conns', ['kind' => 'engine']);
        \local_privateai\local\engine::reset();
        $mock->engine->tasks = ['draft_feedback'];
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->create_engine_connection();
    }

    /**
     * Feedback as the engine drafts it.
     *
     * @param array $changes Other values.
     * @return array
     */
    protected static function feedback(array $changes = []): array {
        return $changes + ['feedback' => 'Mock feedback', 'quote' => '', 'level' => 1, 'points' => 1];
    }

    /**
     * A course with a teacher, a learner and an assignment that offers drafts. The teacher is logged in afterwards.
     *
     * @param array $params Settings of the assignment.
     * @param string $method rubric, guide or empty for simple grading.
     * @return array Assignment, teacher, learner.
     */
    protected function assignment(array $params = [], string $method = ''): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $learner = $generator->create_and_enrol($course, 'student', ['firstname' => 'Quentin', 'lastname' => 'Zauber']);
        $this->setUser($teacher);
        $module = $generator->create_module('assign', $params + ['course' => $course->id, 'name' => 'Rivers',
            'intro' => 'Explain how rivers shape a valley.', 'submissiondrafts' => 0,
            'assignsubmission_onlinetext_enabled' => 1,
            'assignsubmission_file_enabled' => 1, 'assignsubmission_file_maxfiles' => 3,
            'assignsubmission_file_maxsizebytes' => 100000, 'assignfeedback_comments_enabled' => 1,
            'assignfeedback_privateai_enabled' => 1]);
        if ($method === criterion::RUBRIC) {
            $generator->get_plugin_generator('gradingform_rubric')->create_instance(
                \context_module::instance($module->cmid),
                'mod_assign',
                'submissions',
                'Rubric',
                '',
                ['Use of sources' => ['Three fitting sources' => 2, 'No sources' => 0, 'One source' => 1],
                    'Clear language' => ['Hard to follow' => 0, 'Easy to follow' => 3]]
            );
        } else if ($method === criterion::GUIDE) {
            $generator->get_plugin_generator('gradingform_guide')->create_instance(
                \context_module::instance($module->cmid),
                'mod_assign',
                'submissions',
                'Guide',
                '',
                ['Reasoning' => ['description' => 'Give reasons.', 'descriptionmarkers' => 'One point for each reason.',
                    'maxscore' => 8]]
            );
        }
        return [gate::assign((int)$module->cmid), $teacher, $learner];
    }

    /**
     * Hand in a text. The user who was logged in stays logged in.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $learner Learner.
     * @param string $text Text.
     * @return \stdClass Submission.
     */
    protected function submit(
        \assign $assign,
        \stdClass $learner,
        string $text = 'As Miller shows, rivers move sand and stones.'
    ): \stdClass {
        global $USER;
        $before = $USER;
        $this->setUser($learner);
        $notices = [];
        $assign->save_submission((object)['userid' => $learner->id, 'files_filemanager' => file_get_unused_draft_itemid(),
            'onlinetext_editor' => ['itemid' => file_get_unused_draft_itemid(), 'text' => '<p>' . s($text) . '</p>',
            'format' => FORMAT_HTML]], $notices);
        $this->setUser($before);
        return gate::submission($assign, (int)$learner->id);
    }

    /**
     * What the engine was asked to do last.
     *
     * @param mock_backend $mock Stand-in server.
     * @return array Input of the task.
     */
    protected static function input(mock_backend $mock): array {
        $inputs = array_filter(array_column(array_filter($mock->engine->requests), 'input'));
        return end($inputs);
    }

    /**
     * Run background work of the plugin once, as the user it is queued for, like cron does.
     *
     * @param string $class Class of the tasks.
     */
    protected function run_tasks(string $class = task\draft_submission::class): void {
        global $DB, $USER;
        $user = $USER;
        foreach (\core\task\manager::get_adhoc_tasks($class) as $task) {
            if ($task->get_userid()) {
                $this->setUser($task->get_userid());
            }
            $task->execute();
            $DB->delete_records('task_adhoc', ['id' => $task->get_id()]);
        }
        $this->setUser($user);
    }
}
