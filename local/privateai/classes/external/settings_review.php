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
 * Mark a section of the Settings Studio as looked through (local_privateai_settings_review).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_review extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'section' => new external_value(PARAM_ALPHA, 'Section'),
        ]);
    }

    /**
     * Mark the section.
     *
     * @param string $section Section.
     * @return array
     */
    public static function execute(string $section): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('section'));
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);
        settings_studio::mark_reviewed($params['section']);
        return ['pills' => settings_studio::pills($params['section'])];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'pills' => new external_multiple_structure(new external_single_structure([
                'style' => new external_value(PARAM_ALPHA, 'Bootstrap colour'),
                'label' => new external_value(PARAM_TEXT, 'State'),
            ]), 'New state of the section'),
        ]);
    }
}
