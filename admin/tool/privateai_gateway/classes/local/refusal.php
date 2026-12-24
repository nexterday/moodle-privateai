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
 * A request the gateway does not answer, with the status and the code programs know from the OpenAI interface.
 *
 * The messages are English, because programs and their logs read them, not users of this site.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class refusal extends \Exception {
    /**
     * Constructor.
     *
     * @param int $status HTTP status.
     * @param string $reason Short code for programs.
     * @param string $message Message for the developer of the program.
     */
    public function __construct(
        /** @var int HTTP status. */
        public readonly int $status,
        /** @var string Short code for programs. */
        public readonly string $reason,
        string $message
    ) {
        parent::__construct($message);
    }

    /**
     * Body of the answer.
     *
     * @return array
     */
    public function body(): array {
        $type = match (true) {
            $this->status === 401 => 'authentication_error',
            $this->status === 403 => 'permission_error',
            $this->status === 429 => 'rate_limit_error',
            $this->status >= 500 => 'server_error',
            default => 'invalid_request_error',
        };
        return ['error' => ['message' => $this->getMessage(), 'type' => $type, 'param' => null, 'code' => $this->reason]];
    }
}
