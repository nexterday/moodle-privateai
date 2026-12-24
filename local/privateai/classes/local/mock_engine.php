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

namespace local_privateai\local;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\ResponseInterface;

/**
 * Offline stand-in for the Private AI Engine, for automated tests of the hub and of plugins that use its tasks.
 *
 * It follows the interface but knows nothing about the work itself: every task asks the model as often as $steps says and ends
 * with the result a test has set. Behat sets results in the setting behatengine, as JSON by name of the task.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mock_engine {
    /** @var string[] Tasks this engine offers. */
    public array $tasks = ['demo'];

    /** @var int Questions to the model before there is a result. */
    public int $steps = 1;

    /** @var array Results by name of the task, or functions that get the input. Other tasks return what the model wrote. */
    public array $results = ['demo' => ['title' => 'Mock title', 'words' => ['water', 'turbine'], 'checked' => true,
        'complete' => true]];

    /** @var array Changes to a question, to find out what the hub refuses. */
    public array $ask = [];

    /** @var array|null Part "tuning" of the status, or null for an engine that trains no models. */
    public ?array $tuning = null;

    /** @var array[] States of trainings by id. A new training gets the state "queued". */
    public array $trainings = [];

    /** @var string Code with which a new training is refused, empty for none. */
    public string $refusal = '';

    /** @var array[] Bodies received, for assertions. */
    public array $requests = [];

    /**
     * Constructor.
     */
    public function __construct() {
        $results = json_decode((string)get_config('local_privateai', 'behatengine'), true) ?: [];
        $this->tuning = json_decode((string)get_config('local_privateai', 'behattuning'), true) ?: null;
        $this->results = $results + $this->results;
        $this->tasks = array_values(array_unique(array_merge($this->tasks, array_keys($results))));
    }

    /**
     * Handle a request.
     *
     * @param string $method HTTP method.
     * @param string $path Path of the interface.
     * @param array|null $body JSON body.
     * @return ResponseInterface
     */
    public function handle(string $method, string $path, ?array $body): ResponseInterface {
        // As on the way through JSON.
        $body = json_decode(json_encode($body), true);
        $this->requests[] = $body;
        if ($method === 'GET' && $path === '/v1/status') {
            return self::json(['name' => 'mock', 'version' => 'mock', 'interface' => 1, 'video' => ['available' => false],
                'tuning' => $this->tuning, 'tasks' => array_map(fn(string $name): array => ['name' => $name, 'version' => 1,
                    'steps' => $this->steps, 'images' => 20], $this->tasks)]);
        }
        if (str_starts_with($path, '/v1/trainings')) {
            return $this->train($method, $body['id'] ?? substr($path, strlen('/v1/trainings/')));
        }
        $task = str_starts_with($path, '/v1/tasks/') ? substr($path, strlen('/v1/tasks/')) : '';
        if ($method !== 'POST' || !in_array($task, $this->tasks, true)) {
            return self::json(['error' => 'This engine does not have the task', 'code' => 'unknown_task'], 404);
        }
        $state = isset($body['state']) ? json_decode($body['state'], true)
            : ['step' => 0, 'images' => $body['images'], 'input' => $body['input'], 'answers' => []];
        if (isset($body['answer'])) {
            $state['answers'][] = $body['answer'];
        }
        if ($state['step'] >= $this->steps) {
            $result = $this->results[$task] ?? ['answers' => $state['answers']];
            return self::json(['result' => $result instanceof \Closure ? $result($state['input']) : $result]);
        }
        $state['step']++;
        $message = ['role' => 'user', 'content' => "Step {$state['step']} of the task $task"];
        if ($state['images']) {
            $message['images'] = range(1, $state['images']);
        }
        $ask = ['step' => $state['step'], 'steps' => $this->steps, 'messages' => [$message], 'schema' => ['type' => 'object',
            'properties' => ['text' => ['type' => 'string']]], 'options' => ['temperature' => 0.2, 'long' => false]];
        return self::json(['ask' => $this->ask + $ask, 'state' => json_encode($state)]);
    }

    /**
     * Handle a request about trainings.
     *
     * @param string $method HTTP method.
     * @param string $id Training, empty for a new one.
     * @return ResponseInterface
     */
    private function train(string $method, string $id): ResponseInterface {
        if ($method === 'POST') {
            if ($this->refusal) {
                return self::json(['error' => 'The engine refuses this', 'code' => $this->refusal], 409);
            }
            $this->trainings[$id] ??= ['status' => 'queued', 'progress' => 0, 'error' => '', 'folder' => '', 'report' => null];
            return self::json(['id' => $id]);
        }
        if (!isset($this->trainings[$id])) {
            return self::json(['error' => 'There is no such training', 'code' => 'unknown_training'], 404);
        }
        $state = $this->trainings[$id];
        if ($method === 'DELETE') {
            unset($this->trainings[$id]);
            $state = [];
        }
        return self::json($state);
    }

    /**
     * JSON response.
     *
     * @param array $data Data.
     * @param int $status HTTP status.
     * @return ResponseInterface
     */
    private static function json(array $data, int $status = 200): ResponseInterface {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($data));
    }
}
