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

namespace tool_privateai_gateway\local;

use local_privateai\api;

/**
 * Answers programs that speak the interface of OpenAI, with the models and the safety features of the hub.
 *
 * The key says which program asks, never which person. So the request counts as automatic work for the hub: a pause and the privacy
 * filter apply, limits per person do not. A key can rest during an exam lockdown.
 *
 * Programs name one of two models, and the hub decides what stands behind them. A site can change its model without a change
 * in any program.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gateway {
    /** @var string Name of the model for texts. */
    public const CHAT = 'campus-chat';

    /** @var string Name of the model for vectors. */
    public const EMBED = 'campus-embed';

    /** @var int Largest request in bytes. */
    public const BYTES = 1024 * 1024;

    /** @var int Most texts in a request for vectors. */
    private const TEXTS = 64;

    /** @var int Most characters of a text for a vector. */
    private const TEXT_CHARACTERS = 8000;

    /** @var string[] Errors of the hub that mean that AI is not available at the moment. */
    private const RESTING = ['error:disabled', 'error:clientdisabled'];

    /**
     * Constructor.
     *
     * @param string $sent Access key as it was sent.
     * @param string $address Address of the program.
     * @param \Closure $write Gets every piece of a streamed answer (array), and "[DONE]" at the end.
     */
    public function __construct(
        /** @var string Access key. */
        private readonly string $sent,
        /** @var string Address of the program. */
        private readonly string $address,
        /** @var \Closure Takes the pieces of a stream. */
        private readonly \Closure $write
    ) {
    }

    /**
     * Answer a request.
     *
     * @param string $method Method.
     * @param string $path Path behind the address of the gateway, such as /v1/models.
     * @param \Closure $read Reads the body. It is not read before the key was checked.
     * @return array|null Status and body, or null when the answer was streamed.
     */
    public function answer(string $method, string $path, \Closure $read): ?array {
        $started = false;
        try {
            if (!keys::is_open()) {
                throw new refusal(503, 'gateway_off', 'The gateway of this site is switched off.');
            }
            $key = keys::check($this->sent, $this->address);
            $route = $method . ' ' . rtrim($path, '/');
            if ($route === 'GET /v1/models') {
                return [200, self::models($key)];
            }
            $may = ['POST /v1/chat/completions' => 'maychat', 'POST /v1/embeddings' => 'mayembed'][$route] ?? null;
            if (!$may) {
                throw new refusal(404, 'unknown_address', 'There is nothing at this address. This gateway offers GET /v1/models, '
                    . 'POST /v1/chat/completions and POST /v1/embeddings.');
            }
            if (!$key->$may) {
                throw new refusal(403, 'not_allowed', 'This access key cannot be used for this kind of request.');
            }
            if ($key->restsinexams && api::is_exam_lockdown()) {
                throw new refusal(503, 'exam_lockdown', 'AI rests while exams take place.');
            }
            $body = self::decode($read());
            if ($may === 'mayembed') {
                return [200, $this->embed($key, $body)];
            }
            return $this->chat($key, $body, $started);
        } catch (\Throwable $e) {
            $refusal = self::explain($e);
            if (!$started) {
                return [$refusal->status, $refusal->body()];
            }
            // The status was sent long ago.
            ($this->write)($refusal->body());
            return null;
        }
    }

    /**
     * Models a key can use.
     *
     * @param \stdClass $key Key.
     * @return array
     */
    private static function models(\stdClass $key): array {
        $names = array_keys(array_filter([self::CHAT => (int)$key->maychat, self::EMBED => (int)$key->mayembed]));
        return ['object' => 'list', 'data' => array_map(static fn(string $name): array
            => ['id' => $name, 'object' => 'model', 'created' => (int)$key->timecreated, 'owned_by' => 'campus'], $names)];
    }

    /**
     * Body of a request.
     *
     * @param string $raw Text.
     * @return array
     */
    private static function decode(string $raw): array {
        if (strlen($raw) > self::BYTES) {
            throw new refusal(413, 'too_large', 'The request is larger than ' . display_size(self::BYTES) . '.');
        }
        $body = json_decode($raw, true, 64);
        if (!is_array($body) || array_is_list($body)) {
            throw new refusal(400, 'invalid_json', 'The body must be a JSON object.');
        }
        return $body;
    }

    /**
     * Refuse a model this gateway does not offer.
     *
     * @param array $body Body.
     * @param string $offered Name of the model for this kind of request.
     */
    private static function require_model(array $body, string $offered): void {
        if (($body['model'] ?? '') !== $offered) {
            throw new refusal(404, 'model_not_found', "Use the model $offered for this kind of request.");
        }
    }

    /**
     * Vectors.
     *
     * @param \stdClass $key Key.
     * @param array $body Body.
     * @return array
     */
    private function embed(\stdClass $key, array $body): array {
        self::require_model($body, self::EMBED);
        $texts = is_string($body['input'] ?? null) ? [$body['input']] : ($body['input'] ?? null);
        if (!is_array($texts) || !$texts || !array_is_list($texts) || count($texts) > self::TEXTS) {
            throw new refusal(400, 'invalid_request', 'input must be a text or a list with 1 to ' . self::TEXTS . ' texts.');
        }
        foreach ($texts as $text) {
            if (!is_string($text) || trim($text) === '' || \core_text::strlen($text) > self::TEXT_CHARACTERS) {
                throw new refusal(400, 'invalid_request', 'Every input must be a text with 1 to ' . self::TEXT_CHARACTERS
                    . ' characters.');
            }
        }
        if (isset($body['dimensions'])) {
            throw new refusal(400, 'invalid_request', 'The length of the vectors cannot be chosen.');
        }
        $place = quota::take_place($key);
        try {
            quota::count($key);
            quota::add($key, ['tokensin' => self::estimate(array_sum(array_map([\core_text::class, 'strlen'], $texts)))]);
            $vectors = api::embed($texts, ['component' => keys::COMPONENT, 'userid' => 0]);
        } finally {
            $place->release();
        }
        // The Python library of OpenAI asks for this form unless told otherwise.
        $packed = ($body['encoding_format'] ?? 'float') === 'base64';
        $data = [];
        foreach (array_values($vectors) as $i => $vector) {
            $data[] = ['object' => 'embedding', 'index' => $i,
                'embedding' => $packed ? base64_encode(pack('g*', ...$vector)) : $vector];
        }
        // The servers do not tell the number of tokens of texts that become vectors.
        return ['object' => 'list', 'model' => self::EMBED, 'data' => $data,
            'usage' => ['prompt_tokens' => 0, 'total_tokens' => 0]];
    }

    /**
     * A text of the model.
     *
     * @param \stdClass $key Key.
     * @param array $body Body.
     * @param bool $started Set when the first piece of a stream was sent.
     * @return array|null Status and body, or null when it was streamed.
     */
    private function chat(\stdClass $key, array $body, bool &$started): ?array {
        self::require_model($body, self::CHAT);
        $request = new chat_request($body);
        $options = $request->options + ['component' => keys::COMPONENT, 'userid' => 0, 'purpose' => 'gateway'];
        $head = ['id' => 'chatcmpl-' . random_string(24), 'created' => time(), 'model' => self::CHAT];
        $send = function (array $delta, ?string $finish = null) use ($head, &$started): void {
            if (!$started) {
                $started = true;
                $delta = ['role' => 'assistant'] + $delta;
            }
            ($this->write)($head + ['object' => 'chat.completion.chunk',
                'choices' => [['index' => 0, 'delta' => (object)$delta, 'finish_reason' => $finish]]]);
        };
        $written = 0;
        if ($request->stream) {
            $options['ontoken'] = static function (string $piece) use ($send, &$written): void {
                $written += \core_text::strlen($piece);
                $send(['content' => $piece]);
            };
        }
        $place = quota::take_place($key);
        try {
            quota::count($key);
            $result = api::chat($request->messages, $options);
        } catch (\Throwable $e) {
            if ($started) {
                // A program that hangs up before the end must not get around its limit.
                quota::add($key, ['tokensin' => self::estimate($request->characters), 'tokensout' => self::estimate($written)]);
            }
            throw $e;
        } finally {
            $place->release();
        }
        if (!$result['prompttokens'] && !$result['completiontokens']) {
            // Some servers do not count, above all in a stream. A limit of tokens has to work there, too.
            $result['prompttokens'] = self::estimate($request->characters);
            $length = \core_text::strlen($result['content'] . json_encode($result['tool_calls']));
            $result['completiontokens'] = self::estimate(max($written, $length));
        }
        quota::add($key, ['tokensin' => $result['prompttokens'], 'tokensout' => $result['completiontokens']]);
        $calls = self::calls($result['tool_calls']);
        $finish = $calls ? 'tool_calls' : ($result['finishreason'] === 'length' ? 'length' : 'stop');
        $usage = ['prompt_tokens' => $result['prompttokens'], 'completion_tokens' => $result['completiontokens'],
            'total_tokens' => $result['prompttokens'] + $result['completiontokens']];
        if (!$request->stream) {
            $message = ['role' => 'assistant', 'content' => $calls && $result['content'] === '' ? null : $result['content']];
            return [200, $head + ['object' => 'chat.completion', 'choices' => [['index' => 0,
                'message' => $message + ($calls ? ['tool_calls' => $calls] : []), 'finish_reason' => $finish]], 'usage' => $usage]];
        }
        if ($calls) {
            $send(['tool_calls' => array_map(static fn(int $i, array $call): array
                => ['index' => $i] + $call, array_keys($calls), $calls)]);
        }
        $send([], $finish);
        if ($request->usage) {
            ($this->write)($head + ['object' => 'chat.completion.chunk', 'choices' => [], 'usage' => $usage]);
        }
        ($this->write)('[DONE]');
        return null;
    }

    /**
     * Tokens of a text the model did not count.
     *
     * @param int $characters Characters.
     * @return int
     */
    private static function estimate(int $characters): int {
        return (int)ceil($characters / 4);
    }

    /**
     * Calls of tools as programs expect them.
     *
     * @param array $calls Calls from the hub.
     * @return array
     */
    private static function calls(array $calls): array {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        return array_map(static fn(array $call): array => ['id' => 'call_' . random_string(16), 'type' => 'function',
            'function' => ['name' => $call['name'], 'arguments' => (string)json_encode((object)$call['arguments'], $flags)],
        ], array_values($calls));
    }

    /**
     * What a program is told about an error. Addresses and names of servers stay here.
     *
     * @param \Throwable $e Error.
     * @return refusal
     */
    private static function explain(\Throwable $e): refusal {
        if ($e instanceof refusal) {
            return $e;
        }
        if ($e instanceof \local_privateai\policy_exception) {
            return new refusal(503, 'ai_resting', 'AI is paused on this site. Try again later.');
        }
        $code = $e instanceof \moodle_exception ? $e->errorcode : '';
        if (in_array($code, self::RESTING, true)) {
            return new refusal(503, 'ai_off', 'AI is switched off for this gateway.');
        }
        if ($code === 'error:refused') {
            return new refusal(429, 'refused', 'A rule of this site refused the request.');
        }
        // Details are for administrators: X-ray shows the failed step.
        debugging('tool_privateai_gateway: ' . $e->getMessage(), DEBUG_DEVELOPER);
        return $code !== '' ? new refusal(502, 'model_error', 'The AI server did not give a usable answer.')
            : new refusal(500, 'internal_error', 'Unexpected error.');
    }
}
