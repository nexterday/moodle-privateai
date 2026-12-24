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

namespace tool_privateai_workflows\local;

/**
 * Whose learners a teacher may see.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class audience {
    /**
     * Whether a teacher may see what a learner did in an activity.
     *
     * @param int $cmid Activity.
     * @param int $teacherid Teacher.
     * @param int $learnerid Learner.
     * @param string $capability Capability the teacher needs there.
     * @return bool
     */
    public static function allows(int $cmid, int $teacherid, int $learnerid, string $capability): bool {
        $course = self::course_of($cmid);
        $cm = $course ? (get_fast_modinfo($course, $teacherid)->cms[$cmid] ?? null) : null;
        if (!$cm || !$cm->uservisible || $cm->deletioninprogress || !has_capability($capability, $cm->context, $teacherid)) {
            return false;
        }
        if (
            (int)groups_get_activity_groupmode($cm) !== SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $cm->context, $teacherid)
        ) {
            return true;
        }
        $groups = static fn(int $userid): array
            => array_keys(groups_get_all_groups($cm->course, $userid, $cm->groupingid, 'g.id', false, true));
        return (bool)array_intersect($groups($teacherid), $groups($learnerid));
    }

    /**
     * Why something about an activity cannot reach a learner now. Days can pass between a draft and its release.
     *
     * @param int $cmid Activity.
     * @param int $learnerid Learner.
     * @return string Message, empty when it can.
     */
    public static function unreachable(int $cmid, int $learnerid): string {
        $course = self::course_of($cmid);
        $cm = $course ? (get_fast_modinfo($course, $learnerid)->cms[$cmid] ?? null) : null;
        return match (true) {
            !$cm || !is_enrolled(\context_course::instance($course->id), $learnerid, '', true)
                => get_string('error:left', recipe::COMPONENT),
            !$cm->uservisible => get_string('error:activityhidden', recipe::COMPONENT),
            default => '',
        };
    }

    /**
     * Course of an activity.
     *
     * @param int $cmid Activity.
     * @return \stdClass|null Null when it is gone.
     */
    private static function course_of(int $cmid): ?\stdClass {
        global $DB;
        $courseid = $DB->get_field('course_modules', 'course', ['id' => $cmid]);
        return $courseid ? get_course((int)$courseid) : null;
    }
}
