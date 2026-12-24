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

/**
 * The repository asks to come back later (HTTP 429 or 503).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class busy_exception extends \moodle_exception {
    /** @var int Longest wait that is honoured, in seconds. */
    private const MAX_DELAY = DAYSECS;

    /** @var int Shortest wait, also used when the repository names none. */
    private const MIN_DELAY = 5 * MINSECS;

    /** @var int Seconds to wait. */
    public readonly int $delay;

    /**
     * Constructor.
     *
     * @param string $retryafter Value of the Retry-After header: seconds, a date, or empty.
     */
    public function __construct(string $retryafter = '') {
        $retryafter = trim($retryafter);
        $delay = ctype_digit($retryafter) ? (int)$retryafter : (int)strtotime($retryafter) - time();
        $this->delay = max(self::MIN_DELAY, min(self::MAX_DELAY, $delay));
        parent::__construct('error:librarybusy', 'local_privateai');
    }
}
