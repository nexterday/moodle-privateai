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

namespace local_privateai\job;

use local_privateai\hook\register_extensions;

/**
 * Job handlers: built-in types plus those registered through the hook.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class registry {
    /** @var string[] Built-in job types. */
    public const BUILTIN = ['complete', 'complete_structured', 'vision_analyze', 'reindex_course', 'plan_course'];

    /**
     * Handler for a job type.
     *
     * @param string $jobtype Job type.
     * @return handler_interface|null
     */
    public static function get_handler(string $jobtype): ?handler_interface {
        if (in_array($jobtype, self::BUILTIN, true)) {
            return new builtin_handler($jobtype);
        }
        return register_extensions::dispatch_once()->get_job_handlers()[$jobtype] ?? null;
    }
}
