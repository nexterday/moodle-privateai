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
 * Uninstall steps for local_privateai.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Remove everything the plugin created outside its own tables.
 *
 * @return bool
 */
function xmldb_local_privateai_uninstall(): bool {
    global $DB;

    // Drop the vector table in the external PostgreSQL database when one is configured.
    try {
        \local_privateai\db_manager::drop_external_storage();
    } catch (\Throwable $e) {
        debugging('local_privateai: could not drop external vector storage: ' . $e->getMessage(), DEBUG_DEVELOPER);
    }

    // Tables renamed by the schema alignment step.
    $dbman = $DB->get_manager();
    foreach (\local_privateai\local\schema_sync::TABLES as $table) {
        $old = new xmldb_table(\local_privateai\local\schema_sync::old_name($table));
        if ($dbman->table_exists($old)) {
            $dbman->drop_table($old);
        }
    }
    return true;
}
