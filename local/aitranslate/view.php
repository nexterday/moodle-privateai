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
 * A text of an activity in another language, for everybody who may read the original.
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
$lang = required_param('to', PARAM_ALPHA);
$partid = optional_param('part', 0, PARAM_INT);
$draft = optional_param('draft', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id);
require_course_login($course, true, $cm);
if ($draft) {
    require_capability(translations::CAPABILITY, $cm->context);
}
$c = translations::COMPONENT;
$item = translations::get($id, $partid, $lang);
$material = materials::can_read($cm, $partid) ? materials::get($cm, $partid) : null;
if (!$item || !$material || (!$item->shown && !$draft)) {
    $back = $material ? $material->url : new moodle_url('/course/view.php', ['id' => $course->id]);
    throw new moodle_exception('error:gone', $c, $back);
}
$data = page::read($item, $material, (bool)$draft);
$PAGE->set_url(translations::view_url($id, $partid, $lang), $draft ? ['draft' => 1] : []);
$PAGE->set_title(format_string($course->shortname, true, ['context' => $cm->context]) . ': ' . $data['title']);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $cm->context]));
$PAGE->add_body_class('limitedwidth');
$PAGE->activityheader->disable();

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_aitranslate/view', $data);
echo $OUTPUT->footer();
