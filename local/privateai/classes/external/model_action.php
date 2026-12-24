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
use local_privateai\local\diagnostics;
use local_privateai\local\index_build;
use local_privateai\local\model_manager;
use local_privateai\server_exception;

/**
 * Buttons of the Model Manager (local_privateai_model_action).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class model_action extends external_api {
    /** @var string[] Errors whose message already says what to do. */
    private const CLEAR_ERRORS = ['error:connectiongone', 'error:fixedinconfig', 'error:modelinuse', 'error:modelname',
        'error:modelnotinstalled'];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action' => new external_value(PARAM_ALPHA, 'pull, delete, cancel, use or cancelbuild'),
            'model' => new external_value(PARAM_TEXT, 'Model, for pull, delete and use', VALUE_DEFAULT, ''),
            'connectionid' => new external_value(PARAM_INT, 'Ollama connection, 0 for the main AI server', VALUE_DEFAULT, 0),
            'purpose' => new external_value(PARAM_ALPHA, 'chat, embed or vision, for use', VALUE_DEFAULT, ''),
            'id' => new external_value(PARAM_INT, 'Download, for cancel', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Do what a button says.
     *
     * @param string $action Action.
     * @param string $model Model.
     * @param int $connectionid Connection.
     * @param string $purpose Purpose.
     * @param int $id Download.
     * @return array
     */
    public static function execute(
        string $action,
        string $model = '',
        int $connectionid = 0,
        string $purpose = '',
        int $id = 0
    ): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            compact('action', 'model', 'connectionid', 'purpose', 'id')
        );
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/privateai:manage', $context);
        $model = $params['model'];
        $connectionid = (int)$params['connectionid'];
        $id = (int)$params['id'];
        try {
            switch ($params['action']) {
                case 'pull':
                    $id = model_manager::pull($model, $connectionid);
                    return self::result(true, get_string('models:pullqueued', 'local_privateai', s($model)), $id);
                case 'delete':
                    model_manager::delete($model, $connectionid);
                    return self::result(true, get_string('models:deleted', 'local_privateai', s($model)));
                case 'cancel':
                    model_manager::cancel($id);
                    return self::result(true, get_string('modelop:cancelled', 'local_privateai'), $id);
                case 'use':
                    $building = model_manager::use_for($model, $connectionid, $params['purpose']);
                    $key = $building ? 'models:useafterbuild' : 'models:used';
                    return self::result(true, get_string($key, 'local_privateai', s($model)));
                case 'cancelbuild':
                    index_build::cancel();
                    return self::result(true, get_string('build:cancelled', 'local_privateai'));
            }
        } catch (\invalid_parameter_exception $e) {
            throw $e;
        } catch (\moodle_exception $e) {
            $clear = in_array($e->errorcode, self::CLEAR_ERRORS, true);
            return self::result(false, $clear ? server_exception::detail_of($e) : diagnostics::explain($e));
        }
        throw new \invalid_parameter_exception('Unknown action.');
    }

    /**
     * Result.
     *
     * @param bool $ok Whether it worked.
     * @param string $message Message.
     * @param int $id Download.
     * @return array
     */
    private static function result(bool $ok, string $message, int $id = 0): array {
        return ['ok' => $ok, 'message' => $message, 'id' => $id];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Whether it worked'),
            'message' => new external_value(PARAM_RAW, 'Plain-language result'),
            'id' => new external_value(PARAM_INT, 'Download, 0 for other actions'),
        ]);
    }
}
