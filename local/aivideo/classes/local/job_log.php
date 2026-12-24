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

namespace local_aivideo\local;

/**
 * Short technical notes about the steps of a job. Holds codes only, never text that people wrote or said.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class job_log {
    /** @var string Table. */
    public const TABLE = 'local_aivideo_logs';

    /**
     * Add a note.
     *
     * @param int $jobid Job id.
     * @param string $stage Status of the job.
     * @param string $code Short code.
     * @param string $level info, warning or error.
     */
    public static function add(int $jobid, string $stage, string $code, string $level = 'info'): void {
        global $DB;
        $DB->insert_record(self::TABLE, (object)[
            'jobid' => $jobid,
            'stage' => $stage,
            'level' => $level,
            'message' => \core_text::substr($code, 0, 255),
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ]);
    }

    /**
     * Code of an error. The message itself could name files or people, so it is left out.
     *
     * @param \Throwable $e Error.
     * @return string
     */
    public static function code(\Throwable $e): string {
        return $e instanceof \moodle_exception ? $e->module . '/' . $e->errorcode : get_class($e);
    }
}
