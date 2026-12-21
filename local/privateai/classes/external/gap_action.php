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
use core_external\external_single_structure;
use core_external\external_value;
use local_privateai\local\gap_radar;

/**
 * Run the one-click action of a gap on the gap radar (local_privateai_gap_action).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gap_action extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'kind' => new external_value(PARAM_ALPHA, 'Kind of gap: ' . implode(', ', gap_radar::ACTIONS)),
        ]);
    }

    /**
     * Run the action.
     *
     * @param string $kind Kind of gap.
     * @return array
     */
    public static function execute(string $kind): array {
        ['kind' => $kind] = self::validate_parameters(self::execute_parameters(), ['kind' => $kind]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/privateai:manage', $context);
        if (!in_array($kind, gap_radar::ACTIONS, true)) {
            throw new \invalid_parameter_exception('Unknown gap.');
        }
        try {
            return ['ok' => true, 'message' => gap_radar::act($kind)];
        } catch (\moodle_exception $e) {
            return ['ok' => false, 'message' => \local_privateai\local\diagnostics::explain($e)];
        }
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Whether the action ran'),
            'message' => new external_value(PARAM_TEXT, 'What happened, in plain language'),
        ]);
    }
}
