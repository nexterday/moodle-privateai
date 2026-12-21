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
    $courses[] = ['id' => $id, 'name' => format_string(get_course($id)->fullname, true, ['context' => $ccontext]),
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
    'streaming' => (bool)config::get('streaming', 1),
    'assistantname' => format_string(trim((string)$settings['assistantname'])
        ?: get_string('assistantdefaultname', 'local_privateai')),
    'resting' => \local_privateai\api::get_policy_state($context)['message'],
    'local' => \local_privateai\backend\factory::for_purpose('chat')->is_local(),
]);
if (empty($data['welcome'])) {
    $data['welcome'] = get_string('drawer:welcome', 'local_privateai', $data['assistantname']);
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
        'id, role, content, sources',
        0,
        20
    ) as $row
) {
    $history[] = [
        'isuser' => $row->role === 'user',
        'html' => $row->role === 'user' ? s($row->content) : format_text($row->content, FORMAT_MARKDOWN, ['context' => $context]),
        'sources' => $row->role === 'user' ? [] : array_map(
            fn($s) => ['index' => (int)$s['index'],
            'label' => format_string($s['label']), 'url' => clean_param($s['url'], PARAM_URL)],
            json_decode((string)$row->sources, true) ?: []
        ),
    ];
}
$data['history'] = array_reverse($history);
$data['hashistory'] = (bool)$history;

\local_privateai\event\chat_viewed::create(['context' => $context, 'userid' => (int)$USER->id])->trigger();

$PAGE->requires->js_call_amd('local_privateai/chat', 'init', ['#' . $data['uniqid']]);
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_privateai/chat', $data);
echo $OUTPUT->footer();
