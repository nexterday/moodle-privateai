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
 * Full page assistant with course scope, modes, study tools and conversation memory.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_privateai\config;
use local_privateai\context_collector;
use local_privateai\local\context_settings;
use local_privateai\local\desk;

$courseid = optional_param('courseid', 0, PARAM_INT);

if ($courseid && $courseid != (int)SITEID) {
    $course = get_course($courseid);
    require_login($course);
    $context = context_course::instance($courseid);
    require_capability('local/privateai:use', $context);
    $PAGE->set_course($course);
} else {
    require_login();
    $courseid = 0;
    $context = context_system::instance();
}
if (isguestuser()) {
    throw new require_login_exception('Guests cannot use the assistant.');
}
if (!config::is_enabled()) {
    throw new moodle_exception('error:disabled', 'local_privateai');
}

$url = new moodle_url('/local/privateai/index.php', $courseid ? ['courseid' => $courseid] : []);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout($courseid ? 'incourse' : 'standard');
$PAGE->set_title(get_string('pluginname', 'local_privateai'));
$PAGE->set_heading($courseid ? format_string($course->fullname, true, ['context' => $context])
    : get_string('pluginname', 'local_privateai'));

$settings = context_settings::resolve($context);
if ($courseid && !context_settings::is_available($context, 'chat')) {
    throw new moodle_exception('error:notavailablehere', 'local_privateai');
}

// Course picker: courses the user may search.
$courses = [['id' => 0, 'name' => get_string('allmycourses', 'local_privateai'), 'selected' => $courseid === 0]];
foreach (context_collector::get_accessible_course_ids((int)$USER->id) as $id) {
    $ccontext = context_course::instance($id);
    if (!context_settings::is_available($ccontext, 'chat')) {
        continue;
    }
    $courses[] = ['id' => $id, 'name' => \local_privateai\helper::name(get_course($id)->fullname, $ccontext),
        'selected' => $id === $courseid];
}

$data = \local_privateai\hook_callbacks::drawer_data($PAGE, (int)$USER->id) ?? [];
$data = array_merge($data, [
    'uniqid' => html_writer::random_id('lpai'),
    'courseid' => $courseid,
    'cmid' => 0,
    'fullpage' => true,
    'courses' => $courses,
    'socratic' => !empty($settings['feature_socratic']),
    'defaultsocratic' => $settings['defaultmode'] === 'socratic',
    'studytools' => $courseid && !empty($settings['feature_studytools']),
    'maps' => \local_privateai\api::get_engine_state(\local_privateai\local\concept_map::TASK)['ready'],
    'streammode' => config::stream_mode(),
    'assistantname' => \local_privateai\helper::name(trim((string)$settings['assistantname'])
        ?: get_string('assistantdefaultname', 'local_privateai')),
    'resting' => \local_privateai\api::get_policy_state($context)['message'],
    'local' => \local_privateai\backend\factory::for_purpose('chat', 'local_privateai', $courseid)->is_local(),
]);
if (empty($data['welcome'])) {
    $data['welcome'] = get_string('drawer:welcome', 'local_privateai', s($data['assistantname']));
}
if (empty($data['suggestions'])) {
    $data['suggestions'] = [['text' => get_string('suggest:deadlines', 'local_privateai')],
        ['text' => get_string('suggest:startwhere', 'local_privateai')]];
}

// Earlier turns of this conversation, so a reload keeps the thread.
$history = [];
foreach (
    $DB->get_records(
        'local_privateai_messages',
        ['userid' => $USER->id, 'courseid' => $courseid],
        'timecreated DESC, id DESC',
        'id, role, content, sources, cards',
        0,
        20
    ) as $row
) {
    $sources = $row->sources === null ? null : (json_decode($row->sources, true) ?: []);
    $cards = \local_privateai\local\calculation::clean_cards($row->cards);
    $history[] = [
        'isuser' => $row->role === 'user',
        'html' => $row->role === 'user' ? s($row->content) : \local_privateai\local\answer_html::render($row->content, $context),
        'sources' => json_encode(\local_privateai\local\passages::clean($sources ?? [])),
        'nosource' => \local_privateai\local\passages::names_none($row->content, $sources, $cards),
        'cards' => $cards,
    ];
}
$data['history'] = array_reverse($history);
$data['hashistory'] = (bool)$history;

\local_privateai\event\chat_viewed::create(['context' => $context, 'userid' => (int)$USER->id])->trigger();

$desk = !$courseid && desk::is_enabled() ? desk::export() : null;
if ($desk) {
    $PAGE->set_title(get_string('desk:title', 'local_privateai'));
    $PAGE->set_heading(get_string('desk:title', 'local_privateai'));
    $PAGE->requires->js_call_amd('local_privateai/desk', 'init', ['[data-region="desk-area"]', $context->id]);
}
$PAGE->requires->js_call_amd('local_privateai/chat', 'init', ['#' . $data['uniqid']]);
echo $OUTPUT->header();
if ($desk) {
    echo html_writer::div($OUTPUT->render_from_template('local_privateai/desk', $desk), 'local-privateai', [
        'data-region' => 'desk-area']);
}
echo $OUTPUT->render_from_template('local_privateai/chat', $data);
echo $OUTPUT->footer();
