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

namespace local_privateai\tool;

use local_privateai\config;

/**
 * Lists students who have not submitted assignments in a course (teachers only).
 *
 * Applies mod/assign:grade per assignment and respects separate groups.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class missing_submissions implements tool_interface {
    /** @var int Maximum names listed per assignment. */
    private const MAX_NAMES = 40;

    #[\Override]
    public function get_name(): string {
        return 'get_missing_submissions';
    }

    #[\Override]
    public function get_description(): string {
        return 'For teachers: list students in the current course who have not submitted an assignment. '
            . 'Optionally filter by part of the assignment name.';
    }

    #[\Override]
    public function get_parameters(): array {
        return [
            'type' => 'object',
            'properties' => [
                'assignment' => ['type' => 'string', 'description' => 'Part of the assignment name. Leave empty for all.'],
                'only_past_due' => ['type' => 'boolean', 'description' => 'Only assignments whose due date has passed.'],
            ],
        ];
    }

    #[\Override]
    public function is_available(int $userid, int $courseid): bool {
        return config::tool_enabled('missing') && $courseid > 0 && $courseid !== (int)SITEID
            && has_capability('local/privateai:useteachertools', \context_course::instance($courseid), $userid);
    }

    #[\Override]
    public function execute(array $arguments, int $userid, int $courseid): array {
        global $DB;
        if (!$this->is_available($userid, $courseid)) {
            return ['error' => 'not allowed'];
        }
        $filter = \core_text::strtolower(trim((string)($arguments['assignment'] ?? '')));
        $pastdue = !empty($arguments['only_past_due']);
        $modinfo = get_fast_modinfo($courseid, $userid);
        $result = [];
        foreach ($modinfo->get_instances_of('assign') as $cm) {
            if (!$cm->uservisible || !has_capability('mod/assign:grade', $cm->context, $userid)) {
                continue;
            }
            $name = $cm->get_formatted_name(['escape' => false]);
            if ($filter !== '' && !str_contains(\core_text::strtolower($name), $filter)) {
                continue;
            }
            $fields = 'id, duedate, teamsubmission, blindmarking, revealidentities';
            $assign = $DB->get_record('assign', ['id' => $cm->instance], $fields);
            if ($pastdue && (empty($assign->duedate) || $assign->duedate > time())) {
                continue;
            }
            $groupids = [0];
            if (
                groups_get_activity_groupmode($cm) == SEPARATEGROUPS
                    && !has_capability('moodle/site:accessallgroups', $cm->context, $userid)
            ) {
                // Groups that are only for messages or lists do not count, as in Moodle itself.
                $groupids = array_keys(groups_get_all_groups($courseid, $userid, $cm->groupingid, 'g.id', false, true));
                if (!$groupids) {
                    continue;
                }
            }
            $students = [];
            foreach ($groupids as $groupid) {
                $students += get_enrolled_users($cm->context, 'mod/assign:submit', $groupid, 'u.id, ' .
                    implode(', ', array_map(fn($f) => 'u.' . $f, \core_user\fields::get_name_fields())), null, 0, 0, true);
            }
            if (!$students) {
                continue;
            }
            $submitted = $DB->get_fieldset_select(
                'assign_submission',
                'userid',
                "assignment = :a AND latest = 1 AND status = :s AND userid > 0",
                ['a' => $assign->id, 's' => 'submitted']
            );
            $missing = array_diff_key($students, array_flip($submitted));
            // Who has not handed in tells who wrote the anonymous ones, and in a team somebody else may have handed in.
            $anonymous = ($assign->blindmarking && !$assign->revealidentities) || $assign->teamsubmission;
            $names = $anonymous ? [] : array_map(fn($u) => fullname($u), array_slice(array_values($missing), 0, self::MAX_NAMES));
            $result[] = [
                'assignment' => $name,
                'due' => $assign->duedate ? userdate((int)$assign->duedate, get_string('strftimedatetime', 'langconfig')) : '',
                'students' => count($students),
                // A team hands in together, so counting people would be wrong.
                'missing' => $assign->teamsubmission ? 'unknown (team submission)' : count($missing),
                'missing_names' => $names,
                'url' => (new \moodle_url('/mod/assign/view.php', ['id' => $cm->id, 'action' => 'grading']))->out(false),
            ];
        }
        return ['course' => \local_privateai\helper::name(get_course($courseid)->fullname), 'assignments' => $result];
    }
}
