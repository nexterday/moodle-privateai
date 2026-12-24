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
 * Restore of translations.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_aitranslate_plugin extends restore_local_plugin {
    /**
     * Paths of an activity.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        return [new restore_path_element('aitranslate_item', $this->get_pathfor('/aitranslations/aitranslation')),
            new restore_path_element('aitranslate_part', $this->get_pathfor('/aitranslations/aitranslation/aipassages/aipassage'))];
    }

    /**
     * A translation. Work that was waiting is not started again: passages without a translation are listed for the teacher.
     *
     * @param array|object $data Data.
     */
    public function process_aitranslate_item($data): void {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        unset($data->id);
        if (!\local_aitranslate\local\languages::exists((string)$data->lang)) {
            return;
        }
        $data->courseid = $this->task->get_courseid();
        $data->cmid = $this->task->get_moduleid();
        $data->status = 'draft';
        $data->userid = 0;
        $data->approvedby = 0;
        $this->set_mapping('aitranslate_item', $oldid, $DB->insert_record('local_aitranslate_item', $data));
    }

    /**
     * A passage.
     *
     * @param array|object $data Data.
     */
    public function process_aitranslate_part($data): void {
        global $DB;
        $data = (object)$data;
        unset($data->id);
        $data->itemid = $this->get_new_parentid('aitranslate_item');
        if ($data->itemid) {
            $DB->insert_record('local_aitranslate_part', $data);
        }
    }

    /**
     * The new numbers of chapters are known only when the book is restored.
     */
    public function after_restore_module(): void {
        global $DB;
        $items = $DB->get_records_select('local_aitranslate_item', 'cmid = ? AND partid > 0', [$this->task->get_moduleid()]);
        foreach ($items as $item) {
            $partid = $this->get_mappingid('book_chapter', $item->partid);
            if ($partid) {
                $DB->set_field('local_aitranslate_item', 'partid', $partid, ['id' => $item->id]);
            } else {
                $DB->delete_records('local_aitranslate_part', ['itemid' => $item->id]);
                $DB->delete_records('local_aitranslate_item', ['id' => $item->id]);
            }
        }
    }
}
