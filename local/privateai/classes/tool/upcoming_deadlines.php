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
use local_privateai\local\desk\deadlines;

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
        $days = min(90, max(1, (int)($arguments['days'] ?? 14)));
        $now = time();
        $items = [];
        foreach (deadlines::collect($userid, context_collector::resolve_scope($userid, $courseid)) as $item) {
            if ($item['time'] > $now + $days * DAYSECS || $item['state'] === deadlines::DONE) {
                continue;
            }
            $items[] = [
                'name' => $item['name'],
                'course' => \local_privateai\helper::name(get_course($item['courseid'])->fullname),
                'due' => userdate($item['time'], get_string('strftimedatetime', 'langconfig')),
                'state' => match (true) {
                    $item['time'] < $now => 'late, can still be handed in',
                    $item['state'] === deadlines::STARTED => 'started, not handed in',
                    default => 'open',
                },
                'url' => $item['url'],
            ];
        }
        return ['days' => $days, 'count' => count($items), 'deadlines' => $items];
    }
}
