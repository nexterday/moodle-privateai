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
use local_privateai\local\desk\news;

/**
 * New material, returned grades and announcements since the last visit.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class whats_new implements tool_interface {
    #[\Override]
    public function get_name(): string {
        return 'get_whats_new';
    }

    #[\Override]
    public function get_description(): string {
        return 'List what is new in the courses since the user\'s last visit: material, announcements and returned grades. '
            . 'Use it for "what is new?" or "did I miss anything?".';
    }

    #[\Override]
    public function get_parameters(): array {
        return ['type' => 'object', 'properties' => new \stdClass()];
    }

    #[\Override]
    public function is_available(int $userid, int $courseid): bool {
        return config::tool_enabled('whatsnew');
    }

    #[\Override]
    public function execute(array $arguments, int $userid, int $courseid): array {
        $items = (new news($userid, context_collector::resolve_scope($userid, $courseid)))->collect();
        $list = array_map(static fn(array $item): array => ['kind' => $item['kind'], 'name' => $item['name'],
            'course' => \local_privateai\helper::name(get_course($item['courseid'])->fullname),
            'date' => userdate($item['time'], get_string('strftimedatetime', 'langconfig')), 'url' => $item['url']], $items);
        return ['count' => count($list), 'news' => array_slice($list, 0, 15)];
    }
}
