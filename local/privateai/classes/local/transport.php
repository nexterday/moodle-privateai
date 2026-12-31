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

/**
 * Switch for the offline test double used by PHPUnit and Behat.
 *
 * The double is only ever active inside a PHPUnit run or a Behat test site; on a normal site get_mock() always
 * returns null.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class transport {
    /** @var mock_backend|null Mock set by a test. */
    private static ?mock_backend $mock = null;

    /**
     * Use a mock for the rest of the request (PHPUnit only).
     *
     * @param mock_backend|null $mock Mock or null.
     */
    public static function set_mock(?mock_backend $mock): void {
        if (!(defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            throw new \coding_exception('Mocks are only allowed in PHPUnit tests.');
        }
        self::$mock = $mock;
    }

    /**
     * The active mock, if any.
     *
     * @return mock_backend|null
     */
    public static function get_mock(): ?mock_backend {
        if (self::$mock !== null && defined('PHPUNIT_TEST') && PHPUNIT_TEST) {
            return self::$mock;
        }
        if (defined('BEHAT_SITE_RUNNING') && BEHAT_SITE_RUNNING && get_config('local_privateai', 'behatmock')) {
            $mock = new mock_backend();
            $mock->installed = array_filter(explode(',', (string)get_config('local_privateai', 'behatmodels')));
            $mock->delay = (int)get_config('local_privateai', 'behatdelay');
            $mock->off = (bool)get_config('local_privateai', 'behatoutage');
            return $mock;
        }
        return null;
    }
}
