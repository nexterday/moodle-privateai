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

namespace local_aivideo;

use local_aivideo\pipeline\pipeline_interface;
use local_aivideo\pipeline\step;

/**
 * A pipeline for tests: every step takes the next entry of a script.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scripted_pipeline implements pipeline_interface {
    /** @var array Steps to return, errors to throw, or callables that receive the job and return a step. */
    public array $script = [];

    /** @var string[] Status of the job at every call. */
    public array $calls = [];

    /** @var bool Whether the steps wait for Night-Shift. */
    public bool $heavy = false;

    #[\Override]
    public function run(\stdClass $job): step {
        $this->calls[] = $job->status;
        $next = array_shift($this->script);
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return is_callable($next) ? $next($job) : $next;
    }

    #[\Override]
    public function lease(\stdClass $job): int {
        return 10 * MINSECS;
    }

    #[\Override]
    public function is_heavy(\stdClass $job): bool {
        return $this->heavy;
    }
}
