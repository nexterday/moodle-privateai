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

use local_privateai\api;

/**
 * Who may do what in a simulation, and whether AI is available.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gate {
    /** @var string Component, as the hub knows it. */
    public const COMPONENT = 'mod_aisimulator';

    /**
     * Whether somebody grades here. What they try out themselves does not count.
     *
     * @param simulation $simulation Simulation.
     * @param int $userid User.
     * @return bool
     */
    public static function is_grader(simulation $simulation, int $userid): bool {
        return has_capability('mod/aisimulator:grade', $simulation->context, $userid);
    }

    /**
     * Stop when the current user may not read and grade an attempt: a trial run, or somebody of another group.
     *
     * @param simulation $simulation Simulation.
     * @param \stdClass $attempt Attempt.
     */
    public static function require_grade(simulation $simulation, \stdClass $attempt): void {
        require_capability('mod/aisimulator:grade', $simulation->context);
        if ($attempt->preview || !groups_user_groups_visible($simulation->cm->get_course(), $attempt->userid, $simulation->cm)) {
            throw new \moodle_exception('error:notyourlearner', self::COMPONENT);
        }
    }

    /**
     * Why AI cannot answer somebody right now.
     *
     * @param simulation $simulation Simulation.
     * @param int $userid User.
     * @return string Message, empty when it can.
     */
    public static function obstacle(simulation $simulation, int $userid): string {
        $engine = api::get_engine_state(partner::task($simulation));
        $state = api::get_policy_state($simulation->context, $userid);
        return match (true) {
            self::is_off($simulation) => get_string('notice:off', self::COMPONENT),
            !$engine['ready'] => $engine['message'],
            $state['resting'] => $state['message'],
            api::has_open_quiz_attempt($simulation->context, $userid) => get_string('notice:quiz', self::COMPONENT),
            // A role is nothing that can be found in the material of a course.
            $state['groundedonly'] && !$simulation->record->usecourse => get_string('notice:grounded', self::COMPONENT),
            default => '',
        };
    }

    /**
     * Page where the current user can solve what keeps AI from answering.
     *
     * @param simulation $simulation Simulation.
     * @return string Empty when there is no such page, or somebody else has to solve it.
     */
    public static function solution_url(simulation $simulation): string {
        return self::is_off($simulation) ? ''
            : api::get_engine_state(partner::task($simulation))['url']?->out(false) ?? '';
    }

    /**
     * Whether AI is switched off here, by an administrator or a teacher.
     *
     * @param simulation $simulation Simulation.
     * @return bool
     */
    public static function is_off(simulation $simulation): bool {
        return !api::is_enabled_for($simulation->context) || !api::is_client_enabled(self::COMPONENT);
    }
}
