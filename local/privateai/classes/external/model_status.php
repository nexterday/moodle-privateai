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
use local_privateai\local\index_build;
use local_privateai\local\model_manager;

/**
 * Progress of downloads and of the new search index (local_privateai_model_status).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class model_status extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'connectionid' => new external_value(PARAM_INT, 'Ollama connection, 0 for the main AI server', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Read the progress.
     *
     * @param int $connectionid Connection.
     * @return array
     */
    public static function execute(int $connectionid = 0): array {
        $params = self::validate_parameters(self::execute_parameters(), ['connectionid' => $connectionid]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/privateai:manage', $context);
        $operations = array_map([model_manager::class, 'export'], model_manager::operations((int)$params['connectionid']));
        $build = index_build::export();
        return [
            'operations' => $operations,
            'build' => $build,
            'busy' => $build['active'] || in_array(true, array_column($operations, 'active'), true),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'operations' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Operation'),
                'model' => new external_value(PARAM_TEXT, 'Model'),
                'action' => new external_value(PARAM_ALPHA, 'pull or delete'),
                'active' => new external_value(PARAM_BOOL, 'Not finished yet'),
                'failed' => new external_value(PARAM_BOOL, 'Failed'),
                'percent' => new external_value(PARAM_INT, 'Progress in percent'),
                'message' => new external_value(PARAM_TEXT, 'Plain-language state'),
            ])),
            'build' => new external_single_structure([
                'active' => new external_value(PARAM_BOOL, 'A new index is being prepared'),
                'failed' => new external_value(PARAM_BOOL, 'The last build failed'),
                'percent' => new external_value(PARAM_INT, 'Progress in percent'),
                'title' => new external_value(PARAM_TEXT, 'What is being prepared'),
                'message' => new external_value(PARAM_TEXT, 'Plain-language state'),
            ]),
            'busy' => new external_value(PARAM_BOOL, 'Whether something is still going on'),
        ]);
    }
}
