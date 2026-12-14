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
 * Streams an answer as server-sent events over a POST request.
 *
 * The session is released before generation starts, so a long answer never blocks the user's other requests.
 * POST keeps questions out of web server access logs. Events: sources, token, tool, done (with the cleaned HTML),
 * error.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_OUTPUT_BUFFERING', true);
define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../config.php');

$question = required_param('question', PARAM_RAW);
$courseid = optional_param('courseid', 0, PARAM_INT);
$cmid = optional_param('cmid', 0, PARAM_INT);
$mode = optional_param('mode', '', PARAM_ALPHA);
$prompt = optional_param('prompt', '', PARAM_RAW);

if ($cmid) {
    [$course, $cm] = get_course_and_cm_from_cmid($cmid);
    require_login($course, false, $cm, false, true);
    $context = context_module::instance($cmid);
} else if ($courseid && $courseid != (int)SITEID) {
    require_login($courseid, false, null, false, true);
    $context = context_course::instance($courseid);
} else {
    require_login(null, false, null, false, true);
    $context = context_system::instance();
}
if (isguestuser()) {
    throw new require_login_exception('Guests cannot use the assistant.');
}
require_sesskey();
if ($context->contextlevel != CONTEXT_SYSTEM) {
    require_capability('local/privateai:use', $context);
}

$userid = (int)$USER->id;
\core\session\manager::write_close();
core_php_time_limit::raise(\local_privateai\config::timeout() * 4);
ignore_user_abort(false);

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store');
header('X-Accel-Buffering: no');
header('Content-Encoding: none');
while (ob_get_level() > 0) {
    ob_end_flush();
}

/**
 * Send one event.
 *
 * @param string $type Event type.
 * @param mixed $data Data.
 */
function local_privateai_sse(string $type, mixed $data): void {
    echo 'event: ' . $type . "\n" . 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n";
    flush();
}

// Padding for proxies that wait for a minimum body size before forwarding.
echo ':' . str_repeat(' ', 2048) . "\n\n";
flush();

try {
    $result = \local_privateai\api::stream($question, function (string $type, $data) {
        if ($type === 'done') {
            return;
        }
        if ($type === 'sources') {
            $data = array_map(fn($s) => ['index' => $s['index'], 'label' => format_string($s['label']),
                'url' => clean_param($s['url'], PARAM_URL)], $data);
        }
        local_privateai_sse($type, $data);
    }, ['userid' => $userid, 'courseid' => $courseid, 'cmid' => $cmid, 'mode' => $mode,
        'prompt' => core_text::substr($prompt, 0, 2000)]);
    local_privateai_sse('done', ['messageid' => $result['messageid'],
        'html' => format_text($result['answer'], FORMAT_MARKDOWN, ['context' => $context])]);
} catch (\Throwable $e) {
    $message = $e instanceof moodle_exception ? $e->getMessage() : get_string('error:generic', 'local_privateai');
    if (!$e instanceof moodle_exception) {
        debugging('local_privateai stream: ' . $e->getMessage(), DEBUG_DEVELOPER);
    }
    local_privateai_sse('error', ['message' => $message]);
}
