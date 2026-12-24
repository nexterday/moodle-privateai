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
 * Have questions written for a question bank.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->dirroot . '/question/editlib.php');

use qbank_privateai\form\write_form;
use qbank_privateai\local\gate;
use qbank_privateai\local\jobs;
use qbank_privateai\local\kind\base as kind;
use qbank_privateai\local\material;
use qbank_privateai\local\writer;
use qbank_privateai\output\review;

require_login();
\core_question\local\bank\helper::require_plugin_enabled('qbank_privateai');

// The tab "import" asks for the right to add questions.
[$url, $contexts, , , , $pagevars] = question_edit_setup('import', '/question/bank/privateai/write.php');
$c = 'qbank_privateai';
$context = $contexts->lowest();
require_capability('qbank/privateai:generate', $context);

$PAGE->set_url($url);
$PAGE->set_title(get_string('write', $c));
$PAGE->set_heading($COURSE->fullname);
$PAGE->activityheader->disable();

$obstacle = gate::obstacle($context, (int)$USER->id, writer::TASK);
$form = new write_form($url, [
    'activities' => material::activities((int)$COURSE->id, (int)$USER->id),
    'types' => array_keys(kind::all()),
]);
if ($obstacle['message'] === '' && $request = $form->get_request()) {
    // The category that is open in the question bank is suggested when the questions are saved.
    $id = jobs::start(jobs::WRITE, $context, (int)$USER->id, $request + ['category' => $pagevars['cat']]);
    redirect(new moodle_url('/question/bank/privateai/review.php', ['id' => $id]));
}

echo $OUTPUT->header();
$menu = new \core_question\output\qbank_action_menu($url);
echo $PAGE->get_renderer('core_question', 'bank')->render($menu);
echo $OUTPUT->heading(get_string('write', $c));
echo html_writer::tag('p', get_string('write:intro', $c));
echo $OUTPUT->render_from_template(
    'qbank_privateai/jobs',
    review::export_list(jobs::written_for($context, (int)$USER->id), $context)
);
if ($obstacle['message'] !== '') {
    echo $OUTPUT->render_from_template('qbank_privateai/obstacle', gate::export($obstacle));
} else {
    $form->display();
}
echo $OUTPUT->footer();
