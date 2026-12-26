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
 * Deadlines of a learner in all courses, with the state of the work.
 *
 * Moodle's calendar decides what is due, extensions and overrides included. What is handed in disappears there, so it is
 * added again from the events of the week.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class deadlines {
    /** @var string Nothing was handed in. */
    public const OPEN = 'open';

    /** @var string There is a draft or an attempt in progress. */
    public const STARTED = 'started';

    /** @var string Handed in. */
    public const DONE = 'done';

    /** @var string Moodle does not say. */
    public const UNKNOWN = '';

    /** @var int Days to look ahead for the next deadline. */
    private const AHEAD = 90;

    /** @var int Days to look back for work that is late and can still be handed in. */
    private const BEHIND = 14;

    /**
     * Deadlines, the earliest first.
     *
     * @param int $userid User.
     * @param int[] $courseids Courses.
     * @return array[] Keys: cmid, courseid, name, url, time and state.
     */
    public static function collect(int $userid, array $courseids): array {
        global $CFG;
        require_once($CFG->dirroot . '/calendar/lib.php');
        if (!$courseids) {
            return [];
        }
        $user = \core_user::get_user($userid, '*', MUST_EXIST);
        $now = time();
        $items = [];
        $events = \core_calendar\local\api::get_action_events_by_timesort(
            $now - self::BEHIND * DAYSECS,
            $now + self::AHEAD * DAYSECS,
            null,
            50,
            true,
            $user
        );
        foreach ($events as $event) {
            $item = self::item($event, $userid, $courseids);
            // Late work only counts while Moodle still takes it.
            if ($item && ($item['time'] >= $now || $event->get_action()->is_actionable())) {
                $items[$event->get_id()] = $item;
            }
        }
        $groups = [];
        foreach ($courseids as $courseid) {
            $groups = array_merge($groups, groups_get_user_groups($courseid, $userid)[0]);
        }
        $week = \core_calendar\local\api::get_events(
            null,
            null,
            $now,
            $now + WEEKSECS,
            null,
            null,
            50,
            CALENDAR_EVENT_TYPE_ACTION,
            [$userid],
            $groups ?: null,
            $courseids
        );
        foreach ($week as $event) {
            $item = isset($items[$event->get_id()]) ? null : self::item($event, $userid, $courseids);
            if ($item && $item['state'] === self::DONE) {
                $items[$event->get_id()] = $item;
            }
        }
        usort($items, static fn(array $a, array $b): int => $a['time'] <=> $b['time']);
        return $items;
    }

    /**
     * One deadline.
     *
     * @param \core_calendar\local\event\entities\event_interface $event Event.
     * @param int $userid User.
     * @param int[] $courseids Courses.
     * @return array|null Null when it does not belong to a visible activity of these courses.
     */
    private static function item(
        \core_calendar\local\event\entities\event_interface $event,
        int $userid,
        array $courseids
    ): ?array {
        $courseid = $event->get_course() ? (int)$event->get_course()->get('id') : 0;
        if (!in_array($courseid, $courseids, true) || !$event->get_course_module()) {
            return null;
        }
        $cm = get_fast_modinfo($courseid, $userid)->cms[(int)$event->get_course_module()->get('id')] ?? null;
        if (!$cm || !$cm->uservisible) {
            return null;
        }
        // Marking is a deadline of another kind, so it keeps the name of the event.
        $ismarking = $event->get_type() === 'gradingdue';
        return ['cmid' => (int)$cm->id, 'courseid' => $courseid,
            'name' => $ismarking ? \local_privateai\helper::name($event->get_name()) : $cm->get_formatted_name(['escape' => false]),
            'url' => $cm->url?->out(false) ?? '', 'time' => $event->get_times()->get_sort_time()->getTimestamp(),
            'state' => $ismarking ? self::UNKNOWN : self::state($cm, $userid)];
    }

    /**
     * State of the work of a user.
     *
     * @param \cm_info $cm Activity.
     * @param int $userid User.
     * @return string One of the constants.
     */
    public static function state(\cm_info $cm, int $userid): string {
        global $CFG, $DB;
        if ($cm->modname === 'assign') {
            require_once($CFG->dirroot . '/mod/assign/locallib.php');
            $assign = new \assign($cm->context, $cm, $cm->get_course());
            $submission = $assign->get_instance($userid)->teamsubmission ? $assign->get_group_submission($userid, 0, false)
                : $assign->get_user_submission($userid, false);
            return match ($submission->status ?? '') {
                ASSIGN_SUBMISSION_STATUS_SUBMITTED => self::DONE,
                ASSIGN_SUBMISSION_STATUS_DRAFT => self::STARTED,
                default => self::OPEN,
            };
        }
        if ($cm->modname === 'quiz') {
            $states = $DB->get_fieldset_select(
                'quiz_attempts',
                'state',
                'quiz = ? AND userid = ? AND preview = 0',
                [$cm->instance, $userid]
            );
            if (array_intersect($states, ['inprogress', 'overdue'])) {
                return self::STARTED;
            }
            return in_array('finished', $states, true) || in_array('submitted', $states, true) ? self::DONE : self::OPEN;
        }
        $completion = new \completion_info($cm->get_course());
        if ($completion->is_enabled($cm)) {
            $state = (int)$completion->get_data($cm, false, $userid)->completionstate;
            return $state === COMPLETION_INCOMPLETE ? self::OPEN : self::DONE;
        }
        return self::UNKNOWN;
    }
}
