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
 * How a simulation is restored.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores one simulation, with attempts when the backup has users.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_aisimulator_activity_structure_step extends restore_activity_structure_step {
    #[\Override]
    protected function define_structure() {
        $paths = [new restore_path_element('aisimulator', '/activity/aisimulator')];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('aisimulator_attempt', '/activity/aisimulator/attempts/attempt');
            $paths[] = new restore_path_element('aisimulator_turn', '/activity/aisimulator/attempts/attempt/turns/turn');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restore the settings.
     *
     * @param array $data Settings.
     */
    protected function process_aisimulator($data) {
        global $DB;
        $data = (object)$data;
        $data->course = $this->get_courseid();
        $data->timeopen = $this->apply_date_offset($data->timeopen);
        $data->timeclose = $this->apply_date_offset($data->timeclose);
        if ($data->grade < 0) {
            $data->grade = -(int)$this->get_mappingid('scale', abs((int)$data->grade));
        }
        $this->apply_activity_instance($DB->insert_record('aisimulator', $data));
    }

    /**
     * Restore an attempt. One that was handed in but not assessed is queued by the scheduled task.
     *
     * @param array $data Attempt.
     */
    protected function process_aisimulator_attempt($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->aisimulator = $this->get_new_parentid('aisimulator');
        $data->userid = $this->get_mappingid('user', $data->userid);
        $data->gradedby = (int)$this->get_mappingid('user', $data->gradedby);
        // Without its learner, an attempt and its turns are left out.
        $newid = $data->userid ? $DB->insert_record('aisimulator_attempts', $data) : 0;
        $this->set_mapping('aisimulator_attempt', $oldid, $newid);
    }

    /**
     * Restore a turn.
     *
     * @param array $data Turn.
     */
    protected function process_aisimulator_turn($data) {
        global $DB;
        $data = (object)$data;
        $data->attemptid = $this->get_new_parentid('aisimulator_attempt');
        if ($data->attemptid) {
            $DB->insert_record('aisimulator_turns', $data);
        }
    }

    #[\Override]
    protected function after_execute() {
        $this->add_related_files('mod_aisimulator', 'intro', null);
    }
}
