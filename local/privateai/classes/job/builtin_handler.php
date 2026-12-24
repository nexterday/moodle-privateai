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

use local_privateai\api;

/**
 * Built-in job types.
 *
 * Payloads:
 * - complete: prompt, system (optional).
 * - complete_structured: prompt, schema, system (optional).
 * - vision_analyze: fileid (a stored file in the job's context or a draft file of the job's user), prompt.
 * - reindex_course: courseid.
 * - plan_course: planid (a course plan of the job's user).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class builtin_handler implements handler_interface {
    /**
     * Constructor.
     *
     * @param string $type Job type.
     */
    public function __construct(
        /** @var string Job type. */
        private readonly string $type,
    ) {
    }

    #[\Override]
    public function handle(\stdClass $job): array {
        $p = $job->payload;
        $options = ['component' => $job->component, 'userid' => $job->userid,
            'context' => \context::instance_by_id($job->contextid)];
        switch ($this->type) {
            case 'complete':
                return ['text' => api::complete((string)($p['prompt'] ?? ''), $options + ['system' => $p['system'] ?? '']) ];
            case 'complete_structured':
                return api::complete_structured(
                    (string)($p['prompt'] ?? ''),
                    (array)($p['schema'] ?? []),
                    $options + ['system' => $p['system'] ?? '']
                );
            case 'vision_analyze':
                $file = get_file_storage()->get_file_by_id((int)($p['fileid'] ?? 0));
                $usercontext = $job->userid ? \context_user::instance($job->userid)->id : -1;
                if (!$file || !in_array((int)$file->get_contextid(), [$job->contextid, $usercontext], true)) {
                    throw new \moodle_exception('error:filenotfound', 'local_privateai');
                }
                return ['text' => api::vision_analyze($file->get_content(), (string)($p['prompt'] ?? ''), $options)];
            case 'reindex_course':
                $course = get_course((int)($p['courseid'] ?? 0));
                return (new \local_privateai\indexer())->index_course($course);
            case 'plan_course':
                return \local_privateai\local\course_planner::work($job);
        }
        throw new \coding_exception('Unknown built-in job type.');
    }
}
