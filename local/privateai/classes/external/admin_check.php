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

/**
 * Administrator checks used by the setup wizard and connection pages (local_privateai_admin_check).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_check extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action' => new external_value(PARAM_ALPHA, 'ping, models, pull, testchat, testembed or preview'),
            'connectionid' => new external_value(PARAM_INT, 'Connection, 0 for the built-in server', VALUE_DEFAULT, 0),
            'value' => new external_value(PARAM_TEXT, 'Model name for pull, endpoint for ping', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Run a check.
     *
     * @param string $action Action.
     * @param int $connectionid Connection.
     * @param string $value Value.
     * @return array
     */
    public static function execute(string $action, int $connectionid = 0, string $value = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('action', 'connectionid', 'value'));
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/privateai:manage', $context);
        \core_php_time_limit::raise(600);
        $id = (int)$params['connectionid'];
        try {
            if ($params['action'] === 'preview') {
                $connection = \local_privateai\local\connections::get($id);
                if (!$connection || $connection->kind !== 'source') {
                    throw new \invalid_parameter_exception('Not a knowledge source.');
                }
                $source = new \local_privateai\source\connection_source($connection);
                $records = $source->fetch(5);
                $documents = $source->map($records);
                $data = ['records' => array_slice($records, 0, 3), 'documents' => array_map(fn($d) => ['course' => $d->courseid,
                    'title' => $d->label, 'text' => shorten_text($d->text, 400), 'url' => $d->url], array_slice($documents, 0, 5))];
                return self::ok(get_string('conn:previewok', 'local_privateai', ['records' => count($records),
                    'documents' => count($documents)]), $data);
            }
            $backend = $params['value'] !== '' && $params['action'] === 'ping' && !$id
                ? new \local_privateai\ollama_client($params['value'])
                : \local_privateai\backend\factory::get($id);
            switch ($params['action']) {
                case 'ping':
                    $ms = $backend->ping();
                    return self::ok(get_string('check:pingok', 'local_privateai', $ms), ['ms' => $ms,
                        'local' => $backend->is_local()]);
                case 'models':
                    $models = $backend->list_models();
                    return self::ok(get_string('check:modelsok', 'local_privateai', count($models)), ['models' => $models]);
                case 'pull':
                    if (
                        !$backend instanceof \local_privateai\ollama_client || !preg_match(
                            '/^[a-z0-9._:\/-]+$/i',
                            $params['value']
                        )
                    ) {
                        throw new \invalid_parameter_exception('Invalid model.');
                    }
                    $backend->pull($params['value']);
                    \cache::make('local_privateai', 'models')->purge();
                    return self::ok(get_string('check:pullok', 'local_privateai', s($params['value'])), []);
                case 'testchat':
                    $start = microtime(true);
                    $result = $backend->chat(
                        [['role' => 'user', 'content' => 'Reply with the single word: ready']],
                        $params['value'] !== '' ? ['model' => $params['value']] : []
                    );
                    $ms = round((microtime(true) - $start) * 1000);
                    return self::ok(get_string('check:chatok', 'local_privateai', ['ms' => $ms,
                        'reply' => shorten_text($result['content'], 60)]), ['ms' => $ms]);
                case 'testembed':
                    $vector = $backend->embed(['Moodle'], $params['value'] !== '' ? $params['value'] : null)[0];
                    return self::ok(get_string('check:embedok', 'local_privateai', count($vector)), ['dims' => count($vector)]);
            }
            throw new \invalid_parameter_exception('Unknown action.');
        } catch (\invalid_parameter_exception $e) {
            throw $e;
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => \local_privateai\local\diagnostics::explain($e), 'data' => '{}'];
        }
    }

    /**
     * Success result.
     *
     * @param string $message Message.
     * @param array $data Data.
     * @return array
     */
    private static function ok(string $message, array $data): array {
        return ['ok' => true, 'message' => $message, 'data' => json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR
        )];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Success'),
            'message' => new external_value(PARAM_TEXT, 'Plain language result'),
            'data' => new external_value(PARAM_RAW, 'JSON details'),
        ]);
    }
}
