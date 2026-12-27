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

use local_privateai\config;
use local_privateai\db_manager;
use local_privateai\node_guard;

/**
 * Mission Control: the live state of Private AI, drawn as Users -> Scrubber -> Queue -> AI servers.
 *
 * Everything here is read from the usage log, the request traces, the task queue and the node heartbeats, so
 * opening the page never sends a request to an AI server. The health checks below it do.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mission_control {
    /** @var int Seconds of history the topology shows. */
    public const WINDOW = HOURSECS;

    /** @var int Most recent requests used for the response times. */
    public const SAMPLE = 2000;

    /** @var int Requests below which an error rate says nothing. */
    public const MIN_CALLS = 3;

    /** @var int Error rate, in percent, from which a server needs a look. */
    public const WARN_ERRORS = 5;

    /** @var int Error rate, in percent, from which a server counts as failing. */
    public const FAIL_ERRORS = 25;

    /** @var int Seconds a due background task may wait before the queue needs a look. */
    public const WARN_WAIT = 15 * MINSECS;

    /** @var int Seconds a due background task may wait before cron counts as stopped. */
    public const FAIL_WAIT = 2 * HOURSECS;

    /** @var string State: fine. */
    public const OK = 'ok';
    /** @var string State: works, but needs a look. */
    public const WARN = 'warn';
    /** @var string State: broken. */
    public const ERROR = 'error';
    /** @var string State: nothing happened in the window, or not set up. */
    public const IDLE = 'idle';

    /** @var string[] States from good to bad. */
    private const ORDER = [self::IDLE, self::OK, self::WARN, self::ERROR];

    /**
     * The topology strip.
     *
     * @param int|null $now Time, for tests.
     * @return array Keys stages (list of nodes for the SVG), servers (rows), nodes (heartbeats), window (minutes).
     */
    public static function topology(?int $now = null): array {
        $now = $now ?? time();
        $since = $now - self::WINDOW;
        $servers = self::servers($since);
        $stages = [self::users($since), self::scrubber($since), self::queue($now), self::servers_stage($servers)];
        $x = 10;
        foreach ($stages as $i => $stage) {
            $stages[$i] += ['x' => $x, 'last' => $i === count($stages) - 1, 'arrowx' => $x + 220, 'arrowend' => $x + 250];
            $x += 250;
        }
        return [
            'stages' => $stages,
            'servers' => $servers,
            'hasservers' => (bool)$servers,
            'nodes' => self::heartbeats($now),
            'window' => (int)(self::WINDOW / MINSECS),
        ];
    }

    /**
     * Value at a percentile, nearest rank.
     *
     * @param int[] $values Values.
     * @param int $percentile 1 to 100.
     * @return int 0 for no values.
     */
    public static function percentile(array $values, int $percentile): int {
        if (!$values) {
            return 0;
        }
        sort($values);
        $rank = (int)ceil($percentile / 100 * count($values));
        return (int)$values[max(0, min(count($values), $rank) - 1)];
    }

    /**
     * Worst of some states.
     *
     * @param string[] $states States.
     * @return string
     */
    public static function worst(array $states): string {
        $rank = 0;
        foreach ($states as $state) {
            $rank = max($rank, (int)array_search($state, self::ORDER, true));
        }
        return self::ORDER[$rank];
    }

    /**
     * The one thing an administrator should do next.
     *
     * @param array $checks Health checks, see diagnostics::checks().
     * @param array $gaps Gaps, see gap_radar::items().
     * @return array Keys text, label, url (empty for an action on this page), status.
     */
    public static function next_action(array $checks, array $gaps): array {
        $c = 'local_privateai';
        if (!config::get('setupcomplete')) {
            return ['text' => get_string('mc:next_setup', $c), 'label' => get_string('setup:start', $c),
                'url' => (new \moodle_url('/local/privateai/setup.php'))->out(false), 'status' => self::WARN];
        }
        if (policy::is_paused()) {
            return ['text' => get_string('mc:next_paused', $c), 'label' => get_string('mc:openbreakers', $c),
                'url' => '#lpai-mc-breakers', 'status' => self::WARN];
        }
        foreach ($checks as $check) {
            if ($check['status'] === diagnostics::ERROR) {
                return ['text' => get_string('mc:next_check', $c, $check['name']) . ' ' . $check['message'],
                    'label' => get_string('mc:openhealth', $c), 'url' => '#lpai-mc-health', 'status' => self::ERROR];
            }
        }
        if ($gaps) {
            return ['text' => $gaps[0]['title'], 'label' => $gaps[0]['actionlabel'],
                'url' => '#lpai-mc-gaps', 'status' => $gaps[0]['severity'] === 'info' ? self::OK : self::WARN];
        }
        $section = settings_studio::first_fresh_section();
        if ($section !== '') {
            return ['text' => get_string('mc:next_settings', $c, get_string('studio:section_' . $section, $c)),
                'label' => get_string('mc:opensettings', $c), 'status' => self::OK,
                'url' => (new \moodle_url('/local/privateai/settings_studio.php', ['section' => $section]))->out(false)];
        }
        return ['text' => get_string('mc:next_none', $c), 'label' => '', 'url' => '', 'status' => self::OK];
    }

    /**
     * Use in the last seven days and the content of the index.
     *
     * @param int|null $now Time, for tests.
     * @return array Keys stats (list of label, value) and breakdown (list of type, count, percent).
     */
    public static function usage(?int $now = null): array {
        global $DB;
        $c = 'local_privateai';
        $since = ($now ?? time()) - 7 * DAYSECS;
        try {
            $counts = db_manager::get_store()->count_by_sourcetype();
        } catch (\Throwable $e) {
            $counts = [];
        }
        $total = array_sum($counts);
        $breakdown = [];
        foreach ($counts as $type => $count) {
            $breakdown[] = ['type' => $type, 'count' => $count, 'percent' => $total ? (int)round($count * 100 / $total) : 0];
        }
        $stats = [
            ['label' => get_string('dashboard:chunks', $c), 'value' => $total],
            ['label' => get_string('dashboard:questions7', $c), 'value' => $DB->count_records_select(
                'local_privateai_messages',
                "role = 'user' AND timecreated > :t",
                ['t' => $since]
            )],
            ['label' => get_string('dashboard:users7', $c), 'value' => $DB->count_records_sql(
                'SELECT COUNT(DISTINCT userid) FROM {local_privateai_usage} WHERE timecreated > :t',
                ['t' => $since]
            )],
            ['label' => get_string('dashboard:avgms', $c), 'value' => (int)round((float)$DB->get_field_sql(
                'SELECT AVG(durationms) FROM {local_privateai_usage} WHERE timecreated > :t AND success = 1 AND purpose = :p',
                ['t' => $since, 'p' => 'chat']
            ))],
        ];
        return ['stats' => $stats, 'breakdown' => $breakdown, 'hasbreakdown' => (bool)$breakdown];
    }

    /**
     * Stage: the people who asked.
     *
     * @param int $since Start of the window.
     * @return array
     */
    private static function users(int $since): array {
        global $DB;
        $row = $DB->get_record_sql('SELECT COUNT(1) AS requests, COUNT(DISTINCT userid) AS people
                                      FROM {' . tracer::TABLE . '} WHERE timecreated > :since', ['since' => $since]);
        $requests = (int)($row->requests ?? 0);
        $c = 'local_privateai';
        return self::stage('users', $requests ? self::OK : self::IDLE, [
            get_string('mc:people', $c, (int)$row->people),
            get_string('mc:requests', $c, $requests),
        ]);
    }

    /**
     * Stage: the scrubber, which replaces names and ids before a prompt reaches a model.
     *
     * @param int $since Start of the window.
     * @return array
     */
    private static function scrubber(int $since): array {
        global $DB;
        $c = 'local_privateai';
        if (!scrubber::is_enabled()) {
            return self::stage('scrubber', self::IDLE, [get_string('mc:scrubber_off', $c)]);
        }
        $select = 'timecreated > :since AND ' . $DB->sql_like('spans', ':stage');
        $params = ['since' => $since, 'stage' => '%"stage":"scrub"%'];
        $checked = $DB->count_records_select(tracer::TABLE, $select, $params);
        // The newest requests are enough to show how much is replaced, also on large sites.
        $records = $DB->get_records_select(tracer::TABLE, $select, $params, 'id DESC', 'id, spans', 0, self::SAMPLE);
        $replaced = 0;
        foreach ($records as $record) {
            foreach (json_decode((string)$record->spans, true) ?: [] as $span) {
                if (($span['stage'] ?? '') === 'scrub') {
                    $replaced += (int)($span['counts']['scrubbed'] ?? 0);
                }
            }
        }
        return self::stage('scrubber', $checked ? self::OK : self::IDLE, [
            get_string('mc:scrubber_checked', $c, $checked),
            get_string('mc:scrubber_replaced', $c, $replaced),
        ]);
    }

    /**
     * Stage: background work waiting for cron.
     *
     * @param int $now Time.
     * @return array
     */
    private static function queue(int $now): array {
        global $DB;
        $c = 'local_privateai';
        $tasks = $DB->get_record_sql(
            'SELECT COUNT(1) AS due, MIN(nextruntime) AS oldest
               FROM {task_adhoc} WHERE component = :c AND nextruntime <= :now',
            ['c' => 'local_privateai', 'now' => $now]
        );
        $jobs = $DB->count_records_select('local_privateai_jobs', 'status IN (0, 1)');
        $waiting = (int)$tasks->due + $jobs;
        $wait = $tasks->due ? $now - (int)$tasks->oldest : 0;
        $state = match (true) {
            $wait > self::FAIL_WAIT => self::ERROR,
            $wait > self::WARN_WAIT => self::WARN,
            $waiting > 0 => self::OK,
            default => self::IDLE,
        };
        $lines = [
            get_string('mc:waiting', $c, $waiting),
            $wait ? get_string('mc:oldest', $c, format_time($wait)) : get_string('mc:nowait', $c),
        ];
        if (schedule_guard::is_enabled()) {
            $lines[] = get_string('mc:nightshift', $c, schedule_guard::waiting($now));
        }
        return self::stage('queue', $state, $lines);
    }

    /**
     * Stage: the AI servers together.
     *
     * @param array $servers Rows of servers().
     * @return array
     */
    private static function servers_stage(array $servers): array {
        $c = 'local_privateai';
        $calls = array_sum(array_column($servers, 'calls'));
        $p95 = $servers ? max(array_column($servers, 'p95')) : 0;
        return self::stage('servers', self::worst(array_column($servers, 'status')), [
            get_string('mc:servercount', $c, count($servers)),
            $calls ? get_string('mc:slowest', $c, $p95) : get_string('mc:nocalls', $c),
        ]);
    }

    /**
     * Each AI server with its response times and error rate.
     *
     * @param int $since Start of the window.
     * @return array List of ['name', 'calls', 'p50', 'p95', 'errorrate', 'status', 'statuslabel'].
     */
    private static function servers(int $since): array {
        global $DB;
        $servers = ['ollama' => get_string('conn:builtin', 'local_privateai')];
        foreach (connections::get_all('backend', true) as $id => $connection) {
            $servers['conn' . $id] = \local_privateai\helper::name($connection->name);
        }
        $rows = [];
        foreach ($servers as $backend => $name) {
            $records = $DB->get_records_select(
                'local_privateai_usage',
                'backend = :b AND timecreated > :t',
                ['b' => $backend, 't' => $since],
                'id DESC',
                'id, durationms, success',
                0,
                self::SAMPLE
            );
            $calls = count($records);
            $ok = array_filter($records, fn(\stdClass $r): bool => (bool)$r->success);
            $durations = array_map(fn(\stdClass $r): int => (int)$r->durationms, $ok);
            $errorrate = $calls ? (int)round(($calls - count($ok)) * 100 / $calls) : 0;
            $status = match (true) {
                $calls === 0 => self::IDLE,
                $calls >= self::MIN_CALLS && $errorrate >= self::FAIL_ERRORS => self::ERROR,
                $calls >= self::MIN_CALLS && $errorrate >= self::WARN_ERRORS => self::WARN,
                default => self::OK,
            };
            $rows[] = ['name' => $name, 'calls' => $calls, 'p50' => self::percentile($durations, 50),
                'p95' => self::percentile($durations, 95), 'errorrate' => $errorrate, 'status' => $status,
                'statuslabel' => get_string('mc:state_' . $status, 'local_privateai')];
        }
        return $rows;
    }

    /**
     * Cron servers with their last heartbeat.
     *
     * @param int $now Time.
     * @return array List of ['hostname', 'role', 'seen', 'status', 'statuslabel'].
     */
    private static function heartbeats(int $now): array {
        $rows = [];
        foreach (node_guard::nodes($now) as $node) {
            $status = $node['alive'] ? self::OK : self::WARN;
            $rows[] = [
                'hostname' => $node['hostname'],
                'role' => get_string('mc:role_' . ($node['role'] === 'worker' ? 'worker' : 'web'), 'local_privateai'),
                'seen' => get_string('mc:seen', 'local_privateai', format_time(max(1, $now - $node['lastseen']))),
                'status' => $status,
                'statuslabel' => get_string('mc:state_' . $status, 'local_privateai'),
            ];
        }
        return $rows;
    }

    /**
     * One stage of the strip.
     *
     * @param string $key Stage.
     * @param string $status State.
     * @param string[] $lines Figures.
     * @return array
     */
    private static function stage(string $key, string $status, array $lines): array {
        $c = 'local_privateai';
        $label = get_string('mc:stage_' . $key, $c);
        $statuslabel = get_string('mc:state_' . $status, $c);
        return [
            'key' => $key,
            'label' => $label,
            'status' => $status,
            'statuslabel' => $statuslabel,
            'lines' => array_map(
                fn(string $text, int $i): array => ['text' => $text, 'y' => 62 + 24 * $i],
                $lines,
                array_keys($lines)
            ),
            'summary' => $label . ': ' . $statuslabel . '. ' . implode('. ', $lines) . '.',
        ];
    }
}
