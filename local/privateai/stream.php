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
 * With a poll id the text is saved for local_privateai_stream_poll instead, for web servers that hold streamed text
 * back; only the last event is sent here. With probe=1 administrators test whether the web server does that.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_OUTPUT_BUFFERING', true);
define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../config.php');

// A question in an address would end up in the logs of the web server and of every proxy on the way.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    die();
}

$probe = optional_param('probe', 0, PARAM_BOOL);
$question = $probe ? '' : required_param('question', PARAM_RAW);
$courseid = optional_param('courseid', 0, PARAM_INT);
$cmid = optional_param('cmid', 0, PARAM_INT);
$mode = optional_param('mode', '', PARAM_ALPHA);
$prompt = optional_param('prompt', '', PARAM_RAW);
$pollid = optional_param('pollid', '', PARAM_ALPHANUM);

// The activity has to be in the course whose settings and material are used.
\local_privateai\external\ask::scope_context($courseid, $cmid);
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
if ($probe) {
    require_capability('moodle/site:config', context_system::instance());
}
if ($context->contextlevel != CONTEXT_SYSTEM) {
    require_capability('local/privateai:use', $context);
}

$userid = (int)$USER->id;
\core\session\manager::write_close();
core_php_time_limit::raise(\local_privateai\config::timeout() * 4);
// A proxy may close a silent connection, but the browser still collects the answer with its poll id.
$partial = \local_privateai\local\partial_answer::is_valid_id($pollid)
    ? new \local_privateai\local\partial_answer($userid, $pollid) : null;
// A question that was stopped, or whose page was closed, ends below instead of in the middle of a word.
ignore_user_abort(true);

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

if ($probe) {
    // The events arrive one by one when nothing holds them back, and all together otherwise.
    for ($i = 1; $i <= 5; $i++) {
        local_privateai_sse('probe', $i);
        usleep(300000);
    }
    exit;
}

try {
    $result = \local_privateai\api::stream($question, function (string $type, $data) use ($partial) {
        if ($type === 'done') {
            return;
        }
        if ($type === 'cards') {
            $data = \local_privateai\local\calculation::clean_cards($data);
        }
        if ($type === 'sources') {
            $data = \local_privateai\local\passages::clean($data);
        }
        if ($partial) {
            $partial->event($type, $data);
        } else {
            local_privateai_sse($type, $data);
            if (connection_aborted()) {
                throw new moodle_exception('error:answerstopped', 'local_privateai');
            }
        }
    }, ['userid' => $userid, 'courseid' => $courseid, 'cmid' => $cmid, 'mode' => $mode,
        'prompt' => core_text::substr($prompt, 0, 2000)]);
    $html = \local_privateai\local\answer_html::render($result['answer'], $context);
    $sources = \local_privateai\local\passages::clean($result['sources']);
    $partial?->finish($html, $sources, $result['nosource']);
    local_privateai_sse('done', ['messageid' => $result['messageid'], 'html' => $html, 'sources' => $sources,
        'nosource' => $result['nosource']]);
} catch (\Throwable $e) {
    $message = \local_privateai\server_exception::message_for_user($e);
    if (!$e instanceof moodle_exception) {
        debugging('local_privateai stream: ' . $e->getMessage(), DEBUG_DEVELOPER);
    }
    $partial?->fail($message);
    local_privateai_sse('error', ['message' => $message]);
}
