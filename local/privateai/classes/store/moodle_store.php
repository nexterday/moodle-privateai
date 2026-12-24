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
 * Portable store in the Moodle database. Works on every database Moodle supports.
 *
 * Vectors are stored as JSON and compared in PHP against a bounded set of the most recent chunks in the courses
 * being searched (see the "scanlimit" setting). Keyword ranking uses case-insensitive LIKE matches. For large sites
 * the PostgreSQL pgvector store is much faster.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class moodle_store implements store_interface {
    /** @var string Table name. */
    private const TABLE = 'local_privateai_chunks';

    /** @var string Fields returned by searches. */
    private const FIELDS = 'id, courseid, cmid, userid, groupid, sourcetype, sourceid, chunkindex, isprivate, contenthash,
                           sourcelabel, sourceurl, chunktext, timemodified';

    /**
     * Constructor.
     *
     * @param int $generation Build of the index to work on.
     */
    public function __construct(
        /** @var int Build of the index to work on. */
        private readonly int $generation = 0,
    ) {
    }

    #[\Override]
    public function get_name(): string {
        return 'moodle';
    }

    #[\Override]
    public function get_source_hashes(string $sourcetype, int $sourceid): array {
        global $DB;
        return array_values($DB->get_records_menu(
            self::TABLE,
            $this->source($sourcetype, $sourceid),
            'chunkindex',
            'id, contenthash'
        ));
    }

    #[\Override]
    public function get_embeddings_for_hashes(array $hashes): array {
        global $DB;
        if (!$hashes) {
            return [];
        }
        $result = [];
        foreach (array_chunk(array_values(array_unique($hashes)), 500) as $batch) {
            [$insql, $params] = $DB->get_in_or_equal($batch);
            $params[] = $this->generation;
            $rs = $DB->get_recordset_select(
                self::TABLE,
                "contenthash $insql AND generation = ? AND embedding IS NOT NULL",
                $params,
                '',
                'id, contenthash, embedding'
            );
            foreach ($rs as $row) {
                if (!isset($result[$row->contenthash])) {
                    $vector = json_decode((string)$row->embedding, true);
                    if (is_array($vector)) {
                        $result[$row->contenthash] = $vector;
                    }
                }
            }
            $rs->close();
        }
        return $result;
    }

    #[\Override]
    public function replace_source(string $sourcetype, int $sourceid, array $chunks): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABLE, $this->source($sourcetype, $sourceid));
        $records = [];
        foreach ($chunks as $chunk) {
            $record = clone $chunk;
            unset($record->id, $record->score);
            $record->generation = $this->generation;
            $record->embedding = json_encode(array_values($chunk->embedding));
            $records[] = $record;
        }
        if ($records) {
            $DB->insert_records(self::TABLE, $records);
        }
        $transaction->allow_commit();
    }

    #[\Override]
    public function touch_source(document $document, int $time): void {
        global $DB;
        $source = $this->source($document->sourcetype, $document->sourceid);
        $access = ['cmid' => $document->cmid, 'userid' => $document->userid, 'groupid' => $document->groupid,
            'isprivate' => $document->isprivate ? 1 : 0];
        $first = $DB->get_record(self::TABLE, $source, 'id, ' . implode(', ', array_keys($access)), IGNORE_MULTIPLE);
        foreach ($access as $field => $value) {
            if ($first && (int)$first->$field !== $value) {
                $DB->set_field(self::TABLE, $field, $value, $source);
            }
        }
        $DB->set_field(self::TABLE, 'timemodified', $time, $source);
    }

    #[\Override]
    public function delete_where(array $conditions): int {
        global $DB;
        $conditions = array_intersect_key($conditions, array_flip(['courseid', 'cmid', 'userid', 'sourcetype', 'sourceid']));
        if (!$conditions) {
            return 0;
        }
        $count = $DB->count_records(self::TABLE, $conditions);
        $DB->delete_records(self::TABLE, $conditions);
        return $count;
    }

    #[\Override]
    public function delete_stale(int $courseid, int $before, ?int $cmid = null, array $keep = []): int {
        global $DB;
        $select = 'generation = :generation AND courseid = :courseid AND timemodified < :before';
        $params = ['generation' => $this->generation, 'courseid' => $courseid, 'before' => $before];
        if ($cmid !== null) {
            $select .= ' AND cmid = :cmid';
            $params['cmid'] = $cmid;
        }
        if ($keep) {
            [$notin, $keepparams] = $DB->get_in_or_equal($keep, SQL_PARAMS_NAMED, 'keep', false);
            $select .= " AND sourcetype $notin";
            $params += $keepparams;
        }
        $count = $DB->count_records_select(self::TABLE, $select, $params);
        $DB->delete_records_select(self::TABLE, $select, $params);
        return $count;
    }

    #[\Override]
    public function delete_stale_type(string $sourcetype, int $before): int {
        global $DB;
        $select = 'generation = :generation AND sourcetype = :sourcetype AND timemodified < :before';
        $params = ['generation' => $this->generation, 'sourcetype' => $sourcetype, 'before' => $before];
        $count = $DB->count_records_select(self::TABLE, $select, $params);
        $DB->delete_records_select(self::TABLE, $select, $params);
        return $count;
    }

    #[\Override]
    public function delete_user_linked(int $courseid): int {
        global $DB;
        $params = ['courseid' => $courseid];
        $count = $DB->count_records_select(self::TABLE, 'courseid = :courseid AND userid > 0', $params);
        $DB->delete_records_select(self::TABLE, 'courseid = :courseid AND userid > 0', $params);
        return $count;
    }

    #[\Override]
    public function search(array $vector, string $text, array $courseids, int $cmid, int $limit): array {
        global $DB;
        if (!$courseids || $limit < 1) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'c');
        $where = "generation = :generation AND courseid $insql";
        $params['generation'] = $this->generation;
        if ($cmid) {
            $where .= ' AND cmid = :cmid';
            $params['cmid'] = $cmid;
        }
        $pool = $limit * 4;

        // Vector ranking over the most recent chunks only, to keep the PHP work bounded.
        $semantic = [];
        if ($vector) {
            $rs = $DB->get_recordset_select(
                self::TABLE,
                $where . ' AND embedding IS NOT NULL',
                $params,
                'timemodified DESC, id DESC',
                'id, embedding',
                0,
                config::scan_limit()
            );
            foreach ($rs as $row) {
                $candidate = json_decode((string)$row->embedding, true);
                if (is_array($candidate)) {
                    $semantic[(int)$row->id] = rrf::cosine($vector, $candidate);
                }
            }
            $rs->close();
            arsort($semantic);
            $semantic = array_slice(array_keys($semantic), 0, $pool);
        }

        // Keyword ranking: number of distinct query terms found, most recent first on ties.
        $keyword = [];
        $terms = rrf::terms($text);
        if ($terms) {
            $likes = [];
            $kparams = $params;
            foreach ($terms as $i => $term) {
                $likes[] = $DB->sql_like('chunktext', ':t' . $i, false, false);
                $kparams['t' . $i] = '%' . $DB->sql_like_escape($term) . '%';
            }
            $rows = $DB->get_records_select(
                self::TABLE,
                $where . ' AND (' . implode(' OR ', $likes) . ')',
                $kparams,
                'timemodified DESC, id DESC',
                'id, chunktext, sourcelabel',
                0,
                $pool * 2
            );
            $hits = [];
            foreach ($rows as $row) {
                $haystack = \core_text::strtolower($row->sourcelabel . ' ' . $row->chunktext);
                $found = 0;
                foreach ($terms as $term) {
                    $found += str_contains($haystack, $term) ? 1 : 0;
                }
                $hits[(int)$row->id] = $found;
            }
            // A stable sort keeps the recency order from SQL for equal hit counts.
            uasort($hits, fn($a, $b) => $b <=> $a);
            $keyword = array_slice(array_keys($hits), 0, $pool);
        }

        $scores = array_slice(rrf::fuse($semantic, $keyword), 0, $limit, true);
        if (!$scores) {
            return [];
        }
        [$idsql, $idparams] = $DB->get_in_or_equal(array_keys($scores));
        $records = $DB->get_records_select(self::TABLE, "id $idsql", $idparams, '', self::FIELDS);
        $result = [];
        foreach ($scores as $id => $score) {
            if (isset($records[$id])) {
                $record = self::cast($records[$id]);
                $record->score = $score;
                $result[] = $record;
            }
        }
        return $result;
    }

    #[\Override]
    public function count_by_sourcetype(): array {
        global $DB;
        $rows = $DB->get_records_sql('SELECT sourcetype, COUNT(1) AS total
                                        FROM {' . self::TABLE . '}
                                       WHERE generation = ?
                                    GROUP BY sourcetype', [$this->generation]);
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row->sourcetype] = (int)$row->total;
        }
        ksort($counts);
        return $counts;
    }

    #[\Override]
    public function course_index_times(array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_map('intval', $courseids));
        $rows = $DB->get_records_sql('SELECT courseid, MAX(timemodified) AS newest
                                        FROM {' . self::TABLE . '}
                                       WHERE generation = ? AND courseid ' . $insql . '
                                    GROUP BY courseid', array_merge([$this->generation], $params));
        $times = [];
        foreach ($rows as $row) {
            $times[(int)$row->courseid] = (int)$row->newest;
        }
        return $times;
    }

    #[\Override]
    public function indexed_sources(string $sourcetype, array $sourceids): array {
        global $DB;
        if (!$sourceids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_map('intval', $sourceids));
        $sql = 'SELECT DISTINCT sourceid
                  FROM {' . self::TABLE . '}
                 WHERE generation = ? AND sourcetype = ? AND sourceid ' . $insql;
        $ids = $DB->get_fieldset_sql($sql, array_merge([$this->generation, $sourcetype], $params));
        return array_map('intval', $ids);
    }

    #[\Override]
    public function get_source_chunks(string $sourcetype, int $sourceid): array {
        global $DB;
        $records = $DB->get_records(self::TABLE, $this->source($sourcetype, $sourceid), 'chunkindex', self::FIELDS);
        return array_map([self::class, 'cast'], array_values($records));
    }

    #[\Override]
    public function get_linked_users(int $courseid): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(
            self::TABLE,
            'DISTINCT userid',
            'courseid = :courseid AND userid > 0',
            ['courseid' => $courseid]
        ));
    }

    #[\Override]
    public function get_user_chunks(int $userid): array {
        global $DB;
        return array_map(
            [self::class, 'cast'],
            array_values($DB->get_records(
                self::TABLE,
                ['userid' => $userid, 'generation' => $this->generation],
                'courseid, sourcetype, sourceid, chunkindex',
                self::FIELDS
            ))
        );
    }

    #[\Override]
    public function is_empty(): bool {
        global $DB;
        return !$DB->record_exists(self::TABLE, ['generation' => $this->generation]);
    }

    #[\Override]
    public function drop_generations_except(array $keep): void {
        global $DB;
        [$notinsql, $params] = $DB->get_in_or_equal($keep, SQL_PARAMS_QM, 'g', false, null);
        $DB->delete_records_select(self::TABLE, "generation $notinsql", $params);
    }

    /**
     * Conditions for the chunks of a source in this generation.
     *
     * @param string $sourcetype Source type.
     * @param int $sourceid Source id.
     * @return array
     */
    private function source(string $sourcetype, int $sourceid): array {
        return ['sourcetype' => $sourcetype, 'sourceid' => $sourceid, 'generation' => $this->generation];
    }

    /**
     * Cast numeric fields, which the database layer returns as strings.
     *
     * @param \stdClass $record Chunk record.
     * @return \stdClass
     */
    public static function cast(\stdClass $record): \stdClass {
        $fields = ['id', 'courseid', 'cmid', 'userid', 'groupid', 'sourceid', 'chunkindex', 'isprivate', 'timemodified',
            'generation'];
        foreach ($fields as $f) {
            if (isset($record->$f)) {
                $record->$f = (int)$record->$f;
            }
        }
        return $record;
    }
}
