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

namespace local_privateai\hook;

/**
 * Lets a plugin refuse a request, for example when a course or a person has used up a limit.
 *
 * It is dispatched before every request and after the checks of the hub, so a plugin can be stricter and never looser.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Refuse a request to Private AI, for example because of a limit')]
#[\core\attribute\tags('local_privateai', 'ai')]
final class check_usage {
    /** @var string Why the request is refused. */
    private string $reason = '';

    /**
     * Constructor.
     *
     * @param string $component Plugin that asks.
     * @param int $userid User, 0 for automatic work.
     * @param \context|null $context Where it is asked, null when there is no place.
     */
    public function __construct(
        /** @var string Plugin that asks. */
        public readonly string $component,
        /** @var int User. */
        public readonly int $userid,
        /** @var \context|null Place. */
        public readonly ?\context $context
    ) {
    }

    /**
     * Refuse the request. The first reason counts.
     *
     * @param string $reason Plain text for the person who asked, in their language: what happened and what to do next.
     */
    public function refuse(string $reason): void {
        if (trim($reason) === '') {
            throw new \coding_exception('Say why the request is refused.');
        }
        $this->reason = $this->reason ?: trim($reason);
    }

    /**
     * Why the request is refused.
     *
     * @return string Empty when it is not.
     */
    public function get_reason(): string {
        return $this->reason;
    }
}
