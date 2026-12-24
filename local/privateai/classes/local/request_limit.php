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

use local_privateai\config;
use local_privateai\study_tools;

/**
 * How often a person may ask in an hour and in a day.
 *
 * Requests are counted by their traces, which are kept also when conversations are not stored or were deleted. A request that
 * was refused or failed does not count. One that was stopped does, because most of the answer was there.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class request_limit {
    /**
     * Throw when a person has asked too often.
     *
     * @param int $userid User.
     * @param \context $context Where the person asks.
     * @param array $settings Settings that apply there.
     */
    public static function require_left(int $userid, \context $context, array $settings): void {
        $hourly = config::rate_limit();
        if ($hourly && self::count($userid, HOURSECS) >= $hourly) {
            throw new \moodle_exception('error:ratelimit', 'local_privateai');
        }
        $daily = (int)($settings['dailylimit'] ?? 0);
        $course = $context->get_course_context(false);
        if ($daily && $course && self::count($userid, DAYSECS, $course) >= $daily) {
            throw new \moodle_exception('error:dailylimit', 'local_privateai');
        }
    }

    /**
     * Throw when a plugin has worked for a person too often in the last hour.
     *
     * @param string $component Plugin.
     * @param int $userid User.
     * @param int $most Calls of models in an hour.
     */
    public static function require_calls_left(string $component, int $userid, int $most): void {
        global $DB;
        $count = $DB->count_records_select(
            'local_privateai_traces',
            'component = :component AND userid = :userid AND timecreated > :since AND status <> :refused',
            ['component' => $component, 'userid' => $userid, 'since' => time() - HOURSECS, 'refused' => tracer::REFUSED]
        );
        if ($count >= $most) {
            throw new \moodle_exception('error:ratelimit', 'local_privateai');
        }
    }

    /**
     * Questions and study tools of a person.
     *
     * @param int $userid User.
     * @param int $seconds How far back.
     * @param \context|null $course Only in this course and its activities.
     * @return int
     */
    private static function count(int $userid, int $seconds, ?\context $course = null): int {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(array_merge(['chat'], study_tools::TOOLS), SQL_PARAMS_NAMED, 'purpose');
        $params += ['userid' => $userid, 'since' => time() - $seconds, 'ok' => tracer::OK, 'stopped' => 'error:answerstopped'];
        $join = $where = '';
        if ($course) {
            $join = 'JOIN {context} ctx ON ctx.id = t.contextid';
            $where = 'AND (ctx.id = :course OR ' . $DB->sql_like('ctx.path', ':path') . ')';
            $params += ['course' => $course->id, 'path' => $course->path . '/%'];
        }
        return $DB->count_records_sql("SELECT COUNT(1)
                                         FROM {local_privateai_traces} t $join
                                        WHERE t.userid = :userid AND t.timecreated > :since
                                              AND (t.status = :ok OR t.errorcode = :stopped)
                                              AND t.purpose $insql $where", $params);
    }
}
