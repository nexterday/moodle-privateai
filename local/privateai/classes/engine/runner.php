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

/**
 * Leads a task from the first request to its result. The engine says what to ask, and the hub asks the model.
 *
 * Nothing the engine sends is trusted: every question is checked, it can only name images of this task, and it cannot ask
 * without end.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class runner {
    /** @var int Highest number of questions to a model for one task, whatever the engine says. */
    public const MAX_STEPS = 40;

    /** @var int Messages in one question. A long conversation has one for each turn. */
    private const MAX_MESSAGES = 250;

    /** @var int Bytes of text in one question. */
    private const MAX_TEXT = 1000000;

    /** @var int Bytes of the state, which goes back to the engine as it came. */
    private const MAX_STATE = 2 * 1024 * 1024;

    /** @var string[] Roles a message can have. */
    private const ROLES = ['system', 'user', 'assistant'];

    /**
     * Constructor.
     *
     * @param \Closure $send Sends a body to the engine and returns its answer.
     * @param \Closure $ask Puts messages to a model, with the schema of the answer or null and options for the model, and
     *                      returns the text it wrote.
     */
    public function __construct(
        /** @var \Closure Way to the engine. */
        private readonly \Closure $send,
        /** @var \Closure Way to the model. */
        private readonly \Closure $ask,
    ) {
    }

    /**
     * Run a task.
     *
     * @param array $input Input of the task.
     * @param int $images How many images belong to it. They are numbered from 1.
     * @param int $maxsteps Highest number of questions to a model.
     * @return array Result of the task.
     * @throws \moodle_exception When the engine does not keep to the rules, or something on the way fails.
     */
    public function run(array $input, int $images = 0, int $maxsteps = self::MAX_STEPS): array {
        $body = ['input' => (object)$input, 'images' => $images];
        for ($step = 0; $step <= min(self::MAX_STEPS, $maxsteps); $step++) {
            $answer = ($this->send)($body);
            if (isset($answer['result'])) {
                return is_array($answer['result']) ? $answer['result'] : throw self::wrong();
            }
            [$messages, $schema, $options] = self::check($answer, $images);
            if ($step === min(self::MAX_STEPS, $maxsteps)) {
                break;
            }
            $body = ['state' => $answer['state'], 'answer' => ($this->ask)($messages, $schema, $options)];
        }
        throw new \moodle_exception('error:enginesteps', 'local_privateai');
    }

    /**
     * Check a question, and keep only what is known.
     *
     * @param array $answer Answer of the engine.
     * @param int $images How many images belong to the task.
     * @return array Messages, schema or null, and options for the model.
     */
    private static function check(array $answer, int $images): array {
        $ask = $answer['ask'] ?? null;
        $state = $answer['state'] ?? null;
        if (!is_array($ask) || !is_string($state) || strlen($state) > self::MAX_STATE) {
            throw self::wrong();
        }
        $list = $ask['messages'] ?? null;
        if (!is_array($list) || !$list || !array_is_list($list) || count($list) > self::MAX_MESSAGES) {
            throw self::wrong();
        }
        $messages = array_map(fn($message): array => self::message($message, $images), $list);
        if (array_sum(array_map(static fn(array $message): int => strlen($message['content']), $messages)) > self::MAX_TEXT) {
            throw self::wrong();
        }
        $schema = $ask['schema'] ?? null;
        if ($schema !== null && (!is_array($schema) || ($schema['type'] ?? '') !== 'object')) {
            throw self::wrong();
        }
        $wishes = is_array($ask['options'] ?? null) ? $ask['options'] : [];
        $options = ['longtext' => !empty($wishes['long'])];
        if (is_numeric($wishes['temperature'] ?? null)) {
            $options['temperature'] = min(2.0, max(0.0, (float)$wishes['temperature']));
        }
        return [$messages, $schema, $options];
    }

    /**
     * Check a message.
     *
     * @param mixed $message Message.
     * @param int $images How many images belong to the task.
     * @return array Keys role and content, and images (numbers) when there are some.
     */
    private static function message(mixed $message, int $images): array {
        if (
            !is_array($message) || !in_array($message['role'] ?? null, self::ROLES, true) || !is_string($message['content'] ?? null)
                || !is_array($message['images'] ?? [])
        ) {
            throw self::wrong();
        }
        $checked = ['role' => $message['role'], 'content' => $message['content']];
        foreach ($message['images'] ?? [] as $number) {
            if (!is_int($number) || $number < 1 || $number > $images) {
                throw self::wrong();
            }
            $checked['images'][$number] = $number;
        }
        if (isset($checked['images'])) {
            $checked['images'] = array_values($checked['images']);
        }
        return $checked;
    }

    /**
     * The error for an answer that makes no sense.
     *
     * @return \moodle_exception
     */
    private static function wrong(): \moodle_exception {
        return new \moodle_exception('error:engineresponse', 'local_privateai');
    }
}
