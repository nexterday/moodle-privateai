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

namespace mod_aisimulator\local;

/**
 * Grades of learners: what counts out of their attempts, in points or on a scale.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grades {
    /**
     * Grades for the gradebook.
     *
     * @param \stdClass $record Settings of a simulation.
     * @param int $userid Learner, 0 for all.
     * @return \stdClass[] By user, with userid, rawgrade, dategraded and datesubmitted.
     */
    public static function get(\stdClass $record, int $userid = 0): array {
        global $DB;
        $conditions = ['aisimulator' => $record->id, 'preview' => 0, 'state' => attempts::RELEASED]
            + ($userid ? ['userid' => $userid] : []);
        $counting = [];
        foreach ($DB->get_records(attempts::TABLE, $conditions, 'attempt ASC') as $attempt) {
            $best = $counting[$attempt->userid] ?? null;
            $islatest = $record->grademethod === simulation::LATEST;
            if (
                $attempt->finalpercent !== null
                    && (!$best || $islatest || (float)$attempt->finalpercent > (float)$best->finalpercent)
            ) {
                $counting[$attempt->userid] = $attempt;
            }
        }
        return array_map(static fn(\stdClass $attempt): \stdClass => (object)['userid' => (int)$attempt->userid,
            'rawgrade' => self::raw((int)$record->grade, (float)$attempt->finalpercent),
            'dategraded' => (int)$attempt->timereleased, 'datesubmitted' => (int)$attempt->timesubmitted], $counting);
    }

    /**
     * Bring the gradebook up to date.
     *
     * @param \stdClass $record Settings of a simulation.
     * @param int $userid Learner, 0 for all.
     */
    public static function update(\stdClass $record, int $userid = 0): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/aisimulator/lib.php');
        aisimulator_update_grades($record, $userid);
    }

    /**
     * A percentage as a grade.
     *
     * @param int $grade Most points, or the negative id of a scale.
     * @param float $percent Percentage.
     * @return float|null
     */
    private static function raw(int $grade, float $percent): ?float {
        if ($grade >= 0) {
            return $grade * $percent / 100;
        }
        $scale = \grade_scale::fetch(['id' => -$grade]);
        $count = $scale ? count($scale->load_items()) : 0;
        return $count ? 1.0 + round($percent / 100 * ($count - 1)) : null;
    }
}
