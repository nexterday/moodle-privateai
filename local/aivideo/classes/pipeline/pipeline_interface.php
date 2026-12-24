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

namespace local_aivideo\pipeline;

/**
 * The way one kind of job is done, cut into steps.
 *
 * The engine calls run() once per step, each in its own background task, and stores what it returns. Between two steps a
 * job may move to another server, so a pipeline keeps nothing in memory or in temporary folders. A step can be repeated
 * after a crash and must not do harm when it runs twice.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface pipeline_interface {
    /**
     * Do the step for the status the job is in. The first call has the status "extracting".
     *
     * @param \stdClass $job Job from local\jobs::get().
     * @return step What comes next.
     * @throws \local_aivideo\permanent_exception When trying again is of no use.
     */
    public function run(\stdClass $job): step;

    /**
     * How long the step may take. Another worker takes over afterwards, so be generous.
     *
     * @param \stdClass $job Job.
     * @return int Seconds.
     */
    public function lease(\stdClass $job): int;

    /**
     * Whether the step is heavy for the AI server and waits for Night-Shift when the site uses it.
     *
     * @param \stdClass $job Job.
     * @return bool
     */
    public function is_heavy(\stdClass $job): bool;
}
