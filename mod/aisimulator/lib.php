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

/**
 * Functions Moodle calls in the simulation activity.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_aisimulator\local\attempts;
use mod_aisimulator\local\calendar;
use mod_aisimulator\local\gate;
use mod_aisimulator\local\grades;
use mod_aisimulator\local\simulation;

/**
 * What the activity supports.
 *
 * @param string $feature Constant of a feature.
 * @return bool|string|null Null when it is not known.
 */
function aisimulator_supports($feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_GROUPS, FEATURE_GROUPINGS, FEATURE_BACKUP_MOODLE2,
        FEATURE_COMPLETION_TRACKS_VIEWS, FEATURE_COMPLETION_HAS_RULES, FEATURE_GRADE_HAS_GRADE => true,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_ASSESSMENT,
        default => null,
    };
}

/**
 * Add a simulation.
 *
 * @param stdClass $data Data of the settings form.
 * @param mod_aisimulator_mod_form|null $mform Form.
 * @return int Id.
 */
function aisimulator_add_instance($data, $mform = null) {
    global $DB;
    $data = simulation::prepare($data);
    $data->timecreated = $data->timemodified;
    $data->id = $DB->insert_record('aisimulator', $data);
    aisimulator_after_saving($data);
    return $data->id;
}

/**
 * Change a simulation.
 *
 * @param stdClass $data Data of the settings form.
 * @param mod_aisimulator_mod_form|null $mform Form.
 * @return bool
 */
function aisimulator_update_instance($data, $mform = null) {
    global $DB;
    $data->id = $data->instance;
    $data = simulation::prepare($data);
    $DB->update_record('aisimulator', $data);
    aisimulator_after_saving($data);
    // The grade or the attempt that counts may have changed.
    aisimulator_update_grades($DB->get_record('aisimulator', ['id' => $data->id], '*', MUST_EXIST));
    return true;
}

/**
 * Bring calendar and gradebook up to date with the settings.
 *
 * @param stdClass $data Settings with coursemodule.
 */
function aisimulator_after_saving(stdClass $data): void {
    global $DB;
    $record = $DB->get_record('aisimulator', ['id' => $data->id], '*', MUST_EXIST);
    calendar::update($record, (int)$data->coursemodule);
    $expected = empty($data->completionexpected) ? null : $data->completionexpected;
    \core_completion\api::update_completion_date_event($data->coursemodule, 'aisimulator', $data->id, $expected);
    $record->cmidnumber = $data->cmidnumber ?? null;
    aisimulator_grade_item_update($record);
}

/**
 * Delete a simulation with its attempts.
 *
 * @param int $id Id.
 * @return bool
 */
function aisimulator_delete_instance($id) {
    global $DB;
    $record = $DB->get_record('aisimulator', ['id' => $id]);
    if (!$record) {
        return false;
    }
    attempts::delete_where('aisimulator = :id', ['id' => $id]);
    $DB->delete_records('event', ['modulename' => 'aisimulator', 'instance' => $id]);
    grade_update('mod/aisimulator', $record->course, 'mod', 'aisimulator', $id, 0, null, ['deleted' => 1]);
    $DB->delete_records('aisimulator', ['id' => $id]);
    return true;
}

/**
 * Create or change the grade item, and store grades.
 *
 * @param stdClass $record Settings.
 * @param stdClass[]|string|null $grades Grades by user, "reset" to delete all.
 * @return int Result of grade_update().
 */
function aisimulator_grade_item_update($record, $grades = null) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $grade = (int)$record->grade;
    $item = ['itemname' => $record->name, 'gradetype' => GRADE_TYPE_NONE];
    if (isset($record->cmidnumber)) {
        $item['idnumber'] = $record->cmidnumber;
    }
    if ($grade > 0) {
        $item = ['gradetype' => GRADE_TYPE_VALUE, 'grademax' => $grade, 'grademin' => 0] + $item;
    } else if ($grade < 0) {
        $item = ['gradetype' => GRADE_TYPE_SCALE, 'scaleid' => -$grade] + $item;
    }
    if ($grades === 'reset') {
        $item['reset'] = true;
        $grades = null;
    }
    return grade_update('mod/aisimulator', $record->course, 'mod', 'aisimulator', $record->id, 0, $grades, $item);
}

/**
 * Store the grades of learners in the gradebook.
 *
 * @param stdClass $record Settings.
 * @param int $userid Learner, 0 for all.
 * @param bool $nullifnone Whether a learner without a result loses the grade.
 */
function aisimulator_update_grades($record, $userid = 0, $nullifnone = true) {
    $grades = (int)$record->grade ? grades::get($record, (int)$userid) : [];
    if (!$grades && $userid && $nullifnone) {
        $grades = [$userid => (object)['userid' => $userid, 'rawgrade' => null]];
    }
    aisimulator_grade_item_update($record, $grades ?: null);
}

/**
 * Empty the grades of a course.
 *
 * @param int $courseid Course.
 * @param string $type Not used.
 */
function aisimulator_reset_gradebook($courseid, $type = '') {
    global $DB;
    foreach ($DB->get_records('aisimulator', ['course' => $courseid]) as $record) {
        aisimulator_grade_item_update($record, 'reset');
    }
}

/**
 * Fields in the form that resets a course.
 *
 * @param MoodleQuickForm $mform Form.
 */
function aisimulator_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'aisimulatorheader', get_string('modulenameplural', 'mod_aisimulator'));
    $mform->addElement('advcheckbox', 'reset_aisimulator', get_string('reset:attempts', 'mod_aisimulator'));
}

/**
 * Defaults of the form that resets a course.
 *
 * @param stdClass $course Course.
 * @return array
 */
function aisimulator_reset_course_form_defaults($course) {
    return ['reset_aisimulator' => 1];
}

/**
 * Reset the simulations of a course.
 *
 * @param stdClass $data Data of the form.
 * @return array[] What was done.
 */
function aisimulator_reset_userdata($data) {
    $component = get_string('modulenameplural', 'mod_aisimulator');
    $status = [];
    if (!empty($data->reset_aisimulator)) {
        attempts::delete_where(
            'aisimulator IN (SELECT id FROM {aisimulator} WHERE course = :courseid)',
            ['courseid' => $data->courseid]
        );
        if (empty($data->reset_gradebook_grades)) {
            aisimulator_reset_gradebook($data->courseid);
        }
        $status[] = ['component' => $component, 'item' => get_string('reset:attempts', 'mod_aisimulator'), 'error' => false];
    }
    if (!empty($data->timeshift)) {
        shift_course_mod_dates('aisimulator', ['timeopen', 'timeclose'], $data->timeshift, $data->courseid);
        $status[] = ['component' => $component, 'item' => get_string('date'), 'error' => false];
    }
    return $status;
}

/**
 * What the course page and the calendar need to know.
 *
 * @param stdClass $coursemodule Course module.
 * @return cached_cm_info|false
 */
function aisimulator_get_coursemodule_info($coursemodule) {
    global $DB;
    $fields = 'id, name, intro, introformat, timeopen, timeclose, completionfinish, completionentries';
    $record = $DB->get_record('aisimulator', ['id' => $coursemodule->instance], $fields);
    if (!$record) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $record->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('aisimulator', $record, $coursemodule->id, false);
    }
    $info->customdata = array_filter(['timeopen' => (int)$record->timeopen, 'timeclose' => (int)$record->timeclose]);
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        foreach (['completionfinish', 'completionentries'] as $rule) {
            $info->customdata['customcompletionrules'][$rule] = (int)$record->$rule;
        }
    }
    return $info;
}

/**
 * Add the list of attempts to the menu of the activity.
 *
 * @param settings_navigation $settings Settings navigation.
 * @param navigation_node $node Node of the activity.
 */
function aisimulator_extend_settings_navigation(settings_navigation $settings, navigation_node $node) {
    $cm = $settings->get_page()->cm;
    if ($cm && has_capability('mod/aisimulator:grade', $cm->context)) {
        $node->add(
            get_string('attempts', 'mod_aisimulator'),
            new moodle_url('/mod/aisimulator/report.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'mod_aisimulator_report'
        );
    }
}

/**
 * Bring the calendar up to date.
 *
 * @param int $courseid Course, 0 for all.
 * @param int|stdClass|null $instance One simulation.
 * @param stdClass|null $cm Its course module.
 * @return bool
 */
function aisimulator_refresh_events($courseid = 0, $instance = null, $cm = null) {
    global $DB;
    $conditions = $courseid ? ['course' => $courseid] : [];
    if ($instance) {
        $conditions = ['id' => is_object($instance) ? $instance->id : $instance];
    }
    foreach ($DB->get_records('aisimulator', $conditions) as $record) {
        $module = $cm ?? get_coursemodule_from_instance('aisimulator', $record->id, $record->course);
        if ($module) {
            calendar::update($record, (int)$module->id);
        }
    }
    return true;
}

/**
 * What a learner can do about an event in the calendar.
 *
 * @param calendar_event $event Event.
 * @param \core_calendar\action_factory $factory Factory.
 * @param int $userid User, 0 for the current one.
 * @return \core_calendar\local\event\entities\action_interface|null Null when there is nothing to do.
 */
function mod_aisimulator_core_calendar_provide_event_action(
    calendar_event $event,
    \core_calendar\action_factory $factory,
    int $userid = 0
) {
    global $USER;
    $userid = $userid ?: (int)$USER->id;
    $cm = get_fast_modinfo($event->courseid, $userid)->instances['aisimulator'][$event->instance] ?? null;
    if (!$cm || !$cm->uservisible || !has_capability('mod/aisimulator:attempt', $cm->context, $userid)) {
        return null;
    }
    $simulation = simulation::from_cm($cm);
    $all = attempts::of_user($simulation, $userid);
    $isfinished = array_filter($all, static fn(stdClass $attempt): bool => $attempt->state !== attempts::OPEN);
    if ($isfinished || attempts::is_over($simulation) || gate::is_grader($simulation, $userid)) {
        return null;
    }
    return $factory->create_instance(
        get_string($all ? 'attempt:continue' : 'attempt:start', 'mod_aisimulator'),
        $simulation->url(),
        1,
        $simulation->record->timeopen <= attempts::now()
    );
}

/**
 * Names of the completion rules in use.
 *
 * @param cm_info|stdClass $cm Course module.
 * @return string[]
 */
function mod_aisimulator_get_completion_active_rule_descriptions($cm) {
    $rules = $cm->completion == COMPLETION_TRACKING_AUTOMATIC ? $cm->customdata['customcompletionrules'] ?? [] : [];
    $descriptions = [];
    if (!empty($rules['completionentries'])) {
        $descriptions[] = get_string('completion:entries_detail', 'mod_aisimulator', $rules['completionentries']);
    }
    if (!empty($rules['completionfinish'])) {
        $descriptions[] = get_string('completion:finish_detail', 'mod_aisimulator');
    }
    return $descriptions;
}
