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

use local_privateai\policy_exception;
use local_privateai\server_exception;
use tool_privateai_workflows\task\prepare;

/**
 * Runs the recipes in the background.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class runner {
    /** @var int How often something is tried before it counts as failed. */
    private const MAX_TRIES = 5;

    /**
     * Look for new occurrences of a recipe.
     *
     * @param \stdClass $rule Rule.
     */
    public static function look(\stdClass $rule): void {
        global $DB;
        if (!rules::owner_may($rule)) {
            rules::pause($rule, 0, true);
            return;
        }
        $now = time();
        $recipe = recipe::get($rule->recipe);
        // One day back, because a grade or a copy can become visible later than its time says. Nothing is handled twice.
        $from = max((int)$rule->timeactive, (int)$rule->timechecked - DAYSECS);
        items::add($rule, $recipe->trigger->find((int)$rule->courseid, $rule->settings, (int)$rule->userid, $from, $now));
        $DB->set_field(rules::TABLE, 'timechecked', $now, ['id' => $rule->id]);
        if (self::left_today($rule) && items::of($rule, [items::WAITING], 'id', 1)) {
            prepare::queue($rule);
        }
        messenger::drafts($rule);
    }

    /**
     * Prepare what waits, as far as the limit of the recipe allows.
     *
     * @param \stdClass $rule Rule.
     * @throws policy_exception When AI was paused meanwhile.
     */
    public static function work(\stdClass $rule): void {
        $recipe = recipe::get($rule->recipe);
        if ($recipe->action->obstacle(\context_course::instance($rule->courseid))['message'] !== '') {
            // Waiting items stay. They are prepared when the engine is back.
            return;
        }
        foreach (items::of($rule, [items::WAITING], 'tries, id') as $item) {
            if (!self::left_today($rule)) {
                break;
            }
            if (
                !$recipe->trigger->still_holds($item, $rule->settings)
                || !$recipe->trigger->may_see($item, (int)$rule->userid)
            ) {
                items::update($item, ['status' => items::DROPPED, 'timedone' => time()]);
                continue;
            }
            if (!self::prepare($rule, $recipe, $item)) {
                // The next quarter of an hour starts with another one, so that a server that is down does not use up all tries.
                break;
            }
        }
        messenger::drafts($rule);
    }

    /**
     * How many more may be prepared within 24 hours.
     *
     * @param \stdClass $rule Rule.
     * @return int
     */
    private static function left_today(\stdClass $rule): int {
        global $DB;
        $used = $DB->count_records_select(
            items::TABLE,
            'ruleid = :rule AND timeready > :since',
            ['rule' => $rule->id, 'since' => time() - DAYSECS]
        );
        return max(0, $rule->settings['limit'] - $used);
    }

    /**
     * Prepare one item.
     *
     * @param \stdClass $rule Rule.
     * @param recipe $recipe Recipe.
     * @param \stdClass $item Item.
     * @return bool Whether it worked.
     */
    private static function prepare(\stdClass $rule, recipe $recipe, \stdClass $item): bool {
        try {
            $content = $recipe->action->prepare($rule, $item);
        } catch (policy_exception $e) {
            // AI rests. That is not the fault of the item.
            throw $e;
        } catch (\Throwable $e) {
            mtrace(recipe::COMPONENT . ': item ' . $item->id . ' failed: ' . server_exception::detail_of($e));
            $changes = ['tries' => $item->tries + 1];
            if ($changes['tries'] >= self::MAX_TRIES) {
                $changes += ['status' => items::FAILED, 'content' => ['error' => server_exception::message_for_user($e)],
                    'timeready' => time()];
            }
            items::update($item, $changes);
            return false;
        }
        $ready = $recipe->action->needs_teacher();
        items::update($item, ['status' => $ready ? items::READY : items::DONE, 'content' => $content, 'timeready' => time(),
            'timedone' => $ready ? 0 : time()]);
        return true;
    }
}
