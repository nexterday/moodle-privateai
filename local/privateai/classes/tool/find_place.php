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
use local_privateai\local\desk\places;

/**
 * Finds an activity, the teachers or the groups of a user.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class find_place implements tool_interface {
    #[\Override]
    public function get_name(): string {
        return 'find_place';
    }

    #[\Override]
    public function get_description(): string {
        return 'Find where something is in Moodle: an activity or file by name, who teaches the course, or the user\'s own groups.';
    }

    #[\Override]
    public function get_parameters(): array {
        return [
            'type' => 'object',
            'properties' => [
                'what' => ['type' => 'string', 'enum' => ['activity', 'teacher', 'group'], 'description' => 'What to find'],
                'name' => ['type' => 'string', 'description' => 'Name of the activity or file. Leave empty for the others.'],
            ],
            'required' => ['what'],
        ];
    }

    #[\Override]
    public function is_available(int $userid, int $courseid): bool {
        return config::tool_enabled('places');
    }

    #[\Override]
    public function execute(array $arguments, int $userid, int $courseid): array {
        $courseids = context_collector::resolve_scope($userid, $courseid);
        $what = (string)($arguments['what'] ?? 'activity');
        if ($what === 'teacher') {
            return ['teachers' => places::teachers($courseids)];
        }
        if ($what === 'group') {
            return ['groups' => places::groups($userid, $courseids)];
        }
        $found = places::activities((string)($arguments['name'] ?? ''), $userid, $courseids);
        if (!$found) {
            // Small models often ask for a course or a person here.
            return ['activities' => [], 'note' => 'No activity has this name.', 'teachers' => places::teachers($courseids)];
        }
        return ['activities' => array_map(static fn(\cm_info $cm): array => [
            'name' => $cm->get_formatted_name(['escape' => false]),
            'kind' => $cm->get_module_type_name()->out(),
            'section' => get_section_name($cm->course, $cm->sectionnum),
            'course' => \local_privateai\helper::name($cm->get_course()->fullname),
            'url' => $cm->url->out(false),
        ], $found)];
    }
}
