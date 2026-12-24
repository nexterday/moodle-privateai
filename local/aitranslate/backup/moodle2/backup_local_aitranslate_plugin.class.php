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
 * Backup of translations. They are part of an activity, like its text.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_aitranslate_plugin extends backup_local_plugin {
    /**
     * Translations of an activity. Teachers are not named.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);
        $items = new backup_nested_element('aitranslations');
        $item = new backup_nested_element('aitranslation', ['id'], ['partid', 'lang', 'shown', 'notes', 'timeapproved',
            'timecreated', 'timemodified']);
        $parts = new backup_nested_element('aipassages');
        $part = new backup_nested_element('aipassage', ['id'], ['hash', 'original', 'translation', 'shown', 'problems', 'edited']);
        $wrapper->add_child($items);
        $items->add_child($item);
        $item->add_child($parts);
        $parts->add_child($part);
        $item->set_source_table('local_aitranslate_item', ['cmid' => backup::VAR_MODID], 'id ASC');
        $part->set_source_table('local_aitranslate_part', ['itemid' => backup::VAR_PARENTID], 'id ASC');
        return $plugin;
    }
}
