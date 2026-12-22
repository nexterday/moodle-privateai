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

use local_privateai\backend\factory;
use local_privateai\config;
use local_privateai\db_manager;
use local_privateai\event\index_sync_requested;
use local_privateai\helper;
use local_privateai\task\reindex_item;

/**
 * Gap radar: what keeps the assistant from being as good as it could be, each with a one-click action.
 *
 * Every look is bounded: at most SCAN courses and SCAN files are checked, newest first, so the page stays fast on
 * large sites. An action handles at most ACT_LIMIT items; the radar shows what is left on the next look.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gap_radar {
    /** @var string[] Kinds of gaps, most urgent first. */
    public const KINDS = ['connection', 'model', 'embedmismatch', 'unindexed', 'stale', 'ocr', 'nightshift', 'overnight'];

    /** @var string[] Kinds whose action runs on the server; the others open a page. */
    public const ACTIONS = ['model', 'embedmismatch', 'unindexed', 'stale', 'ocr', 'nightshift', 'overnight'];

    /** @var int Courses or files checked per look. */
    public const SCAN = 300;

    /** @var int Items handled per action. */
    public const ACT_LIMIT = 200;

    /** @var int Hour of the night run, server time. */
    public const NIGHT_HOUR = 2;

    /** @var int Share of the week's AI requests, in percent, below which the night counts as idle. */
    public const IDLE_SHARE = 10;

    /** @var int Most recent requests read to find quiet nights. */
    public const SAMPLE = 5000;

    /** @var int Requests in a week below which the night pattern says nothing. */
    public const MIN_REQUESTS = 20;

    /**
     * Current gaps, most urgent first.
     *
     * @param int|null $now Time, for tests.
     * @return array List of ['kind', 'severity', 'count', 'title', 'detail', 'actionlabel', 'url', 'confirm', 'serveraction'].
     */
    public static function items(?int $now = null): array {
        $now = $now ?? time();
        $items = [];
        foreach (self::KINDS as $kind) {
            $found = self::find($kind, $now);
            if ($found['count'] > 0) {
                $items[] = self::describe($kind, $found);
            }
        }
        return $items;
    }

    /**
     * Run the action of a gap.
     *
     * @param string $kind One of ACTIONS.
     * @param int|null $now Time, for tests.
     * @return string What happened, in plain language.
     */
    public static function act(string $kind, ?int $now = null): string {
        if (!in_array($kind, self::ACTIONS, true)) {
            throw new \invalid_parameter_exception('Unknown gap.');
        }
        $now = $now ?? time();
        $found = self::find($kind, $now);
        $message = match ($kind) {
            'model' => self::done($kind, self::pull_missing($found['items'])),
            'embedmismatch' => self::done($kind, self::rebuild($found)),
            'unindexed', 'stale' => self::done($kind, self::reindex_courses($found['items'])),
            'ocr' => self::recognise($found['items'], $now),
            'nightshift' => self::done($kind, schedule_guard::run_now($now)),
            'overnight' => self::done($kind, self::queue_night_run($found, $now)),
        };
        index_sync_requested::create(['context' => \context_system::instance(), 'userid' => helper::actor(),
            'other' => ['action' => 'gap' . $kind]])->trigger();
        return $message;
    }

    /**
     * Find the gaps of one kind.
     *
     * @param string $kind Kind.
     * @param int $now Time.
     * @return array Keys count and items, plus details of the kind.
     */
    private static function find(string $kind, int $now): array {
        if (!config::is_enabled() && $kind !== 'connection') {
            return ['count' => 0, 'items' => []];
        }
        return match ($kind) {
            'connection' => self::failing_connections($now),
            'model' => self::missing_models(),
            'embedmismatch' => self::embedding_mismatch(),
            'unindexed' => self::courses()['unindexed'],
            'stale' => self::courses()['stale'],
            'ocr' => self::files_without_text(),
            'nightshift' => self::night_shift($now),
            'overnight' => self::idle_nights($now),
        };
    }

    /**
     * What an action did, in plain language.
     *
     * @param string $kind Kind.
     * @param mixed $done Result of the action.
     * @return string
     */
    private static function done(string $kind, mixed $done): string {
        return get_string('gap:' . $kind . '_done', 'local_privateai', $done);
    }

    /**
     * A gap in plain language.
     *
     * @param string $kind Kind.
     * @param array $found Result of find().
     * @return array See items().
     */
    private static function describe(string $kind, array $found): array {
        $c = 'local_privateai';
        // Plain text: the template escapes it.
        $a = (object)['count' => $found['count'], 'list' => implode(', ', array_slice($found['names'] ?? [], 0, 5))];
        $severity = match ($kind) {
            'connection', 'model', 'embedmismatch' => 'error',
            'nightshift', 'overnight' => 'info',
            default => 'warn',
        };
        // Without text recognition, scans can only be read again; the action leads to setting it up instead.
        $setupocr = $kind === 'ocr' && !ocr::is_available();
        $url = match (true) {
            $kind === 'connection' => new \moodle_url('/local/privateai/connections.php'),
            $kind === 'model' => new \moodle_url('/local/privateai/models.php'),
            $setupocr => new \moodle_url('/local/privateai/connections.php', ['action' => 'edit', 'kind' => 'ocr']),
            default => null,
        };
        if ($kind === 'nightshift') {
            $a->list = schedule_guard::describe();
        }
        $manager = get_string_manager();
        return [
            'kind' => $kind,
            'severity' => $severity,
            'count' => $found['count'],
            'title' => get_string('gap:' . $kind, $c, $a),
            'detail' => get_string('gap:' . $kind . '_detail' . ($setupocr ? '_setup' : ''), $c, $a),
            'actionlabel' => get_string('gap:' . $kind . '_action' . ($setupocr ? '_setup' : ''), $c, $a),
            'serveraction' => in_array($kind, self::ACTIONS, true) && !$setupocr,
            'url' => $url ? $url->out(false) : '',
            'confirm' => $manager->string_exists('gap:' . $kind . '_confirm', $c)
                ? get_string('gap:' . $kind . '_confirm', $c, $a) : '',
        ];
    }

    /**
     * Connections that failed: knowledge sources whose last sync failed, AI servers that fail most requests.
     *
     * @param int $now Time.
     * @return array
     */
    private static function failing_connections(int $now): array {
        global $DB;
        $failedprefix = rtrim(get_string('conn:syncfailed', 'local_privateai', ''));
        $names = [];
        foreach (connections::get_all('source', true) as $connection) {
            if (str_starts_with((string)$connection->laststatus, $failedprefix)) {
                $names[] = format_string($connection->name);
            }
        }
        $since = $now - mission_control::WINDOW;
        foreach (connections::get_all('backend', true) as $id => $connection) {
            $row = $DB->get_record_sql(
                'SELECT COUNT(1) AS calls, SUM(1 - success) AS failures
                   FROM {local_privateai_usage}
                  WHERE backend = :backend AND timecreated > :since',
                ['backend' => 'conn' . $id, 'since' => $since]
            );
            $calls = (int)($row->calls ?? 0);
            if ($calls >= mission_control::MIN_CALLS && (int)$row->failures * 2 >= $calls) {
                $names[] = format_string($connection->name);
            }
        }
        return ['count' => count($names), 'items' => [], 'names' => $names];
    }

    /**
     * Models that a purpose needs but its AI server does not have.
     *
     * @return array Items: ['model', 'connectionid'].
     */
    private static function missing_models(): array {
        $servers = model_manager::servers();
        $items = [];
        $names = [];
        foreach (factory::PURPOSES as $purpose) {
            $backend = factory::for_purpose($purpose);
            $model = $backend->get_model($purpose);
            $connectionid = $backend->get_id() === 'ollama' ? 0 : (int)substr($backend->get_id(), 4);
            if ($model === '' || !isset($servers[$connectionid])) {
                continue;
            }
            try {
                $installed = $backend->list_models();
            } catch (\Throwable $e) {
                // An AI server that cannot be reached is a failing connection, not a missing model.
                continue;
            }
            $have = array_filter($installed, fn(string $name): bool => model_manager::same($name, $model));
            $key = $connectionid . '/' . $model;
            if (!$have && !isset($items[$key])) {
                $items[$key] = ['model' => $model, 'connectionid' => $connectionid];
                $names[] = $model;
            }
        }
        return ['count' => count($items), 'items' => array_values($items), 'names' => $names];
    }

    /**
     * Whether the vectors of the index in use do not fit the search model.
     *
     * @return array
     */
    private static function embedding_mismatch(): array {
        global $DB;
        $state = index_build::get();
        if ($state && $state['status'] !== index_build::FAILED) {
            // A new index is on its way; it fixes the mismatch when it is swapped in.
            return ['count' => 0, 'items' => []];
        }
        $mismatch = (bool)config::get('needsrebuild', 0) || (bool)$state;
        if (!$mismatch && config::backend() !== 'external') {
            $sample = $DB->get_field_select(
                'local_privateai_chunks',
                'embedding',
                'generation = :g AND embedding IS NOT NULL',
                ['g' => config::generation()],
                IGNORE_MULTIPLE
            );
            $vector = $sample ? json_decode((string)$sample, true) : null;
            $mismatch = is_array($vector) && config::embedding_dims() && count($vector) !== config::embedding_dims();
        }
        return ['count' => (int)$mismatch, 'items' => [], 'names' => [index_build::current()['model']]];
    }

    /**
     * Courses that have activities but nothing in the index, and courses changed after their last indexing.
     *
     * @return array Keys unindexed and stale, each a find() result with course ids as items.
     */
    private static function courses(): array {
        global $DB;
        $params = ['site' => (int)SITEID];
        $where = 'c.id <> :site';
        if ($allow = config::course_allowlist()) {
            [$insql, $inparams] = $DB->get_in_or_equal($allow, SQL_PARAMS_NAMED);
            $where .= " AND c.id $insql";
            $params += $inparams;
        }
        $rows = $DB->get_records_sql("SELECT c.id, c.fullname, c.timemodified, MAX(cm.added) AS newestmodule
                                        FROM {course} c
                                        JOIN {course_modules} cm ON cm.course = c.id AND cm.deletioninprogress = 0
                                       WHERE $where
                                    GROUP BY c.id, c.fullname, c.timemodified
                                    ORDER BY c.timemodified DESC, c.id DESC", $params, 0, self::SCAN);
        $rows = array_filter($rows, fn(\stdClass $row): bool =>
            (bool)context_settings::resolve(\context_course::instance((int)$row->id))['enabled']);
        $times = $rows ? db_manager::get_store()->course_index_times(array_keys($rows)) : [];
        $result = ['unindexed' => ['count' => 0, 'items' => [], 'names' => []],
            'stale' => ['count' => 0, 'items' => [], 'names' => []]];
        foreach ($rows as $id => $row) {
            $indexed = $times[$id] ?? null;
            $changed = max((int)$row->timemodified, (int)$row->newestmodule);
            $kind = $indexed === null ? 'unindexed' : ($changed > $indexed ? 'stale' : null);
            if ($kind) {
                $result[$kind]['count']++;
                $result[$kind]['items'][] = (int)$id;
                $result[$kind]['names'][] = format_string($row->fullname);
            }
        }
        return $result;
    }

    /**
     * PDF files in course files and folders that gave no text, usually scans. Files that wait for text recognition,
     * or in which it found no text, are left out.
     *
     * @return array Items: ['courseid', 'cmid', 'fileid'], one per file.
     */
    private static function files_without_text(): array {
        global $DB;
        if (!config::source_enabled('files')) {
            return ['count' => 0, 'items' => []];
        }
        $files = $DB->get_records_sql(
            "SELECT f.id, f.filename, f.contenthash, cm.id AS cmid, cm.course
                                         FROM {files} f
                                         JOIN {context} ctx ON ctx.id = f.contextid AND ctx.contextlevel = :level
                                         JOIN {course_modules} cm ON cm.id = ctx.instanceid AND cm.deletioninprogress = 0
                                        WHERE f.component IN ('mod_resource', 'mod_folder') AND f.filearea = 'content'
                                              AND f.mimetype = :mimetype AND f.filename <> '.'
                                     ORDER BY f.timemodified DESC, f.id DESC",
            ['level' => CONTEXT_MODULE, 'mimetype' => 'application/pdf'],
            0,
            self::SCAN
        );
        if (!$files) {
            return ['count' => 0, 'items' => []];
        }
        $courses = array_unique(array_map(fn(\stdClass $f): int => (int)$f->course, $files));
        $indexedcourses = db_manager::get_store()->course_index_times($courses);
        $indexed = array_flip(db_manager::get_store()->indexed_sources('file', array_keys($files)));
        $recognition = ocr::statuses(array_keys($files));
        $items = [];
        $names = [];
        foreach ($files as $id => $file) {
            // Files of courses that were never indexed are reported as unindexed courses.
            if (isset($indexed[$id]) || !isset($indexedcourses[(int)$file->course])) {
                continue;
            }
            if (in_array($recognition[$id] ?? '', [ocr::QUEUED, ocr::EMPTY], true)) {
                continue;
            }
            $items[] = ['courseid' => (int)$file->course, 'cmid' => (int)$file->cmid, 'fileid' => (int)$id];
            $names[] = $file->filename;
        }
        return ['count' => count($names), 'items' => $items, 'names' => $names];
    }

    /**
     * Heavy work that waits for Night-Shift.
     *
     * @param int $now Time.
     * @return array
     */
    private static function night_shift(int $now): array {
        return ['count' => schedule_guard::is_enabled() ? schedule_guard::waiting($now) : 0, 'items' => []];
    }

    /**
     * Whether the AI server is nearly idle at night, while a full index pass has not run for a day.
     *
     * @param int $now Time.
     * @return array
     */
    private static function idle_nights(int $now): array {
        global $DB;
        if ((int)config::get('lastindexrun', 0) > $now - DAYSECS || self::night_run_queued()) {
            return ['count' => 0, 'items' => []];
        }
        // The newest requests are enough to see the pattern, also on large sites.
        $times = array_column($DB->get_records_sql(
            'SELECT id, timecreated FROM {local_privateai_usage} WHERE timecreated > :t ORDER BY id DESC',
            ['t' => $now - WEEKSECS],
            0,
            self::SAMPLE
        ), 'timecreated');
        if (count($times) < self::MIN_REQUESTS) {
            return ['count' => 0, 'items' => []];
        }
        $night = count(array_filter($times, function ($time): bool {
            $hour = (int)date('G', (int)$time);
            return $hour >= 22 || $hour < 6;
        }));
        $idle = $night * 100 < count($times) * self::IDLE_SHARE;
        return ['count' => (int)$idle, 'items' => [], 'names' => [sprintf('%02d:00', self::NIGHT_HOUR)]];
    }

    /**
     * Whether a full index pass waits for the night already.
     *
     * @return bool
     */
    private static function night_run_queued(): bool {
        global $DB;
        return $DB->record_exists_select('task_adhoc', 'component = :c AND classname = :n AND nextruntime > :t', [
            'c' => 'local_privateai',
            'n' => '\\' . \local_privateai\task\index_all::class,
            't' => time(),
        ]);
    }

    /**
     * Download missing models.
     *
     * @param array $items Items of missing_models().
     * @return int Downloads queued.
     */
    private static function pull_missing(array $items): int {
        foreach ($items as $item) {
            model_manager::pull($item['model'], $item['connectionid']);
        }
        return count($items);
    }

    /**
     * Build the index again for the search model in use.
     *
     * @param array $found Result of embedding_mismatch().
     * @return int 1 when a build started.
     */
    private static function rebuild(array $found): int {
        if (!$found['count']) {
            return 0;
        }
        index_build::start();
        return 1;
    }

    /**
     * Index whole courses in the background.
     *
     * @param int[] $courseids Courses.
     * @return int Courses queued.
     */
    private static function reindex_courses(array $courseids): int {
        $courseids = array_slice($courseids, 0, self::ACT_LIMIT);
        foreach ($courseids as $courseid) {
            reindex_item::queue($courseid, 0, true);
        }
        return count($courseids);
    }

    /**
     * Have scans read by text recognition, or, without it, their activities read again.
     *
     * @param array $items Items with courseid, cmid and fileid.
     * @param int $now Time.
     * @return string What happened.
     */
    private static function recognise(array $items, int $now): string {
        $items = array_slice($items, 0, self::ACT_LIMIT);
        if (!ocr::is_available()) {
            $cmids = [];
            foreach ($items as $item) {
                if (!isset($cmids[$item['cmid']])) {
                    reindex_item::queue($item['courseid'], $item['cmid']);
                    $cmids[$item['cmid']] = true;
                }
            }
            return self::done('ocr', count($cmids));
        }
        $fs = get_file_storage();
        $files = array_filter(array_map(fn(array $item) => $fs->get_file_by_id($item['fileid']) ?: null, $items));
        $count = ocr::queue($files);
        $start = schedule_guard::next_start($now);
        return get_string($start > $now ? 'gap:ocr_queued_night' : 'gap:ocr_queued', 'local_privateai', (object)[
            'count' => $count,
            'when' => userdate($start, get_string('strftimedatetimeshort', 'core_langconfig')),
        ]);
    }

    /**
     * Queue a full index pass for the coming night.
     *
     * @param array $found Result of idle_nights().
     * @param int $now Time.
     * @return string Start time.
     */
    private static function queue_night_run(array $found, int $now): string {
        $start = usergetmidnight($now, \core_date::get_server_timezone()) + self::NIGHT_HOUR * HOURSECS;
        if ($start <= $now) {
            $start += DAYSECS;
        }
        if (schedule_guard::is_enabled()) {
            // The pass waits for Night-Shift anyway.
            $start = max($now, schedule_guard::next_start($now));
        }
        if ($found['count']) {
            $task = new \local_privateai\task\index_all();
            $task->set_component('local_privateai');
            $task->set_next_run_time($start);
            \core\task\manager::queue_adhoc_task($task, true);
        }
        return userdate($start, get_string('strftimedatetimeshort', 'core_langconfig'));
    }
}
