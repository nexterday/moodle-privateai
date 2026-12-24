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

namespace local_privateai\tool;

use local_privateai\config;
use local_privateai\context_collector;

/**
 * Returns the current user's own course totals, as shown in their grades overview.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class my_grades implements tool_interface {
    #[\Override]
    public function get_name(): string {
        return 'get_my_grades';
    }

    #[\Override]
    public function get_description(): string {
        return 'Get the current user\'s own course total grades. Use it when the user asks about their grades or progress.';
    }

    #[\Override]
    public function get_parameters(): array {
        return ['type' => 'object', 'properties' => new \stdClass()];
    }

    #[\Override]
    public function is_available(int $userid, int $courseid): bool {
        return config::tool_enabled('grades');
    }

    #[\Override]
    public function execute(array $arguments, int $userid, int $courseid): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        require_once($CFG->dirroot . '/grade/querylib.php');
        $items = [];
        foreach (context_collector::resolve_scope($userid, $courseid) as $id) {
            $context = \context_course::instance($id);
            $course = get_course($id);
            if (!$course->showgrades || !has_capability('moodle/grade:view', $context, $userid)) {
                continue;
            }
            $grade = grade_get_course_grade($userid, $id);
            if (!$grade || $grade->grade === null) {
                continue;
            }
            // A total with a hidden part would give that part away.
            if (
                (!empty($grade->hidden) || self::has_hidden_part($id, $userid))
                    && !has_capability('moodle/grade:viewhidden', $context, $userid)
            ) {
                continue;
            }
            $items[] = [
                'course' => format_string($course->fullname, true, ['context' => $context]),
                'grade' => (string)$grade->str_grade,
                'url' => (new \moodle_url('/grade/report/user/index.php', ['id' => $id]))->out(false),
            ];
        }
        return ['count' => count($items), 'grades' => $items];
    }

    /**
     * Whether a learner has a grade in a course that is hidden from them.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @return bool
     */
    public static function has_hidden_part(int $courseid, int $userid): bool {
        global $DB;
        return $DB->record_exists_sql(
            "SELECT 1
               FROM {grade_grades} gg
               JOIN {grade_items} gi ON gi.id = gg.itemid
              WHERE gi.courseid = :courseid AND gg.userid = :userid AND gg.finalgrade IS NOT NULL
                    AND (gi.hidden = 1 OR gi.hidden > :now1 OR gg.hidden = 1 OR gg.hidden > :now2)",
            ['courseid' => $courseid, 'userid' => $userid, 'now1' => time(), 'now2' => time()]
        );
    }
}
