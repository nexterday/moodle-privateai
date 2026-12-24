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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_privateai\api;
use mod_aisimulator\local\attempts;
use mod_aisimulator\local\gate;
use mod_aisimulator\local\speech;
use mod_aisimulator\output\transcript;

/**
 * Say or write something in a simulation and get the answer (mod_aisimulator_send_turn).
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_turn extends external_api {
    use attempt_access;

    /**
     * Parameters. Without a text and a recording, the partner opens the conversation.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Attempt id'),
            'text' => new external_value(PARAM_RAW, 'What the learner typed, plain text', VALUE_DEFAULT, ''),
            'audio' => new external_value(PARAM_RAW, 'What the learner said, WebM, Ogg or MP4 as base64', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Say something.
     *
     * @param int $attemptid Attempt id.
     * @param string $text Text.
     * @param string $audio Recording, used instead of the text.
     * @return array
     */
    public static function execute(int $attemptid, string $text = '', string $audio = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('attemptid', 'text', 'audio'));
        [$simulation, $attempt] = self::open_attempt($params['attemptid']);
        api::require_calls_left(gate::COMPONENT, $attempt->userid);
        // A recording is written down only when there is still something to say.
        attempts::require_turn($simulation, $attempt);
        $isspoken = $params['audio'] !== '';
        $text = $isspoken ? speech::listen($simulation, $attempt->userid, $params['audio']) : $params['text'];
        $turns = attempts::say($simulation, $attempt->id, $text, $isspoken);
        return [
            'turns' => array_map(static fn(\stdClass $turn): array => ['id' => $turn->id, 'speaker' => $turn->speaker,
                'text' => $turn->turntext, 'sources' => array_map(transcript::source(...), $turn->sources)], $turns),
            'left' => max(0, $simulation->record->maxturns - attempts::count_learner(attempts::turns($attempt->id))),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'turns' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Turn id'),
                'speaker' => new external_value(PARAM_ALPHA, 'learner or partner'),
                'text' => new external_value(PARAM_RAW, 'Plain text'),
                'sources' => new external_multiple_structure(new external_single_structure([
                    'number' => new external_value(PARAM_INT, 'Number in the text'),
                    'label' => new external_value(PARAM_RAW, 'Name of the page, plain text'),
                    'url' => new external_value(PARAM_RAW, 'Address of the page'),
                ]), 'Material of the course a coach refers to'),
            ]), 'New turns'),
            'left' => new external_value(PARAM_INT, 'How often the learner can still speak'),
        ]);
    }
}
