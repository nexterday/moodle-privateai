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

/**
 * Restore of the simulation activity.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/aisimulator/backup/moodle2/restore_aisimulator_stepslib.php');

/**
 * Task that restores one simulation.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_aisimulator_activity_task extends restore_activity_task {
    #[\Override]
    protected function define_my_settings() {
    }

    #[\Override]
    protected function define_my_steps() {
        $this->add_step(new restore_aisimulator_activity_structure_step('aisimulator_structure', 'aisimulator.xml'));
    }

    /**
     * Texts that can hold links.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [new restore_decode_content('aisimulator', ['intro'], 'aisimulator')];
    }

    /**
     * Where marked links lead after the restore.
     *
     * @return restore_decode_rule[]
     */
    public static function define_decode_rules() {
        return [
            new restore_decode_rule('AISIMULATORVIEWBYID', '/mod/aisimulator/view.php?id=$1', 'course_module'),
            new restore_decode_rule('AISIMULATORINDEX', '/mod/aisimulator/index.php?id=$1', 'course'),
        ];
    }
}
