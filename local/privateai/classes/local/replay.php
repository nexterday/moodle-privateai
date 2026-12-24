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

use local_privateai\assistant;
use local_privateai\event\trace_replayed;
use local_privateai\external\ask;
use local_privateai\server_exception;

/**
 * Replay sandbox: ask a question the way a chosen person would, to see what they would get.
 *
 * The answer may contain anything that person can see, so this needs the same permission as logging in as them.
 * Nothing is stored for the person: no conversation, no question event and no usage. The trace and the usage belong to
 * the administrator who ran the replay, and an event records who was tested.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class replay {
    /**
     * Throw unless the current user may see the site as another user does.
     *
     * @param int $userid User to test as.
     * @return \stdClass The user.
     * @throws \moodle_exception
     */
    public static function require_allowed(int $userid): \stdClass {
        global $USER;
        $context = \context_system::instance();
        require_capability('local/privateai:missioncontrol', $context);
        $user = \core_user::get_user($userid, '*', MUST_EXIST);
        \core_user::require_active_user($user, true, true);
        if ((int)$user->id !== (int)$USER->id) {
            require_capability('moodle/user:loginas', $context);
            if (is_siteadmin($user) && !is_siteadmin()) {
                throw new \moodle_exception('error:replayadmin', 'local_privateai');
            }
        }
        return $user;
    }

    /**
     * Run a question.
     *
     * @param string $question Question.
     * @param int $userid User to test as.
     * @param int $courseid Course, 0 for all courses of the user.
     * @param int $cmid Activity, 0 for none.
     * @param string $mode Mode, empty for the default of the course.
     * @return array Keys: ok, answer, sources, message (plain-language problem), traceid.
     */
    public static function run(string $question, int $userid, int $courseid = 0, int $cmid = 0, string $mode = ''): array {
        global $USER;
        $user = self::require_allowed($userid);
        $context = ask::scope_context($courseid, $cmid);
        $before = tracer::last_id();
        $result = ['ok' => true, 'answer' => '', 'sources' => [], 'message' => ''];
        try {
            $answer = (new assistant())->replay($question, ['userid' => (int)$user->id, 'courseid' => $courseid,
                'cmid' => $cmid, 'mode' => $mode], (int)$USER->id);
            $result['answer'] = $answer['answer'];
            $result['sources'] = $answer['sources'];
        } catch (\Throwable $e) {
            $result['ok'] = false;
            $result['message'] = $e instanceof \moodle_exception ? server_exception::detail_of($e) : diagnostics::explain($e);
        }
        $traceid = tracer::last_id();
        $result['traceid'] = $traceid === $before ? '' : $traceid;
        trace_replayed::create([
            'context' => $context,
            'relateduserid' => (int)$user->id,
            'other' => ['traceid' => $result['traceid'], 'success' => (int)$result['ok']],
        ])->trigger();
        return $result;
    }
}
