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
 * Draft quiz questions from course material, reviewed by the teacher and exported as Moodle XML.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

use local_privateai\form\quizgen_form;
use local_privateai\local\context_settings;
use local_privateai\quiz_tools;

$courseid = required_param('courseid', PARAM_INT);
$c = 'local_privateai';
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/privateai:generatequiz', $context);
if (!\local_privateai\config::is_enabled() || !context_settings::is_available($context, 'teachertools')) {
    throw new moodle_exception('error:featureoff', $c);
}

$url = new moodle_url('/local/privateai/quizgen.php', ['courseid' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('nav:quizgen', $c));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$activities = [];
foreach (get_fast_modinfo($course)->get_cms() as $cm) {
    if ($cm->uservisible && !$cm->deletioninprogress) {
        $activities[$cm->id] = format_string($cm->name, true, ['context' => $context]);
    }
}
$form = new quizgen_form($url, ['courseid' => $course->id, 'activities' => $activities]);

$result = null;
$error = null;
if ($data = $form->get_data()) {
    core_php_time_limit::raise(600);
    \core\session\manager::write_close();
    $types = array_keys(array_filter((array)$data->types));
    try {
        $questions = quiz_tools::generate(
            (int)$USER->id,
            (int)$course->id,
            (int)$data->cmid,
            trim($data->topic),
            (int)$data->count,
            $types,
            $data->difficulty
        );
        $xml = quiz_tools::to_xml($questions, trim($data->category));
        \local_privateai\event\quiz_xml_generated::create([
            'context' => $context,
            'userid' => (int)$USER->id,
            'other' => ['questions' => count($questions), 'cmid' => (int)$data->cmid],
        ])->trigger();
        // The file goes into the teacher's draft area only: nothing reaches the question bank until they import it,
        // and core cron removes old drafts.
        $draftitemid = file_get_unused_draft_itemid();
        $filename = clean_filename('questions-' . $course->shortname . '-' . date('Ymd-His') . '.xml');
        get_file_storage()->create_file_from_string([
            'contextid' => context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => $filename,
        ], $xml);
        $result = ['questions' => $questions, 'url' => moodle_url::make_draftfile_url($draftitemid, '/', $filename)];
    } catch (moodle_exception $e) {
        $error = \local_privateai\server_exception::message_for_user($e);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('nav:quizgen', $c));
echo html_writer::div(get_string('quizgen:intro', $c), 'mb-3');
if ($error) {
    echo $OUTPUT->notification($error, 'error', false);
}
if ($result) {
    $templatedata = ['questions' => [], 'count' => count($result['questions'])];
    foreach ($result['questions'] as $i => $q) {
        $options = [];
        foreach ($q['options'] ?? [] as $j => $option) {
            $options[] = ['text' => $option, 'correct' => $q['type'] === 'multichoice' && (int)$q['correct'] === $j];
        }
        $templatedata['questions'][] = [
            'number' => $i + 1,
            'text' => $q['question'],
            'type' => get_string('pluginname', 'qtype_' . $q['type']),
            'options' => $options,
            'hasoptions' => (bool)$options && $q['type'] === 'multichoice',
            'answer' => $q['type'] === 'multichoice' ? '' : (string)($q['answer'] ?? ''),
            'explanation' => $q['explanation'] ?? '',
        ];
    }
    $templatedata['downloadurl'] = $result['url']->out(false);
    $importurl = new moodle_url('/question/bank/importquestions/import.php', ['courseid' => $course->id]);
    $templatedata['importurl'] = $importurl->out(false);
    echo $OUTPUT->render_from_template('local_privateai/quizgen_preview', $templatedata);
}
$form->display();
echo $OUTPUT->footer();
