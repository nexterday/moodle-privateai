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

namespace local_aivideo\local;

use local_privateai\api;

/**
 * The partner in a speaking exercise: stays in the role a teacher gave it, at the level of the learner, and says afterwards what
 * went well and what can be said better. The Private AI Engine says what to ask the model and checks the answers.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class partner {
    /** @var string Task of the engine for the conversation. */
    public const TASK = 'language_partner';

    /** @var int Most corrections after a dialogue. */
    private const MAX_CORRECTIONS = 5;

    /** @var int Characters of a reply. */
    private const MAX_REPLY = 700;

    /** @var int Characters of a remark in the feedback. */
    private const MAX_REMARK = 400;

    /**
     * Constructor.
     *
     * @param \stdClass $practice Exercise.
     * @param int $userid Learner.
     */
    public function __construct(
        /** @var \stdClass Exercise. */
        private readonly \stdClass $practice,
        /** @var int Learner. */
        private readonly int $userid,
    ) {
    }

    /**
     * What the partner says next.
     *
     * @param \stdClass[] $turns What was said, empty to open the conversation.
     * @return string
     */
    public function reply(array $turns): string {
        try {
            $answer = $this->run(self::TASK, $turns, ['last' => dialogues::count_learner($turns) >= $this->practice->maxturns]);
        } catch (\moodle_exception $e) {
            throw $e->errorcode === 'error:structured' ? new \moodle_exception('error:noreply', 'local_aivideo') : $e;
        }
        $text = is_string($answer['text'] ?? null) ? chapters::tidy($answer['text'], self::MAX_REPLY) : '';
        return $text !== '' ? $text : throw new \moodle_exception('error:noreply', 'local_aivideo');
    }

    /**
     * What went well and what can be said better.
     *
     * @param \stdClass[] $turns What was said.
     * @return array Keys: praise, corrections (list with said, better and why) and next.
     */
    public function feedback(array $turns): array {
        $answer = $this->run('language_feedback', $turns, ['explain' => self::language_name(current_language())]);
        $list = array_filter(is_array($answer['corrections'] ?? null) ? $answer['corrections'] : [], 'is_array');
        $correction = static fn(array $item): array => ['said' => self::remark($item, 'said'),
            'better' => self::remark($item, 'better'), 'why' => self::remark($item, 'why')];
        return [
            'praise' => self::remark($answer, 'praise'),
            'corrections' => array_map($correction, array_slice(array_values($list), 0, self::MAX_CORRECTIONS)),
            'next' => self::remark($answer, 'next'),
        ];
    }

    /**
     * Have the engine do a task. It gets no names and no ids.
     *
     * @param string $task Name of the task.
     * @param \stdClass[] $turns What was said.
     * @param array $more Further input.
     * @return array Result.
     */
    private function run(string $task, array $turns, array $more): array {
        return api::run_task($task, $more + [
            'language' => self::language_name($this->practice->language),
            'level' => $this->practice->level,
            'role' => $this->practice->role,
            'situation' => $this->practice->situation,
            'goals' => $this->practice->goals,
            'turns' => array_map(static fn(\stdClass $turn): array =>
                ['speaker' => $turn->speaker, 'text' => $turn->turntext], array_values($turns)),
        ], ['component' => 'local_aivideo', 'userid' => $this->userid,
            'context' => \context_course::instance($this->practice->courseid)]);
    }

    /**
     * English name of a language.
     *
     * @param string $code Language code, with or without a country.
     * @return string
     */
    private static function language_name(string $code): string {
        $code = captions::language_code($code);
        return (string)(get_string_manager()->get_list_of_languages('en')[$code] ?? 'English');
    }

    /**
     * One remark in shape.
     *
     * @param array $answer Result or a part of it.
     * @param string $key Key.
     * @return string
     */
    private static function remark(array $answer, string $key): string {
        return is_string($answer[$key] ?? null) ? chapters::tidy($answer[$key], self::MAX_REMARK) : '';
    }
}
