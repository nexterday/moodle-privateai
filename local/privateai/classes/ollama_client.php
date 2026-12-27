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

use local_privateai\backend\base;
use local_privateai\local\endless_text;

/**
 * Backend for a self-hosted Ollama server (the built-in default).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ollama_client extends base {
    /** @var int Context window Ollama uses unless told otherwise, in tokens. */
    private const USUAL_CONTEXT = 4096;

    /** @var int Largest context window asked for, in tokens. */
    private const MAX_CONTEXT = 16384;

    /** @var int Tokens kept free for the answer. */
    private const ANSWER_TOKENS = 1024;

    /** @var int Longest answer in tokens. Small models sometimes repeat themselves without end. */
    private const LONGEST_ANSWER = 4096;

    /** @var int Seconds a download may take. */
    private const PULL_TIMEOUT = 12 * HOURSECS;

    /**
     * Constructor.
     *
     * @param string|null $endpoint Base URL, defaults to the configured endpoint.
     * @param array|null $models Models by purpose, defaults to the configured models.
     * @param bool $allowremote Whether a non-private host is allowed.
     * @param string $apikey Bearer token for a protected reverse proxy.
     * @param string $id Identifier.
     */
    public function __construct(
        ?string $endpoint = null,
        ?array $models = null,
        bool $allowremote = false,
        string $apikey = '',
        string $id = 'ollama'
    ) {
        parent::__construct($endpoint ?? config::endpoint(), $models ?? [
            'chat' => config::chat_model(),
            'embed' => config::embed_model(),
            'vision' => config::vision_model(),
        ], $allowremote, $apikey, $id);
    }

    #[\Override]
    public function list_models(): array {
        $data = $this->request('GET', '/api/tags', null, 10);
        $names = [];
        foreach ($data['models'] ?? [] as $model) {
            if (!empty($model['name'])) {
                $names[] = (string)$model['name'];
            }
        }
        sort($names);
        return $names;
    }

    #[\Override]
    public function ping(): float {
        $start = microtime(true);
        $this->request('GET', '/api/version', null, 5);
        return round((microtime(true) - $start) * 1000, 1);
    }

    /**
     * Version of the server.
     *
     * @return string
     */
    public function version(): string {
        return (string)($this->request('GET', '/api/version', null, 5)['version'] ?? '');
    }

    /**
     * Whether a model that is loaded right now uses the memory of a graphics card.
     *
     * @return bool
     */
    public function uses_gpu(): bool {
        $models = $this->request('GET', '/api/ps', null, 5)['models'] ?? [];
        return (bool)array_filter((array)$models, fn($model): bool => (int)($model['size_vram'] ?? 0) > 0);
    }

    /**
     * Installed models with their size.
     *
     * @return array[] Keys: name, size (bytes), family, digest (exact version).
     */
    public function installed_models(): array {
        $models = [];
        foreach ($this->request('GET', '/api/tags', null, 10)['models'] ?? [] as $model) {
            if (!empty($model['name'])) {
                $models[] = ['name' => (string)$model['name'], 'size' => (int)($model['size'] ?? 0),
                    'family' => (string)($model['details']['family'] ?? ''), 'digest' => (string)($model['digest'] ?? '')];
            }
        }
        \core_collator::asort_array_of_arrays_by_key($models, 'name');
        return array_values($models);
    }

    /**
     * Download a model to the server.
     *
     * @param string $model Model name.
     * @param callable|null $onprogress Receives the bytes done and in total. Return false to stop.
     * @return bool False when it was stopped. The server keeps what it has and goes on from there next time.
     */
    public function pull(string $model, ?callable $onprogress = null): bool {
        $response = $this->send('POST', '/api/pull', ['model' => $model, 'stream' => true], self::PULL_TIMEOUT, true);
        $done = [];
        $total = [];
        $status = '';
        foreach (self::lines($response) as $line) {
            $chunk = json_decode($line, true);
            if (!is_array($chunk)) {
                continue;
            }
            if (!empty($chunk['error'])) {
                throw new server_exception('ollama', (string)$chunk['error']);
            }
            $status = (string)($chunk['status'] ?? '');
            if (!empty($chunk['digest'])) {
                // A model has several files, and each reports its own progress.
                $done[$chunk['digest']] = (int)($chunk['completed'] ?? 0);
                $total[$chunk['digest']] = (int)($chunk['total'] ?? 0);
            }
            if ($onprogress && $onprogress(array_sum($done), array_sum($total)) === false) {
                $response->getBody()->close();
                return false;
            }
        }
        if ($status !== 'success') {
            throw new server_exception('ollamaresponse', 'pull');
        }
        return true;
    }

    /**
     * Remove a model from the server.
     *
     * @param string $model Model name.
     */
    public function delete(string $model): void {
        $this->send('DELETE', '/api/delete', ['model' => $model], 60, false);
    }

    #[\Override]
    public function embed(array $texts, ?string $model = null): array {
        if (!$texts) {
            return [];
        }
        $data = $this->request('POST', '/api/embed', [
            'model' => $model ?? $this->get_model('embed'),
            'input' => array_values($texts),
            'truncate' => true,
        ], $this->timeout());
        $vectors = $data['embeddings'] ?? null;
        if (!is_array($vectors) || count($vectors) !== count($texts)) {
            throw new server_exception('ollamaresponse', 'embed');
        }
        return array_map(fn($v) => array_map('floatval', (array)$v), $vectors);
    }

    #[\Override]
    public function chat(array $messages, array $options = []): array {
        $result = self::normalise($this->request('POST', '/api/chat', $this->body($messages, $options, false), $this->timeout()));
        $result['content'] = empty($options['format']) ? endless_text::cut($result['content']) : $result['content'];
        return $result;
    }

    #[\Override]
    public function chat_stream(array $messages, callable $ontoken, array $options = []): array {
        $response = $this->send('POST', '/api/chat', $this->body($messages, $options, true), $this->timeout(), true);
        $answer = new endless_text(empty($options['format']));
        $calls = [];
        $last = [];
        foreach (self::lines($response) as $line) {
            $chunk = json_decode($line, true);
            if (!is_array($chunk)) {
                continue;
            }
            if (!empty($chunk['error'])) {
                throw new server_exception('ollama', (string)$chunk['error']);
            }
            $fragment = (string)($chunk['message']['content'] ?? '');
            if ($fragment !== '') {
                $isendless = $answer->add($fragment);
                $ontoken($fragment);
                if ($isendless) {
                    // Closing the connection lets the server stop.
                    $response->getBody()->close();
                    $last = ['done' => true, 'done_reason' => 'repetition'] + $chunk;
                    break;
                }
            }
            foreach ($chunk['message']['tool_calls'] ?? [] as $call) {
                $calls[] = $call;
            }
            $last = $chunk;
        }
        if (empty($last['done'])) {
            // The connection broke. Half a text must not pass for a whole one.
            throw new server_exception('ollamaresponse', '/api/chat');
        }
        $last['message'] = ['content' => $answer->text, 'tool_calls' => $calls];
        return self::normalise($last);
    }

    /**
     * Build the /api/chat body.
     *
     * @param array $messages Neutral messages.
     * @param array $options Options.
     * @param bool $stream Stream flag.
     * @return array
     */
    private function body(array $messages, array $options, bool $stream): array {
        $wire = [];
        foreach ($messages as $message) {
            $out = ['role' => $message['role'], 'content' => (string)($message['content'] ?? '')];
            if (!empty($message['images'])) {
                $out['images'] = array_values($message['images']);
            }
            if (!empty($message['tool_calls'])) {
                $out['tool_calls'] = array_map(fn($c) => ['function' => ['name' => $c['name'],
                    'arguments' => (object)$c['arguments']]], $message['tool_calls']);
            }
            if ($message['role'] === 'tool' && !empty($message['name'])) {
                $out['tool_name'] = $message['name'];
            }
            $wire[] = $out;
        }
        $body = [
            'model' => $options['model'] ?? $this->get_model('chat'),
            'messages' => $wire,
            'stream' => $stream,
            'options' => ['temperature' => $options['temperature'] ?? config::temperature(), 'num_predict' => self::LONGEST_ANSWER],
        ];
        if (!empty($options['tools'])) {
            $body['tools'] = array_values($options['tools']);
        }
        if (!empty($options['format'])) {
            $body['format'] = $options['format'];
        }
        if (!empty($options['longtext'])) {
            $room = self::context_window($wire);
            if ($room > self::USUAL_CONTEXT) {
                $body['options']['num_ctx'] = $room;
            }
        }
        return $body;
    }

    /**
     * Context window that holds the messages and an answer. Ollama drops the beginning of longer prompts without a word.
     *
     * @param array $messages Messages.
     * @return int Tokens, in steps so that the model is not loaded again for every length.
     */
    private static function context_window(array $messages): int {
        // Three characters per token is a careful guess that also fits languages other than English.
        $characters = array_sum(array_map(static fn(array $m): int => \core_text::strlen($m['content']), $messages));
        $tokens = intdiv($characters, 3) + self::ANSWER_TOKENS;
        $window = self::USUAL_CONTEXT;
        while ($window < $tokens && $window < self::MAX_CONTEXT) {
            $window *= 2;
        }
        return $window;
    }

    /**
     * Convert an Ollama response to the neutral result.
     *
     * @param array $data Response.
     * @return array
     */
    private static function normalise(array $data): array {
        $calls = [];
        foreach ($data['message']['tool_calls'] ?? [] as $n => $call) {
            $name = (string)($call['function']['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $args = $call['function']['arguments'] ?? [];
            if (is_string($args)) {
                $args = json_decode($args, true) ?: [];
            }
            $calls[] = ['id' => 'call' . $n, 'name' => $name, 'arguments' => is_array($args) ? $args : []];
        }
        return [
            'content' => (string)($data['message']['content'] ?? ''),
            'tool_calls' => $calls,
            'model' => (string)($data['model'] ?? ''),
            'prompttokens' => (int)($data['prompt_eval_count'] ?? 0),
            'completiontokens' => (int)($data['eval_count'] ?? 0),
            'finishreason' => (string)($data['done_reason'] ?? 'stop'),
        ];
    }
}
