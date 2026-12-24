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

namespace tool_privateai_workflows\task;

use local_privateai\api;
use local_privateai\policy_exception;
use tool_privateai_workflows\local\recipe;
use tool_privateai_workflows\local\rules;
use tool_privateai_workflows\local\runner;

/**
 * Prepares the drafts of one recipe.
 *
 * Custom data: ruleid.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class prepare extends \core\task\adhoc_task {
    /** @var int Seconds until the next try when AI rests. */
    private const RESTING_DELAY = 600;

    /**
     * Queue the work of a recipe. It waits in line once.
     *
     * @param \stdClass $rule Rule.
     * @param int $delay Seconds to wait.
     */
    public static function queue(\stdClass $rule, int $delay = 0): void {
        $task = new self();
        $task->set_custom_data(['ruleid' => (int)$rule->id]);
        $task->set_component(recipe::COMPONENT);
        if ($delay) {
            $task->set_next_run_time(time() + $delay);
        }
        \core\task\manager::queue_adhoc_task($task, true);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:prepare', recipe::COMPONENT);
    }

    #[\Override]
    public function execute(): void {
        $rule = rules::by_id((int)$this->get_custom_data()->ruleid);
        // It can have been paused in the meantime.
        if (!$rule || !$rule->active || recipe::is_paused() || !recipe::is_allowed($rule->recipe) || !rules::owner_may($rule)) {
            return;
        }
        if (!api::may_run($this, ['userid' => (int)$rule->userid, 'context' => \context_course::instance($rule->courseid)])) {
            return;
        }
        try {
            runner::work($rule);
        } catch (policy_exception) {
            self::queue($rule, self::RESTING_DELAY);
        }
    }
}
