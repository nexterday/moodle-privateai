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
use local_privateai\local\passages;

/**
 * Read a passage an answer relies on (local_privateai_get_passage).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_passage extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'type' => new external_value(PARAM_ALPHANUMEXT, 'Type of the source, from the answer'),
            'id' => new external_value(PARAM_INT, 'Id of the source, from the answer'),
            'hash' => new external_value(PARAM_ALPHANUM, 'Hash of the passage, from the answer'),
        ]);
    }

    /**
     * Read a passage. Nothing in the parameters is trusted: they only say which passage is meant.
     *
     * @param string $type Type.
     * @param int $id Id.
     * @param string $hash Hash.
     * @return array
     */
    public static function execute(string $type, int $id, string $hash): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('type', 'id', 'hash'));
        self::validate_context(\context_system::instance());
        if (isguestuser()) {
            throw new \require_login_exception('Guests cannot use the assistant.');
        }
        $passage = passages::read($params['type'], $params['id'], $params['hash'], (int)$USER->id);
        return ['label' => \local_privateai\helper::source_label($passage['label']),
            'url' => clean_param($passage['url'], PARAM_URL)] + $passage;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'state' => new external_value(PARAM_ALPHA, 'ok, changed or gone'),
            'label' => new external_value(PARAM_RAW, 'Title of the source, plain text'),
            'url' => new external_value(PARAM_URL, 'Link to the source'),
            'text' => new external_value(PARAM_RAW, 'Passage as plain text, word for word. Escape it before output'),
        ]);
    }
}
