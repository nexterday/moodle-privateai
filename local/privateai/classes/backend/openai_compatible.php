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

namespace local_privateai\backend;

use local_privateai\local\endless_text;
use local_privateai\server_exception;

/**
 * Backend for servers that speak the OpenAI-compatible HTTP API.
 *
 * Covers vLLM, llama.cpp server, LM Studio, LocalAI, text-generation-inference and institutional AI gateways.
 * The endpoint is the base URL including the version path, for example http://10.0.0.5:8000/v1.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class openai_compatible extends base {
    #[\Override]
    public function list_models(): array {
        $data = $this->request('GET', '/models', null, 10);
        $names = array_values(array_filter(array_map(fn($m) => (string)($m['id'] ?? ''), $data['data'] ?? [])));
        sort($names);
        return $names;
    }

    #[\Override]
    public function ping(): float {
        $start = microtime(true);
        $this->request('GET', '/models', null, 5);
        return round((microtime(true) - $start) * 1000, 1);
    }

    #[\Override]
    public function embed(array $texts, ?string $model = null): array {
        if (!$texts) {
            return [];
        }
        $data = $this->request('POST', '/embeddings', ['model' => $model ?? $this->get_model('embed'),
            'input' => array_values($texts)], $this->timeout());
        $rows = $data['data'] ?? [];
        usort($rows, fn($a, $b) => ($a['index'] ?? 0) <=> ($b['index'] ?? 0));
        $vectors = array_map(fn($r) => array_map('floatval', (array)($r['embedding'] ?? [])), $rows);
        if (count($vectors) !== count($texts)) {
            throw new server_exception('ollamaresponse', 'embeddings');
        }
        return $vectors;
    }

    #[\Override]
    public function chat(array $messages, array $options = []): array {
        $data = $this->request('POST', '/chat/completions', $this->body($messages, $options, false), $this->timeout());
        $choice = $data['choices'][0] ?? [];
        $result = self::result($choice['message'] ?? [], $data, (string)($choice['finish_reason'] ?? 'stop'));
        $result['content'] = empty($options['format']) ? endless_text::cut($result['content']) : $result['content'];
        return $result;
    }

    #[\Override]
    public function chat_stream(array $messages, callable $ontoken, array $options = []): array {
        $response = $this->open_stream($this->body($messages, $options, true));
        $usage = [];
        $answer = new endless_text(empty($options['format']));
        $calls = [];
        $finish = '';
        $model = '';
        foreach (self::lines($response) as $line) {
            if (!str_starts_with($line, 'data:')) {
                continue;
            }
            $payload = trim(substr($line, 5));
            if ($payload === '[DONE]') {
                $finish = $finish ?: 'stop';
                break;
            }
            $chunk = json_decode($payload, true);
            if (!is_array($chunk)) {
                continue;
            }
            $model = (string)($chunk['model'] ?? $model);
            // The last piece has the counts and no text.
            $usage = is_array($chunk['usage'] ?? null) ? $chunk['usage'] : $usage;
            $delta = $chunk['choices'][0]['delta'] ?? [];
            $fragment = (string)($delta['content'] ?? '');
            if ($fragment !== '') {
                $isendless = $answer->add($fragment);
                $ontoken($fragment);
                if ($isendless) {
                    // Closing the connection lets the server stop.
                    $response->getBody()->close();
                    $finish = 'repetition';
                    break;
                }
            }
            // Tool call arguments arrive in pieces, keyed by index.
            foreach ($delta['tool_calls'] ?? [] as $call) {
                $i = (int)($call['index'] ?? 0);
                $calls[$i]['id'] = $call['id'] ?? ($calls[$i]['id'] ?? 'call' . $i);
                $calls[$i]['function']['name'] = ($calls[$i]['function']['name'] ?? '') . ($call['function']['name'] ?? '');
                $calls[$i]['function']['arguments'] = ($calls[$i]['function']['arguments'] ?? '')
                    . ($call['function']['arguments'] ?? '');
            }
            $finish = (string)($chunk['choices'][0]['finish_reason'] ?? $finish);
        }
        if ($finish === '') {
            // The connection broke. Half a text must not pass for a whole one.
            throw new server_exception('ollamaresponse', '/chat/completions');
        }
        return self::result(
            ['content' => $answer->text, 'tool_calls' => array_values($calls)],
            ['model' => $model, 'usage' => $usage],
            $finish
        );
    }

    /**
     * Ask for an answer in pieces, with the number of tokens at the end.
     *
     * @param array $body Body of the request.
     * @return \Psr\Http\Message\ResponseInterface
     */
    private function open_stream(array $body): \Psr\Http\Message\ResponseInterface {
        try {
            $counted = $body + ['stream_options' => ['include_usage' => true]];
            return $this->send('POST', '/chat/completions', $counted, $this->timeout(), true);
        } catch (server_exception $e) {
            // Some servers refuse fields they do not know. An answer without counts is better than none.
            if (!str_contains($e->cause, 'stream_options')) {
                throw $e;
            }
            return $this->send('POST', '/chat/completions', $body, $this->timeout(), true);
        }
    }

    /**
     * Build the request body.
     *
     * @param array $messages Neutral messages.
     * @param array $options Options.
     * @param bool $stream Stream flag.
     * @return array
     */
    private function body(array $messages, array $options, bool $stream): array {
        $wire = [];
        foreach ($messages as $message) {
            $role = $message['role'];
            if ($role === 'tool') {
                $wire[] = ['role' => 'tool', 'tool_call_id' => (string)($message['tool_call_id'] ?? ''),
                    'content' => (string)$message['content']];
                continue;
            }
            $out = ['role' => $role, 'content' => (string)($message['content'] ?? '')];
            if (!empty($message['images'])) {
                $parts = [['type' => 'text', 'text' => (string)$message['content']]];
                foreach ($message['images'] as $image) {
                    $parts[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:image/png;base64,' . $image]];
                }
                $out['content'] = $parts;
            }
            if (!empty($message['tool_calls'])) {
                $out['tool_calls'] = array_map(fn($c) => ['id' => $c['id'], 'type' => 'function', 'function' => [
                    'name' => $c['name'], 'arguments' => json_encode((object)$c['arguments'])]], $message['tool_calls']);
            }
            $wire[] = $out;
        }
        $body = [
            'model' => $options['model'] ?? $this->get_model('chat'),
            'messages' => $wire,
            'stream' => $stream,
            'temperature' => $options['temperature'] ?? \local_privateai\config::temperature(),
        ];
        if (!empty($options['tools'])) {
            $body['tools'] = array_values($options['tools']);
        }
        if (!empty($options['format'])) {
            $body['response_format'] = is_array($options['format'])
                ? ['type' => 'json_schema', 'json_schema' => ['name' => 'result', 'schema' => $options['format']]]
                : ['type' => 'json_object'];
        }
        return $body;
    }

    /**
     * Convert a message to the neutral result.
     *
     * @param array $message Message.
     * @param array $data Full response.
     * @param string $finish Finish reason.
     * @return array
     */
    private static function result(array $message, array $data, string $finish): array {
        $calls = [];
        foreach ($message['tool_calls'] ?? [] as $n => $call) {
            $name = (string)($call['function']['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $args = $call['function']['arguments'] ?? [];
            if (is_string($args)) {
                $args = json_decode($args, true) ?: [];
            }
            $calls[] = ['id' => (string)($call['id'] ?? 'call' . $n), 'name' => $name, 'arguments' => is_array($args) ? $args : []];
        }
        $content = $message['content'] ?? '';
        return [
            'content' => is_string($content) ? $content : '',
            'tool_calls' => $calls,
            'model' => (string)($data['model'] ?? ''),
            'prompttokens' => (int)($data['usage']['prompt_tokens'] ?? 0),
            'completiontokens' => (int)($data['usage']['completion_tokens'] ?? 0),
            'finishreason' => $finish,
        ];
    }
}
