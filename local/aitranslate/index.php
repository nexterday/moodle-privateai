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
 * The texts of a course and their translations.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_aitranslate\local\languages;
use local_aitranslate\local\materials;
use local_aitranslate\local\page;
use local_aitranslate\local\translations;

$courseid = required_param('courseid', PARAM_INT);
$lang = optional_param('to', '', PARAM_ALPHA);
$chosen = optional_param_array('texts', [], PARAM_ALPHANUMEXT);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability(translations::CAPABILITY, $context);
if ($courseid === (int)SITEID) {
    throw new moodle_exception('invalidcourseid');
}
$lang = languages::exists($lang) ? $lang : '';
$c = translations::COMPONENT;
$PAGE->set_url(page::url($courseid, $lang));
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('translations', $c) . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($chosen && $lang !== '') {
    require_sesskey();
    $notes = optional_param('notes', '', PARAM_TEXT);
    $count = 0;
    if (translations::obstacle($context)['message'] === '') {
        foreach (materials::of_course($course) as $material) {
            if (in_array($material->cm->id . '-' . $material->partid, $chosen, true)) {
                $count += (int)translations::request($material, $lang, (int)$USER->id, $notes);
            }
        }
    }
    redirect(
        $PAGE->url,
        get_string($count ? 'queued' : 'nothingqueued', $c, $count),
        null,
        $count ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING
    );
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_aitranslate/index', page::course($course, $lang));
echo $OUTPUT->footer();
