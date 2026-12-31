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

namespace local_privateai\engine;

use local_privateai\backend\base;
use local_privateai\local\transport;
use local_privateai\server_exception;
use Psr\Http\Message\ResponseInterface;

/**
 * Talks to a Private AI Engine, or to another program with the same HTTP interface.
 *
 * The engine is a separate program that decides what a model is asked and checks the answers. It gets material before the
 * privacy filter, which works when a model is called, so it belongs into the network of the site. An engine outside is only
 * used when an administrator confirmed the risk, and never without encryption.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class client {
    /** @var int Number of the interface this version speaks. */
    public const INTERFACE = 1;

    /** @var int Seconds for a short answer. */
    private const SHORT_TIMEOUT = 15;

    /** @var int Seconds for one step of a task. The engine calls no model, so a step is quick. */
    private const STEP_TIMEOUT = 120;

    /** @var int Largest answer read. */
    private const MAX_RESPONSE_BYTES = 8 * 1024 * 1024;

    /** @var string[] Error of the hub by code of the engine. */
    private const ERRORS = ['key' => 'error:enginekey', 'unknown_task' => 'error:enginetask', 'busy' => 'error:enginebusy',
        'too_large' => 'error:enginetoolarge', 'state' => 'error:enginestate',
        'model' => 'error:structured', 'unknown_training' => 'error:enginetraining'];

    /** @var string Base address without trailing slash. */
    private readonly string $url;

    /**
     * Constructor.
     *
     * @param string $url Base address.
     * @param string $key Access key.
     * @param bool $allowremote Whether an administrator confirmed the risk of an engine outside the network.
     */
    public function __construct(
        string $url,
        /** @var string Access key. */
        private readonly string $key,
        /** @var bool Engines outside the network allowed. */
        private readonly bool $allowremote = false,
    ) {
        $this->url = rtrim(trim($url), '/');
    }

    /**
     * Whether an address is outside this server and the local network.
     *
     * @param string $url Address.
     * @return bool
     * @throws \moodle_exception When the address is not valid or its name is not known.
     */
    public static function is_outside(string $url): bool {
        try {
            base::validate_local_endpoint($url);
            return false;
        } catch (\moodle_exception $e) {
            if ($e->errorcode === 'error:endpointnotlocal') {
                return true;
            }
            throw $e;
        }
    }

    /**
     * What the engine offers.
     *
     * @return array Keys version, video (bool), tasks (highest numbers of steps and images, by name) and tuning (see tuning()).
     * @throws \moodle_exception When there is no usable answer.
     */
    public function status(): array {
        $data = $this->request('GET', '/v1/status', null, self::SHORT_TIMEOUT);
        if (!is_int($data['interface'] ?? null) || !is_string($data['version'] ?? null) || !is_array($data['tasks'] ?? null)) {
            throw new \moodle_exception('error:engineresponse', 'local_privateai');
        }
        if ($data['interface'] !== self::INTERFACE) {
            throw new \moodle_exception('error:engineversion', 'local_privateai');
        }
        $tasks = [];
        foreach ($data['tasks'] as $task) {
            $name = is_array($task) && is_string($task['name'] ?? null) ? $task['name'] : '';
            if (self::is_task($name)) {
                $tasks[$name] = ['steps' => (int)($task['steps'] ?? 1), 'images' => (int)($task['images'] ?? 0)];
            }
        }
        return ['version' => shorten_text(clean_param($data['version'], PARAM_TEXT), 40),
            'video' => !empty($data['video']['available']), 'tasks' => $tasks, 'tuning' => self::tuning($data['tuning'] ?? null)];
    }

    /**
     * What an engine says about training models. Engines without that part say nothing.
     *
     * @param mixed $data Part of the status.
     * @return array Keys available (bool), bases (names of models that can be trained), least and most (numbers of examples).
     */
    private static function tuning(mixed $data): array {
        $bases = is_array($data) && !empty($data['available']) && is_array($data['bases'] ?? null) ? $data['bases'] : [];
        $bases = array_filter($bases, static fn(mixed $name): bool => is_string($name)
            && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/D', $name));
        return ['available' => is_array($data) && !empty($data['available']), 'bases' => array_values($bases),
            'least' => max(1, (int)($data['least'] ?? 50)), 'most' => max(1, (int)($data['most'] ?? 5000))];
    }

    /**
     * Have the engine train a model with examples.
     *
     * @param array $body Keys id (32 characters 0 to 9 and a to f, the same for a second try),
     *                    base (name of a model of the engine), pairs (list of question and answer) and instruction.
     * @return string Id of the training.
     * @throws \moodle_exception When the engine refuses or does not answer.
     */
    public function start_training(array $body): string {
        self::training_id((string)($body['id'] ?? ''));
        $id = $this->request('POST', '/v1/trainings', $body, self::STEP_TIMEOUT)['id'] ?? null;
        return $id === $body['id'] ? $id : throw new \moodle_exception('error:engineresponse', 'local_privateai');
    }

    /**
     * How far a training is.
     *
     * @param string $id Training.
     * @return array|null Keys status (queued, working, done or failed), progress (0 to 100), error, folder and report (learned,
     *                    held, before, after, better), or null when the engine does not know the training.
     */
    public function training(string $id): ?array {
        try {
            $data = $this->request('GET', '/v1/trainings/' . self::training_id($id), null, self::SHORT_TIMEOUT);
        } catch (\moodle_exception $e) {
            return $e->errorcode === 'error:enginetraining' ? null : throw $e;
        }
        $status = $data['status'] ?? '';
        if (!in_array($status, ['queued', 'working', 'done', 'failed'], true)) {
            throw new \moodle_exception('error:engineresponse', 'local_privateai');
        }
        $report = is_array($data['report'] ?? null) ? $data['report'] : [];
        $number = static fn(string $key): float => is_numeric($report[$key] ?? null) ? (float)$report[$key] : 0.0;
        return [
            'status' => $status,
            'progress' => max(0, min(100, (int)($data['progress'] ?? 0))),
            'error' => is_string($data['error'] ?? null) ? shorten_text($data['error'], 300) : '',
            'folder' => is_string($data['folder'] ?? null) ? \core_text::substr($data['folder'], 0, 1000) : '',
            'report' => ['learned' => (int)$number('learned'), 'held' => (int)$number('held'), 'before' => $number('before'),
                'after' => $number('after'), 'better' => !empty($report['better'])],
        ];
    }

    /**
     * Stop a training and delete its model on the engine. A training the engine does not know counts as deleted.
     *
     * @param string $id Training.
     */
    public function delete_training(string $id): void {
        try {
            $this->request('DELETE', '/v1/trainings/' . self::training_id($id), null, self::SHORT_TIMEOUT);
        } catch (\moodle_exception $e) {
            if ($e->errorcode !== 'error:enginetraining') {
                throw $e;
            }
        }
    }

    /**
     * Whether something is the id of a training. It becomes part of an address.
     *
     * @param mixed $id Value.
     * @return bool
     */
    private static function is_training(mixed $id): bool {
        return is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id);
    }

    /**
     * The id of a training, checked.
     *
     * @param string $id Value.
     * @return string
     */
    private static function training_id(string $id): string {
        return self::is_training($id) ? $id : throw new \coding_exception('Not the id of a training.');
    }

    /**
     * One step of a task.
     *
     * @param string $task Name of the task.
     * @param array $body Input and number of images, or state and answer of the model.
     * @return array Answer of the engine, not checked yet.
     * @throws \moodle_exception When the engine refuses the step or does not answer.
     */
    public function step(string $task, array $body): array {
        if (!self::is_task($task)) {
            throw new \coding_exception('Not the name of a task.');
        }
        return $this->request('POST', '/v1/tasks/' . $task, $body, self::STEP_TIMEOUT);
    }

    /**
     * Whether a text can be the name of a task. It becomes part of an address.
     *
     * @param string $name Text.
     * @return bool
     */
    private static function is_task(string $name): bool {
        return (bool)preg_match('/^[a-z][a-z0-9_.-]{0,63}$/D', $name);
    }

    /**
     * Send a request and read the answer.
     *
     * @param string $method HTTP method.
     * @param string $path Path below the base address.
     * @param array|null $body Body.
     * @param int $timeout Seconds.
     * @return array
     */
    private function request(string $method, string $path, ?array $body, int $timeout): array {
        try {
            $answer = $this->send($method, $path, $body, $timeout);
        } catch (\moodle_exception $e) {
            // The original message speaks of the AI server and can name addresses. Learners only read that it is not available.
            throw $e->errorcode === 'error:ollamaunreachable'
                ? new server_exception('engineunreachable') : $e;
        }
        $data = json_decode(base::read_body($answer->getBody(), self::MAX_RESPONSE_BYTES), true);
        $status = $answer->getStatusCode();
        if ($status !== 200) {
            $code = is_array($data) && is_string($data['code'] ?? null) ? $data['code'] : '';
            $reason = $code !== '' && is_string($data['error'] ?? null) ? ': ' . shorten_text($data['error'], 300) : '';
            $error = self::ERRORS[$code] ?? ($code === '' ? 'error:engineresponse' : 'error:enginerefused');
            throw $error === 'error:enginerefused' ? new server_exception('enginerefused', "HTTP $status$reason")
                : new \moodle_exception($error, 'local_privateai');
        }
        return is_array($data) ? $data : throw new \moodle_exception('error:engineresponse', 'local_privateai');
    }

    /**
     * Send a request, or hand it to the stand-in of a test.
     *
     * @param string $method HTTP method.
     * @param string $path Path below the base address.
     * @param array|null $body Body.
     * @param int $timeout Seconds.
     * @return ResponseInterface
     */
    private function send(string $method, string $path, ?array $body, int $timeout): ResponseInterface {
        if ($this->allowremote && !self::is_encrypted($this->url) && self::is_outside($this->url)) {
            throw new \moodle_exception('error:enginehttps', 'local_privateai');
        }
        $mock = transport::get_mock();
        if ($mock) {
            // The address is still checked, so tests cover the network guard.
            $this->allowremote ? base::host_of($this->url) : base::validate_local_endpoint($this->url);
            return $mock->handle($method, '/engine' . $path, $body);
        }
        $headers = ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $this->key];
        $json = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        }
        return base::guarded_send($method, $this->url . $path, $headers, $json, $timeout, $this->allowremote);
    }

    /**
     * Whether an address uses https.
     *
     * @param string $url Address.
     * @return bool
     */
    public static function is_encrypted(string $url): bool {
        return str_starts_with(strtolower(trim($url)), 'https://');
    }
}
