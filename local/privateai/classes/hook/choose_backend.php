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
 * Lets a plugin choose the AI server for one request, for example another one for each faculty.
 *
 * It is dispatched for chat and pictures. The search model is the same for the whole site, because the vectors in the
 * index come from it.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Choose the AI server for one request of Private AI')]
#[\core\attribute\tags('local_privateai', 'ai')]
final class choose_backend {
    /**
     * Constructor.
     *
     * @param string $purpose chat or vision.
     * @param string $component Plugin that asks.
     * @param int $courseid Course, 0 when there is none.
     * @param int $connectionid Connection that is used when nobody chooses, 0 for the built-in Ollama server.
     */
    public function __construct(
        /** @var string Purpose. */
        public readonly string $purpose,
        /** @var string Plugin that asks. */
        public readonly string $component,
        /** @var int Course. */
        public readonly int $courseid,
        /** @var int Connection. */
        private int $connectionid
    ) {
    }

    /**
     * Use another server. It must be an enabled AI server on the Connections page, or the request goes the usual way.
     *
     * @param int $connectionid Connection, 0 for the built-in Ollama server.
     */
    public function choose(int $connectionid): void {
        $this->connectionid = $connectionid;
    }

    /**
     * The connection chosen so far.
     *
     * @return int
     */
    public function get_connection_id(): int {
        return $this->connectionid;
    }
}
