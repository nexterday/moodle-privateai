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

namespace local_aivideo;

use local_aivideo\local\jobs;
use local_aivideo\local\pipelines;
use local_aivideo\task\process_job;
use local_privateai\local\mock_backend;
use local_privateai\local\mock_engine;

/**
 * Shared helpers for local_aivideo tests.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait testcase_trait {
    /**
     * Private AI with the stand-in server, and a pipeline that follows a script for transcripts.
     *
     * @return scripted_pipeline
     */
    protected function scripted_pipeline(): scripted_pipeline {
        require_once(__DIR__ . '/scripted_pipeline.php');
        $this->resetAfterTest();
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $pipeline = new scripted_pipeline();
        pipelines::replace('transcribe', $pipeline);
        return $pipeline;
    }

    /** @var array[] What the engine was asked to do: name of the task and input. */
    protected array $asked = [];

    /**
     * Connect the stand-in engine. It answers every task of this plugin, and does not need a clever model.
     *
     * @param mock_backend $mock Stand-in for servers.
     */
    protected function connect_engine(mock_backend $mock): void {
        $mock->engine = new mock_engine();
        $last = static fn(array $input): string => end($input['turns'])['text'] ?? 'Begin the conversation';
        $results = [
            'take_notes' => ['text' => 'Mock notes'],
            'plan_video' => static fn(array $input): array => ['title' => 'Mock title', 'scenes' => array_fill(
                0,
                max(3, 2 * $input['minutes']),
                ['title' => 'Mock scene', 'goal' => 'Mock goal', 'type' => 'slide', 'image' => '']
            )],
            'write_scenes' => static fn(array $input): array => ['scenes' => array_map(
                static fn(array $scene): array => $scene + ['narration' => 'Mock narration', 'points' => ['Mock'], 'visual' => ''],
                array_slice($input['outline'], $input['written'], $input['count'])
            )],
            'plan_drawing' => ['drawing' => ['kind' => 'flow', 'items' => [['label' => 'Sea', 'text' => '', 'value' => 0],
                ['label' => 'Cloud', 'text' => '', 'value' => 0]], 'points' => [], 'xlabel' => '', 'ylabel' => '']],
            'describe_clip' => ['text' => 'Mock clip'],
            'describe_picture' => ['text' => 'Mock picture'],
            'find_chapters' => static fn(array $input): array => ['next' => $input['first'] + count($input['sentences']),
                'chapters' => [['sentence' => $input['first'], 'title' => 'Mock title', 'question' => 'Mock question']]],
            'language_partner' => static fn(array $input): array => ['text' => 'Mock answer: ' . $last($input)],
            'language_feedback' => ['praise' => 'Mock praise', 'corrections' => [], 'next' => 'Mock step'],
        ];
        foreach ($results as $task => $result) {
            $this->answer($mock, $task, $result);
        }
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->create_engine_connection();
    }

    /**
     * Decide what the engine answers.
     *
     * @param mock_backend $mock Stand-in for servers.
     * @param string $task Name of the task.
     * @param array|\Closure $result Result, or a function that gets the input.
     */
    protected function answer(mock_backend $mock, string $task, array|\Closure $result): void {
        $mock->engine->tasks[$task] = $task;
        $mock->engine->results[$task] = function (array $input) use ($task, $result): array {
            $this->asked[] = [$task, $input];
            return $result instanceof \Closure ? $result($input) : $result;
        };
    }

    /**
     * Have the engine say that the model gave no usable answer.
     *
     * @param mock_backend $mock Stand-in for servers.
     * @param string $task Name of the task.
     */
    protected function refuse(mock_backend $mock, string $task): void {
        $this->answer($mock, $task, static fn(): array => throw new \moodle_exception('error:structured', 'local_privateai'));
    }

    /**
     * What the engine got for a task.
     *
     * @param string $task Name of the task.
     * @return array[] Inputs in their order.
     */
    protected function inputs(string $task): array {
        return array_column(array_filter($this->asked, static fn(array $asked): bool => $asked[0] === $task), 1);
    }

    /**
     * Take the engine away.
     */
    protected function disconnect_engine(): void {
        \local_privateai\local\connections::delete(\local_privateai\local\engine::connection()->id);
        \local_privateai\local\engine::reset();
    }

    /**
     * Forget the scripted pipeline.
     */
    protected function tearDown(): void {
        pipelines::reset();
        parent::tearDown();
    }

    /**
     * Plugin generator.
     *
     * @return \local_aivideo_generator
     */
    protected function generator(): \local_aivideo_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_aivideo');
    }

    /**
     * Course with a page, a teacher and a student.
     *
     * @return array [course, page context, teacher, student]
     */
    protected function course(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Meteorology', 'shortname' => 'MET1']);
        $page = $gen->create_module('page', ['course' => $course->id, 'name' => 'The water cycle']);
        return [$course, \context_module::instance($page->cmid), $gen->create_and_enrol($course, 'editingteacher'),
            $gen->create_and_enrol($course, 'student')];
    }

    /**
     * A file activity with a recording.
     *
     * @param \stdClass $course Course.
     * @param string $filename File name.
     * @param array $data Further fields of the activity.
     * @return array [module context, stored_file]
     */
    protected function recording(\stdClass $course, string $filename = 'Lecture 3.mp4', array $data = []): array {
        global $USER;
        $before = $USER;
        $this->setAdminUser();
        $module = $this->getDataGenerator()->create_module('resource', $data + ['course' => $course->id,
            'name' => 'Lecture', 'defaultfilename' => $filename]);
        $this->setUser($before);
        $context = \context_module::instance($module->cmid);
        $file = get_file_storage()->get_file($context->id, 'mod_resource', 'content', 0, '/', $filename);
        return [$context, $file];
    }

    /**
     * Queued tasks of jobs.
     *
     * @return process_job[]
     */
    protected function tasks(): array {
        return array_values(\core\task\manager::get_adhoc_tasks(process_job::class));
    }

    /**
     * Run the only queued task, whatever its time, and return its job.
     *
     * @return \stdClass|null
     */
    protected function run_task(): ?\stdClass {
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
        return jobs::get($tasks[0]->get_custom_data()->jobid);
    }
}
