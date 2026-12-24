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

/**
 * Answers programs outside of Moodle that speak the interface of OpenAI, for example api.php/v1/chat/completions.
 *
 * There is no session and no user here. The access key in the header decides, see local\keys::check().
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing -- Programs identify themselves with an access key.
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);
define('NO_OUTPUT_BUFFERING', true);

require(__DIR__ . '/../../../config.php');

use tool_privateai_gateway\local\gateway;

// Some web servers keep this header to themselves unless they are told to pass it on. X-Api-Key is the way around.
$sent = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$key = trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
if (preg_match('/^Bearer\s+(\S+)$/i', trim((string)$sent), $found)) {
    $key = $found[1];
}

core_php_time_limit::raise(\local_privateai\config::timeout() * 2);
// When a program hangs up, the request below ends in order and frees its place.
ignore_user_abort(true);

$started = false;
$write = static function (array|string $piece) use (&$started): void {
    if (!$started) {
        $started = true;
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-store');
        header('X-Accel-Buffering: no');
        header('Content-Encoding: none');
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
    }
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
    echo 'data: ' . (is_string($piece) ? $piece : json_encode($piece, $flags)) . "\n\n";
    flush();
    if (connection_aborted()) {
        throw new moodle_exception('error:answerstopped', 'local_privateai');
    }
};
$read = static fn(): string => (string)file_get_contents('php://input', false, null, 0, gateway::BYTES + 1);

$answer = (new gateway($key, getremoteaddr(''), $write))->answer(
    (string)($_SERVER['REQUEST_METHOD'] ?? ''),
    (string)get_file_argument(),
    $read
);
if ($answer) {
    [$status, $body] = $answer;
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    if ($status === 401) {
        header('WWW-Authenticate: Bearer');
    }
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        | JSON_PRESERVE_ZERO_FRACTION);
}
