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
 * Restore of Private AI course and activity settings and conversations.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restore of Private AI data.
 */
class restore_local_privateai_plugin extends restore_local_plugin {
    /** @var int[] Old activity by id of a restored test question. */
    private array $questionactivities = [];

    /**
     * Course paths.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        $paths = [new restore_path_element('privateai_course_settings', $this->get_pathfor('/aisettings')),
            new restore_path_element('privateai_question', $this->get_pathfor('/aiquestions/aiquestion'))];
        if ($this->get_setting_value('users')) {
            $paths[] = new restore_path_element('privateai_message', $this->get_pathfor('/aimessages/aimessage'));
        }
        return $paths;
    }

    /**
     * Activity paths.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        return [new restore_path_element('privateai_module_settings', $this->get_pathfor('/aisettings'))];
    }

    /**
     * Course settings.
     *
     * @param array|object $data Data.
     */
    public function process_privateai_course_settings($data): void {
        $this->save_settings((object)$data);
    }

    /**
     * Activity settings.
     *
     * @param array|object $data Data.
     */
    public function process_privateai_module_settings($data): void {
        $this->save_settings((object)$data);
    }

    /**
     * Store settings for the context being restored. Restoring into an existing course merges: the backup wins.
     *
     * @param stdClass $data Data.
     */
    private function save_settings(stdClass $data): void {
        global $DB;
        $contextid = (int)$this->task->get_contextid();
        $existing = $DB->get_record('local_privateai_ctxcfg', ['contextid' => $contextid]);
        $settings = json_decode((string)$data->settings, true);
        if (!is_array($settings)) {
            return;
        }
        // An existing course keeps its settings unless the person may change them. A copied activity keeps what it had.
        $context = \context::instance_by_id($contextid);
        if (
            $context->contextlevel == CONTEXT_COURSE && $this->task->get_target() != backup::TARGET_NEW_COURSE
                && !has_capability('local/privateai:configure', $context, $this->task->get_userid())
        ) {
            return;
        }
        $settings = \local_privateai\local\context_settings::from_backup($context, $settings);
        if (!$settings) {
            return;
        }
        if ($existing) {
            $current = json_decode((string)$existing->settings, true) ?: [];
            $DB->update_record('local_privateai_ctxcfg', (object)['id' => $existing->id,
                'settings' => json_encode($settings + $current), 'usermodified' => 0, 'timemodified' => time()]);
        } else {
            $DB->insert_record('local_privateai_ctxcfg', (object)['contextid' => $contextid, 'settings' => json_encode($settings),
                'usermodified' => 0, 'timemodified' => time()]);
        }
    }

    /**
     * Conversation messages of restored users.
     *
     * @param array|object $data Data.
     */
    public function process_privateai_message($data): void {
        global $DB;
        $data = (object)$data;
        $userid = $this->get_mappingid('user', $data->userid);
        if (!$userid) {
            return;
        }
        $DB->insert_record('local_privateai_messages', (object)[
            'userid' => $userid,
            'courseid' => $this->task->get_courseid(),
            'role' => $data->role,
            'mode' => $data->mode,
            'content' => $data->content,
            'sources' => $data->sources,
            'timecreated' => $data->timecreated,
        ]);
    }

    /**
     * Test questions. A question the course has already is not added again.
     *
     * @param array|object $data Data.
     */
    public function process_privateai_question($data): void {
        global $DB;
        $data = (object)$data;
        $courseid = (int)$this->task->get_courseid();
        $select = 'courseid = :courseid AND ' . $DB->sql_compare_text('question', 1000) . ' = '
            . $DB->sql_compare_text(':question', 1000);
        if ($DB->record_exists_select('local_privateai_evalq', $select, ['courseid' => $courseid, 'question' => $data->question])) {
            return;
        }
        $id = (int)$DB->insert_record('local_privateai_evalq', (object)['courseid' => $courseid, 'question' => $data->question,
            'cmid' => 0, 'usermodified' => 0, 'timecreated' => time(), 'timemodified' => time()]);
        $this->questionactivities[$id] = (int)$data->cmid;
    }

    /**
     * Link the test questions to the restored activities and queue a fresh index.
     */
    public function after_restore_course(): void {
        global $DB;
        foreach ($this->questionactivities as $id => $oldcmid) {
            if ($cmid = (int)$this->get_mappingid('course_module', $oldcmid)) {
                $DB->set_field('local_privateai_evalq', 'cmid', $cmid, ['id' => $id]);
            }
        }
        \local_privateai\task\reindex_item::queue((int)$this->task->get_courseid());
    }
}
