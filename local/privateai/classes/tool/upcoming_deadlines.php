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
 * Lists the user's upcoming deadlines from the calendar's action events (the Timeline block's data).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upcoming_deadlines implements tool_interface {
    #[\Override]
    public function get_name(): string {
        return 'get_upcoming_deadlines';
    }

    #[\Override]
    public function get_description(): string {
        return 'List the current user\'s upcoming deadlines (assignments, quizzes and other activities with a due date).';
    }

    #[\Override]
    public function get_parameters(): array {
        return [
            'type' => 'object',
            'properties' => [
                'days' => ['type' => 'integer', 'description' => 'How many days ahead to look, 1 to 90. Default 14.'],
            ],
        ];
    }

    #[\Override]
    public function is_available(int $userid, int $courseid): bool {
        return config::tool_enabled('deadlines');
    }

    #[\Override]
    public function execute(array $arguments, int $userid, int $courseid): array {
        global $CFG;
        require_once($CFG->dirroot . '/calendar/lib.php');
        $days = min(90, max(1, (int)($arguments['days'] ?? 14)));
        $user = \core_user::get_user($userid, '*', MUST_EXIST);
        $now = time();
        $events = \core_calendar\local\api::get_action_events_by_timesort($now, $now + $days * DAYSECS, null, 50, true, $user);
        $allowed = array_flip(context_collector::resolve_scope($userid, $courseid));
        $items = [];
        foreach ($events as $event) {
            $course = $event->get_course();
            $eventcourseid = $course ? (int)$course->get('id') : 0;
            if ($eventcourseid && !isset($allowed[$eventcourseid])) {
                continue;
            }
            $cm = $event->get_course_module();
            $items[] = [
                'name' => format_string($event->get_name()),
                'course' => $course ? format_string((string)$course->get('fullname')) : '',
                'due' => userdate($event->get_times()->get_sort_time()->getTimestamp(), get_string(
                    'strftimedatetime',
                    'langconfig'
                )),
                'url' => $cm ? (new \moodle_url('/mod/' . $cm->get('modname') . '/view.php', ['id' => $cm->get('id')]))->out(false)
                    : '',
            ];
        }
        return ['days' => $days, 'count' => count($items), 'deadlines' => $items];
    }
}
