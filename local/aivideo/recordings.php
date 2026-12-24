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
 * Recordings of a course: start transcripts and see how far they are.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aivideo\local\class_recordings;
use local_aivideo\local\class_watcher;
use local_aivideo\local\files;
use local_aivideo\local\recordings;
use local_aivideo\output\recordings_page;
use local_privateai\api;

require(__DIR__ . '/../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$course = get_course($courseid);
$context = context_course::instance($course->id);
require_login($course);
if (!files::can_see_jobs($context)) {
    throw new required_capability_exception($context, 'local/aivideo:transcribe', 'nopermissions', '');
}

$url = new moodle_url('/local/aivideo/recordings.php', ['courseid' => $course->id]);
$PAGE->set_url($url, $page ? ['page' => $page] : []);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('recordings:title', 'local_aivideo'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$classes = class_recordings::in_course($course, (int)$USER->id);
$list = array_merge(recordings::in_course($course, (int)$USER->id), $classes);
$cantranscribe = has_capability('local/aivideo:transcribe', $context);
$canstart = recordings_page::worker_ready() && $cantranscribe;
$canwatch = $cantranscribe && class_recordings::is_available()
    && get_fast_modinfo($course)->get_instances_of('bigbluebuttonbn');

if (data_submitted()) {
    require_sesskey();
    require_capability('local/aivideo:transcribe', $context);
    if (optional_param('action', 'start', PARAM_ALPHA) === 'automatic') {
        $on = (bool)required_param('autoclass', PARAM_BOOL);
        class_watcher::set((int)$course->id, $on);
        redirect(
            $PAGE->url,
            get_string($on ? 'automatic:on' : 'automatic:off', 'local_aivideo'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $language = optional_param('language', '', PARAM_ALPHANUMEXT);
    $fileids = array_map(static fn(array $row): int => (int)($row['file']->id ?? 0), $list);
    $files = array_intersect(optional_param_array('fileids', [], PARAM_INT), $fileids);
    foreach ($files as $fileid) {
        recordings::transcribe($fileid, $language, (int)$USER->id);
    }
    $held = array_intersect(optional_param_array('classids', [], PARAM_INT), array_column($classes, 'recordingid'));
    foreach ($held as $recordingid) {
        class_recordings::transcribe($recordingid, $language, (int)$USER->id);
    }
    $chosen = [...$files, ...$held];
    redirect(
        $PAGE->url,
        get_string($chosen ? 'recordings:started' : 'recordings:nonechosen', 'local_aivideo', count($chosen)),
        null,
        $chosen ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_INFO
    );
}

$PAGE->requires->js_call_amd('local_aivideo/recordings', 'init');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('recordings:title', 'local_aivideo'));
$policy = api::get_policy_state($context);
if (!api::is_available()) {
    echo $OUTPUT->notification(get_string('notice:off', 'local_aivideo'), \core\output\notification::NOTIFY_INFO, false);
} else if ($policy['resting']) {
    echo $OUTPUT->notification($policy['message'], \core\output\notification::NOTIFY_INFO, false);
} else if (!recordings_page::worker_ready()) {
    echo $OUTPUT->notification(get_string('notice:noworker', 'local_aivideo'), \core\output\notification::NOTIFY_INFO, false);
}
$widget = new recordings_page($course, $list, $canstart, $page);
echo $OUTPUT->render_from_template('local_aivideo/recordings', $widget->export_for_template($OUTPUT));
if ($canwatch) {
    echo $OUTPUT->render_from_template('local_aivideo/automatic', [
        'actionurl' => $url->out(false),
        'sesskey' => sesskey(),
        'switch' => [
            'id' => 'lav-autoclass',
            'name' => 'autoclass',
            'no' => 0,
            'value' => 1,
            'checked' => class_watcher::is_on((int)$course->id),
            'readonly' => false,
            'label' => get_string('automatic:label', 'local_aivideo'),
            'what' => get_string('automatic:what', 'local_aivideo'),
            'why' => get_string('automatic:why', 'local_aivideo'),
            'impact' => get_string('automatic:impact', 'local_aivideo'),
            'help' => '',
        ],
    ]);
}
echo $OUTPUT->footer();
