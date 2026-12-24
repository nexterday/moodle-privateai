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
 * Callbacks for local_privateai that have no hook equivalent yet.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_privateai\config;
use local_privateai\local\companion;
use local_privateai\local\context_settings;
use local_privateai\local\course_plan;
use local_privateai\local\course_plan_page;
use local_privateai\local\desk;
use local_privateai\local\page_writer;
use local_privateai\local\teacher_questions;

/**
 * Add the assistant, AI settings, insights, question generator and course builder to the course navigation.
 *
 * @param navigation_node $parentnode Course administration node.
 * @param stdClass $course Course.
 * @param context_course $context Course context.
 */
function local_privateai_extend_navigation_course(navigation_node $parentnode, stdClass $course, context_course $context): void {
    if (!config::is_enabled() || (int)$course->id === (int)SITEID) {
        return;
    }
    $available = context_settings::is_available($context);
    if ($available && has_capability('local/privateai:use', $context)) {
        $parentnode->add(
            get_string('nav:assistant', 'local_privateai'),
            new moodle_url('/local/privateai/index.php', ['courseid' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_privateai_assistant',
            new pix_icon('i/messagecontentaudio', '')
        );
    }
    if (has_capability('local/privateai:configure', $context)) {
        $parentnode->add(
            get_string('nav:settings', 'local_privateai'),
            new moodle_url('/local/privateai/course_settings.php', ['contextid' => $context->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_privateai_settings',
            new pix_icon('i/settings', '')
        );
    }
    if (has_capability('local/privateai:configure', $context)) {
        $parentnode->add(
            get_string('golden:title', 'local_privateai'),
            new moodle_url('/local/privateai/golden_questions.php', ['courseid' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_privateai_golden',
            new pix_icon('i/checkedcircle', '')
        );
        $parentnode->add(
            get_string('improve:title', 'local_privateai'),
            new moodle_url('/local/privateai/improve.php', ['courseid' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_privateai_improve',
            new pix_icon('t/approve', '')
        );
        local_privateai_add_library_node($parentnode, $course);
    }
    if (
        context_settings::is_available($context, teacher_questions::FEATURE)
            && has_any_capability([teacher_questions::CAPABILITY, 'local/privateai:use'], $context)
    ) {
        $parentnode->add(
            get_string('asked:title', 'local_privateai'),
            teacher_questions::url($context),
            navigation_node::TYPE_SETTING,
            null,
            'local_privateai_questions',
            new pix_icon('t/message', '')
        );
    }
    if (
        $available && has_capability('local/privateai:viewinsights', $context)
            && context_settings::is_available($context, 'insights')
    ) {
        $parentnode->add(
            get_string('nav:insights', 'local_privateai'),
            new moodle_url('/local/privateai/insights.php', ['courseid' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_privateai_insights',
            new pix_icon('i/report', '')
        );
    }
    if (config::tool_enabled('explain') && has_capability('moodle/grade:viewall', $context)) {
        $parentnode->add(
            get_string('why:title', 'local_privateai'),
            new moodle_url('/local/privateai/grades.php', ['courseid' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_privateai_grades',
            new pix_icon('i/grades', '')
        );
    }
    if ($available && has_capability('local/privateai:generatequiz', $context)) {
        $parentnode->add(
            get_string('nav:quizgen', 'local_privateai'),
            new moodle_url('/local/privateai/quizgen.php', ['courseid' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_privateai_quizgen',
            new pix_icon('i/questions', '')
        );
    }
    if ($available && course_plan::is_available($context)) {
        $parentnode->add(
            get_string('builder:title', 'local_privateai'),
            course_plan_page::url((int)$course->id),
            navigation_node::TYPE_SETTING,
            null,
            'local_privateai_coursebuilder',
            new pix_icon('i/section', '')
        );
    }
}

/**
 * Add the research papers to the course navigation, when a library is connected.
 *
 * @param navigation_node $parentnode Course administration node.
 * @param stdClass $course Course.
 */
function local_privateai_add_library_node(navigation_node $parentnode, stdClass $course): void {
    if (\local_privateai\library\papers::is_available()) {
        $parentnode->add(
            get_string('library:title', 'local_privateai'),
            new moodle_url('/local/privateai/library.php', ['courseid' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_privateai_library',
            new pix_icon('i/repository', '')
        );
    }
}

/**
 * Add "AI settings" to the activity and block settings navigation.
 *
 * @param settings_navigation $nav Settings navigation.
 * @param context $context Page context.
 */
function local_privateai_extend_settings_navigation(settings_navigation $nav, context $context): void {
    global $PAGE;
    if (!config::is_enabled() || $context->contextlevel != CONTEXT_MODULE) {
        return;
    }
    $node = $nav->find('modulesettings', navigation_node::TYPE_SETTING);
    $cm = $PAGE->cm;
    if ($node && $cm?->modname === 'page' && (int)$cm->context->id === (int)$context->id && page_writer::is_available($context)) {
        $node->add(
            get_string('fill:node', 'local_privateai'),
            page_writer::url((int)$cm->course, (int)$cm->id),
            navigation_node::TYPE_SETTING,
            null,
            'local_privateai_fill',
            new pix_icon('i/edit', '')
        );
    }
    if ($node && has_capability('local/privateai:configure', $context)) {
        $node->add(
            get_string('nav:settings', 'local_privateai'),
            new moodle_url('/local/privateai/course_settings.php', ['contextid' => $context->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_privateai_modsettings',
            new pix_icon('i/settings', '')
        );
    }
}

/**
 * Add a compact "Private AI" section to every activity and resource settings form.
 *
 * @param moodleform_mod $formwrapper Form wrapper.
 * @param MoodleQuickForm $mform Form.
 */
function local_privateai_coursemodule_standard_elements($formwrapper, $mform): void {
    if (!config::is_enabled()) {
        return;
    }
    $course = $formwrapper->get_course();
    $coursecontext = context_course::instance($course->id);
    if (!has_capability('local/privateai:configure', $coursecontext)) {
        return;
    }
    $cm = $formwrapper->get_coursemodule();
    $overrides = $cm ? context_settings::get_overrides((int)context_module::instance($cm->id)->id) : [];
    $c = 'local_privateai';
    $mform->addElement('header', 'local_privateai_header', get_string('modform:header', $c));
    $inherit = ['' => get_string('inherit', $c), '1' => get_string('on', $c), '0' => get_string('off', $c)];
    $mform->addElement('select', 'local_privateai_enabled', get_string('cfg_enabled', $c), $inherit);
    $mform->addHelpButton('local_privateai_enabled', 'cfg_enabled', $c);
    $mform->setDefault('local_privateai_enabled', isset($overrides['enabled']) ? (string)$overrides['enabled'] : '');
    $mform->addElement('selectyesno', 'local_privateai_includeinindex', get_string('cfg_includeinindex', $c));
    $mform->addHelpButton('local_privateai_includeinindex', 'cfg_includeinindex', $c);
    $mform->setDefault('local_privateai_includeinindex', $overrides['includeinindex'] ?? 1);
    $modes = ['' => get_string('inherit', $c), 'tutor' => get_string('opt_defaultmode_tutor', $c),
        'socratic' => get_string('opt_defaultmode_socratic', $c)];
    $mform->addElement('select', 'local_privateai_defaultmode', get_string('cfg_defaultmode', $c), $modes);
    $mform->addHelpButton('local_privateai_defaultmode', 'cfg_defaultmode', $c);
    $mform->setDefault('local_privateai_defaultmode', $overrides['defaultmode'] ?? '');
    $mform->addElement('textarea', 'local_privateai_instructions', get_string('cfg_instructions', $c), ['rows' => 3, 'cols' => 60]);
    $mform->setType('local_privateai_instructions', PARAM_TEXT);
    $mform->addHelpButton('local_privateai_instructions', 'cfg_instructions', $c);
    $mform->setDefault('local_privateai_instructions', $overrides['instructions'] ?? '');
    if (in_array($formwrapper->get_current()->modulename ?? '', companion::MODULES, true)) {
        $mform->addElement('filemanager', companion::FIELD, get_string('companion', $c), null, companion::options());
        $mform->addHelpButton(companion::FIELD, 'companion', $c);
        $mform->setDefault(companion::FIELD, companion::prepare($cm ? context_module::instance($cm->id) : null));
    }
    if ($cm) {
        $mform->addElement('static', 'local_privateai_more', '', html_writer::link(new moodle_url(
            '/local/privateai/course_settings.php',
            ['contextid' => context_module::instance($cm->id)->id]
        ), get_string('modform:more', $c)));
    }
}

/**
 * Save the "Private AI" section of the activity settings form.
 *
 * @param stdClass $data Submitted data.
 * @param stdClass $course Course.
 * @return stdClass
 */
function local_privateai_coursemodule_edit_post_actions($data, $course) {
    if (!config::is_enabled() || !property_exists($data, 'local_privateai_enabled') || empty($data->coursemodule)) {
        return $data;
    }
    $context = context_module::instance($data->coursemodule);
    if (!has_capability('local/privateai:configure', $context)) {
        return $data;
    }
    $values = [
        'enabled' => $data->local_privateai_enabled === '' ? null : (int)$data->local_privateai_enabled,
        'includeinindex' => (int)$data->local_privateai_includeinindex ? null : 0,
        'defaultmode' => $data->local_privateai_defaultmode === '' ? null : $data->local_privateai_defaultmode,
        'instructions' => trim((string)$data->local_privateai_instructions) === '' ? null : $data->local_privateai_instructions,
    ];
    $before = context_settings::get_overrides((int)$context->id);
    $changed = false;
    foreach ($values as $key => $value) {
        if (($before[$key] ?? null) !== $value) {
            $changed = true;
        }
    }
    if ($changed) {
        context_settings::save_overrides($context, $values);
    }
    if (isset($data->{companion::FIELD}) && in_array($data->modulename ?? '', companion::MODULES, true)) {
        $changed = companion::save($context, (int)$data->{companion::FIELD}) || $changed;
    }
    if ($changed) {
        \local_privateai\task\reindex_item::queue((int)$course->id, (int)$data->coursemodule);
    }
    return $data;
}

/**
 * Content of the Model Manager for one AI server, loaded again after every change.
 *
 * @param array $args Arguments with the key connectionid.
 * @return string HTML.
 */
function local_privateai_output_fragment_models(array $args): string {
    global $OUTPUT;
    require_capability('local/privateai:manage', context_system::instance());
    $connectionid = clean_param($args['connectionid'] ?? 0, PARAM_INT);
    return $OUTPUT->render_from_template(
        'local_privateai/models_list',
        \local_privateai\local\model_page::export((int)$connectionid)
    );
}

/**
 * Live topology of Mission Control, loaded again every 30 seconds.
 *
 * @param array $args No arguments.
 * @return string HTML.
 */
function local_privateai_output_fragment_topology(array $args): string {
    global $OUTPUT;
    require_capability('local/privateai:missioncontrol', context_system::instance());
    return $OUTPUT->render_from_template('local_privateai/mission_topology', \local_privateai\local\mission_control::topology());
}

/**
 * Gap radar of Mission Control, loaded again after an action.
 *
 * @param array $args No arguments.
 * @return string HTML.
 */
function local_privateai_output_fragment_gaps(array $args): string {
    global $OUTPUT;
    require_capability('local/privateai:manage', context_system::instance());
    $gaps = \local_privateai\local\gap_radar::items();
    return $OUTPUT->render_from_template('local_privateai/mission_gaps', ['gaps' => $gaps, 'hasgaps' => (bool)$gaps,
        'enabled' => \local_privateai\config::is_enabled()]);
}

/**
 * Test runs of a course, loaded again while one is in progress.
 *
 * @param array $args Arguments with the key courseid.
 * @return string HTML.
 */
function local_privateai_output_fragment_evaluationruns(array $args): string {
    global $OUTPUT;
    require_capability('local/privateai:manage', context_system::instance());
    $courseid = (int)clean_param($args['courseid'] ?? 0, PARAM_INT);
    return $OUTPUT->render_from_template(
        'local_privateai/evaluation_runs',
        \local_privateai\local\evaluation::export_runs($courseid)
    );
}

/**
 * Desk of the current user, for the assistant on the Dashboard and after a change of the view.
 *
 * @param array $args No arguments.
 * @return string HTML.
 */
function local_privateai_output_fragment_desk(array $args): string {
    global $OUTPUT;
    if (isguestuser() || !desk::is_enabled()) {
        throw new moodle_exception('error:disabled', 'local_privateai');
    }
    return $OUTPUT->render_from_template('local_privateai/desk', desk::export());
}

/**
 * How the course total of the current user comes about.
 *
 * @param array $args Arguments with the key courseid.
 * @return string HTML.
 */
function local_privateai_output_fragment_gradecard(array $args): string {
    global $OUTPUT, $USER;
    $courseid = (int)clean_param($args['courseid'] ?? 0, PARAM_INT);
    if (isguestuser() || !desk::is_enabled() || !config::tool_enabled('explain') || !can_access_course(get_course($courseid))) {
        throw new moodle_exception('error:notavailablehere', 'local_privateai');
    }
    $card = (new \local_privateai\tool\explain_grade())->card($courseid, (int)$USER->id)->for_user();
    return $OUTPUT->render_from_template('local_privateai/calculation', $card + ['plain' => true]);
}

/**
 * Preferences a user can change for themselves.
 *
 * @return array[]
 */
function local_privateai_user_preferences(): array {
    $choice = ['type' => PARAM_BOOL, 'null' => NULL_NOT_ALLOWED,
        'permissioncallback' => [core_user::class, 'is_current_user']];
    return [desk::SIMPLE => $choice + ['default' => 0], desk::NEWS => $choice + ['default' => 1]];
}
