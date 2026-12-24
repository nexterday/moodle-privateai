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

namespace qbank_privateai;

use local_privateai\local\mock_backend;
use local_privateai\local\mock_engine;
use qbank_privateai\local\jobs;

/**
 * Quizzes, questions and jobs for the tests.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait testcase_trait {
    /**
     * Switch Private AI on with a stand-in server and a stand-in engine, which writes and checks questions in one step.
     *
     * @return mock_backend
     */
    protected function mock(): mock_backend {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $mock = $generator->setup_mock();
        $mock->engine = new mock_engine();
        $mock->engine->tasks = ['write_questions', 'check_questions'];
        $mock->engine->results = [
            'write_questions' => static fn(array $input): array => self::written($input),
            'check_questions' => ['levels' => [], 'findings' => [], 'complete' => true, 'part' => 1, 'parts' => 1],
        ];
        $generator->create_engine_connection();
        return $mock;
    }

    /**
     * A course with a page about rivers and a quiz, whose question bank exists in all versions of Moodle.
     *
     * The teacher is logged in afterwards.
     *
     * @return array Context of the quiz, teacher, page and category.
     */
    protected function bank(): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['fullname' => 'Geography']);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $page = $generator->create_module('page', ['course' => $course->id, 'name' => 'Rivers',
            'content' => 'Rivers carry sand and stones to the sea.']);
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'name' => 'Exam', 'grade' => 10]);
        $context = \context_module::instance($quiz->cmid);
        $category = $this->questions()->create_question_category(['contextid' => $context->id, 'name' => 'Water']);
        return [$context, $teacher, $page, $category];
    }

    /**
     * Generator of questions.
     *
     * @return \core_question_generator
     */
    protected function questions(): \core_question_generator {
        return $this->getDataGenerator()->get_plugin_generator('core_question');
    }

    /**
     * Add a question to a quiz.
     *
     * @param \context_module $context Quiz.
     * @param \stdClass $category Category.
     * @param string $type Question type.
     * @param array $data Fields of the question.
     * @param string[] $tags Tags.
     * @return int Question.
     */
    protected function add_question(
        \context_module $context,
        \stdClass $category,
        string $type,
        array $data,
        array $tags = []
    ): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $question = $this->questions()->create_question($type, null, $data + ['category' => $category->id]);
        if ($tags) {
            \core_tag_tag::set_item_tags('core_question', 'question', $question->id, $context, $tags);
        }
        $cm = get_coursemodule_from_id('quiz', $context->instanceid);
        quiz_add_quiz_question($question->id, $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST));
        return (int)$question->id;
    }

    /**
     * Ask for questions.
     *
     * @param \context $context Question bank.
     * @param \stdClass $user Teacher.
     * @param array $params What differs from two multiple choice questions about the topic.
     * @return \stdClass Job.
     */
    protected function write_job(\context $context, \stdClass $user, array $params = []): \stdClass {
        return jobs::get(jobs::start(jobs::WRITE, $context, (int)$user->id, $params + ['cmids' => [], 'topic' => '',
            'counts' => ['multichoice' => 2], 'levels' => ['remember', 'apply'], 'category' => '']));
    }

    /**
     * What the engine answers when it writes questions: a portion for each kind.
     *
     * @param array $input Input of the task.
     * @return array
     */
    protected static function written(array $input): array {
        $order = $input['questions'][$input['portion'] - 1];
        $questions = [];
        for ($i = 1; $i <= $order['count']; $i++) {
            $questions[] = self::sample($order['kind'], ['question' => "Mock question $i", 'level' => $input['levels'][0]]);
        }
        return ['questions' => $questions, 'missing' => 0, 'portion' => $input['portion'],
            'portions' => count($input['questions'])];
    }

    /**
     * A question as the engine writes it.
     *
     * @param string $kind Question type.
     * @param array $changes Other values.
     * @return array
     */
    protected static function sample(string $kind, array $changes = []): array {
        $wrong = static fn(int $number): array => ['text' => "Mock wrong$number", 'why' => "Mock mistake$number"];
        $pair = static fn(int $number): array => ['item' => "Mock item$number", 'match' => "Mock match$number"];
        return $changes + ['kind' => $kind, 'level' => 'remember', 'source' => 1, 'question' => 'Mock question',
            'explanation' => 'Mock explanation'] + match ($kind) {
                'multichoice' => ['answer' => 'Mock answer', 'wrong' => [$wrong(1), $wrong(2), $wrong(3)]],
                'truefalse' => ['correct' => true],
                'match' => ['pairs' => [$pair(1), $pair(2), $pair(3)]],
                'shortanswer' => ['answer' => 'Mock answer', 'alternatives' => ['Mock other']],
                'essay' => ['points' => ['Mock point']],
            };
    }

    /**
     * Run the background work once.
     */
    protected function run_tasks(): void {
        global $DB;
        foreach (\core\task\manager::get_adhoc_tasks(task\run_job::class) as $task) {
            $task->execute();
            $DB->delete_records('task_adhoc', ['id' => $task->get_id()]);
        }
    }

    /**
     * What the engine was asked to do.
     *
     * @param mock_backend $mock Stand-in server.
     * @return array[] Inputs in their order.
     */
    protected static function inputs(mock_backend $mock): array {
        return array_values(array_filter(array_column(array_filter($mock->engine->requests), 'input')));
    }
}
