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

namespace local_aivideo\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_aivideo\local\dialogues;
use local_privateai\api;

/**
 * Have a turn of the partner read aloud (local_aivideo_speak_turn).
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class speak_turn extends external_api {
    use dialogue_access;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'dialogueid' => new external_value(PARAM_INT, 'Dialogue id'),
            'turnid' => new external_value(PARAM_INT, 'Turn id'),
        ]);
    }

    /**
     * Read a turn aloud.
     *
     * @param int $dialogueid Dialogue id.
     * @param int $turnid Turn id.
     * @return array
     */
    public static function execute(int $dialogueid, int $turnid): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('dialogueid', 'turnid'));
        [$practice, $dialogue] = self::open_dialogue($params['dialogueid']);
        api::require_calls_left('local_aivideo', $dialogue->userid);
        return ['audio' => base64_encode(dialogues::speak($practice, $dialogue, $params['turnid']))];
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
