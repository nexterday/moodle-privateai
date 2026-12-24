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

namespace mod_aisimulator\external;

use mod_aisimulator\local\attempts;
use mod_aisimulator\local\gate;
use mod_aisimulator\local\simulation;

/**
 * Lets a learner, and nobody else, go on with one of their attempts.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait attempt_access {
    /**
     * An attempt of the current user and its simulation, ready to go on. The session is closed: speech and models are slow, and
     * the other tabs of the learner must not wait.
     *
     * @param int $id Attempt.
     * @return array Simulation and attempt.
     */
    private static function open_attempt(int $id): array {
        global $USER;
        $attempt = attempts::get($id);
        if (!$attempt || $attempt->userid !== (int)$USER->id) {
            throw new \moodle_exception('error:noattempt', gate::COMPONENT);
        }
        $simulation = simulation::from_instance($attempt->aisimulator);
        self::validate_context($simulation->context);
        require_capability('mod/aisimulator:attempt', $simulation->context);
        $obstacle = gate::obstacle($simulation, (int)$USER->id);
        if ($obstacle !== '') {
            throw new \moodle_exception('error:resting', gate::COMPONENT, '', $obstacle);
        }
        \core\session\manager::write_close();
        return [$simulation, $attempt];
    }
}
