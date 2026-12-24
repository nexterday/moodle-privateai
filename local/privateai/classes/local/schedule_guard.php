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
use local_privateai\hook\register_extensions;
use local_privateai\node_guard;

/**
 * Night-Shift: heavy background work waits for a quiet time window, so learners get fast answers during the day.
 *
 * The window is set in the site's time zone and may run over midnight. Heavy work that starts outside it is queued
 * again for the start of the next window. "Run now" opens the gate until the next window starts, so long work such as
 * a new index finishes all its slices. Work an administrator starts by hand (a model download) is marked to run at once.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schedule_guard {
    /**
     * @var string[] Kinds of heavy work: full index passes and new indexes, text recognition, model downloads, batch
     * grading, video and translation. Spokes name theirs when they queue a job, see api::enqueue_job().
     */
    public const KINDS = ['index', 'ocr', 'modelpull', 'grading', 'video', 'translation'];

    /** @var int Default start of the window, hour of the day. */
    public const DEFAULT_START = 22;

    /** @var int Default end of the window, hour of the day. */
    public const DEFAULT_END = 6;

    /** @var string Custom data key that holds when a task first had to wait. */
    public const MARK = 'nightshift';

    /**
     * Whether Night-Shift is switched on.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return (bool)config::get('nightshift', 0);
    }

    /**
     * Start and end hour of the window.
     *
     * @return int[] [start, end], 0 to 23.
     */
    public static function window(): array {
        $start = (int)config::get('nightshiftstart', self::DEFAULT_START);
        $end = (int)config::get('nightshiftend', self::DEFAULT_END);
        return [max(0, min(23, $start)), max(0, min(23, $end))];
    }

    /**
     * Whether heavy work may run now: Night-Shift is off, the window is open, or an administrator pressed "Run now"
     * since the window closed last.
     *
     * @param int|null $now Time, for tests.
     * @return bool
     */
    public static function is_open(?int $now = null): bool {
        if (!self::is_enabled()) {
            return true;
        }
        $now = $now ?? time();
        return self::in_window($now) || (int)config::get('nightshiftreleased', 0) >= self::last_end($now);
    }

    /**
     * Whether a time lies inside the window.
     *
     * @param int $time Time.
     * @return bool
     */
    private static function in_window(int $time): bool {
        [$start, $end] = self::window();
        if ($start === $end) {
            // A window from an hour to the same hour lasts the whole day.
            return true;
        }
        $hour = (int)self::date('G', $time);
        return $start < $end ? $hour >= $start && $hour < $end : $hour >= $start || $hour < $end;
    }

    /**
     * When the window closed last, at or before a time.
     *
     * @param int $now Time.
     * @return int
     */
    private static function last_end(int $now): int {
        [, $end] = self::window();
        $date = (new \DateTimeImmutable('@' . $now))->setTimezone(\core_date::get_server_timezone_object())->setTime($end, 0);
        if ($date->getTimestamp() > $now) {
            $date = $date->modify('-1 day')->setTime($end, 0);
        }
        return $date->getTimestamp();
    }

    /**
     * When the window opens next. Now, when it is open.
     *
     * @param int|null $now Time, for tests.
     * @return int
     */
    public static function next_start(?int $now = null): int {
        $now = $now ?? time();
        if (self::is_open($now)) {
            return $now;
        }
        [$start] = self::window();
        $timezone = \core_date::get_server_timezone_object();
        $date = (new \DateTimeImmutable('@' . $now))->setTimezone($timezone)->setTime($start, 0);
        if ($date->getTimestamp() <= $now) {
            $date = $date->modify('+1 day')->setTime($start, 0);
        }
        return $date->getTimestamp();
    }

    /**
     * The window as text, for example "22:00 to 06:00".
     *
     * @return string
     */
    public static function describe(): string {
        [$start, $end] = self::window();
        return get_string('nightshift:window', 'local_privateai', (object)['start' => sprintf('%02d:00', $start),
            'end' => sprintf('%02d:00', $end)]);
    }

    /**
     * For ad hoc tasks doing heavy work: true when the task may run now; otherwise a copy waits for the window and
     * false is returned.
     *
     * @param \core\task\adhoc_task $task Running task.
     * @param string $kind One of KINDS.
     * @param int|null $now Time, for tests.
     * @return bool
     */
    public static function enforce_or_defer(\core\task\adhoc_task $task, string $kind, ?int $now = null): bool {
        if (!in_array($kind, self::KINDS, true)) {
            throw new \coding_exception('Unknown kind of heavy work: ' . $kind);
        }
        $now = $now ?? time();
        $data = json_decode(json_encode($task->get_custom_data() ?? []), true) ?: [];
        if (self::is_open($now) || !empty($data['runnow'])) {
            return true;
        }
        $data[self::MARK] = (int)($data[self::MARK] ?? $now);
        $start = self::next_start($now);
        node_guard::requeue($task, $start, $data);
        mtrace('local_privateai: heavy work (' . $kind . ') waits for Night-Shift at ' . self::date('Y-m-d H:i', $start) . '.');
        return false;
    }

    /**
     * Tasks that wait for the window.
     *
     * @param int|null $now Time, for tests.
     * @return int
     */
    public static function waiting(?int $now = null): int {
        global $DB;
        [$select, $params] = self::waiting_sql($now ?? time());
        return $DB->count_records_select('task_adhoc', $select, $params);
    }

    /**
     * Let heavy work run until the next window starts, beginning with everything that waits.
     *
     * @param int|null $now Time, for tests.
     * @return int Tasks released.
     */
    public static function run_now(?int $now = null): int {
        global $DB;
        $now = $now ?? time();
        [$select, $params] = self::waiting_sql($now);
        $count = $DB->count_records_select('task_adhoc', $select, $params);
        set_config('nightshiftreleased', $now, 'local_privateai');
        $DB->set_field_select('task_adhoc', 'nextruntime', $now, $select, $params);
        return $count;
    }

    /**
     * Condition for the tasks that wait for the window: those of the hub and of the plugins connected to it.
     *
     * @param int $now Time.
     * @return array [select, params]
     */
    private static function waiting_sql(int $now): array {
        global $DB;
        $components = array_merge(['local_privateai'], array_keys(register_extensions::dispatch_once()->get_clients()));
        [$insql, $params] = $DB->get_in_or_equal(array_unique($components), SQL_PARAMS_NAMED, 'component');
        return [
            "component $insql AND nextruntime > :now AND " . $DB->sql_like('customdata', ':mark'),
            $params + ['now' => $now, 'mark' => '%"' . self::MARK . '":%'],
        ];
    }

    /**
     * Format a time in the site's time zone.
     *
     * @param string $format date() format.
     * @param int $time Time.
     * @return string
     */
    private static function date(string $format, int $time): string {
        return (new \DateTimeImmutable('@' . $time))->setTimezone(\core_date::get_server_timezone_object())->format($format);
    }
}
