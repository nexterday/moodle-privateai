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
use local_privateai\local\settings_studio;

/**
 * Check or save changes of the Settings Studio (local_privateai_settings_save).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_save extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'changes' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_ALPHANUMEXT, 'Setting, without the plugin name'),
                'data' => new external_value(PARAM_RAW, 'Form fields of the setting, URL encoded'),
            ])),
            'acknowledged' => new external_multiple_structure(
                new external_value(PARAM_ALPHANUMEXT, 'Setting'),
                'Settings whose consequences the administrator confirmed',
                VALUE_DEFAULT,
                []
            ),
            'preview' => new external_value(PARAM_BOOL, 'Only check and describe the changes', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Check or save.
     *
     * @param array $changes Changes.
     * @param string[] $acknowledged Confirmed settings.
     * @param bool $preview Whether to save nothing.
     * @return array
     */
    public static function execute(array $changes, array $acknowledged = [], bool $preview = false): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('changes', 'acknowledged', 'preview'));
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);
        $data = array_column($params['changes'], 'data', 'name');
        if ($params['preview']) {
            $plan = settings_studio::plan($data);
            $ok = !array_filter(array_column($plan, 'error'));
            return ['ok' => $ok, 'saved' => 0, 'changes' => $plan,
                'message' => $ok ? '' : get_string('studio:invalid', 'local_privateai')];
        }
        $result = settings_studio::save($data, $params['acknowledged']);
        if ($result['ok'] && $result['saved']) {
            // Shown when the page loads again with the new values.
            \core\notification::success($result['message']);
        }
        return $result;
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Whether everything is valid, or saved'),
            'saved' => new external_value(PARAM_INT, 'Number of saved settings'),
            'message' => new external_value(PARAM_TEXT, 'Result in words'),
            'changes' => new external_multiple_structure(new external_single_structure([
                'name' => new external_value(PARAM_ALPHANUMEXT, 'Setting'),
                'label' => new external_value(PARAM_RAW, 'Name on the page, plain text'),
                'section' => new external_value(PARAM_ALPHA, 'Section'),
                'serious' => new external_value(PARAM_BOOL, 'Serious setting'),
                'acknowledge' => new external_value(PARAM_BOOL, 'Has to be confirmed on its own'),
                'affects' => new external_value(PARAM_RAW, 'What the change does, plain text'),
                'before' => new external_value(PARAM_RAW, 'Value now, plain text'),
                'after' => new external_value(PARAM_RAW, 'New value, plain text'),
                'error' => new external_value(PARAM_RAW, 'Why it cannot be saved, plain text'),
            ]), 'Changes, serious ones first'),
        ]);
    }
}
