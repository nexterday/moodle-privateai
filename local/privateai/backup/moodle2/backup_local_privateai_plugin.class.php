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
 * Backup of Private AI course and activity settings and test questions, and of conversations when user data is included.
 *
 * The search index is not backed up: it is derived from the course content and rebuilt after a restore.
 * Jobs, usage statistics and connections are site-wide operational data that do not belong to a course.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backup of Private AI data.
 */
class backup_local_privateai_plugin extends backup_local_plugin {
    /**
     * Course settings and conversations.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $settings = new backup_nested_element('aisettings', ['id'], ['settings', 'timemodified']);
        $wrapper->add_child($settings);
        $settings->set_source_table('local_privateai_ctxcfg', ['contextid' => backup::VAR_CONTEXTID]);

        $questions = new backup_nested_element('aiquestions');
        $question = new backup_nested_element('aiquestion', ['id'], ['question', 'cmid']);
        $wrapper->add_child($questions);
        $questions->add_child($question);
        $question->set_source_table('local_privateai_evalq', ['courseid' => backup::VAR_COURSEID], 'id ASC');

        if ($this->get_setting_value('users')) {
            $messages = new backup_nested_element('aimessages');
            $message = new backup_nested_element('aimessage', ['id'], ['userid', 'role', 'mode', 'content', 'sources',
                'timecreated']);
            $wrapper->add_child($messages);
            $messages->add_child($message);
            $message->set_source_table('local_privateai_messages', ['courseid' => backup::VAR_COURSEID], 'id ASC');
            $message->annotate_ids('user', 'userid');
        }
        return $plugin;
    }

    /**
     * Activity settings.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);
        $settings = new backup_nested_element('aisettings', ['id'], ['settings', 'timemodified']);
        $wrapper->add_child($settings);
        $settings->set_source_table('local_privateai_ctxcfg', ['contextid' => backup::VAR_CONTEXTID]);
        return $plugin;
    }
}
