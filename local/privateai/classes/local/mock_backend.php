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
use local_privateai\config;
use Psr\Http\Message\ResponseInterface;

/**
 * Deterministic offline stand-in for Ollama and OpenAI-compatible servers, for automated tests.
 *
 * Embeddings use a hashing trick over words, so texts sharing words are similar and search results are
 * meaningful. Chat answers echo the question and cite the first context block. Structured requests receive a
 * sample that matches the JSON schema. When tools are offered and the question mentions a deadline, the first
 * reply calls get_upcoming_deadlines.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mock_backend {
    /** @var array[] Requests received, for assertions. */
    public array $requests = [];

    /** @var string|null Fixed answer to return instead of the generated one. */
    public ?string $answer = null;

    /** @var int Graphics memory in use by the loaded model, in bytes. */
    public int $vram = 0;

    /** @var string[] Installed models besides the configured ones. */
    public array $installed = [];

    /** @var int[] Vector size by model, for models that differ from the configured size. */
    public array $dims = [];

    /** @var string[] Error messages by path. The server answers these requests with an error. */
    public array $errors = [];

    /** @var string|null Text the text recognition worker returns, null for a text naming the file. */
    public ?string $ocrtext = null;

    /** @var ResponseInterface[] Answers of other servers by address. */
    public array $pages = [];

    /**
     * Handle a request.
     *
     * @param string $method HTTP method.
     * @param string $path API path.
     * @param array|null $body JSON body.
     * @return ResponseInterface
     */
    public function handle(string $method, string $path, ?array $body): ResponseInterface {
        $this->requests[] = ['method' => $method, 'path' => $path, 'body' => $body];
        $body = $body ?? [];
        if (isset($this->errors[$path])) {
            throw new \moodle_exception('error:ollama', 'local_privateai', '', $this->errors[$path]);
        }
        switch ($path) {
            case '/api/tags':
                return self::json(['models' => array_map(
                    fn(string $name): array => ['name' => $name, 'size' => 1000000, 'details' => ['family' => 'mock']],
                    array_values(array_unique(array_merge([config::chat_model(), config::embed_model()], $this->installed)))
                )]);
            case '/api/version':
                return self::json(['version' => 'mock']);
            case '/api/ps':
                return self::json(['models' => [['name' => config::chat_model(), 'size_vram' => $this->vram]]]);
            case '/api/pull':
                return $this->pull((string)$body['model']);
            case '/api/delete':
                $this->installed = array_values(array_diff($this->installed, [$body['model']]));
                return new Response(200);
            case '/webpage':
                return $this->pages[$body['url']] ?? new Response(404);
            case '/ocr':
                return self::json(['text' => $this->ocrtext ?? 'Recognised text of ' . $body['filename'], 'pages' => 2]);
            case '/models':
                return self::json(['data' => [['id' => 'mock-chat'], ['id' => 'mock-embed']]]);
            case '/api/embed':
                return self::json(['embeddings' => array_map(
                    fn($text): array => self::vector((string)$text, $this->dims[$body['model']] ?? 0),
                    (array)$body['input']
                )]);
            case '/embeddings':
                $data = [];
                foreach (array_values((array)$body['input']) as $i => $text) {
                    $data[] = ['index' => $i, 'embedding' => self::vector((string)$text)];
                }
                return self::json(['data' => $data]);
            case '/api/chat':
                $message = $this->reply($body);
                if (!empty($body['stream'])) {
                    $lines = [];
                    foreach (preg_split('/(?<= )/', $message['content']) ?: [] as $word) {
                        $lines[] = json_encode(['message' => ['content' => $word], 'done' => false]);
                    }
                    $lines[] = json_encode(['message' => ['content' => '', 'tool_calls' => $message['tool_calls'] ?? []],
                        'done' => true, 'done_reason' => 'stop', 'model' => 'mock']);
                    return new Response(200, ['Content-Type' => 'application/x-ndjson'], implode("\n", $lines) . "\n");
                }
                return self::json(['model' => 'mock', 'message' => $message, 'done' => true, 'done_reason' => 'stop',
                    'prompt_eval_count' => 10, 'eval_count' => 20]);
            case '/chat/completions':
                $message = $this->reply($body);
                $calls = array_map(fn($c) => ['id' => 'c1', 'type' => 'function', 'function' => ['name' => $c['function']['name'],
                    'arguments' => json_encode($c['function']['arguments'])]], $message['tool_calls'] ?? []);
                if (!empty($body['stream'])) {
                    $lines = [];
                    foreach (preg_split('/(?<= )/', $message['content']) ?: [] as $word) {
                        $lines[] = 'data: ' . json_encode(['choices' => [['delta' => ['content' => $word]]]]);
                    }
                    $lines[] = 'data: [DONE]';
                    return new Response(200, ['Content-Type' => 'text/event-stream'], implode("\n\n", $lines) . "\n");
                }
                return self::json(['model' => 'mock', 'choices' => [['message' => ['content' => $message['content'],
                    'tool_calls' => $calls], 'finish_reason' => 'stop']],
                    'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 20]]);
        }
        return new Response(404, [], json_encode(['error' => 'not found']));
    }

    /**
     * Download a model of two files.
     *
     * @param string $model Model. The library does not know names that start with "unknown".
     * @return ResponseInterface
     */
    private function pull(string $model): ResponseInterface {
        $lines = [['status' => 'pulling manifest']];
        if (str_starts_with($model, 'unknown')) {
            $lines[] = ['error' => 'pull model manifest: file does not exist'];
        } else {
            foreach ([['a', 0, 900], ['a', 450, 900], ['a', 900, 900], ['b', 50, 100], ['b', 100, 100]] as [$file, $done, $total]) {
                $lines[] = ['status' => 'pulling ' . $file, 'digest' => $file, 'completed' => $done, 'total' => $total];
            }
            $lines[] = ['status' => 'success'];
            $this->installed[] = $model;
        }
        $body = implode("\n", array_map('json_encode', $lines)) . "\n";
        return new Response(200, ['Content-Type' => 'application/x-ndjson'], $body);
    }

    /**
     * Produce the assistant message for a chat body.
     *
     * @param array $body Request body.
     * @return array
     */
    private function reply(array $body): array {
        $messages = $body['messages'] ?? [];
        $question = '';
        $hastool = false;
        foreach ($messages as $message) {
            if (($message['role'] ?? '') === 'user') {
                $question = is_string($message['content']) ? $message['content'] : '';
            }
            if (($message['role'] ?? '') === 'tool') {
                $hastool = true;
            }
        }
        $format = $body['format'] ?? ($body['response_format']['json_schema']['schema'] ?? null);
        if (is_array($format)) {
            return ['role' => 'assistant', 'content' => json_encode(self::sample($format, $question))];
        }
        if (!empty($body['tools']) && !$hastool && stripos($question, 'deadline') !== false) {
            return ['role' => 'assistant', 'content' => '', 'tool_calls' => [['function' => [
                'name' => 'get_upcoming_deadlines', 'arguments' => ['days' => 14]]]]];
        }
        if ($this->answer !== null) {
            return ['role' => 'assistant', 'content' => $this->answer];
        }
        $prefix = $hastool ? 'Based on your deadlines: ' : 'Mock answer: ';
        return ['role' => 'assistant', 'content' => $prefix . shorten_text(trim($question), 120) . ' [1]'];
    }

    /**
     * A sample value that matches a JSON schema.
     *
     * @param array $schema Schema.
     * @param string $seed Text used in string values.
     * @return mixed
     */
    public static function sample(array $schema, string $seed = 'sample'): mixed {
        $type = $schema['type'] ?? 'string';
        if (!empty($schema['enum'])) {
            return $schema['enum'][0];
        }
        switch ($type) {
            case 'object':
                $out = [];
                foreach ($schema['properties'] ?? [] as $name => $property) {
                    $out[$name] = self::sample((array)$property, $name);
                }
                return (object)$out;
            case 'array':
                $count = max(1, (int)($schema['minItems'] ?? 2));
                $items = [];
                for ($i = 0; $i < $count; $i++) {
                    $items[] = self::sample((array)($schema['items'] ?? []), $seed . ' ' . ($i + 1));
                }
                return $items;
            case 'integer':
                return (int)($schema['minimum'] ?? 0);
            case 'number':
                return (float)($schema['minimum'] ?? 0);
            case 'boolean':
                return true;
            default:
                return 'Mock ' . $seed;
        }
    }

    /**
     * Hashing-trick embedding.
     *
     * @param string $text Text.
     * @param int $dims Vector size, 0 for the configured one.
     * @return float[]
     */
    public static function vector(string $text, int $dims = 0): array {
        $dims = $dims ?: config::embedding_dims();
        $vector = array_fill(0, $dims, 0.0);
        $words = preg_split('/[^\p{L}\p{N}]+/u', \core_text::strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $word) {
            $vector[hexdec(substr(md5($word), 0, 6)) % $dims] += 1.0;
        }
        $norm = sqrt(array_sum(array_map(fn($v) => $v * $v, $vector))) ?: 1.0;
        return array_map(fn($v) => $v / $norm, $vector);
    }

    /**
     * JSON response.
     *
     * @param array $data Data.
     * @return ResponseInterface
     */
    private static function json(array $data): ResponseInterface {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($data));
    }
}
