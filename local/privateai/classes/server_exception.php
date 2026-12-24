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

namespace local_privateai;

/**
 * A server did not do what it should. The message is written for everybody and names no
 * address, port, path or answer of the server.
 *
 * Administrators find the detail in the connection tests, the health checks and the output of cron. It is no debug information of
 * Moodle, because that would reach the browser on sites with developer debugging.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class server_exception extends \moodle_exception {
    /** @var string What happened, for administrators. */
    public readonly string $detail;

    /** @var string The part of the detail that came from the server or names it. */
    public readonly string $cause;

    /**
     * Constructor.
     *
     * @param string $code Error code. There is a string error:code for everybody and a string detail:code for administrators.
     * @param string $cause Address, or what the server said. It is escaped here.
     */
    public function __construct(string $code, string $cause = '') {
        $this->cause = $cause;
        $this->detail = get_string('detail:' . $code, 'local_privateai', s($cause));
        parent::__construct('error:' . $code, 'local_privateai');
    }

    /**
     * What happened, with addresses. Only for administrators and the output of cron.
     *
     * @param \Throwable $e Any error.
     * @return string
     */
    public static function detail_of(\Throwable $e): string {
        return $e instanceof self ? $e->detail : $e->getMessage();
    }

    /**
     * What to tell somebody who uses the site. Errors that were not written for people become a general message.
     *
     * @param \Throwable $e Any error.
     * @return string
     */
    public static function message_for_user(\Throwable $e): string {
        $written = $e instanceof \moodle_exception && !$e instanceof \coding_exception && !$e instanceof \dml_exception;
        return $written ? $e->getMessage() : get_string('error:generic', 'local_privateai');
    }
}
