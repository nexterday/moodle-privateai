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

/**
 * How much AI was used, by course, plugin or model.
 *
 * It counts people but names nobody: who asked how often would say more about a person than anybody needs for planning a server.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class usage {
    /** @var string[] What the numbers can be grouped by. */
    public const GROUPS = ['course', 'component', 'model'];

    /** @var int[] Days to look back. */
    public const DAYS = [7, 30, 90, 365];

    /** @var int Most rows on the page. A download has all. */
    public const ROWS = 100;

    /**
     * Usage, most requests first.
     *
     * @param string $group One of GROUPS.
     * @param int $days Days to look back.
     * @param int $limit Most rows, 0 for all.
     * @return array[] Rows with name, url (or null), calls, failed, people, tokensin, tokensout and seconds.
     */
    public static function table(string $group, int $days, int $limit = self::ROWS): array {
        global $DB;
        // The course of a request comes from the place where somebody asked.
        $course = 'CASE WHEN ctx.contextlevel = ' . CONTEXT_COURSE . ' THEN ctx.instanceid
                        WHEN ctx.contextlevel = ' . CONTEXT_MODULE . ' THEN COALESCE(cm.course, 0) ELSE 0 END';
        $key = match ($group) {
            'component' => 'u.component',
            'model' => $DB->sql_concat('u.model', "' ('", 'u.backend', "')'"),
            default => $course,
        };
        $rows = $DB->get_records_sql(
            "SELECT $key AS name, COUNT(1) AS calls, SUM(1 - u.success) AS failed, COUNT(DISTINCT u.userid) AS people,
                    SUM(u.prompttokens) AS tokensin, SUM(u.completiontokens) AS tokensout, SUM(u.durationms) AS ms
               FROM {local_privateai_usage} u
          LEFT JOIN {context} ctx ON ctx.id = u.contextid
          LEFT JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = " . CONTEXT_MODULE . "
              WHERE u.timecreated > :since
           GROUP BY $key
           ORDER BY COUNT(1) DESC, $key",
            ['since' => time() - $days * DAYSECS],
            0,
            $limit
        );
        $courses = $group === 'course' ? $DB->get_records_list('course', 'id', array_keys($rows), '', 'id, fullname') : [];
        return array_values(array_map(static function (\stdClass $row) use ($group, $courses): array {
            [$name, $url] = self::name($group, (string)$row->name, $courses);
            return ['name' => $name, 'url' => $url, 'calls' => (int)$row->calls, 'failed' => (int)$row->failed,
                'people' => (int)$row->people, 'tokensin' => (int)$row->tokensin, 'tokensout' => (int)$row->tokensout,
                'seconds' => (int)round($row->ms / 1000)];
        }, $rows));
    }

    /**
     * Name of a row.
     *
     * @param string $group One of GROUPS.
     * @param string $key Value the rows were grouped by.
     * @param \stdClass[] $courses Courses by id.
     * @return array Name and address, or null.
     */
    private static function name(string $group, string $key, array $courses): array {
        if ($group === 'component') {
            $known = get_string_manager()->string_exists('pluginname', $key);
            return [$known ? get_string('pluginname', $key) . " ($key)" : $key, null];
        }
        if ($group === 'model') {
            return [$key, null];
        }
        $course = $courses[(int)$key] ?? null;
        if (!$course || (int)$course->id === (int)SITEID) {
            return [get_string('usage:nocourse', 'local_privateai'), null];
        }
        $context = \context_course::instance($course->id);
        return [
            format_string($course->fullname, true, ['context' => $context, 'escape' => false]),
            (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
        ];
    }
}
