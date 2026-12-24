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

namespace mod_aisimulator\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_privateai\api;
use mod_aisimulator\local\gate;
use mod_aisimulator\local\speech;

/**
 * Have an answer in a simulation read aloud (mod_aisimulator_speak_turn).
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class speak_turn extends external_api {
    use attempt_access;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Attempt id'),
            'turnid' => new external_value(PARAM_INT, 'Turn id'),
        ]);
    }

    /**
     * Read a turn aloud.
     *
     * @param int $attemptid Attempt id.
     * @param int $turnid Turn id.
     * @return array
     */
    public static function execute(int $attemptid, int $turnid): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('attemptid', 'turnid'));
        [$simulation, $attempt] = self::open_attempt($params['attemptid']);
        api::require_calls_left(gate::COMPONENT, $attempt->userid);
        return ['audio' => base64_encode(speech::speak($simulation, $attempt, $params['turnid']))];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['audio' => new external_value(PARAM_RAW, 'MP3 as base64')]);
    }
}
