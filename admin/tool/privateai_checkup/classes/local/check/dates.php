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
 * Dates that cannot be right, often left over from an earlier year.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dates implements check {
    #[\Override]
    public static function run(course_scan $scan): array {
        $start = (int)$scan->course->startdate;
        $end = (int)$scan->course->enddate;
        $found = [];
        if ($start && $end && $end < $start) {
            $found[] = new finding('courseends', '/course/edit.php?id=' . $scan->course->id, ['start' => $start, 'end' => $end]);
            $end = 0;
        }
        foreach ($scan->activities() as $cm) {
            [$opens, $closes] = $scan->dates($cm);
            $last = $closes ?: (int)$cm->completionexpected;
            $type = match (true) {
                $opens && $closes && $closes < $opens => 'closesfirst',
                $last && $last < $start => 'beforestart',
                $end && max($opens, $last) > $end + DAYSECS => 'afterend',
                default => '',
            };
            if ($type) {
                $detail = match ($type) {
                    'closesfirst' => ['opens' => $opens, 'closes' => $closes],
                    'beforestart' => ['date' => $last, 'start' => $start],
                    'afterend' => ['date' => max($opens, $last), 'end' => $end],
                };
                $found[] = new finding($type, '/course/modedit.php?update=' . $cm->id, $detail, (int)$cm->id);
            }
        }
        return $found;
    }
}
