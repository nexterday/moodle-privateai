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

namespace tool_privateai_workflows\local;

/**
 * A recipe: a trigger, an action and a few blanks. New ones are added here.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recipe {
    /** @var string Component, as the hub knows it. */
    public const COMPONENT = 'tool_privateai_workflows';

    /** @var string Capability to use recipes in a course. */
    public const CAPABILITY = 'tool/privateai_workflows:manage';

    /** @var string[] Recipes. */
    public const KEYS = ['reply', 'sheet', 'copy'];

    /** @var array<string, array> Trigger, action, and the blanks with default, lowest and highest value. */
    private const RECIPES = [
        'reply' => [trigger\unanswered_question::class, action\draft_reply::class,
            ['hours' => [24, 1, 336], 'limit' => [10, 1, 50]]],
        'sheet' => [trigger\low_quiz_grade::class, action\study_sheet::class,
            ['quiz' => [0, 0, PHP_INT_MAX], 'percent' => [50, 1, 100], 'limit' => [10, 1, 50]]],
        'copy' => [trigger\course_copied::class, action\check_copy::class, ['limit' => [10, 1, 50]]],
    ];

    /**
     * Constructor.
     *
     * @param string $key Key.
     * @param trigger\trigger $trigger Trigger.
     * @param action\action $action Action.
     * @param array $blanks Blanks with default, lowest and highest value.
     */
    private function __construct(
        /** @var string Key. */
        public readonly string $key,
        /** @var trigger\trigger Trigger. */
        public readonly trigger\trigger $trigger,
        /** @var action\action Action. */
        public readonly action\action $action,
        /** @var array Blanks. */
        public readonly array $blanks
    ) {
    }

    /**
     * A recipe.
     *
     * @param string $key Key.
     * @return self
     */
    public static function get(string $key): self {
        [$trigger, $action, $blanks] = self::RECIPES[$key] ?? throw new \moodle_exception('error:recipe', self::COMPONENT);
        return new self($key, new $trigger(), new $action(), $blanks);
    }

    /**
     * Whether administrators allow a recipe. Without a choice, all are.
     *
     * @param string $key Key.
     * @return bool
     */
    public static function is_allowed(string $key): bool {
        $allowed = get_config(self::COMPONENT, 'allowed');
        return $allowed === false || in_array($key, explode(',', (string)$allowed), true);
    }

    /**
     * Whether administrators paused all recipes.
     *
     * @return bool
     */
    public static function is_paused(): bool {
        return (bool)get_config(self::COMPONENT, 'paused');
    }

    /**
     * Fill the blanks. Missing or impossible values are replaced.
     *
     * @param array $values Values.
     * @return array<string, int>
     */
    public function fill(array $values): array {
        $filled = [];
        foreach ($this->blanks as $name => [$default, $least, $most]) {
            $filled[$name] = min($most, max($least, (int)($values[$name] ?? $default)));
        }
        return $filled;
    }

    /**
     * The recipe as one sentence.
     *
     * @param array $settings Filled blanks.
     * @return string Escaped.
     */
    public function sentence(array $settings): string {
        global $DB;
        $a = (object)$settings;
        if ($this->key === 'sheet') {
            $name = $a->quiz ? $DB->get_field('quiz', 'name', ['id' => $a->quiz]) : false;
            $a->quiz = $name === false ? get_string('anyquiz', self::COMPONENT) : format_string($name);
        }
        return get_string('sentence:' . $this->key, self::COMPONENT, $a);
    }
}
