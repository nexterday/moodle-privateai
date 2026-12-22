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

namespace local_privateai\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_privateai\local\policy;

/**
 * Switch a site-wide breaker on or off (local_privateai_breaker_set).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class breaker_set extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'breaker' => new external_value(PARAM_ALPHA, 'pause, lockdown or grounded'),
            'active' => new external_value(PARAM_BOOL, 'Switch on or off'),
            'reason' => new external_value(PARAM_TEXT, 'Reason shown to staff', VALUE_DEFAULT, ''),
            'until' => new external_value(PARAM_INT, 'End time, 0 to switch off by hand', VALUE_DEFAULT, 0),
            'from' => new external_value(PARAM_INT, 'Lockdown: start time, 0 for now', VALUE_DEFAULT, 0),
            'scope' => new external_value(PARAM_ALPHA, 'Lockdown: site or exams', VALUE_DEFAULT, policy::SCOPE_SITE),
            'categories' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Course category'),
                'Lockdown: categories of the scope exams',
                VALUE_DEFAULT,
                []
            ),
            'teachers' => new external_value(PARAM_BOOL, 'Lockdown: teachers keep AI', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Switch a breaker.
     *
     * @param string $breaker Breaker.
     * @param bool $active New state.
     * @param string $reason Reason.
     * @param int $until End time.
     * @param int $from Start time.
     * @param string $scope Scope.
     * @param int[] $categories Categories.
     * @param bool $teachers Whether teachers keep AI.
     * @return array
     */
    public static function execute(
        string $breaker,
        bool $active,
        string $reason = '',
        int $until = 0,
        int $from = 0,
        string $scope = policy::SCOPE_SITE,
        array $categories = [],
        bool $teachers = false
    ): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            compact('breaker', 'active', 'reason', 'until', 'from', 'scope', 'categories', 'teachers')
        );
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/privateai:breakers', $context);
        policy::set($params['breaker'], (bool)$params['active'], $params);
        $state = policy::get($params['breaker']);
        return ['on' => $state['on'], 'active' => $state['active'], 'since' => $state['since'], 'until' => $state['until'],
            'canundo' => policy::can_undo($params['breaker'])];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'on' => new external_value(PARAM_BOOL, 'Switched on and not ended'),
            'active' => new external_value(PARAM_BOOL, 'Applies right now'),
            'since' => new external_value(PARAM_INT, 'Time of the last change'),
            'until' => new external_value(PARAM_INT, 'End time, 0 for none'),
            'canundo' => new external_value(PARAM_BOOL, 'Whether the last change can be taken back'),
        ]);
    }
}
