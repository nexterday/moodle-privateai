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

namespace local_privateai;

use local_privateai\store\pgvector_store;

#[\PHPUnit\Framework\Attributes\CoversClass(store\pgvector_store::class)]
/**
 * Tables of the external vector store. The statements are recorded, no PostgreSQL server is needed.
 *
 * @covers     \local_privateai\store\pgvector_store
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pgvector_store_test extends \basic_testcase {
    /** @var string[] Statements. */
    private array $statements = [];

    /**
     * A database with the tables of three builds and one of another plugin.
     *
     * @return \moodle_database
     */
    private function database(): \moodle_database {
        $db = $this->createMock(\moodle_database::class);
        $db->method('get_prefix')->willReturn('mdl_');
        $db->method('sql_like_escape')->willReturnArgument(0);
        $db->method('get_fieldset_sql')->willReturn(['mdl_local_privateai_chunks', 'mdl_local_privateai_chunks_g2',
            'mdl_local_privateai_chunks_g12', 'mdl_local_privateai_chunks_old']);
        $db->method('count_records_sql')->willReturn(2);
        $db->method('execute')->willReturnCallback(function (string $sql): bool {
            $this->statements[] = preg_replace('/\s+/', ' ', $sql);
            return true;
        });
        return $db;
    }

    /**
     * Each build has a table and indexes of its own.
     */
    public function test_provision(): void {
        (new pgvector_store($this->database(), 12))->provision(1024, 'simple');
        $sql = implode("\n", $this->statements);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS {local_privateai_chunks_g12}', $sql);
        $this->assertStringContainsString('vector(1024)', $sql);
        $this->assertStringContainsString('mdl_privateai_hash_idx_g12 ON {local_privateai_chunks_g12}', $sql);
        $this->assertStringNotContainsString('{local_privateai_chunks}', $sql);

        $this->statements = [];
        (new pgvector_store($this->database()))->provision(768, 'simple');
        $this->assertStringContainsString('mdl_privateai_hash_idx ON {local_privateai_chunks}', implode("\n", $this->statements));
    }

    /**
     * Old builds are dropped, unknown tables stay.
     */
    public function test_drop(): void {
        (new pgvector_store($this->database()))->drop_generations_except([2]);
        $this->assertSame([
            'DROP TABLE IF EXISTS {local_privateai_chunks}',
            'DROP TABLE IF EXISTS {local_privateai_chunks_g12}',
        ], $this->statements);
    }

    /**
     * Content that was deleted disappears from every build, stale entries only from their own.
     */
    public function test_delete(): void {
        $store = new pgvector_store($this->database(), 2);
        $this->assertSame(6, $store->delete_where(['cmid' => 5]));
        $this->assertCount(3, $this->statements);
        $this->assertSame(0, $store->delete_where([]));
        $this->statements = [];
        $this->assertSame(2, $store->delete_stale(3, 100));
        $this->assertCount(1, $this->statements);
        $this->assertStringContainsString('{local_privateai_chunks_g2}', $this->statements[0]);
    }
}
