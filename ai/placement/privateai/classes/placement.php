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

namespace aiplacement_privateai;

use aiplacement_privateai\local\gate;

/**
 * Tells Moodle what this placement offers.
 *
 * Methods that only newer versions declare carry no Override attribute, because Moodle 5.0 does not know them.
 *
 * @package    aiplacement_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class placement extends \core_ai\placement {
    /**
     * Actions of Moodle an administrator can switch on and off here.
     *
     * @return array Class names.
     */
    public static function get_action_list(): array {
        return array_values(gate::ACTIONS);
    }

    /**
     * Whether the placement belongs in a context (Moodle 5.1 and later).
     *
     * @param \context $context Context.
     * @return bool
     */
    public static function is_available_in_context(\context $context): bool {
        return in_array((int)$context->contextlevel, [CONTEXT_COURSE, CONTEXT_MODULE], true);
    }

    /**
     * Actions for the settings of an activity (Moodle 5.1 and later).
     *
     * @param \context $context Context.
     * @param bool $checkcontext Whether the settings of the course and the activity count.
     * @return array List of action, buttontext and title.
     */
    public static function get_actions_available(\context $context, bool $checkcontext = true): array {
        $actions = [];
        foreach (gate::ACTIONS as $tool => $class) {
            if (!gate::is_action_on($context, $tool, $checkcontext)) {
                continue;
            }
            // The form of an activity adds one field for each entry, so an action the course assistance lists stays out.
            if (!$checkcontext && gate::is_listed_by_course_assistance($context, $class)) {
                continue;
            }
            $actions[] = [
                'action' => $class::get_basename(),
                'buttontext' => get_string('tool:' . $tool, gate::COMPONENT),
                'title' => get_string('tool:' . $tool . '_help', gate::COMPONENT),
            ];
        }
        return $actions;
    }
}
