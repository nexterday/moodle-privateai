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

namespace tool_privateai_checkup\local\check;

use tool_privateai_checkup\local\course_scan;
use tool_privateai_checkup\local\finding;

/**
 * Sections learners see although there is nothing in them.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sections implements check {
    #[\Override]
    public static function run(course_scan $scan): array {
        $found = [];
        $activities = $scan->activities();
        foreach ($scan->modinfo->get_section_info_all() as $section) {
            $summary = trim(strip_tags((string)$section->summary, '<img><video><audio><iframe>'));
            // The first section has no title of its own, so nobody misses anything there.
            if (!$section->visible || !$section->sectionnum || $summary !== '') {
                continue;
            }
            $cmids = $scan->modinfo->sections[$section->sectionnum] ?? [];
            if (!array_filter($cmids, static fn(int|string $id): bool => isset($activities[$id]) && $activities[$id]->visible)) {
                $found[] = new finding('emptysection', '/course/editsection.php?id=' . $section->id, [], 0, (int)$section->id);
            }
        }
        return $found;
    }
}
