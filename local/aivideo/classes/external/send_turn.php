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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_aivideo\local\dialogues;
use local_privateai\api;

/**
 * Say something in a dialogue and get the answer of the partner (local_aivideo_send_turn).
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class send_turn extends external_api {
    use dialogue_access;

    /**
     * Parameters. Without a text and a recording, the partner opens the conversation.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'dialogueid' => new external_value(PARAM_INT, 'Dialogue id'),
            'text' => new external_value(PARAM_RAW, 'What the learner typed, plain text', VALUE_DEFAULT, ''),
            'audio' => new external_value(PARAM_RAW, 'What the learner said, WebM, Ogg or MP4 as base64', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Say something.
     *
     * @param int $dialogueid Dialogue id.
     * @param string $text Text.
     * @param string $audio Recording, used instead of the text.
     * @return array
     */
    public static function execute(int $dialogueid, string $text = '', string $audio = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('dialogueid', 'text', 'audio'));
        [$practice, $dialogue] = self::open_dialogue($params['dialogueid']);
        api::require_calls_left('local_aivideo', $dialogue->userid);
        $text = $params['audio'] === '' ? $params['text'] : dialogues::listen($practice, $dialogue, $params['audio']);
        $turns = dialogues::say($practice, $dialogue->id, $text);
        return [
            'turns' => array_map(static fn(\stdClass $turn): array =>
                ['id' => $turn->id, 'speaker' => $turn->speaker, 'text' => $turn->turntext], $turns),
            'left' => $practice->maxturns - dialogues::count_learner(dialogues::turns($dialogue->id)),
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
            ]), 'New turns'),
            'left' => new external_value(PARAM_INT, 'How often the learner can still speak'),
        ]);
    }
}
