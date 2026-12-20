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

declare(strict_types=1);

namespace local_privateai\local;

/**
 * Aligns tables left by an earlier or different build of this component with install.xml.
 *
 * A table whose columns differ is renamed (its data is kept for the administrator) and created again from
 * install.xml. Missing tables are created.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schema_sync {
    /** @var string[] Plugin tables. */
    public const TABLES = ['local_privateai_chunks', 'local_privateai_messages', 'local_privateai_jobs',
        'local_privateai_conns', 'local_privateai_ctxcfg', 'local_privateai_usage', 'local_privateai_traces',
        'local_privateai_modelops', 'local_privateai_nodes'];

    /**
     * Name used for a renamed table (at most 28 characters).
     *
     * @param string $table Table name.
     * @return string
     */
    public static function old_name(string $table): string {
        return substr('lpaiold_' . str_replace('local_privateai_', '', $table), 0, 28);
    }

    /**
     * Run the alignment.
     *
     * @param \database_manager $dbman Database manager.
     * @return string[] Tables that were renamed.
     */
    public static function sync(\database_manager $dbman): array {
        global $CFG, $DB;
        $file = \core_component::get_component_directory('local_privateai') . '/db/install.xml';
        $xmldb = new \xmldb_file($file);
        $xmldb->loadXMLStructure();
        $structure = $xmldb->getStructure();
        $renamed = [];
        foreach (self::TABLES as $name) {
            $table = $structure->getTable($name);
            $xmltable = new \xmldb_table($name);
            if ($dbman->table_exists($xmltable)) {
                $expected = array_map(fn($f) => $f->getName(), $table->getFields());
                $actual = array_keys($DB->get_columns($name, false));
                sort($expected);
                sort($actual);
                if ($expected === $actual) {
                    continue;
                }
                $old = new \xmldb_table(self::old_name($name));
                if ($dbman->table_exists($old)) {
                    $dbman->drop_table($old);
                }
                $dbman->rename_table($xmltable, self::old_name($name));
                $renamed[] = $name;
            }
            $dbman->install_one_table_from_xmldb_file($file, $name);
        }
        return $renamed;
    }
}
