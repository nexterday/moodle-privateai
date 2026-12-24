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
 * Backup of what learners say about their use of AI.
 *
 * Drafts are working notes of graders and stay out. What became feedback is backed up by the rubric and the comments.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_assignfeedback_privateai_subplugin extends backup_subplugin {
    /**
     * All entries of an assignment. Moodle asks for this in newer versions only.
     *
     * @return backup_subplugin_element
     */
    protected function define_assign_subplugin_structure() {
        return $this->entries('ai_log_entry', 'SELECT * FROM {assignfeedback_privateai_log} WHERE assignment = ? ORDER BY id');
    }

    /**
     * Entries of a graded learner, for Moodle 4.5. Where both are in a backup, the restore skips the second one.
     *
     * @return backup_subplugin_element
     */
    protected function define_grade_subplugin_structure() {
        return $this->entries('graded_ai_log_entry', 'SELECT l.*
                                 FROM {assignfeedback_privateai_log} l
                                 JOIN {assign_grades} g ON g.assignment = l.assignment AND g.userid = l.userid
                                WHERE g.id = ?
                             ORDER BY l.id');
    }

    /**
     * Entries from a query.
     *
     * @param string $name Name of the element. Moodle wants every name once in a backup.
     * @param string $sql Query with the id of the parent as its parameter.
     * @return backup_subplugin_element
     */
    private function entries(string $name, string $sql) {
        $subplugin = $this->get_subplugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $entry = new backup_nested_element($name, ['id'], ['userid', 'tool', 'purpose', 'note', 'timecreated']);
        $subplugin->add_child($wrapper);
        $wrapper->add_child($entry);
        if ($this->get_setting_value('userinfo')) {
            $entry->set_source_sql($sql, [backup::VAR_PARENTID]);
        }
        $entry->annotate_ids('user', 'userid');
        return $subplugin;
    }
}
