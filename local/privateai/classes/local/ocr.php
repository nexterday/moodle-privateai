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

use local_privateai\ocr\driver_interface;
use local_privateai\ocr\tesseract_http;
use local_privateai\ocr\vision;
use local_privateai\policy_exception;
use local_privateai\task\ocr_run;
use local_privateai\task\reindex_item;

/**
 * Text recognition (OCR) for course files that have no text layer, such as scanned PDFs and photographed worksheets.
 *
 * The index task asks for the text of a file it could not read. Recognised text is stored once per file content, so a
 * scan used in many courses is read once. Files without stored text are queued; the worker reads them when
 * Night-Shift allows and then has the activities that use them indexed again as normal text.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ocr {
    /** @var string Table. */
    public const TABLE = 'local_privateai_ocr';

    /** @var string Status: waits for the worker. */
    public const QUEUED = 'queued';
    /** @var string Status: text recognised. */
    public const DONE = 'done';
    /** @var string Status: read, but there was no text. */
    public const EMPTY = 'empty';
    /** @var string Status: could not be read. */
    public const FAILED = 'failed';

    /** @var int Tries per file before it counts as failed. */
    public const MAX_ATTEMPTS = 3;

    /** @var string[] File areas whose files are indexed. */
    public const AREAS = ['mod_resource', 'mod_folder'];

    /** @var \stdClass|false|null Connection in use, false for none, null when not looked up yet in this request. */
    private static \stdClass|false|null $connection = null;

    /**
     * The text recognition connection in use: the first enabled one.
     *
     * @return \stdClass|null
     */
    public static function connection(): ?\stdClass {
        if (self::$connection === null) {
            $all = connections::get_all('ocr', true);
            self::$connection = $all ? reset($all) : false;
        }
        return self::$connection ?: null;
    }

    /**
     * Forget the connection looked up, after connections changed.
     */
    public static function reset(): void {
        self::$connection = null;
    }

    /**
     * Whether text recognition is set up.
     *
     * @return bool
     */
    public static function is_available(): bool {
        return self::connection() !== null;
    }

    /**
     * The driver of a connection.
     *
     * @param \stdClass $connection Decoded connection.
     * @return driver_interface
     */
    public static function driver(\stdClass $connection): driver_interface {
        $maxpages = max(1, (int)($connection->config['maxpages'] ?? 50));
        return match ($connection->driver) {
            'tesseract_http' => new tesseract_http(
                (string)($connection->config['url'] ?? ''),
                (string)($connection->config['languages'] ?? 'eng'),
                (string)($connection->config['apikey'] ?? ''),
                (bool)$connection->allowremote
            ),
            'vision' => new vision($maxpages),
            default => throw new \coding_exception('Unknown text recognition driver.'),
        };
    }

    /**
     * Whether a file could be read by text recognition here.
     *
     * @param \stored_file $file File.
     * @return bool
     */
    public static function supports(\stored_file $file): bool {
        $connection = self::connection();
        return $connection && self::driver($connection)->supports((string)$file->get_mimetype());
    }

    /**
     * The recognised text of a file, or null when there is none yet. A file without one is queued when text recognition
     * is set up.
     *
     * @param \stored_file $file File without a text layer.
     * @return string|null Text; an empty string when the file was read and holds no text.
     */
    public static function text_for(\stored_file $file): ?string {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['contenthash' => $file->get_contenthash()], 'id, status, content');
        if ($record && in_array($record->status, [self::DONE, self::EMPTY], true)) {
            return (string)$record->content;
        }
        if (!$record && self::supports($file)) {
            self::queue([$file]);
        }
        return null;
    }

    /**
     * Queue files for text recognition. Files that failed before are tried again.
     *
     * @param \stored_file[] $files Files.
     * @return int Files queued.
     */
    public static function queue(array $files): int {
        global $DB;
        $queued = 0;
        $now = time();
        foreach ($files as $file) {
            $record = $DB->get_record(self::TABLE, ['contenthash' => $file->get_contenthash()]);
            if (!$record) {
                try {
                    $DB->insert_record(self::TABLE, (object)['contenthash' => $file->get_contenthash(),
                        'fileid' => (int)$file->get_id(), 'connectionid' => 0, 'status' => self::QUEUED, 'pages' => 0,
                        'attempts' => 0, 'timecreated' => $now, 'timemodified' => $now]);
                    $queued++;
                } catch (\dml_write_exception $e) {
                    // Another process queued the same content a moment ago.
                    debugging('local_privateai: text recognition already queued: ' . $e->getMessage(), DEBUG_DEVELOPER);
                }
            } else if ($record->status === self::FAILED) {
                $DB->update_record(self::TABLE, (object)['id' => $record->id, 'fileid' => (int)$file->get_id(),
                    'status' => self::QUEUED, 'attempts' => 0, 'error' => null, 'timemodified' => $now]);
                $queued++;
            }
        }
        if ($queued) {
            ocr_run::queue();
        }
        return $queued;
    }

    /**
     * Read queued files until the time budget is used.
     *
     * @param int $budget Seconds.
     * @param callable|null $log Receives progress lines.
     * @return array Keys done, empty, failed, left (still queued).
     */
    public static function run(int $budget, ?callable $log = null): array {
        global $DB;
        $log = $log ?? fn(string $line) => null;
        $stats = ['done' => 0, 'empty' => 0, 'failed' => 0, 'left' => 0];
        $connection = self::connection();
        if (!$connection) {
            $log('local_privateai: no text recognition connection is enabled.');
            $stats['left'] = $DB->count_records(self::TABLE, ['status' => self::QUEUED]);
            return $stats;
        }
        $driver = self::driver($connection);
        $started = time();
        $rs = $DB->get_recordset(self::TABLE, ['status' => self::QUEUED], 'timemodified ASC, id ASC');
        foreach ($rs as $record) {
            if (time() - $started > $budget || policy::is_paused_now()) {
                $stats['left']++;
                continue;
            }
            $outcome = self::read_one($record, $connection, $driver);
            $stats[$outcome]++;
            $log('local_privateai: text recognition of file ' . $record->fileid . ': ' . $outcome . '.');
        }
        $rs->close();
        return $stats;
    }

    /**
     * Read one queued file.
     *
     * @param \stdClass $record Queued record.
     * @param \stdClass $connection Connection.
     * @param driver_interface $driver Driver.
     * @return string done, empty, failed or left (tried, will be tried again).
     */
    private static function read_one(\stdClass $record, \stdClass $connection, driver_interface $driver): string {
        global $DB;
        $file = self::find_file($record);
        if (!$file) {
            $DB->delete_records(self::TABLE, ['id' => $record->id]);
            return 'failed';
        }
        $update = (object)['id' => $record->id, 'fileid' => (int)$file->get_id(), 'connectionid' => (int)$connection->id,
            'attempts' => (int)$record->attempts + 1, 'timemodified' => time()];
        try {
            if (!$driver->supports((string)$file->get_mimetype())) {
                throw new \moodle_exception('error:ocrtype', 'local_privateai', '', s((string)$file->get_mimetype()));
            }
            $result = $driver->recognise($file);
            $text = self::clean((string)$result['text']);
            $update->status = $text === '' ? self::EMPTY : self::DONE;
            $update->content = $text;
            $update->pages = (int)$result['pages'];
            $update->error = null;
            $DB->update_record(self::TABLE, $update);
            connections::set_status((int)$connection->id, get_string('ocr:status_ok', 'local_privateai', userdate(time())));
            if ($text !== '') {
                self::reindex_users_of($file->get_contenthash());
            }
            return $update->status;
        } catch (policy_exception $e) {
            // A breaker was switched on; the file waits.
            return 'left';
        } catch (\Throwable $e) {
            $message = diagnostics::explain($e);
            $final = $update->attempts >= self::MAX_ATTEMPTS;
            $update->status = $final ? self::FAILED : self::QUEUED;
            $update->error = \core_text::substr($message, 0, 1000);
            $DB->update_record(self::TABLE, $update);
            connections::set_status((int)$connection->id, get_string('ocr:status_failed', 'local_privateai', $message));
            return $final ? 'failed' : 'left';
        }
    }

    /**
     * Text recognition status of files.
     *
     * @param int[] $fileids Files.
     * @return string[] Status by file id; files without a record are left out.
     */
    public static function statuses(array $fileids): array {
        global $DB;
        if (!$fileids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($fileids, SQL_PARAMS_NAMED);
        return array_map('strval', $DB->get_records_sql_menu(
            "SELECT f.id, o.status
               FROM {files} f
               JOIN {" . self::TABLE . "} o ON o.contenthash = f.contenthash
              WHERE f.id $insql",
            $params
        ));
    }

    /**
     * Numbers of files by status.
     *
     * @return int[] Count by status.
     */
    public static function counts(): array {
        global $DB;
        $counts = array_fill_keys([self::QUEUED, self::DONE, self::EMPTY, self::FAILED], 0);
        foreach ($DB->get_records_sql('SELECT status, COUNT(1) AS n FROM {' . self::TABLE . '} GROUP BY status') as $row) {
            $counts[(string)$row->status] = (int)$row->n;
        }
        return $counts;
    }

    /**
     * Forget text whose files are gone.
     *
     * @return int Records removed.
     */
    public static function cleanup(): int {
        global $DB;
        $select = 'NOT EXISTS (SELECT 1 FROM {files} f WHERE f.contenthash = {' . self::TABLE . '}.contenthash)';
        $count = $DB->count_records_select(self::TABLE, $select);
        $DB->delete_records_select(self::TABLE, $select);
        return $count;
    }

    /**
     * A file of an indexed activity with the content of a record.
     *
     * @param \stdClass $record Record.
     * @return \stored_file|null
     */
    private static function find_file(\stdClass $record): ?\stored_file {
        $fs = get_file_storage();
        $file = $fs->get_file_by_id((int)$record->fileid);
        if ($file && $file->get_contenthash() === $record->contenthash) {
            return $file;
        }
        $id = self::module_files((string)$record->contenthash)[0]->id ?? 0;
        return $id ? ($fs->get_file_by_id((int)$id) ?: null) : null;
    }

    /**
     * Have every activity that uses some content indexed again.
     *
     * @param string $contenthash Content.
     */
    private static function reindex_users_of(string $contenthash): void {
        $queued = [];
        foreach (self::module_files($contenthash) as $row) {
            if (!isset($queued[(int)$row->cmid])) {
                reindex_item::queue((int)$row->course, (int)$row->cmid);
                $queued[(int)$row->cmid] = true;
            }
        }
    }

    /**
     * Files of File and Folder activities, and companion files, with some content.
     *
     * @param string $contenthash Content.
     * @return \stdClass[] Rows with id, cmid and course.
     */
    private static function module_files(string $contenthash): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(self::AREAS, SQL_PARAMS_NAMED);
        return array_values($DB->get_records_sql(
            "SELECT f.id, cm.id AS cmid, cm.course
               FROM {files} f
               JOIN {context} ctx ON ctx.id = f.contextid AND ctx.contextlevel = :level
               JOIN {course_modules} cm ON cm.id = ctx.instanceid AND cm.deletioninprogress = 0
              WHERE f.contenthash = :hash AND f.filename <> '.'
                    AND (f.component $insql AND f.filearea = 'content' OR f.component = :companion AND f.filearea = :area)
           ORDER BY f.id",
            $params + ['level' => CONTEXT_MODULE, 'hash' => $contenthash, 'companion' => companion::COMPONENT,
                'area' => companion::AREA]
        ));
    }

    /**
     * Tidy recognised text the way extracted text is tidied.
     *
     * @param string $text Text.
     * @return string
     */
    private static function clean(string $text): string {
        $text = \core_text::convert($text, mb_detect_encoding($text, ['UTF-8', 'ISO-8859-1', 'Windows-1252'], true) ?: 'UTF-8');
        $text = preg_replace('/[^\P{C}\n\t]+/u', ' ', $text) ?? '';
        return \core_text::substr(trim($text), 0, extractor::MAX_CHARS);
    }
}
