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
use local_privateai\local\desk\places;
use local_privateai\local\desk\requirements;

/**
 * What an activity asks for: dates, files, words and attempts, from its settings.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_requirements implements tool_interface {
    #[\Override]
    public function get_name(): string {
        return 'get_requirements';
    }

    #[\Override]
    public function get_description(): string {
        return 'Get what an assignment, quiz or other activity asks for: due date, file types and size, word limit, attempts, time '
            . 'limit, extension and whether it was handed in. Pass its name.';
    }

    #[\Override]
    public function get_parameters(): array {
        return [
            'type' => 'object',
            'properties' => ['name' => ['type' => 'string', 'description' => 'Name of the activity']],
            'required' => ['name'],
        ];
    }

    #[\Override]
    public function is_available(int $userid, int $courseid): bool {
        return config::tool_enabled('requirements');
    }

    #[\Override]
    public function execute(array $arguments, int $userid, int $courseid): array {
        $courseids = context_collector::resolve_scope($userid, $courseid);
        $found = places::activities((string)($arguments['name'] ?? ''), $userid, $courseids);
        if (!$found) {
            return ['error' => 'No activity with this name. Say so.'];
        }
        return ['activities' => array_map(static fn(\cm_info $cm): array => [
            'name' => $cm->get_formatted_name(['escape' => false]),
            'course' => \local_privateai\helper::name($cm->get_course()->fullname),
            'requirements' => requirements::of($cm, $userid),
            'state' => match (deadlines::state($cm, $userid)) {
                deadlines::DONE => 'handed in or completed',
                deadlines::STARTED => 'started, not handed in',
                deadlines::OPEN => 'not handed in',
                default => 'unknown',
            },
            'url' => $cm->url->out(false),
        ], array_slice($found, 0, 3))];
    }
}
