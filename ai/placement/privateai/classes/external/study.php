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

namespace aiplacement_privateai\external;

use aiplacement_privateai\local\gate;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_privateai\api;

/**
 * Prepares study material from an activity (aiplacement_privateai_study).
 *
 * @package    aiplacement_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class study extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the activity'),
            'tool' => new external_value(PARAM_ALPHA, 'summary, explain, flashcards or practice'),
        ]);
    }

    /**
     * Prepare study material. The text comes from the index of the site, never from the browser.
     *
     * @param int $contextid Context of the activity.
     * @param string $tool Study tool.
     * @return array
     */
    public static function execute(int $contextid, string $tool): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('contextid', 'tool'));
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        require_capability('aiplacement/privateai:use', $context);
        $userid = (int)$USER->id;
        if (!in_array($params['tool'], gate::tools($context, $userid), true)) {
            throw new \moodle_exception('error:notavailable', gate::COMPONENT);
        }
        // Moodle asks for this on the page only. Here it counts for requests from elsewhere, too.
        if (!\core_ai\manager::get_user_policy_status($userid)) {
            throw new \moodle_exception('error:policy', gate::COMPONENT);
        }
        // The answer can take long. Other pages of the user do not have to wait for it.
        \core\session\manager::write_close();
        $result = api::study($params['tool'], $context, ['userid' => $userid, 'component' => gate::COMPONENT]);
        return ['html' => $result['html']];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'html' => new external_value(PARAM_RAW, 'Result as cleaned HTML'),
        ]);
    }
}
