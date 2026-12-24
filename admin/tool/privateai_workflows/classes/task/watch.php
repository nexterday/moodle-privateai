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

use local_privateai\server_exception;
use tool_privateai_workflows\local\items;
use tool_privateai_workflows\local\recipe;
use tool_privateai_workflows\local\rules;
use tool_privateai_workflows\local\runner;

/**
 * Looks every quarter of an hour whether a recipe has something to do.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class watch extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:watch', recipe::COMPONENT);
    }

    #[\Override]
    public function execute(): void {
        items::clean();
        if (recipe::is_paused()) {
            return;
        }
        foreach (rules::active() as $rule) {
            if (!recipe::is_allowed($rule->recipe)) {
                continue;
            }
            try {
                runner::look($rule);
            } catch (\Throwable $e) {
                // One course with a problem does not hold up the others.
                mtrace(recipe::COMPONENT . ': recipe ' . $rule->id . ' failed: ' . server_exception::detail_of($e));
            }
        }
    }
}
