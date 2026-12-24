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
use local_privateai\config;
use local_privateai\local\http_security;
use local_privateai\server_exception;

/**
 * One-click fixes of the setup wizard (local_privateai_setup_fix).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup_fix extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action' => new external_value(PARAM_ALPHA, 'planserver, allowserver, undoserver or streaming'),
            'value' => new external_value(
                PARAM_RAW_TRIMMED,
                'Address of the AI server, or live or poll for streaming',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Preview, apply or undo a fix.
     *
     * @param string $action Action.
     * @param string $value Value.
     * @return array
     */
    public static function execute(string $action, string $value = ''): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('action', 'value'));
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);
        try {
            return match ($params['action']) {
                'planserver' => self::plan($params['value']),
                'allowserver' => self::allow($params['value']),
                'undoserver' => self::undo(),
                'streaming' => self::streaming($params['value']),
                default => throw new \invalid_parameter_exception('Unknown action.'),
            };
        } catch (\invalid_parameter_exception $e) {
            throw $e;
        } catch (\moodle_exception $e) {
            return self::result(false, server_exception::detail_of($e));
        }
    }

    /**
     * What allowing a server would change.
     *
     * @param string $url Address.
     * @return array
     */
    private static function plan(string $url): array {
        $changes = [];
        foreach (http_security::plan($url) as $name => $change) {
            $changes[] = ['setting' => get_string($name, 'admin'), 'removed' => $change['removed'], 'added' => $change['added']];
        }
        return self::result(true, get_string($changes ? 'httpfix:needed' : 'httpfix:notneeded', 'local_privateai'), $changes);
    }

    /**
     * Allow a server.
     *
     * @param string $url Address.
     * @return array
     */
    private static function allow(string $url): array {
        http_security::allow($url);
        $ok = !http_security::is_blocked($url);
        return self::result($ok, get_string($ok ? 'httpfix:done' : 'httpfix:stillblocked', 'local_privateai'));
    }

    /**
     * Take the last change back.
     *
     * @return array
     */
    private static function undo(): array {
        http_security::undo();
        return self::result(true, get_string('httpfix:undone', 'local_privateai'));
    }

    /**
     * Save how answers reach the browser.
     *
     * @param string $mode live or poll.
     * @return array
     */
    private static function streaming(string $mode): array {
        if (!in_array($mode, [config::STREAM_LIVE, config::STREAM_POLL], true)) {
            throw new \invalid_parameter_exception('Unknown streaming mode.');
        }
        $before = (string)config::get('streamtransport', config::STREAM_LIVE);
        set_config('streamtransport', $mode, 'local_privateai');
        if ($before !== $mode) {
            add_to_config_log('streamtransport', $before, $mode, 'local_privateai');
        }
        return self::result(true, get_string('streamtest:' . $mode, 'local_privateai'));
    }

    /**
     * Build the result.
     *
     * @param bool $ok Success.
     * @param string $message Message.
     * @param array[] $changes Changes.
     * @return array
     */
    private static function result(bool $ok, string $message, array $changes = []): array {
        return ['ok' => $ok, 'message' => $message, 'changes' => $changes, 'canundo' => http_security::can_undo()];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $entries = fn(string $about) => new external_multiple_structure(new external_value(PARAM_TEXT, 'Entry'), $about);
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Success'),
            'message' => new external_value(PARAM_TEXT, 'Plain language result'),
            'changes' => new external_multiple_structure(new external_single_structure([
                'setting' => new external_value(PARAM_TEXT, 'Name of the Moodle setting'),
                'removed' => $entries('Entries that are taken out'),
                'added' => $entries('Entries that are added'),
            ])),
            'canundo' => new external_value(PARAM_BOOL, 'Whether the last change of the HTTP security settings can be undone'),
        ]);
    }
}
