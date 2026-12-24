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

namespace mod_aisimulator;

/**
 * Dates shown with the activity: when it opens and closes.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dates extends \core\activity_dates {
    #[\Override]
    protected function get_dates(): array {
        $now = \core\di::get(\core\clock::class)->time();
        $dates = [];
        foreach (['timeopen' => ['opens', 'opened'], 'timeclose' => ['closes', 'closed']] as $name => [$before, $after]) {
            $time = (int)($this->cm->customdata[$name] ?? 0);
            if ($time) {
                $dates[] = ['dataid' => $name, 'timestamp' => $time,
                    'label' => get_string('activitydate:' . ($time > $now ? $before : $after), 'course')];
            }
        }
        return $dates;
    }
}
