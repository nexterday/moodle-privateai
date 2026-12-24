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

use local_aivideo\local\jobs;

/**
 * Outcome of one step of a job.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class step {
    /** @var string[] Fields of a job a step may change. */
    private const FIELDS = ['contextbundle', 'externaljobid', 'language', 'sourcehash', 'storyboardjson', 'title', 'videotype'];

    /** @var int Progress in percent. */
    public readonly int $progress;

    /**
     * Constructor.
     *
     * @param string $status Status the job moves to: extracting, planning, submitting, polling, importing, review or ready.
     * @param int $progress Progress in percent.
     * @param array $data Changed fields of the job, see FIELDS.
     * @param int|null $delay Seconds until the next step, null for the usual time.
     */
    public function __construct(
        /** @var string Next status. */
        public readonly string $status,
        int $progress,
        /** @var array Changed fields. */
        public readonly array $data = [],
        /** @var int|null Seconds until the next step. */
        public readonly ?int $delay = null,
    ) {
        if (!in_array($status, [jobs::REVIEW, jobs::READY, ...jobs::WORKING], true)) {
            throw new \coding_exception('A step cannot lead to the status ' . $status);
        }
        if (array_diff(array_keys($data), self::FIELDS)) {
            throw new \coding_exception('A step may only change ' . implode(', ', self::FIELDS));
        }
        $this->progress = $status === jobs::READY ? 100 : max(0, min(99, $progress));
    }
}
