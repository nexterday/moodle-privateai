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

namespace tool_privateai_workflows\local\action;

use local_privateai\api;
use tool_privateai_workflows\local\audience;
use tool_privateai_workflows\local\recipe;

/**
 * An action that writes a draft from the material of the course.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class model_action implements action {
    /** @var string Task of the engine. */
    protected const TASK = '';

    /** @var string How the hub calls topics in forums. */
    private const FORUM = 'forum_discussion';

    /** @var int Passages the model gets. */
    private const PASSAGES = 8;

    #[\Override]
    public function obstacle(\context_course $context): array {
        if (!api::is_enabled_for($context, 'teachertools') || !api::is_client_enabled(recipe::COMPONENT)) {
            return ['message' => get_string('off', recipe::COMPONENT), 'url' => null];
        }
        $engine = api::get_engine_state(static::TASK);
        return $engine['ready'] ? ['message' => '', 'url' => null] : ['message' => $engine['message'], 'url' => $engine['url']];
    }

    #[\Override]
    public function hold(\stdClass $item): string {
        return audience::unreachable((int)$item->cmid, (int)$item->userid);
    }

    #[\Override]
    public function needs_teacher(): bool {
        return true;
    }

    /**
     * Material for a draft. It is searched as the learner, so that a draft never holds what the learner may not see. What only this
     * learner may see, such as own grades, stays out because others can read a draft. So do forums, where learners can be wrong.
     *
     * @param \stdClass $rule Rule.
     * @param \stdClass $item Item.
     * @param string $query What to look for.
     * @return array[] Passages with label, url and text.
     */
    protected static function passages(\stdClass $rule, \stdClass $item, string $query): array {
        $found = api::search(\core_text::substr($query, 0, 2000), ['userid' => (int)$item->userid,
            'courseid' => (int)$rule->courseid, 'limit' => 4 * self::PASSAGES, 'component' => recipe::COMPONENT]);
        $material = array_filter($found, static fn(array $passage): bool => $passage['shared'] && $passage['source'] !== self::FORUM
            && trim($passage['text']) !== '');
        return array_slice(array_values($material), 0, self::PASSAGES);
    }

    /**
     * Let the engine write the draft.
     *
     * @param \stdClass $rule Rule.
     * @param \stdClass $item Item.
     * @param array $input Input without the passages.
     * @param array[] $passages Passages.
     * @return array Result of the task.
     */
    protected static function write(\stdClass $rule, \stdClass $item, array $input, array $passages): array {
        $input['passages'] = array_map(static fn(array $passage): array => [
            'name' => \core_text::substr($passage['label'], 0, 300),
            'text' => \core_text::substr($passage['text'], 0, 8000),
        ], $passages);
        return api::run_task(static::TASK, $input, ['component' => recipe::COMPONENT, 'userid' => (int)$rule->userid,
            'context' => \context_module::instance($item->cmid)]);
    }

    /**
     * A sentence of the material with the place it comes from.
     *
     * @param mixed $evidence What the engine returned.
     * @param array[] $passages Passages.
     * @return array|null Keys text, label and url.
     */
    protected static function evidence(mixed $evidence, array $passages): ?array {
        $passage = is_array($evidence) ? ($passages[(int)($evidence['source'] ?? 0) - 1] ?? null) : null;
        return $passage ? ['text' => (string)($evidence['text'] ?? ''), 'label' => $passage['label'],
            'url' => (string)$passage['url']] : null;
    }

    /**
     * Figures that are not in the material.
     *
     * @param array $result Result of the task.
     * @return string[]
     */
    protected static function unsupported(array $result): array {
        return array_values(array_map('strval', array_filter((array)($result['unsupported'] ?? []), 'is_scalar')));
    }
}
