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

namespace tool_privateai_gateway\local;

/**
 * Counts what each key uses and stops it at its limits.
 *
 * A request is counted before the model is asked and under a lock, so requests at the same moment cannot pass together. The number
 * of tokens is only known afterwards: the last requests of a day can go over that limit.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quota {
    /** @var string Table. */
    public const TABLE = 'tool_privateai_gateway_use';

    /** @var int Days the numbers are kept. */
    private const KEPT = 400;

    /** @var int Seconds to wait for another request that is being counted. */
    private const PATIENCE = 5;

    /**
     * Take a place among the requests of a key at this moment.
     *
     * @param \stdClass $key Key.
     * @return \core\lock\lock Release it when the request ends.
     * @throws refusal When all places are taken.
     */
    public static function take_place(\stdClass $key): \core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory(keys::COMPONENT);
        for ($i = 1; $i <= (int)$key->maxparallel; $i++) {
            $lock = $factory->get_lock("place_{$key->id}_$i", 0, HOURSECS);
            if ($lock) {
                return $lock;
            }
        }
        self::add($key, ['refused' => 1]);
        throw new refusal(429, 'too_many_parallel_requests', 'Too many requests at the same time. Try again in a moment.');
    }

    /**
     * Count a request, or refuse it when the limit of the day is reached.
     *
     * @param \stdClass $key Key.
     * @throws refusal
     */
    public static function count(\stdClass $key): void {
        $lock = \core\lock\lock_config::get_lock_factory(keys::COMPONENT)->get_lock("count_{$key->id}", self::PATIENCE, MINSECS);
        if (!$lock) {
            throw new refusal(429, 'busy', 'Too many requests at the same time. Try again in a moment.');
        }
        try {
            $row = self::row((int)$key->id);
            $tokens = (int)$row->tokensin + (int)$row->tokensout;
            $isover = ((int)$key->dailyrequests && (int)$row->requests >= (int)$key->dailyrequests)
                || ((int)$key->dailytokens && $tokens >= (int)$key->dailytokens);
            self::change((int)$row->id, [$isover ? 'refused' : 'requests' => 1]);
        } finally {
            $lock->release();
        }
        if ($isover) {
            throw new refusal(429, 'insufficient_quota', 'The daily limit of this access key is reached.');
        }
    }

    /**
     * Add to the numbers of today.
     *
     * @param \stdClass $key Key.
     * @param int[] $numbers Numbers by field.
     */
    public static function add(\stdClass $key, array $numbers): void {
        self::change((int)self::row((int)$key->id)->id, $numbers);
    }

    /**
     * Numbers of today and of the last 30 days.
     *
     * @return array Arrays today and month, with records by key id.
     */
    public static function overview(): array {
        global $DB;
        $fields = 'SUM(requests) AS requests, SUM(refused) AS refused, SUM(tokensin) AS tokensin, SUM(tokensout) AS tokensout';
        $sql = "SELECT keyid, $fields FROM {" . self::TABLE . '} WHERE day >= :day GROUP BY keyid';
        return [
            'today' => $DB->get_records_sql($sql, ['day' => self::day()]),
            'month' => $DB->get_records_sql($sql, ['day' => self::day(29)]),
        ];
    }

    /**
     * Remove numbers nobody needs any more.
     */
    public static function forget_old(): void {
        global $DB;
        $DB->delete_records_select(self::TABLE, 'day < :day', ['day' => self::day(self::KEPT)]);
    }

    /**
     * A day as a number.
     *
     * @param int $ago Days ago.
     * @return int
     */
    public static function day(int $ago = 0): int {
        return (int)(new \DateTimeImmutable("-$ago days", \core_date::get_server_timezone_object()))->format('Ymd');
    }

    /**
     * Row of a key for today.
     *
     * @param int $keyid Key.
     * @return \stdClass
     */
    private static function row(int $keyid): \stdClass {
        global $DB;
        $where = ['keyid' => $keyid, 'day' => self::day()];
        $row = $DB->get_record(self::TABLE, $where);
        if (!$row) {
            try {
                $DB->insert_record(self::TABLE, (object)$where);
            } catch (\dml_write_exception $e) {
                // Another request of the same key was faster.
                debugging('tool_privateai_gateway: the day was started twice.', DEBUG_DEVELOPER);
            }
            $row = $DB->get_record(self::TABLE, $where, '*', MUST_EXIST);
        }
        return $row;
    }

    /**
     * Add to numbers in one statement, so that nothing gets lost between reading and writing.
     *
     * @param int $id Row.
     * @param int[] $numbers Numbers by field.
     */
    private static function change(int $id, array $numbers): void {
        global $DB;
        $set = [];
        foreach (['requests', 'refused', 'tokensin', 'tokensout'] as $field) {
            if (!empty($numbers[$field])) {
                $set[] = "$field = $field + " . (int)$numbers[$field];
            }
        }
        if ($set) {
            $DB->execute('UPDATE {' . self::TABLE . '} SET ' . implode(', ', $set) . ' WHERE id = :id', ['id' => $id]);
        }
    }
}
