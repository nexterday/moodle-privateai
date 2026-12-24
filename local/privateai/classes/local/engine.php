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

namespace local_privateai\local;

use local_privateai\engine\client;
use local_privateai\server_exception;

/**
 * The connection to the Private AI Engine. A site without one is complete; only features that need the engine wait for it.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class engine {
    /** @var string Kind and driver of the connection. */
    public const KIND = 'engine';

    /** @var string Task that shows whether everything works together. */
    public const DEMO = 'demo';

    /** @var int Shortest access key the engine takes. */
    public const MIN_KEY = 16;

    /** @var \stdClass|false|null Connection in use, false for none, null when not looked up yet in this request. */
    private static \stdClass|false|null $connection = null;

    /**
     * The connection in use: the first enabled one.
     *
     * @return \stdClass|null
     */
    public static function connection(): ?\stdClass {
        if (self::$connection === null) {
            $all = connections::get_all(self::KIND, true);
            self::$connection = reset($all);
        }
        return self::$connection ?: null;
    }

    /**
     * Forget the connection looked up, after connections changed.
     */
    public static function reset(): void {
        self::$connection = null;
    }

    /**
     * Whether an engine is connected.
     *
     * @return bool
     */
    public static function is_available(): bool {
        return self::connection() !== null;
    }

    /**
     * Whether the engine in use is on this server or the local network. True when there is none.
     *
     * @return bool
     */
    public static function is_local(): bool {
        $connection = self::connection();
        try {
            return !$connection || !client::is_outside((string)($connection->config['url'] ?? ''));
        } catch (\moodle_exception $e) {
            return false;
        }
    }

    /**
     * Client for a connection.
     *
     * @param \stdClass $connection Decoded connection.
     * @return client
     */
    public static function client(\stdClass $connection): client {
        return new client(
            (string)($connection->config['url'] ?? ''),
            (string)($connection->config['apikey'] ?? ''),
            (bool)$connection->allowremote
        );
    }

    /**
     * Client for the engine in use.
     *
     * @return client
     * @throws \moodle_exception When no engine is connected.
     */
    public static function current(): client {
        $connection = self::connection();
        return $connection ? self::client($connection) : throw new \moodle_exception('error:noengine', 'local_privateai');
    }

    /**
     * Names of the tasks the engine offered at the last check.
     *
     * @return string[]
     */
    public static function tasks(): array {
        return array_keys((array)(self::connection()->state['tasks'] ?? []));
    }

    /**
     * What the engine can train, as it said at the last check. Sends no request.
     *
     * @return array Keys available (bool), bases (names of models), least and most (numbers of examples).
     */
    public static function tuning(): array {
        $none = ['available' => false, 'bases' => [], 'least' => 50, 'most' => 5000];
        return (array)(self::connection()->state['tuning'] ?? []) + $none;
    }

    /**
     * Whether a feature that needs the engine can be used, and what to do when it cannot. Sends no request.
     *
     * @param string $task Task the feature needs, empty for any.
     * @return array Keys ready (bool), message (for the current user, empty when ready) and url (page where the user can solve
     *               it, null when somebody else has to).
     */
    public static function state(string $task = ''): array {
        $problem = match (true) {
            !self::is_available() => 'missing',
            $task !== '' && !in_array($task, self::tasks(), true) => 'old',
            default => '',
        };
        if ($problem === '') {
            return ['ready' => true, 'message' => '', 'url' => null];
        }
        $manages = has_capability('local/privateai:manage', \context_system::instance());
        return ['ready' => false, 'message' => get_string('engine:' . $problem . ($manages ? '_admin' : ''), 'local_privateai'),
            'url' => $manages ? new \moodle_url('/local/privateai/connections.php', [], 'lpai-engine') : null];
    }

    /**
     * Ask an engine whether it is ready. No text is sent.
     *
     * @param \stdClass $connection Decoded connection.
     * @return array Keys ok (bool) and message (plain language, with the fix when there is a problem).
     */
    public static function check(\stdClass $connection): array {
        try {
            $status = self::client($connection)->status();
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => self::explain($e, $connection)];
        }
        connections::set_state($connection->id, $status);
        self::reset();
        return ['ok' => true, 'message' => get_string('engine:ready' . ($status['video'] ? '_video' : ''), 'local_privateai', [
            'version' => s($status['version']), 'tasks' => s(implode(', ', array_keys($status['tasks']))) ?: '-'])];
    }

    /**
     * Check an engine and remember the outcome on its connection.
     *
     * @param \stdClass $connection Decoded connection.
     * @return array See check().
     */
    public static function test(\stdClass $connection): array {
        $result = self::check($connection);
        connections::set_status($connection->id, get_string('media:status', 'local_privateai', [
            'time' => userdate(time()), 'message' => $result['message']]));
        return $result;
    }

    /**
     * Have the engine and the model work together on a made-up sentence.
     *
     * @return array Keys ok (bool) and message.
     */
    public static function try_out(): array {
        $c = 'local_privateai';
        \core_php_time_limit::raise(600);
        try {
            $result = \local_privateai\api::run_task(self::DEMO, ['text' => get_string('engine:sample', $c)]);
        } catch (\Throwable $e) {
            $connection = self::connection();
            return ['ok' => false, 'message' => $connection ? self::explain($e, $connection) : server_exception::detail_of($e)];
        }
        $words = array_filter((array)($result['words'] ?? []), 'is_string');
        if (empty($result['complete']) || !is_string($result['title'] ?? null) || !$words) {
            return ['ok' => false, 'message' => get_string('engine:tried_poor', $c)];
        }
        return ['ok' => true, 'message' => get_string('engine:tried', $c, [
            'title' => s($result['title']), 'words' => s(implode(', ', $words))])];
    }

    /**
     * Explain an error in plain language.
     *
     * @param \Throwable $e Error.
     * @param \stdClass $connection Decoded connection.
     * @return string
     */
    private static function explain(\Throwable $e, \stdClass $connection): string {
        $code = diagnostics::code($e);
        if ($code === 'blocked' && $e instanceof \moodle_exception && $e->errorcode === 'error:blocked') {
            $url = (string)($connection->config['url'] ?? '');
            $port = parse_url($url, PHP_URL_PORT) ?: (client::is_encrypted($url) ? 443 : 80);
            return get_string('engine:blocked', 'local_privateai', [
                'host' => s((string)parse_url($url, PHP_URL_HOST)), 'port' => $port]);
        }
        return str_starts_with($code, 'error:engine') ? server_exception::detail_of($e) : diagnostics::explain($e);
    }
}
