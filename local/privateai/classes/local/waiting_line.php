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

/**
 * Knows whether many people wait for the first word of an answer.
 *
 * Each waiting answer marks one of a fixed number of places in the shared cache, so nothing has to be counted or locked. Two people
 * can share a place. The result can therefore be too low, but not too high, and nobody is told about a crowd that is not there.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class waiting_line {
    /** @var int Places. */
    private const PLACES = 48;

    /** @var int Others who have to wait before people are told that many are asking. */
    private const MANY = 3;

    /**
     * An answer waits for its first word.
     *
     * @param int $userid Person who asked.
     * @return bool Whether the mark is new. Who finds one already there leaves it to the other request.
     */
    public static function enter(int $userid): bool {
        // Nobody sits in front of a background task, even when it asks in the name of a person.
        if (right_of_way::is_background()) {
            return false;
        }
        $new = (int)self::cache()->get($userid % self::PLACES) <= time();
        // The mark runs out by itself, in case the request ends without a word.
        self::cache()->set($userid % self::PLACES, time() + config::timeout());
        return $new;
    }

    /**
     * The first word is there, or the request ended.
     *
     * @param int $userid Person who asked.
     */
    public static function leave(int $userid): void {
        self::cache()->delete($userid % self::PLACES);
    }

    /**
     * Whether many others wait at this moment.
     *
     * @param int $userid Person who asks; not counted.
     * @return bool
     */
    public static function is_long(int $userid): bool {
        $marks = self::cache()->get_many(array_diff(range(0, self::PLACES - 1), [$userid % self::PLACES]));
        return count(array_filter($marks, fn($until): bool => (int)$until > time())) >= self::MANY;
    }

    /**
     * Whether anybody waits at this moment.
     *
     * @return bool
     */
    public static function is_anybody(): bool {
        $marks = self::cache()->get_many(range(0, self::PLACES - 1));
        return (bool)array_filter($marks, fn($until): bool => (int)$until > time());
    }

    /**
     * Cache.
     *
     * @return \cache_application
     */
    private static function cache(): \cache_application {
        return \cache::make('local_privateai', 'waitingline');
    }
}
