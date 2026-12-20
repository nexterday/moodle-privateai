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

namespace local_privateai;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\schema_sync::class)]
/**
 * The installed tables match install.xml.
 *
 * @covers     \local_privateai\local\schema_sync
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schema_test extends \advanced_testcase {
    /**
     * Every table and column of install.xml exists, and schema_sync finds nothing to repair.
     */
    public function test_installed_schema_matches_install_xml(): void {
        global $DB, $CFG;
        $this->resetAfterTest();
        $xmldb = new \xmldb_file(__DIR__ . '/../db/install.xml');
        $this->assertTrue($xmldb->loadXMLStructure());
        foreach ($xmldb->getStructure()->getTables() as $table) {
            $columns = $DB->get_columns($table->getName());
            $this->assertNotEmpty($columns, $table->getName());
            foreach ($table->getFields() as $field) {
                $this->assertArrayHasKey($field->getName(), $columns, $table->getName() . '.' . $field->getName());
            }
            $this->assertLessThanOrEqual(28, strlen($table->getName()));
        }
        $this->assertStringNotContainsString('DEFAULT=""', file_get_contents(__DIR__ . '/../db/install.xml'));
        $dbman = $DB->get_manager();
        $this->assertSame([], \local_privateai\local\schema_sync::sync($dbman));
    }
}
