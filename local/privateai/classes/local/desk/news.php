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

namespace local_privateai\local\desk;

/**
 * What is new for a learner since the last visit: material, returned grades and announcements.
 *
 * Everything is counted for each course from the visit before this session, so the list does not empty itself while somebody reads.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class news {
    /** @var int Days to look back at most, also in a course that was never opened. */
    private const LONGEST = 30;

    /** @var int[] Time of the last visit by course. */
    private array $since = [];

    /**
     * Constructor.
     *
     * @param int $userid User.
     * @param int[] $courseids Courses.
     */
    public function __construct(
        /** @var int User. */
        private readonly int $userid,
        array $courseids
    ) {
        global $DB, $USER;
        $visits = $userid === (int)$USER->id && isset($USER->lastcourseaccess) ? $USER->lastcourseaccess
            : $DB->get_records_menu('user_lastaccess', ['userid' => $userid], '', 'courseid, timeaccess');
        foreach ($courseids as $id) {
            $this->since[$id] = max((int)($visits[$id] ?? 0), time() - self::LONGEST * DAYSECS);
        }
    }

    /**
     * All news, the latest first.
     *
     * @return array[] Keys: kind (new, changed, grade or announcement), courseid, name, url and time.
     */
    public function collect(): array {
        if (!$this->since) {
            return [];
        }
        $items = array_merge($this->announcements(), $this->grades(), $this->material());
        usort($items, static fn(array $a, array $b): int => $b['time'] <=> $a['time']);
        return $items;
    }

    /**
     * New and changed activities.
     *
     * @return array[]
     */
    private function material(): array {
        global $DB;
        $items = [];
        $instances = [];
        foreach ($this->since as $courseid => $since) {
            if (has_capability('moodle/course:manageactivities', \context_course::instance($courseid), $this->userid)) {
                // Who writes the material does not need to hear about it.
                continue;
            }
            foreach (get_fast_modinfo($courseid, $this->userid)->cms as $cm) {
                if (!$cm->uservisible || !$cm->url || $cm->deletioninprogress || !$cm->is_visible_on_course_page()) {
                    continue;
                }
                if ($cm->added > $since) {
                    $items[] = self::item('new', $cm, (int)$cm->added);
                } else {
                    $instances[$cm->modname][(int)$cm->instance] = $cm;
                }
            }
        }
        foreach ($instances as $modname => $cms) {
            if (!isset($DB->get_columns($modname)['timemodified'])) {
                continue;
            }
            [$in, $params] = $DB->get_in_or_equal(array_keys($this->since), SQL_PARAMS_NAMED);
            $changed = $DB->get_records_select_menu(
                $modname,
                "course $in AND timemodified > :since",
                $params + ['since' => min($this->since)],
                '',
                'id, timemodified'
            );
            foreach (array_intersect_key($changed, $cms) as $id => $time) {
                if ($time > $this->since[(int)$cms[$id]->course]) {
                    $items[] = self::item('changed', $cms[$id], (int)$time);
                }
            }
        }
        return $items;
    }

    /**
     * Grades and feedback that were returned. The figure itself is not named.
     *
     * @return array[]
     */
    private function grades(): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        [$in, $params] = $DB->get_in_or_equal(array_keys($this->since), SQL_PARAMS_NAMED);
        // Results of a quiz are saved by the learner's own attempt, so they are no news.
        $records = $DB->get_records_sql(
            "SELECT gg.id, gi.courseid
               FROM {grade_grades} gg
               JOIN {grade_items} gi ON gi.id = gg.itemid
              WHERE gg.userid = :userid AND gi.courseid $in AND gi.itemtype IN ('mod', 'manual')
                    AND gg.timemodified > :since AND (gg.finalgrade IS NOT NULL OR gg.feedback IS NOT NULL)
                    AND (gg.usermodified IS NULL OR gg.usermodified <> :self)",
            $params + ['userid' => $this->userid, 'since' => min($this->since), 'self' => $this->userid]
        );
        $items = [];
        foreach ($records as $record) {
            $courseid = (int)$record->courseid;
            $context = \context_course::instance($courseid);
            $grade = \grade_grade::fetch(['id' => $record->id]);
            $item = $grade->load_grade_item();
            if (
                $grade->timemodified <= $this->since[$courseid] || $grade->is_hidden() || !get_course($courseid)->showgrades
                    || !has_capability('moodle/grade:view', $context, $this->userid)
            ) {
                continue;
            }
            $modinfo = get_fast_modinfo($courseid, $this->userid);
            $ismod = $item->itemtype === 'mod';
            $cm = $ismod ? $modinfo->get_instances_of($item->itemmodule)[$item->iteminstance] ?? null : null;
            if ($ismod && !$cm?->uservisible) {
                continue;
            }
            $items[] = $cm ? self::item('grade', $cm, (int)$grade->timemodified) : [
                'kind' => 'grade', 'courseid' => $courseid, 'time' => (int)$grade->timemodified,
                'name' => \local_privateai\helper::name($item->get_name(), $context),
                'url' => (new \moodle_url('/grade/report/user/index.php', ['id' => $courseid]))->out(false),
            ];
        }
        return $items;
    }

    /**
     * Announcements of other people.
     *
     * @return array[]
     */
    private function announcements(): array {
        global $CFG, $DB;
        [$in, $params] = $DB->get_in_or_equal(array_keys($this->since), SQL_PARAMS_NAMED);
        $records = $DB->get_records_sql(
            "SELECT d.id, d.name, d.course, d.forum, d.groupid, d.timemodified, d.timestart, d.timeend
               FROM {forum_discussions} d
               JOIN {forum} f ON f.id = d.forum
              WHERE f.type = 'news' AND d.course $in AND d.timemodified > :since AND d.userid <> :self",
            $params + ['since' => min($this->since), 'self' => $this->userid]
        );
        $items = [];
        $now = time();
        foreach ($records as $record) {
            $courseid = (int)$record->course;
            $cm = get_fast_modinfo($courseid, $this->userid)->get_instances_of('forum')[$record->forum] ?? null;
            $istimed = !empty($CFG->forum_enabletimedposts)
                && ($record->timestart > $now || ($record->timeend && $record->timeend < $now));
            if (
                $record->timemodified <= $this->since[$courseid] || $istimed || !$cm?->uservisible
                    || !has_capability('mod/forum:viewdiscussion', $cm->context, $this->userid)
                    || !self::is_in_group((int)$record->groupid, $cm, $this->userid)
            ) {
                continue;
            }
            $items[] = ['kind' => 'announcement', 'courseid' => $courseid, 'time' => (int)$record->timemodified,
                'name' => \local_privateai\helper::name($record->name, $cm->context),
                'url' => (new \moodle_url('/mod/forum/discuss.php', ['d' => $record->id]))->out(false)];
        }
        return $items;
    }

    /**
     * Whether something for a group is for the user.
     *
     * @param int $groupid Group, 0 or less for everybody.
     * @param \cm_info $cm Activity.
     * @param int $userid User.
     * @return bool
     */
    private static function is_in_group(int $groupid, \cm_info $cm, int $userid): bool {
        return $groupid <= 0 || (int)groups_get_activity_groupmode($cm) !== SEPARATEGROUPS || groups_is_member($groupid, $userid)
            || has_capability('moodle/site:accessallgroups', $cm->context, $userid);
    }

    /**
     * News about an activity.
     *
     * @param string $kind Kind.
     * @param \cm_info $cm Activity.
     * @param int $time Time.
     * @return array
     */
    private static function item(string $kind, \cm_info $cm, int $time): array {
        return ['kind' => $kind, 'courseid' => (int)$cm->course, 'time' => $time,
            'name' => $cm->get_formatted_name(['escape' => false]),
            'url' => $cm->url?->out(false) ?? ''];
    }
}
