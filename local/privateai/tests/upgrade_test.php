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

#[\PHPUnit\Framework\Attributes\CoversFunction('xmldb_local_privateai_upgrade')]
/**
 * Upgrade from 1.0.0.
 *
 * @covers     ::xmldb_local_privateai_upgrade
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class upgrade_test extends \advanced_testcase {
    /**
     * The 1.0.0 schema becomes the install.xml schema, and index content survives.
     */
    public function test_upgrade_from_first_release(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once(__DIR__ . '/../db/upgrade.php');
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $dbman = $DB->get_manager();

        $generator = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $chunk = $generator->create_chunk(['courseid' => SITEID, 'chunktext' => 'Kept']);

        // Back to the tables of 1.0.0.
        $chunks = new \xmldb_table('local_privateai_chunks');
        $dbman->drop_index($chunks, new \xmldb_index('gensource', XMLDB_INDEX_NOTUNIQUE, ['generation', 'sourcetype', 'sourceid']));
        $dbman->drop_field($chunks, new \xmldb_field('generation'));
        $newer = ['traces', 'modelops', 'nodes', 'ocr', 'evalq', 'evalruns', 'evalres', 'papers', 'paperuse', 'plans', 'asked',
            'answers', 'fixes'];
        foreach ($newer as $name) {
            $dbman->drop_table(new \xmldb_table('local_privateai_' . $name));
        }
        $dbman->drop_field(new \xmldb_table('local_privateai_conns'), new \xmldb_field('state'));
        $dbman->drop_field(new \xmldb_table('local_privateai_messages'), new \xmldb_field('reported'));
        $dbman->drop_field(new \xmldb_table('local_privateai_messages'), new \xmldb_field('cards'));
        set_config('version', 2026121400, 'local_privateai');
        set_config('ext_pass', 'vectors-1', 'local_privateai');
        set_config('sitefeatures', 'chat,insights', 'local_privateai');

        $this->assertTrue(xmldb_local_privateai_upgrade(2026121400));

        $this->assertEquals(2026122408, get_config('local_privateai', 'version'));
        // The password of the vector database is no longer readable in the database, and still works.
        $this->assertStringNotContainsString('vectors-1', get_config('local_privateai', 'ext_pass'));
        $this->assertSame('vectors-1', config::get_secret('ext_pass'));
        $this->assertSame('chat,insights,askteacher', get_config('local_privateai', 'sitefeatures'));
        $record = $DB->get_record('local_privateai_chunks', ['id' => $chunk->id], '*', MUST_EXIST);
        $this->assertSame('Kept', $record->chunktext);
        $this->assertEquals(0, $record->generation);

        // The upgraded tables equal a fresh installation, including types, defaults and indexes.
        $file = new \xmldb_file(__DIR__ . '/../db/install.xml');
        $file->loadXMLStructure();
        $errors = $dbman->check_database_schema($file->getStructure(), ['extratables' => false]);
        $this->assertSame([], $errors);
        foreach ($file->getStructure()->getTables() as $table) {
            foreach ($table->getIndexes() as $index) {
                $this->assertTrue($dbman->index_exists($table, $index), $table->getName() . '.' . $index->getName());
            }
        }
    }
}
