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
 * Compare a translation with the original, change it, and show it to learners.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_aitranslate\local\materials;
use local_aitranslate\local\page;
use local_aitranslate\local\translations;

$id = required_param('id', PARAM_INT);
$do = optional_param('do', '', PARAM_ALPHA);

$item = translations::by_id($id);
if (!$item) {
    throw new moodle_exception('error:gone', 'local_aitranslate');
}
[$course, $cm] = get_course_and_cm_from_cmid((int)$item->cmid, '', (int)$item->courseid);
require_login($course, false, $cm);
require_capability(translations::CAPABILITY, $cm->context);
$c = translations::COMPONENT;
$back = page::url((int)$course->id, $item->lang);
$material = materials::get($cm, (int)$item->partid);
if (!$material) {
    throw new moodle_exception('error:gone', $c, $back);
}
$url = page::edit_url($id);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('edit', $c) . ': ' . format_string($material->title, true, ['context' => $cm->context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $cm->context]));
$PAGE->activityheader->disable();

if ($item->status === translations::QUEUED) {
    // The background work would overwrite what is typed here.
    redirect($back, get_string('status:queued', $c), null, \core\output\notification::NOTIFY_INFO);
}
if ($do !== '') {
    require_sesskey();
    if ($do === 'delete') {
        translations::forget(['id' => $id]);
        redirect($back, get_string('deleted', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($do === 'withdraw') {
        translations::withdraw($item, $cm->context);
        redirect($url, get_string('withdrawn', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    // Marks look like tags, so the text is taken as it is. It is only ever shown as text.
    translations::save($item, $material, optional_param_array('texts', [], PARAM_RAW));
    if ($do === 'translate') {
        $asked = translations::obstacle($cm->context)['message'] === ''
            && translations::request($material, $item->lang, (int)$USER->id);
        redirect($asked ? $back : $url, get_string($asked ? 'queued' : 'nothingqueued', $c, 1));
    }
    if ($do === 'approve') {
        if (!optional_param('compared', 0, PARAM_BOOL)) {
            redirect($url, get_string('error:compare', $c), null, \core\output\notification::NOTIFY_ERROR);
        }
        translations::approve($item, $material, (int)$USER->id);
        redirect($url, get_string('approved', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    redirect($url, get_string('saved', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_aitranslate/edit', page::edit($item, $material));
echo $OUTPUT->footer();
