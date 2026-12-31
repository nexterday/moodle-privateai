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
use local_privateai\server_exception;
use Psr\Http\Message\ResponseInterface;

/**
 * Deterministic offline stand-in for Ollama, OpenAI-compatible servers, media workers and the engine, for automated tests.
 *
 * Embeddings use a hashing trick over words, so texts sharing words are similar and search results are
 * meaningful. Chat answers echo the question and cite the first context block. Structured requests receive a
 * sample that matches the JSON schema. When tools are offered and the question mentions a deadline, the first
 * reply calls get_upcoming_deadlines. When it says how many days late something is, the first reply calls late_penalty.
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

    /** @var int Seconds before a question to the model is answered. */
    public int $delay = 0;

    /** @var int Graphics memory in use by the loaded model, in bytes. */
    public int $vram = 0;

    /** @var string Start of the exact version of every model, to pretend that a server got new ones. */
    public string $version = '';

    /** @var string[] Installed models besides the configured ones. */
    public array $installed = [];

    /** @var int[] Vector size by model, for models that differ from the configured size. */
    public array $dims = [];

    /** @var string[] Error messages by path. The server answers these requests with an error. */
    public array $errors = [];

    /** @var bool Whether the server is switched off, with the engine and all workers. */
    public bool $off = false;

    /** @var string|null Text the text recognition worker returns, null for a text naming the file. */
    public ?string $ocrtext = null;

    /** @var string[] Models of the media worker. */
    public array $mediamodels = ['mock-whisper', 'mock-voice'];

    /** @var array|null Transcript the media worker returns, null for one of two sentences. */
    public ?array $transcript = null;

    /** @var ResponseInterface[] Answers by path that replace the usual ones. */
    public array $answers = [];

    /** @var array State of every video at the video worker; without a status, the worker does not know the video. */
    public array $video = ['status' => 'done', 'progress' => 100];

    /** @var string State of every clip at ComfyUI: queued, working, done, failed, or empty when it does not know the clip. */
    public string $clip = 'done';

    /** @var string|null Sound the media worker returns, null for silence as long as it takes to say the text. */
    public ?string $speech = null;

    /** @var array[] Answers to structured requests, used one after the other before samples are made up. */
    public array $structured = [];

    /** @var ResponseInterface[] Web pages by address. Others answer with a short text that names them. */
    public array $pages = [];

    /** @var array Answers of research libraries (XML or a response), used one after the other before the recorded ones. */
    public array $oai = [];

    /** @var mock_engine|null Stand-in for the Private AI Engine, made when it is needed. */
    public ?mock_engine $engine = null;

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
        if ($this->delay && isset($body['messages'])) {
            sleep($this->delay);
        }
        if ($this->off) {
            throw new server_exception('ollamaunreachable', 'cURL error 7: Failed to connect to 127.0.0.1');
        }
        if (isset($this->errors[$path])) {
            throw new server_exception('ollama', $this->errors[$path]);
        }
        if (isset($this->answers[$path])) {
            return $this->answers[$path];
        }
        if (str_starts_with($path, '/engine/')) {
            $this->engine ??= new mock_engine();
            return $this->engine->handle($method, substr($path, strlen('/engine')), $body);
        }
        if (str_starts_with($path, '/clip/')) {
            return $this->comfyui($method, substr($path, 5));
        }
        switch ($path) {
            case '/api/tags':
                return self::json(['models' => array_map(
                    fn(string $name): array => ['name' => $name, 'size' => 1000000,
                        'digest' => $this->version . sha1($name), 'details' => ['family' => 'mock']],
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
            case '/oai':
            case '/oaifile':
                return $this->oai ? self::xml(array_shift($this->oai)) : self::library($path, $body);
            case '/webpage':
                return $this->pages[$body['url']] ?? new Response(
                    200,
                    ['Content-Type' => 'text/html; charset=utf-8'],
                    '<html><head><title>Mock page</title></head><body><p>Text of ' . s($body['url']) . '</p></body></html>'
                );
            case '/ocr':
                return self::json(['text' => $this->ocrtext ?? 'Recognised text of ' . $body['filename'], 'pages' => 2]);
            case '/media/models':
                return self::json(['object' => 'list', 'data' => array_map(
                    fn(string $id): array => ['id' => $id],
                    $this->mediamodels
                )]);
            case '/media/audio/transcriptions':
                return self::json($this->transcript ?? ['task' => 'transcribe', 'language' => $body['language'] ?? 'en',
                    'duration' => 7.5, 'text' => 'Water evaporates. Then it rains.', 'segments' => [
                        ['id' => 0, 'start' => 0.0, 'end' => 3.2, 'text' => ' Water evaporates.'],
                        ['id' => 1, 'start' => 3.2, 'end' => 7.5, 'text' => ' Then it rains.']]]);
            case '/media/audio/speech':
                return new Response(200, ['Content-Type' => 'audio/mpeg'], $this->speech ?? self::silence((string)$body['input']));
            case '/video/status':
                return self::json(['version' => 'mock', 'renderers' => ['slides', 'clips']]);
            case '/video/videos':
                return self::json(['id' => 'mock']);
            case '/video/videos/mock':
                return new Response(empty($this->video['status']) ? 404 : 200, [], json_encode($this->video));
            case '/video/videos/mock/file':
                return new Response(200, ['Content-Type' => 'video/mp4'], "\0\0\0\x14ftypisom\0\0\0\0isom");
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
                    if (!empty($body['stream_options']['include_usage'])) {
                        $lines[] = 'data: ' . json_encode(['choices' => [],
                            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 20]]);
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
     * ComfyUI with all models. Its inputs come in the format of older and of newer versions.
     *
     * @param string $method HTTP method.
     * @param string $path API path.
     * @return ResponseInterface
     */
    private function comfyui(string $method, string $path): ResponseInterface {
        $files = [];
        foreach (\local_privateai\media\comfyui::PRESETS as $preset) {
            foreach ($preset['files'] as $node => $name) {
                $files[$node][] = $name;
            }
        }
        $node = substr($path, strlen('/object_info/'));
        $item = [[0, 'mock-clip', [], [], []]];
        $made = ['filename' => 'clip_1.mp4', 'subfolder' => 'privateai', 'type' => 'output'];
        $entry = $this->clip === 'done' ? ['outputs' => ['save' => ['images' => [$made]]]]
            : ['outputs' => [], 'status' => ['status_str' => 'error', 'messages' => [['execution_start', []],
                ['execution_error', ['exception_message' => 'Out of <b>memory</b>']]]]];
        return match (true) {
            $path === '/prompt' => self::json(['prompt_id' => 'mock-clip', 'number' => 1, 'node_errors' => []]),
            $path === '/queue' && $method === 'GET' => self::json(['queue_running' => $this->clip === 'working' ? $item : [],
                'queue_pending' => $this->clip === 'queued' ? $item : []]),
            $path === '/history/mock-clip' => self::json(in_array($this->clip, ['done', 'failed']) ? ['mock-clip' => $entry] : []),
            str_starts_with($path, '/view?') => new Response(200, [], "\0\0\0\x14ftypisom\0\0\0\0isom"),
            str_starts_with($path, '/object_info/') => self::json([$node => ['input' => ['required' => [
                'unet_name' => [$files[$node] ?? []], 'clip_name' => ['COMBO', ['options' => $files[$node] ?? []]],
                'vae_name' => [$files[$node] ?? []], 'ckpt_name' => [$files[$node] ?? []]]]]]),
            default => new Response(200),
        };
    }

    /**
     * Recorded answers of two research libraries, cut down to four or five papers on two pages, and a small PDF.
     *
     * @param string $path Path.
     * @param array $params Parameters and the address of the library (url).
     * @return ResponseInterface
     */
    private static function library(string $path, array $params): ResponseInterface {
        if ($path === '/oaifile') {
            $pdf = "%PDF-1.4\nstream\nBT (Ducks swim on the reservoir.) Tj ET\nendstream";
            return new Response(200, ['Content-Type' => 'application/pdf'], $pdf);
        }
        if (isset($params['from'])) {
            return self::xml('<OAI-PMH><responseDate>2026-12-23T00:00:00Z</responseDate>'
                . '<error code="noRecordsMatch">No matches for the query</error></OAI-PMH>');
        }
        $file = match ($params['verb']) {
            'Identify' => 'id',
            'ListMetadataFormats' => 'fmt',
            'ListSets' => 'sets',
            default => isset($params['resumptionToken']) ? 'records2' : 'records1',
        };
        $library = str_contains($params['url'], 'ethz') ? 'dc_' : 'openaire_';
        return self::xml((string)file_get_contents(__DIR__ . '/../../tests/fixtures/oai/' . $library . $file . '.xml'));
    }

    /**
     * XML response.
     *
     * @param string|ResponseInterface $answer XML, or a response that is ready.
     * @return ResponseInterface
     */
    private static function xml(string|ResponseInterface $answer): ResponseInterface {
        return is_string($answer) ? new Response(200, ['Content-Type' => 'text/xml'], $answer) : $answer;
    }

    /**
     * An MP3 file with silence, as long as it takes to say a text, with the tag and the information frame of real encoders.
     *
     * @param string $text Text.
     * @return string
     */
    public static function silence(string $text): string {
        // MPEG 2 layer 3, 32 kbit/s, 24 kHz, mono: 96 bytes hold 24 milliseconds.
        $frame = str_pad("\xFF\xF3\x44\xC0", 96, "\0");
        $info = substr_replace($frame, 'Info', 13, 4);
        return "ID3\x04\0\0\0\0\0\x05" . 'title' . $info . str_repeat($frame, max(1, \core_text::strlen($text) * 3));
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
            return ['role' => 'assistant', 'content' => json_encode($this->structured
                ? array_shift($this->structured) : self::sample($format, $question))];
        }
        if (!empty($body['tools']) && !$hastool && stripos($question, 'deadline') !== false) {
            return ['role' => 'assistant', 'content' => '', 'tool_calls' => [['function' => [
                'name' => 'get_upcoming_deadlines', 'arguments' => ['days' => 14]]]]];
        }
        if (!empty($body['tools']) && !$hastool && preg_match('/(\d+) days late/', $question, $late)) {
            return ['role' => 'assistant', 'content' => '', 'tool_calls' => [['function' => ['name' => 'late_penalty',
                'arguments' => ['days' => (int)$late[1], 'hours' => 0, 'points' => 10, 'per' => 'day']]]]];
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
