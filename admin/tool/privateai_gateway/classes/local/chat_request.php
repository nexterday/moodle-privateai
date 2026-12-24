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

/**
 * Turns the body of a chat request into messages of the hub.
 *
 * What cannot be done is refused with a reason. Two wishes are passed over, because nearly every program sends them and the
 * answer is still right without: the limit of the length and the settings for sampling other than the temperature.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class chat_request {
    /** @var string[] Parts of a schema that are lists. Everything else that is empty is an object. */
    private const LISTS = ['required', 'enum', 'examples', 'type', 'allOf', 'anyOf', 'oneOf', 'prefixItems', 'default', 'const'];

    /** @var int Most messages. */
    private const MESSAGES = 200;

    /** @var int Most characters of all messages. A model drops the beginning of longer texts without a word. */
    public const CHARACTERS = 45000;

    /** @var int From this length on the model needs more room than usual. */
    private const LONG = 9000;

    /** @var int Most tools. */
    private const TOOLS = 64;

    /** @var int Characters used so far. */
    private int $used = 0;

    /** @var int Characters of the whole request. */
    public readonly int $characters;

    /** @var array Messages for the hub. */
    public readonly array $messages;

    /** @var array Options for the hub. */
    public readonly array $options;

    /** @var bool Whether the answer is sent piece by piece. */
    public readonly bool $stream;

    /** @var bool Whether the numbers of tokens follow at the end of a stream. */
    public readonly bool $usage;

    /**
     * Constructor.
     *
     * @param array $body Body of the request.
     * @throws refusal
     */
    public function __construct(array $body) {
        $list = $body['messages'] ?? null;
        if (!is_array($list) || !$list || !array_is_list($list) || count($list) > self::MESSAGES) {
            throw self::invalid('messages must be a list with 1 to ' . self::MESSAGES . ' entries.');
        }
        if ((int)(is_scalar($body['n'] ?? 1) ? $body['n'] ?? 1 : 0) !== 1) {
            throw self::invalid('Only one answer per request is possible (n = 1).');
        }
        $this->messages = array_map(fn(mixed $message): array => $this->message($message), $list);
        $options = $this->tools($body) + $this->format($body);
        if (isset($body['temperature'])) {
            if (!is_numeric($body['temperature'])) {
                throw self::invalid('temperature must be a number.');
            }
            $options['temperature'] = max(0.0, min(2.0, (float)$body['temperature']));
        }
        if ($this->used > self::CHARACTERS) {
            throw new refusal(400, 'context_length_exceeded', 'The messages are longer than ' . self::CHARACTERS . ' characters.');
        }
        $this->characters = $this->used;
        $this->options = $options + ['longtext' => $this->used > self::LONG];
        $this->stream = !empty($body['stream']);
        $this->usage = is_array($body['stream_options'] ?? null) && !empty($body['stream_options']['include_usage']);
    }

    /**
     * One message.
     *
     * @param mixed $message Message.
     * @return array
     */
    private function message(mixed $message): array {
        $role = is_array($message) ? ($message['role'] ?? '') : '';
        // The newer name for the same role.
        $role = $role === 'developer' ? 'system' : $role;
        if (!in_array($role, ['system', 'user', 'assistant', 'tool'], true)) {
            throw self::invalid('Every message needs the role system, developer, user, assistant or tool.');
        }
        $out = ['role' => $role, 'content' => $this->text($message['content'] ?? null, $role)];
        if ($role === 'tool') {
            $out['tool_call_id'] = $this->short($message['tool_call_id'] ?? '', 'tool_call_id');
            $out['name'] = $this->short($message['name'] ?? '', 'name', true);
        }
        if ($role === 'assistant' && !empty($message['tool_calls'])) {
            $out['tool_calls'] = $this->calls($message['tool_calls']);
        }
        return $out;
    }

    /**
     * Text of a message.
     *
     * @param mixed $content Text, or a list of parts.
     * @param string $role Role.
     * @return string
     */
    private function text(mixed $content, string $role): string {
        if (is_array($content) && array_is_list($content)) {
            $parts = [];
            foreach ($content as $part) {
                if (!is_array($part) || ($part['type'] ?? '') !== 'text' || !is_string($part['text'] ?? null)) {
                    throw self::invalid('This gateway takes text only, no pictures, sound or files.');
                }
                $parts[] = $part['text'];
            }
            $content = implode("\n", $parts);
        }
        if ($content === null && $role === 'assistant') {
            $content = '';
        }
        if (!is_string($content)) {
            throw self::invalid('content must be a text.');
        }
        $this->used += \core_text::strlen($content);
        return $content;
    }

    /**
     * Calls of tools in an earlier answer.
     *
     * @param mixed $calls Calls.
     * @return array
     */
    private function calls(mixed $calls): array {
        if (!is_array($calls) || count($calls) > self::TOOLS) {
            throw self::invalid('tool_calls must be a list.');
        }
        $out = [];
        foreach (array_values($calls) as $call) {
            $function = is_array($call) && is_array($call['function'] ?? null) ? $call['function'] : [];
            $arguments = is_string($function['arguments'] ?? null) ? $function['arguments'] : '{}';
            $this->used += \core_text::strlen($arguments);
            $decoded = json_decode($arguments, true, 32);
            $out[] = [
                'id' => $this->short($call['id'] ?? '', 'tool_calls.id'),
                'name' => $this->short($function['name'] ?? '', 'tool_calls.function.name'),
                'arguments' => is_array($decoded) ? $decoded : [],
            ];
        }
        return $out;
    }

    /**
     * Tools the model may ask for. The program runs them, never this site.
     *
     * @param array $body Body.
     * @return array Options for the hub.
     */
    private function tools(array $body): array {
        $tools = $body['tools'] ?? [];
        if (!$tools || ($body['tool_choice'] ?? '') === 'none') {
            return [];
        }
        if (!is_array($tools) || !array_is_list($tools) || count($tools) > self::TOOLS) {
            throw self::invalid('tools must be a list with at most ' . self::TOOLS . ' entries.');
        }
        foreach ($tools as $tool) {
            if (!is_array($tool) || ($tool['type'] ?? '') !== 'function' || !is_string($tool['function']['name'] ?? null)) {
                throw self::invalid('Every tool must be a function with a name.');
            }
        }
        $this->used += \core_text::strlen((string)json_encode($tools));
        return ['tools' => self::objects($tools)];
    }

    /**
     * Form of the answer.
     *
     * @param array $body Body.
     * @return array Options for the hub.
     */
    private function format(array $body): array {
        $format = $body['response_format'] ?? null;
        $type = is_array($format) ? ($format['type'] ?? '') : 'text';
        if ($type === 'text') {
            return [];
        }
        if ($type === 'json_object') {
            return ['format' => 'json'];
        }
        $schema = is_array($format['json_schema'] ?? null) ? ($format['json_schema']['schema'] ?? null) : null;
        if ($type !== 'json_schema' || !is_array($schema) || !$schema) {
            throw self::invalid('response_format must be text, json_object or json_schema with a schema.');
        }
        $this->used += \core_text::strlen((string)json_encode($schema));
        return ['format' => self::objects($schema)];
    }

    /**
     * Turn empty lists that stand for an empty object back into one. Reading JSON as arrays loses the difference, and strict
     * servers refuse a schema with "properties": [].
     *
     * @param array $schema Part of a schema.
     * @return array
     */
    private static function objects(array $schema): array {
        foreach ($schema as $name => $value) {
            if ($value === [] && !in_array($name, self::LISTS, true)) {
                $schema[$name] = new \stdClass();
            } else if (is_array($value)) {
                $schema[$name] = self::objects($value);
            }
        }
        return $schema;
    }

    /**
     * A name or an id.
     *
     * @param mixed $value Value.
     * @param string $field Name of the field, for the message.
     * @param bool $optional Whether it can be empty.
     * @return string
     */
    private function short(mixed $value, string $field, bool $optional = false): string {
        if (!is_string($value) || strlen($value) > 200 || ($value === '' && !$optional)) {
            throw self::invalid("$field must be a short text.");
        }
        return $value;
    }

    /**
     * A refusal because of the request itself.
     *
     * @param string $message Message.
     * @return refusal
     */
    private static function invalid(string $message): refusal {
        return new refusal(400, 'invalid_request', $message);
    }
}
