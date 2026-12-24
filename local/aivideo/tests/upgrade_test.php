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

namespace local_aivideo;

#[\PHPUnit\Framework\Attributes\CoversFunction('xmldb_local_aivideo_upgrade')]
/**
 * Upgrade from earlier previews.
 *
 * @covers     ::xmldb_local_aivideo_upgrade
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class upgrade_test extends \advanced_testcase {
    /**
     * The tables of 2.0.0-alpha4 become those of install.xml, and transcripts survive.
     */
    public function test_upgrade(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once(__DIR__ . '/../db/upgrade.php');
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $dbman = $DB->get_manager();
        $job = $this->getDataGenerator()->get_plugin_generator('local_aivideo')->create_job(['courseid' => SITEID]);

        $table = new \xmldb_table('local_aivideo_jobs');
        foreach (['bbbrecordingid', 'parentid'] as $name) {
            $dbman->drop_index($table, new \xmldb_index($name, XMLDB_INDEX_NOTUNIQUE, [$name]));
            $dbman->drop_field($table, new \xmldb_field($name));
        }
        $dbman->drop_field($table, new \xmldb_field('chapterid'));
        $dbman->drop_field($table, new \xmldb_field('optionsjson'));
        $dbman->drop_table(new \xmldb_table('local_aivideo_checkpoints'));
        $dbman->drop_table(new \xmldb_table('local_aivideo_courses'));
        foreach (['turns', 'dialogues', 'practices'] as $name) {
            $dbman->drop_table(new \xmldb_table('local_aivideo_' . $name));
        }
        set_config('version', 2026122205, 'local_aivideo');

        $this->assertTrue(xmldb_local_aivideo_upgrade(2026122205));

        $job = local\jobs::get($job->id);
        $this->assertSame([0, 0, 0, 'Lecture 3'], [$job->bbbrecordingid, $job->parentid, $job->chapterid, $job->title]);
        $file = new \xmldb_file(__DIR__ . '/../db/install.xml');
        $file->loadXMLStructure();
        $this->assertSame([], $dbman->check_database_schema($file->getStructure(), ['extratables' => false]));
        foreach ($file->getStructure()->getTables() as $table) {
            foreach ($table->getIndexes() as $index) {
                $this->assertTrue($dbman->index_exists($table, $index), $table->getName() . '.' . $index->getName());
            }
        }
    }
}
