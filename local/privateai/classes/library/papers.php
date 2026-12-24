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

namespace local_privateai\library;

use local_privateai\db_manager;
use local_privateai\event\course_papers_changed;
use local_privateai\helper;
use local_privateai\local\connections;
use local_privateai\source\document;
use local_privateai\task\fetch_papers;
use local_privateai\task\reindex_item;

/**
 * Papers imported from research libraries, and the courses teachers approved them for.
 *
 * An imported paper answers nothing until a teacher approves it for a course. Then it is indexed with that course.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class papers {
    /** @var string Table of papers. */
    public const TABLE = 'local_privateai_papers';

    /** @var string Table of approvals. */
    public const USES = 'local_privateai_paperuse';

    /** @var string Source type in the index. */
    public const SOURCETYPE = 'paper';

    /** @var int Most papers per course. More would bury the material of the teacher. */
    public const MAX = 200;

    /** @var int Papers per page of a search. */
    public const PAGE = 20;

    /** @var int Text of the paper not read. */
    public const TEXT_NONE = 0;

    /** @var int Text of the paper read. */
    public const TEXT_READ = 1;

    /** @var int Text of the paper could not be read. */
    public const TEXT_FAILED = 2;

    /** @var string[] Fields that come from the record. */
    private const FIELDS = ['title', 'authors', 'pubyear', 'lang', 'subjects', 'description', 'licence', 'url', 'fileurl'];

    /**
     * Whether teachers can choose papers on this site.
     *
     * @return bool
     */
    public static function is_available(): bool {
        global $DB;
        return $DB->record_exists(
            connections::TABLE,
            ['kind' => 'source', 'enabled' => 1, 'driver' => connections::LIBRARY]
        );
    }

    /**
     * Store a page of records and remove what does not belong into the library any more.
     *
     * @param int $connectionid Library.
     * @param array[] $records Records to keep, see parser::page().
     * @param string[] $gone Identifiers to remove.
     * @param int $harvest Number of the import.
     * @return int Papers removed.
     */
    public static function store(int $connectionid, array $records, array $gone, int $harvest): int {
        global $DB;
        $byhash = [];
        foreach ($records as $record) {
            $byhash[sha1($record['identifier'])] = $record;
        }
        $removed = $gone ? self::remove($connectionid, array_map('sha1', $gone)) : 0;
        if (!$byhash) {
            return $removed;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_map('strval', array_keys($byhash)), SQL_PARAMS_NAMED);
        $params['c'] = $connectionid;
        $rows = $DB->get_records_select(self::TABLE, "connectionid = :c AND identifierhash $insql", $params);
        $known = array_column($rows, null, 'identifierhash');
        $changed = [];
        foreach ($byhash as $hash => $record) {
            $paper = self::from_record($record) + ['harvest' => $harvest];
            $old = $known[$hash] ?? null;
            if (!$old) {
                $DB->insert_record(self::TABLE, (object)($paper + ['connectionid' => $connectionid, 'identifierhash' => $hash,
                    'identifier' => $record['identifier'], 'timecreated' => time(), 'timemodified' => time()]));
            } else if (self::differs($old, $paper)) {
                if ((string)$old->fileurl !== $paper['fileurl'] || (string)$old->licence !== $paper['licence']) {
                    $paper += ['papertext' => null, 'textstatus' => self::TEXT_NONE];
                }
                $DB->update_record(self::TABLE, (object)($paper + ['id' => $old->id, 'timemodified' => time()]));
                $changed[] = (int)$old->id;
            } else {
                $DB->set_field(self::TABLE, 'harvest', $harvest, ['id' => $old->id]);
            }
        }
        self::reindex_courses($changed);
        return $removed;
    }

    /**
     * Remove the papers a complete import did not see.
     *
     * @param int $connectionid Library.
     * @param int $harvest Number of the import.
     * @return int Papers removed.
     */
    public static function remove_unseen(int $connectionid, int $harvest): int {
        return self::delete_select('connectionid = :c AND harvest <> :h', ['c' => $connectionid, 'h' => $harvest]);
    }

    /**
     * Remove the papers of a library that is deleted.
     *
     * @param int $connectionid Connection.
     */
    public static function forget_connection(int $connectionid): void {
        self::delete_select('connectionid = :c', ['c' => $connectionid]);
    }

    /**
     * Read the courses that use a library again, after it was switched on or off.
     *
     * @param int $connectionid Connection.
     */
    public static function reindex(int $connectionid): void {
        global $DB;
        $courses = $DB->get_fieldset_sql('SELECT DISTINCT u.courseid
                                            FROM {' . self::USES . '} u
                                            JOIN {' . self::TABLE . '} p ON p.id = u.paperid
                                           WHERE p.connectionid = ?', [$connectionid]);
        array_map(fn($courseid) => reindex_item::queue((int)$courseid), $courses);
    }

    /**
     * Search the papers of all libraries that are switched on.
     *
     * @param int $courseid Course, to mark what is approved.
     * @param string $query Words that all have to occur in title, authors, subjects or description.
     * @param bool $approved Only papers approved for the course.
     * @param int $page Page, from 0.
     * @return array Keys: papers (records with useid and library), total.
     */
    public static function search(int $courseid, string $query, bool $approved, int $page = 0): array {
        global $DB;
        $from = 'FROM {' . self::TABLE . '} p
                 JOIN {' . connections::TABLE . '} c ON c.id = p.connectionid AND c.enabled = 1
            LEFT JOIN {' . self::USES . '} u ON u.paperid = p.id AND u.courseid = :courseid
                WHERE ' . ($approved ? 'u.id IS NOT NULL' : '1 = 1');
        $params = ['courseid' => $courseid];
        $words = preg_split('/\s+/u', trim($query), 8, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $i => $word) {
            $any = [];
            foreach (['title', 'authors', 'subjects', 'description'] as $field) {
                $any[] = $DB->sql_like("p.$field", ":$field$i", false, false);
                $params[$field . $i] = '%' . $DB->sql_like_escape($word) . '%';
            }
            $from .= ' AND (' . implode(' OR ', $any) . ')';
        }
        return [
            'total' => $DB->count_records_sql('SELECT COUNT(p.id) ' . $from, $params),
            'papers' => $DB->get_records_sql(
                'SELECT p.id, p.title, p.authors, p.pubyear, p.description, p.licence, p.url, p.textstatus, u.id AS useid,
                        c.name AS library ' . $from . ' ORDER BY p.pubyear DESC, p.id DESC',
                $params,
                $page * self::PAGE,
                self::PAGE
            ),
        ];
    }

    /**
     * Number of papers approved for a course.
     *
     * @param int $courseid Course.
     * @return int
     */
    public static function count_approved(int $courseid): int {
        global $DB;
        return $DB->count_records(self::USES, ['courseid' => $courseid]);
    }

    /**
     * Let a paper answer in a course.
     *
     * @param int $courseid Course.
     * @param int $paperid Paper.
     */
    public static function approve(int $courseid, int $paperid): void {
        global $DB;
        $paper = $DB->get_record(self::TABLE, ['id' => $paperid], 'id, connectionid', MUST_EXIST);
        if (empty(connections::get((int)$paper->connectionid)->enabled)) {
            throw new \moodle_exception('error:librarypaper', 'local_privateai');
        }
        if ($DB->record_exists(self::USES, ['courseid' => $courseid, 'paperid' => $paperid])) {
            return;
        }
        if (self::count_approved($courseid) >= self::MAX) {
            throw new \moodle_exception('error:librarymax', 'local_privateai', '', self::MAX);
        }
        $id = (int)$DB->insert_record(self::USES, (object)['courseid' => $courseid, 'paperid' => $paperid,
            'usermodified' => helper::actor(), 'timecreated' => time()]);
        self::log($id, $courseid, $paperid, 'approved');
        reindex_item::queue($courseid);
        fetch_papers::queue();
    }

    /**
     * Take a paper out of a course. It stops answering at once.
     *
     * @param int $courseid Course.
     * @param int $paperid Paper.
     */
    public static function withdraw(int $courseid, int $paperid): void {
        global $DB;
        $use = $DB->get_record(self::USES, ['courseid' => $courseid, 'paperid' => $paperid]);
        if (!$use) {
            return;
        }
        $DB->delete_records(self::USES, ['id' => $use->id]);
        self::log((int)$use->id, $courseid, $paperid, 'withdrawn');
        // Also asked for in the queue, in case the index does not answer now.
        reindex_item::queue($courseid);
        self::forget_chunks([(int)$use->id]);
    }

    /**
     * Approved papers of a course, for the index.
     *
     * @param int $courseid Course.
     * @return \Generator<document>
     */
    public static function documents(int $courseid): \Generator {
        global $DB;
        $selections = [];
        foreach (connections::get_all('source', true) as $connection) {
            if ($connection->driver === connections::LIBRARY) {
                $selections[$connection->id] = new selection($connection->mapping);
            }
        }
        $rs = $DB->get_recordset_sql('SELECT p.*, u.id AS useid
                                        FROM {' . self::USES . '} u
                                        JOIN {' . self::TABLE . '} p ON p.id = u.paperid
                                       WHERE u.courseid = ?
                                    ORDER BY u.id', [$courseid]);
        try {
            foreach ($rs as $paper) {
                $selection = $selections[(int)$paper->connectionid] ?? null;
                if ($selection) {
                    yield self::document($paper, $courseid, $selection);
                }
            }
        } finally {
            $rs->close();
        }
    }

    /**
     * Approved papers whose text may be read and was not read yet.
     *
     * @return \stdClass[] Records with id, connectionid, licence and fileurl.
     */
    public static function without_text(): array {
        global $DB;
        $waiting = [];
        foreach (connections::get_all('source', true) as $connection) {
            if ($connection->driver !== connections::LIBRARY || empty($connection->mapping['papertext'])) {
                continue;
            }
            $selection = new selection($connection->mapping);
            $papers = $DB->get_records_sql('SELECT p.id, p.connectionid, p.licence, p.fileurl
                                              FROM {' . self::TABLE . '} p
                                             WHERE p.connectionid = ? AND p.textstatus = ?
                                                   AND EXISTS (SELECT 1 FROM {' . self::USES . '} u WHERE u.paperid = p.id)
                                          ORDER BY p.id', [$connection->id, self::TEXT_NONE]);
            $waiting += array_filter($papers, fn($p) => $selection->wants_file((string)$p->licence, (string)$p->fileurl));
        }
        return $waiting;
    }

    /**
     * Keep the text of a paper.
     *
     * @param int $paperid Paper.
     * @param string $text Text, empty when it could not be read.
     */
    public static function set_text(int $paperid, string $text): void {
        global $DB;
        $DB->update_record(self::TABLE, (object)['id' => $paperid, 'papertext' => $text !== '' ? $text : null,
            'textstatus' => $text !== '' ? self::TEXT_READ : self::TEXT_FAILED]);
        if ($text !== '') {
            self::reindex_courses([$paperid]);
        }
    }

    /**
     * Remove papers with their approvals and their part of the index.
     *
     * @param int $connectionid Library.
     * @param string[] $hashes Hashes of the identifiers.
     * @return int Papers removed.
     */
    private static function remove(int $connectionid, array $hashes): int {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($hashes, SQL_PARAMS_NAMED);
        return self::delete_select("connectionid = :c AND identifierhash $insql", ['c' => $connectionid] + $params);
    }

    /**
     * Remove papers.
     *
     * @param string $select Condition for the table of papers.
     * @param array $params Parameters.
     * @return int Papers removed.
     */
    private static function delete_select(string $select, array $params): int {
        global $DB;
        $count = $DB->count_records_select(self::TABLE, $select, $params);
        if (!$count) {
            return 0;
        }
        $papers = 'paperid IN (SELECT id FROM {' . self::TABLE . "} WHERE $select)";
        $uses = $DB->get_records_select(self::USES, $papers, $params, '', 'id, courseid');
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records_select(self::USES, $papers, $params);
        $DB->delete_records_select(self::TABLE, $select, $params);
        $transaction->allow_commit();
        foreach (array_unique(array_column($uses, 'courseid')) as $courseid) {
            reindex_item::queue((int)$courseid);
        }
        self::forget_chunks(array_map('intval', array_keys($uses)));
        return $count;
    }

    /**
     * Take approvals out of the index at once. When it does not answer, the queued run does it.
     *
     * @param int[] $useids Approvals.
     */
    private static function forget_chunks(array $useids): void {
        try {
            foreach ($useids as $useid) {
                db_manager::get_store()->delete_where(['sourcetype' => self::SOURCETYPE, 'sourceid' => $useid]);
            }
        } catch (\Throwable $e) {
            debugging('local_privateai: papers stay in the index until the next run: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Queue the courses that use papers.
     *
     * @param int[] $paperids Papers.
     */
    private static function reindex_courses(array $paperids): void {
        global $DB;
        if (!$paperids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($paperids);
        $courses = $DB->get_fieldset_select(self::USES, 'DISTINCT courseid', "paperid $insql", $params);
        array_map(fn($courseid) => reindex_item::queue((int)$courseid), $courses);
        if ($courses) {
            fetch_papers::queue();
        }
    }

    /**
     * Columns of a record.
     *
     * @param array $record Record.
     * @return array
     */
    private static function from_record(array $record): array {
        $paper = ['pubyear' => $record['year'], 'lang' => $record['language']] + $record;
        return array_intersect_key($paper, array_flip(self::FIELDS));
    }

    /**
     * Whether a record changed since the last import.
     *
     * @param \stdClass $old Stored paper.
     * @param array $paper New columns.
     * @return bool
     */
    private static function differs(\stdClass $old, array $paper): bool {
        foreach (self::FIELDS as $field) {
            if ((string)$old->$field !== (string)$paper[$field]) {
                return true;
            }
        }
        return false;
    }

    /**
     * A paper as learners find it: title, year and link in the citation, and a note when only the description was read.
     *
     * @param \stdClass $paper Paper with useid.
     * @param int $courseid Course.
     * @param selection $selection Rules of the library.
     * @return document
     */
    private static function document(\stdClass $paper, int $courseid, selection $selection): document {
        $c = 'local_privateai';
        $licence = (string)$paper->licence;
        $text = $selection->wants_file($licence, (string)$paper->fileurl) ? (string)$paper->papertext : '';
        $label = shorten_text((string)$paper->title, 180, true) . ((int)$paper->pubyear ? ' (' . $paper->pubyear . ')' : '');
        $lines = [$paper->title, $paper->authors, (int)$paper->pubyear ?: '', $paper->subjects,
            get_string('library:licenceline', $c, licences::label($licence)), $paper->description, $text];
        return new document(
            self::SOURCETYPE,
            (int)$paper->useid,
            $courseid,
            0,
            $text === '' ? get_string('library:descriptiononly', $c, $label) : $label,
            implode("\n", array_filter(array_map('strval', $lines), fn(string $line): bool => $line !== '')),
            (string)$paper->url
        );
    }

    /**
     * Log a change.
     *
     * @param int $id Approval.
     * @param int $courseid Course.
     * @param int $paperid Paper.
     * @param string $action approved or withdrawn.
     */
    private static function log(int $id, int $courseid, int $paperid, string $action): void {
        course_papers_changed::create(['objectid' => $id, 'context' => \context_course::instance($courseid),
            'userid' => helper::actor(), 'other' => ['action' => $action, 'paperid' => $paperid]])->trigger();
    }
}
