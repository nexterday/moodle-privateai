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

namespace local_privateai\store;

use local_privateai\config;
use local_privateai\source\document;

/**
 * Store in a standalone PostgreSQL database with the pgvector extension.
 *
 * The table mirrors local_privateai_chunks and adds a vector column with an HNSW index (cosine distance) and a
 * generated tsvector column with a GIN index. Hybrid search runs as a single SQL statement that fuses the vector
 * and keyword ranks with reciprocal rank fusion.
 *
 * Every generation of the index has a table of its own, because the size of the vectors is part of the column type and
 * an HNSW index over two generations would find fewer of the wanted rows. Generation 0 keeps the plain table name.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pgvector_store implements store_interface {
    /** @var string Columns copied from the portable schema, in insert order. */
    private const COLUMNS = ['courseid', 'cmid', 'userid', 'groupid', 'sourcetype', 'sourceid', 'chunkindex', 'isprivate',
        'contenthash', 'sourcelabel', 'sourceurl', 'chunktext', 'timemodified'];

    /** @var string Fields returned by searches. */
    private const FIELDS = 'c.id, c.courseid, c.cmid, c.userid, c.groupid, c.sourcetype, c.sourceid, c.chunkindex, c.isprivate,
                           c.contenthash, c.sourcelabel, c.sourceurl, c.chunktext, c.timemodified';

    /** @var int Most dimensions that pgvector can index. */
    public const MAX_DIMS = 2000;

    /** @var string Table name without prefix. */
    private const TABLE = 'local_privateai_chunks';

    /** @var string Table of this generation, in curly brackets. */
    private readonly string $table;

    /** @var string Ending of the table and index names of this generation. */
    private readonly string $suffix;

    /**
     * Constructor.
     *
     * @param \moodle_database $db Connection to the vector database.
     * @param int $generation Build of the index to work on.
     */
    public function __construct(
        /** @var \moodle_database Connection to the vector database. */
        private readonly \moodle_database $db,
        int $generation = 0,
    ) {
        $this->suffix = $generation ? '_g' . $generation : '';
        $this->table = '{' . self::TABLE . $this->suffix . '}';
    }

    #[\Override]
    public function get_name(): string {
        return 'pgvector';
    }

    /**
     * Create the extension, table and indexes when they are missing. Safe to call repeatedly.
     *
     * @param int $dims Vector dimensions.
     * @param string $tsconfig Text search configuration, such as "simple" or "english".
     */
    public function provision(int $dims, string $tsconfig): void {
        $db = $this->db;
        $prefix = $db->get_prefix();
        $tsconfig = preg_replace('/[^a-z_]/', '', strtolower($tsconfig)) ?: 'simple';
        try {
            $db->execute('CREATE EXTENSION IF NOT EXISTS vector');
        } catch (\dml_exception $e) {
            // The database owner may lack the privilege; an administrator can create the extension beforehand.
            debugging(
                'local_privateai: CREATE EXTENSION vector failed, assuming it exists: ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
        }
        $db->execute("CREATE TABLE IF NOT EXISTS {$this->table} (
            id BIGSERIAL PRIMARY KEY,
            courseid BIGINT NOT NULL DEFAULT 0,
            cmid BIGINT NOT NULL DEFAULT 0,
            userid BIGINT NOT NULL DEFAULT 0,
            groupid BIGINT NOT NULL DEFAULT 0,
            sourcetype VARCHAR(40) NOT NULL,
            sourceid BIGINT NOT NULL DEFAULT 0,
            chunkindex INTEGER NOT NULL DEFAULT 0,
            isprivate SMALLINT NOT NULL DEFAULT 0,
            contenthash VARCHAR(40) NOT NULL,
            sourcelabel VARCHAR(255) NOT NULL,
            sourceurl TEXT,
            chunktext TEXT NOT NULL,
            timemodified BIGINT NOT NULL DEFAULT 0,
            vector_embedding vector($dims),
            ts_content tsvector GENERATED ALWAYS AS
                (to_tsvector('$tsconfig'::regconfig, coalesce(sourcelabel, '') || ' ' || chunktext)) STORED
        )");
        $indexes = [
            'privateai_vec_hnsw_idx' => 'USING hnsw (vector_embedding vector_cosine_ops)',
            'privateai_ts_gin_idx' => 'USING gin (ts_content)',
            'privateai_source_idx' => '(sourcetype, sourceid, chunkindex)',
            'privateai_course_idx' => '(courseid, timemodified)',
            'privateai_cm_idx' => '(cmid)',
            'privateai_user_idx' => '(userid)',
            'privateai_hash_idx' => '(contenthash)',
        ];
        foreach ($indexes as $name => $definition) {
            $db->execute("CREATE INDEX IF NOT EXISTS {$prefix}{$name}{$this->suffix} ON {$this->table} $definition");
        }
    }

    /**
     * Vector dimensions of the existing table, or 0 when the table does not exist.
     *
     * @return int
     */
    public function get_table_dims(): int {
        $sql = "SELECT a.atttypmod AS dims
                  FROM pg_attribute a
                  JOIN pg_class c ON c.oid = a.attrelid
                 WHERE c.relname = ? AND a.attname = 'vector_embedding'";
        $row = $this->db->get_record_sql($sql, [$this->db->get_prefix() . self::TABLE . $this->suffix]);
        return $row ? (int)$row->dims : 0;
    }

    /**
     * Format a vector as a pgvector literal.
     *
     * @param float[] $vector Vector.
     * @return string
     */
    public static function literal(array $vector): string {
        return '[' . implode(',', array_map(fn($v) => sprintf('%.7F', (float)$v), $vector)) . ']';
    }

    #[\Override]
    public function get_source_hashes(string $sourcetype, int $sourceid): array {
        $rows = $this->db->get_records_sql('SELECT id, contenthash FROM ' . $this->table . '
            WHERE sourcetype = ? AND sourceid = ? ORDER BY chunkindex', [$sourcetype, $sourceid]);
        return array_values(array_map(fn($r) => (string)$r->contenthash, $rows));
    }

    #[\Override]
    public function get_embeddings_for_hashes(array $hashes): array {
        $result = [];
        foreach (array_chunk(array_values(array_unique($hashes)), 500) as $batch) {
            [$insql, $params] = $this->db->get_in_or_equal($batch);
            $rows = $this->db->get_records_sql("SELECT DISTINCT ON (contenthash) contenthash, vector_embedding::text AS v
                FROM {$this->table} WHERE contenthash $insql AND vector_embedding IS NOT NULL", $params);
            foreach ($rows as $row) {
                $vector = json_decode((string)$row->v, true);
                if (is_array($vector)) {
                    $result[(string)$row->contenthash] = $vector;
                }
            }
        }
        return $result;
    }

    #[\Override]
    public function replace_source(string $sourcetype, int $sourceid, array $chunks): void {
        $transaction = $this->db->start_delegated_transaction();
        $this->db->execute('DELETE FROM ' . $this->table . ' WHERE sourcetype = ? AND sourceid = ?', [$sourcetype, $sourceid]);
        $placeholders = implode(', ', array_fill(0, count(self::COLUMNS), '?')) . ', ?::vector';
        $sql = 'INSERT INTO ' . $this->table . ' (' . implode(', ', self::COLUMNS) . ', vector_embedding)
                VALUES (' . $placeholders . ')';
        foreach ($chunks as $chunk) {
            $params = [];
            foreach (self::COLUMNS as $column) {
                $params[] = $chunk->$column ?? null;
            }
            $params[] = self::literal($chunk->embedding);
            $this->db->execute($sql, $params);
        }
        $transaction->allow_commit();
    }

    #[\Override]
    public function touch_source(document $document, int $time): void {
        $this->db->execute(
            'UPDATE ' . $this->table . ' SET timemodified = ?, cmid = ?, userid = ?, groupid = ?, isprivate = ?
              WHERE sourcetype = ? AND sourceid = ?',
            [$time, $document->cmid, $document->userid, $document->groupid, $document->isprivate ? 1 : 0,
                $document->sourcetype, $document->sourceid]
        );
    }

    #[\Override]
    public function delete_where(array $conditions): int {
        $conditions = array_intersect_key($conditions, array_flip(['courseid', 'cmid', 'userid', 'sourcetype', 'sourceid']));
        if (!$conditions) {
            return 0;
        }
        $where = implode(' AND ', array_map(fn($k) => "$k = ?", array_keys($conditions)));
        return $this->delete_everywhere($where, array_values($conditions));
    }

    #[\Override]
    public function delete_stale(int $courseid, int $before, ?int $cmid = null, array $keep = []): int {
        $where = 'courseid = ? AND timemodified < ?';
        $params = [$courseid, $before];
        if ($cmid !== null) {
            $where .= ' AND cmid = ?';
            $params[] = $cmid;
        }
        if ($keep) {
            [$notin, $keepparams] = $this->db->get_in_or_equal($keep, SQL_PARAMS_QM, 'param', false);
            $where .= " AND sourcetype $notin";
            $params = array_merge($params, $keepparams);
        }
        return $this->delete($this->table, $where, $params);
    }

    #[\Override]
    public function delete_stale_type(string $sourcetype, int $before): int {
        $params = [$sourcetype, $before];
        $where = 'sourcetype = ? AND timemodified < ?';
        return $this->delete($this->table, $where, $params);
    }

    #[\Override]
    public function delete_user_linked(int $courseid): int {
        return $this->delete_everywhere('courseid = ? AND userid > 0', [$courseid]);
    }

    #[\Override]
    public function search(array $vector, string $text, array $courseids, int $cmid, int $limit): array {
        if (!$courseids || $limit < 1) {
            return [];
        }
        $pool = $limit * 4;
        $tsconfig = preg_replace('/[^a-z_]/', '', strtolower((string)config::get('tsconfig', 'simple'))) ?: 'simple';
        [$insql, $inparams] = $this->db->get_in_or_equal($courseids);
        $filter = "courseid $insql" . ($cmid ? ' AND cmid = ?' : '');
        $filterparams = $cmid ? array_merge($inparams, [$cmid]) : $inparams;

        $literal = self::literal($vector);
        $sql = "WITH sem AS (
                    SELECT id, ROW_NUMBER() OVER (ORDER BY vector_embedding <=> ?::vector) AS r
                      FROM {$this->table}
                     WHERE $filter AND vector_embedding IS NOT NULL
                  ORDER BY vector_embedding <=> ?::vector
                     LIMIT ?
                ), kw AS (
                    SELECT id, ROW_NUMBER() OVER (ORDER BY ts_rank_cd(ts_content, q) DESC) AS r
                      FROM {$this->table}, websearch_to_tsquery('$tsconfig'::regconfig, ?) q
                     WHERE $filter AND ts_content @@ q
                  ORDER BY ts_rank_cd(ts_content, q) DESC
                     LIMIT ?
                )
                SELECT " . self::FIELDS . ",
                       COALESCE(1.0 / (" . rrf::K . " + sem.r), 0.0) + COALESCE(1.0 / (" . rrf::K . " + kw.r), 0.0) AS score
                  FROM sem
             FULL JOIN kw ON kw.id = sem.id
                  JOIN {$this->table} c ON c.id = COALESCE(sem.id, kw.id)
              ORDER BY score DESC, c.id DESC
                 LIMIT ?";
        $params = array_merge([$literal], $filterparams, [$literal, $pool], [$text], $filterparams, [$pool, $limit]);
        $result = [];
        foreach ($this->db->get_records_sql($sql, $params) as $record) {
            $record = moodle_store::cast($record);
            $record->score = (float)$record->score;
            $result[] = $record;
        }
        return $result;
    }

    #[\Override]
    public function count_by_sourcetype(): array {
        $rows = $this->db->get_records_sql('SELECT sourcetype, COUNT(1) AS total
                                              FROM ' . $this->table . '
                                          GROUP BY sourcetype');
        $counts = [];
        foreach ($rows as $row) {
            $counts[(string)$row->sourcetype] = (int)$row->total;
        }
        ksort($counts);
        return $counts;
    }

    #[\Override]
    public function course_index_times(array $courseids): array {
        $courseids = array_values(array_map('intval', $courseids));
        if (!$courseids) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($courseids), '?'));
        $rows = $this->db->get_records_sql('SELECT courseid, MAX(timemodified) AS newest
                                              FROM ' . $this->table . '
                                             WHERE courseid IN (' . $marks . ')
                                          GROUP BY courseid', $courseids);
        $times = [];
        foreach ($rows as $row) {
            $times[(int)$row->courseid] = (int)$row->newest;
        }
        return $times;
    }

    #[\Override]
    public function indexed_sources(string $sourcetype, array $sourceids): array {
        $sourceids = array_values(array_map('intval', $sourceids));
        if (!$sourceids) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($sourceids), '?'));
        $ids = $this->db->get_fieldset_sql(
            'SELECT DISTINCT sourceid FROM ' . $this->table . ' WHERE sourcetype = ? AND sourceid IN (' . $marks . ')',
            array_merge([$sourcetype], $sourceids)
        );
        return array_map('intval', $ids);
    }

    #[\Override]
    public function get_source_chunks(string $sourcetype, int $sourceid): array {
        $rows = $this->db->get_records_sql('SELECT ' . self::FIELDS . ' FROM ' . $this->table . ' c
            WHERE c.sourcetype = ? AND c.sourceid = ? ORDER BY c.chunkindex', [$sourcetype, $sourceid]);
        return array_map([moodle_store::class, 'cast'], array_values($rows));
    }

    #[\Override]
    public function get_linked_users(int $courseid): array {
        return array_map('intval', $this->db->get_fieldset_sql("SELECT DISTINCT c.userid FROM {$this->table} c
            WHERE c.courseid = ? AND c.userid > 0", [$courseid]));
    }

    #[\Override]
    public function get_user_chunks(int $userid): array {
        $rows = $this->db->get_records_sql('SELECT ' . self::FIELDS . ' FROM ' . $this->table . ' c WHERE c.userid = ?
            ORDER BY c.courseid, c.sourcetype, c.sourceid, c.chunkindex', [$userid]);
        return array_map([moodle_store::class, 'cast'], array_values($rows));
    }

    #[\Override]
    public function is_empty(): bool {
        return !$this->db->record_exists_sql("SELECT 1 FROM {$this->table}", []);
    }

    #[\Override]
    public function drop_generations_except(array $keep): void {
        $keep = array_map(fn(int $generation): string => self::TABLE . ($generation ? '_g' . $generation : ''), $keep);
        foreach (array_diff($this->tables(), $keep) as $table) {
            $this->db->execute('DROP TABLE IF EXISTS {' . $table . '}');
        }
    }

    /**
     * Tables of all generations, without prefix.
     *
     * @return string[]
     */
    private function tables(): array {
        $prefix = $this->db->get_prefix();
        $names = $this->db->get_fieldset_sql(
            'SELECT tablename FROM pg_tables WHERE schemaname = current_schema() AND tablename LIKE ?',
            [$this->db->sql_like_escape($prefix . self::TABLE) . '%']
        );
        $pattern = '/^' . preg_quote($prefix, '/') . '(' . self::TABLE . '(?:_g[1-9][0-9]*)?)$/';
        return array_values(array_filter(array_map(
            fn(string $name): string => preg_match($pattern, $name, $m) ? $m[1] : '',
            $names
        )));
    }

    /**
     * Delete chunks of one table.
     *
     * @param string $table Table in curly brackets.
     * @param string $where Condition.
     * @param array $params Parameters.
     * @return int Number of deleted chunks.
     */
    private function delete(string $table, string $where, array $params): int {
        $count = (int)$this->db->count_records_sql("SELECT COUNT(1) FROM $table WHERE $where", $params);
        $this->db->execute("DELETE FROM $table WHERE $where", $params);
        return $count;
    }

    /**
     * Delete chunks of all generations.
     *
     * @param string $where Condition.
     * @param array $params Parameters.
     * @return int Number of deleted chunks.
     */
    private function delete_everywhere(string $where, array $params): int {
        return array_sum(array_map(fn(string $table): int => $this->delete('{' . $table . '}', $where, $params), $this->tables()));
    }
}
