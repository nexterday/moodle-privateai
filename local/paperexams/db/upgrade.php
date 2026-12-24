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
 * Upgrade steps.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion Installed version.
 * @return bool
 */
function xmldb_local_paperexams_upgrade(int $oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();
    if ($oldversion < 2026122402) {
        // Exams of courses that were deleted before stayed in the tables.
        \local_paperexams\local\exam::delete_orphans();
        upgrade_plugin_savepoint(true, 2026122402, 'local', 'paperexams');
    }
    if ($oldversion < 2026122404) {
        $table = new xmldb_table('local_paperexams_exam');
        $fields = [
            new xmldb_field('suggest', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'reviewuntil'),
            new xmldb_field('questions', XMLDB_TYPE_TEXT, null, null, null, null, null, 'suggest'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $table = new xmldb_table('local_paperexams_booklet');
        $field = new xmldb_field('suggested', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'userid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        if (!$dbman->table_exists('local_paperexams_draft')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_paperexams_draft');
        }
        upgrade_plugin_savepoint(true, 2026122404, 'local', 'paperexams');
    }
    if ($oldversion < 2026122405) {
        $table = new xmldb_table('local_paperexams_draft');
        $fields = [
            new xmldb_field('given', XMLDB_TYPE_TEXT, null, null, null, null, null, 'model'),
            new xmldb_field('seen', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'given'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026122405, 'local', 'paperexams');
    }
    return true;
}
