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

namespace local_paperexams\local;

/**
 * Gives the points of an exam on paper through the assignment.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class marking {
    /**
     * Result of a learner in the gradebook, as the learner may see it.
     *
     * @param exam $exam Exam.
     * @param int $userid Learner.
     * @return string Empty when there is none, or it is hidden or not released.
     */
    public static function released(exam $exam, int $userid): string {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        // Moodle writes results into the gradebook only when marking is anonymous no more and the workflow has released them.
        $found = grade_get_grades($exam->course->id, 'mod', 'assign', $exam->cm->instance, $userid);
        $item = $found->items[0] ?? null;
        $grade = $item->grades[$userid] ?? null;
        return $grade && $grade->grade !== null && !$grade->hidden && !$item->hidden ? (string)$grade->str_long_grade : '';
    }

    /**
     * Points a learner has in the assignment, for teachers.
     *
     * @param exam $exam Exam.
     * @param int $userid Learner.
     * @return \stdClass|null Grade of the assignment.
     */
    public static function current(exam $exam, int $userid): ?\stdClass {
        global $DB;
        // Asking the assignment would create an empty submission.
        $grades = $DB->get_records(
            'assign_grades',
            ['assignment' => $exam->cm->instance, 'userid' => $userid],
            'attemptnumber DESC',
            '*',
            0,
            1
        );
        $grade = reset($grades);
        return $grade && $grade->grade !== null && $grade->grade >= 0 ? $grade : null;
    }

    /**
     * Why somebody cannot give a learner points.
     *
     * @param exam $exam Exam.
     * @param int $marker Teacher.
     * @param int $learner Learner.
     * @return string Empty when it is possible.
     */
    public static function obstacle(exam $exam, int $marker, int $learner): string {
        if ($exam->problem() !== '') {
            return $exam->problem();
        }
        if (!$learner || !$exam->may_mark($marker) || !isset($exam->learners($marker)[$learner])) {
            return get_string('mark:notyours', exam::COMPONENT);
        }
        if ((int)$exam->assign->get_instance()->grade === 0) {
            return get_string('mark:nograde', exam::COMPONENT);
        }
        $locked = $exam->assign->grading_disabled($learner)
            || (method_exists($exam->assign, 'grading_locked') && $exam->assign->grading_locked($learner));
        return $locked ? get_string('mark:locked', exam::COMPONENT) : '';
    }

    /**
     * The rubric or marking guide, filled for a learner.
     *
     * @param exam $exam Exam.
     * @param int $marker Teacher.
     * @param \stdClass $grade Grade of the assignment.
     * @return \gradingform_instance|null Null when points are given as one number.
     */
    public static function form_of(exam $exam, int $marker, \stdClass $grade): ?\gradingform_instance {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        $manager = get_grading_manager($exam->context, 'mod_assign', 'submissions');
        $method = $manager->get_active_method();
        $controller = $method ? $manager->get_controller($method) : null;
        if (!$controller || !$controller->is_form_available()) {
            return null;
        }
        $points = (int)$exam->assign->get_instance()->grade;
        $controller->set_grade_range(make_grades_menu($points), $points > 0);
        return $controller->get_or_create_instance(
            optional_param('advancedgradinginstanceid', 0, PARAM_INT),
            $marker,
            $grade->id
        );
    }

    /**
     * Points a learner has for each criterion of the rubric or marking guide.
     *
     * @param exam $exam Exam.
     * @param int $userid Learner.
     * @return float[] By id of the criterion, empty when there are none.
     */
    public static function by_criterion(exam $exam, int $userid): array {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        $grade = self::current($exam, $userid);
        $manager = get_grading_manager($exam->context, 'mod_assign', 'submissions');
        $method = $manager->get_active_method();
        if (!$grade || !in_array($method, ['guide', 'rubric'], true)) {
            return [];
        }
        $controller = $manager->get_controller($method);
        $instances = $controller->is_form_available() ? $controller->get_active_instances($grade->id) : [];
        $form = end($instances);
        if (!$form) {
            return [];
        }
        $points = [];
        $filled = $method === 'guide' ? $form->get_guide_filling() : $form->get_rubric_filling();
        foreach ($filled['criteria'] ?? [] as $id => $row) {
            $score = $method === 'guide' ? $row['score']
                : $controller->get_definition()->rubric_criteria[$id]['levels'][$row['levelid']]['score'] ?? null;
            if ($score !== null) {
                $points[(int)$id] = (float)$score;
            }
        }
        return $points;
    }

    /**
     * Save points.
     *
     * @param exam $exam Exam.
     * @param int $marker Teacher.
     * @param int $learner Learner.
     * @param \stdClass $data Data of the form.
     * @param \gradingform_instance|null $form Rubric or marking guide.
     */
    public static function save(exam $exam, int $marker, int $learner, \stdClass $data, ?\gradingform_instance $form): void {
        $problem = self::obstacle($exam, $marker, $learner);
        if ($problem !== '') {
            throw new \moodle_exception('mark:refused', exam::COMPONENT, '', $problem);
        }
        $grade = $exam->assign->get_user_grade($learner, true);
        if ($form) {
            $grade->grade = $form->submit_and_get_grade($data->advancedgrading, $grade->id);
        } else {
            $points = is_numeric($data->grade) ? (float)$data->grade : -1;
            $grade->grade = $points >= 0 ? $points : -1;
        }
        $grade->grader = $marker;
        if (!$exam->assign->update_grade($grade)) {
            throw new \moodle_exception('mark:refused', exam::COMPONENT, '', get_string('mark:range', exam::COMPONENT));
        }
    }
}
