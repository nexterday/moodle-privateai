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

namespace local_privateai\local\desk;

/**
 * What an activity asks for, read from its settings: dates, files, words, attempts.
 *
 * What Moodle does not know is left out, never guessed.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class requirements {
    /**
     * Requirements of an activity for one user.
     *
     * @param \cm_info $cm Activity the user may see.
     * @param int $userid User.
     * @param bool $iscomplete Whether to name what is not asked for too, for questions such as "as a group?".
     * @return string[] Text by label.
     */
    public static function of(\cm_info $cm, int $userid, bool $iscomplete = false): array {
        $rows = match ($cm->modname) {
            'assign' => self::of_assignment($cm, $userid)
                + ($iscomplete ? self::rows(['desk:team' => get_string('no'), 'desk:extension' => get_string('none')]) : []),
            'quiz' => self::of_quiz($cm, $userid),
            default => [],
        };
        if (!$rows) {
            foreach (\core\activity_dates::get_dates_for_module($cm, $userid) as $date) {
                $rows[rtrim($date['label'], ': ')] = self::date((int)$date['timestamp']);
            }
        }
        return $rows;
    }

    /**
     * Requirements of an assignment.
     *
     * @param \cm_info $cm Activity.
     * @param int $userid User.
     * @return string[]
     */
    private static function of_assignment(\cm_info $cm, int $userid): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $assign = new \assign($cm->context, $cm, $cm->get_course());
        $assign->update_effective_access($userid);
        $instance = $assign->get_instance($userid);
        $extension = (int)($assign->get_user_flags($userid, false)->extensionduedate ?? 0);
        $rows = self::rows([
            'desk:from' => $instance->allowsubmissionsfromdate > time() ? self::date((int)$instance->allowsubmissionsfromdate) : '',
            'desk:due' => $instance->duedate ? self::date((int)$instance->duedate) : '',
            'desk:extension' => $extension ? self::date($extension) : '',
            'desk:until' => $instance->cutoffdate && $instance->cutoffdate > $instance->duedate
                ? self::date((int)$instance->cutoffdate) : '',
        ]);
        foreach ($assign->get_submission_plugins() as $plugin) {
            if ($plugin->is_enabled() && $plugin->is_visible() && $plugin->allow_submissions()) {
                $rows += self::of_submission($plugin, $cm);
            }
        }
        if ($instance->teamsubmission) {
            $group = $assign->get_submission_group($userid);
            $rows += self::rows(['desk:team' => $group ? format_string($group->name, true, ['context' => $cm->context])
                : get_string('yes')]);
        }
        $method = get_grading_manager($cm->context, 'mod_assign', 'submissions')->get_active_method();
        $islate = $instance->duedate && !empty($instance->gradepenalty) && class_exists('\\core_grades\\penalty_manager')
            && \core_grades\penalty_manager::is_penalty_enabled_for_module('assign');
        return $rows + self::rows([
            'desk:late' => $islate ? get_string('desk:latepoints', 'local_privateai') : '',
            'desk:markedwith' => $method ? get_string('pluginname', 'gradingform_' . $method) : '',
            'desk:worth' => $instance->grade > 0 ? format_float((float)$instance->grade, 2, true, true) : '',
        ]);
    }

    /**
     * What one kind of submission asks for.
     *
     * @param \assign_submission_plugin $plugin Kind of submission.
     * @param \cm_info $cm Assignment.
     * @return string[]
     */
    private static function of_submission(\assign_submission_plugin $plugin, \cm_info $cm): array {
        if ($plugin->get_type() === 'onlinetext') {
            $limit = $plugin->get_config('wordlimitenabled') ? (int)$plugin->get_config('wordlimit') : 0;
            return self::rows(['desk:text' => $limit ? get_string('desk:mostwords', 'local_privateai', $limit)
                : get_string('desk:anylength', 'local_privateai')]);
        }
        if ($plugin->get_type() !== 'file') {
            // Comments are a setting of Moodle, no kind of work.
            return $plugin->get_type() === 'comments' ? [] : [$plugin->get_name() => get_string('yes')];
        }
        $size = (int)$plugin->get_config('maxsubmissionsizebytes');
        $types = trim((string)$plugin->get_config('filetypeslist'));
        $names = $types === '' ? [] : array_map(
            static fn(\stdClass $type): string => trim($type->description . ' ' . $type->extensions),
            (new \core_form\filetypes_util())->describe_file_types($types)->descriptions
        );
        return self::rows([
            'desk:files' => (string)(int)$plugin->get_config('maxfilesubmissions'),
            'desk:size' => display_size($size ?: get_max_upload_file_size(0, (int)$cm->get_course()->maxbytes)),
            'desk:types' => implode(', ', $names),
        ]);
    }

    /**
     * Requirements of a quiz.
     *
     * @param \cm_info $cm Activity.
     * @param int $userid User.
     * @return string[]
     */
    private static function of_quiz(\cm_info $cm, int $userid): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        // This includes extra time and other exceptions for the user.
        $quiz = \mod_quiz\quiz_settings::create((int)$cm->instance, $userid)->get_quiz();
        $isseveral = (int)$quiz->attempts !== 1;
        return self::rows([
            'desk:from' => $quiz->timeopen > time() ? self::date((int)$quiz->timeopen) : '',
            'desk:until' => $quiz->timeclose ? self::date((int)$quiz->timeclose) : '',
            'desk:timelimit' => $quiz->timelimit ? format_time((int)$quiz->timelimit) : '',
            'desk:attempts' => $quiz->attempts ? (string)$quiz->attempts : get_string('unlimited'),
            'desk:whichattempt' => $isseveral ? quiz_get_grading_option_name((int)$quiz->grademethod) : '',
        ]);
    }

    /**
     * Rows with a value.
     *
     * @param string[] $rows Value by the name of the label.
     * @return string[] Value by label.
     */
    private static function rows(array $rows): array {
        $named = [];
        foreach (array_filter($rows, static fn(string $value): bool => $value !== '') as $key => $value) {
            $named[get_string($key, 'local_privateai')] = $value;
        }
        return $named;
    }

    /**
     * A moment in the time zone of the user.
     *
     * @param int $time Time.
     * @return string
     */
    private static function date(int $time): string {
        return userdate($time, get_string('strftimedaydatetime', 'langconfig'));
    }
}
