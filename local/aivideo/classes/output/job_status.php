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

namespace local_aivideo\output;

use local_aivideo\local\jobs;
use local_aivideo\local\narrations;

/**
 * How far a job is, in words, for pages and web services.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class job_status {
    /**
     * Data for the template local_aivideo/job_status.
     *
     * @param \stdClass $job Job, or a record with id, status, progress, errormessage, jobkind. Chapters also need parentid,
     *                       audio versions contextid and chapterid.
     * @return array
     */
    public static function export(\stdClass $job): array {
        $active = jobs::is_active($job);
        $ready = in_array($job->status, [jobs::REVIEW, jobs::READY], true);
        [$readylabel, $linklabel] = match ($job->jobkind) {
            'chapters' => ['chapters:ready', 'chapters:review'],
            'create' => $job->status === jobs::READY ? ['video:ready', 'video:open'] : ['storyboard:ready', 'storyboard:open'],
            'narrate' => ['listen:ready', 'listen:open'],
            default => ['captions:ready', 'captions:transcript'],
        };
        return [
            'jobid' => (int)$job->id,
            'status' => $job->status,
            'label' => get_string('status:' . $job->status, 'local_aivideo'),
            'active' => $active,
            'ready' => $ready,
            'failed' => $job->status === jobs::FAILED,
            'progress' => (int)$job->progress,
            'error' => $ready ? '' : clean_param((string)$job->errormessage, PARAM_TEXT),
            'readylabel' => get_string($readylabel, 'local_aivideo'),
            'transcripturl' => $ready ? (string)self::result_url($job)?->out(false) : '',
            'linklabel' => get_string($linklabel, 'local_aivideo'),
        ];
    }

    /**
     * Where to find the result of a finished job.
     *
     * @param \stdClass $job Job.
     * @return \moodle_url|null
     */
    private static function result_url(\stdClass $job): ?\moodle_url {
        return match ($job->jobkind) {
            'transcribe' => new \moodle_url('/local/aivideo/transcript.php', ['id' => $job->id]),
            'chapters' => new \moodle_url('/local/aivideo/chapters.php', ['id' => $job->parentid]),
            'create' => new \moodle_url('/local/aivideo/storyboard.php', ['id' => $job->id]),
            'narrate' => narrations::page_url(\context::instance_by_id((int)$job->contextid), (int)$job->chapterid),
            default => null,
        };
    }
}
