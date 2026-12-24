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
 * Restore of what learners say about their use of AI.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_assignfeedback_privateai_subplugin extends restore_subplugin {
    /**
     * Entries of an assignment.
     *
     * @return restore_path_element[]
     */
    protected function define_assign_subplugin_structure() {
        return [new restore_path_element($this->get_namefor('log'), $this->get_pathfor('/ai_log_entry'))];
    }

    /**
     * Entries of a graded learner.
     *
     * @return restore_path_element[]
     */
    protected function define_grade_subplugin_structure() {
        return [new restore_path_element($this->get_namefor('gradedlog'), $this->get_pathfor('/graded_ai_log_entry'))];
    }

    /**
     * Restore an entry of an assignment.
     *
     * @param array $data Entry.
     */
    public function process_assignfeedback_privateai_log($data) {
        $this->restore_entry((object)$data);
    }

    /**
     * Restore an entry of a graded learner.
     *
     * @param array $data Entry.
     */
    public function process_assignfeedback_privateai_gradedlog($data) {
        $this->restore_entry((object)$data);
    }

    /**
     * Restore an entry, once.
     *
     * @param stdClass $data Entry.
     */
    private function restore_entry(stdClass $data): void {
        global $DB;
        $oldid = $data->id;
        $data->assignment = $this->get_new_parentid('assign');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if ($data->assignment && $data->userid && !$this->get_mappingid('assignfeedback_privateai_log', $oldid)) {
            $newid = $DB->insert_record('assignfeedback_privateai_log', $data);
            $this->set_mapping('assignfeedback_privateai_log', $oldid, $newid);
        }
    }
}
