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
 * Research papers of a course: teachers search the imported libraries and approve what may answer questions.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_privateai\library\papers;
use local_privateai\library\preview;

$courseid = required_param('courseid', PARAM_INT);
$query = trim(optional_param('q', '', PARAM_TEXT));
$approved = optional_param('approved', 0, PARAM_BOOL);
$page = max(0, optional_param('page', 0, PARAM_INT));

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
if ($courseid === (int)SITEID) {
    throw new moodle_exception('error:badcontext', 'local_privateai');
}
require_capability('local/privateai:configure', $context);
$c = 'local_privateai';
$baseurl = new moodle_url('/local/privateai/library.php', ['courseid' => $courseid]);
$url = new moodle_url($baseurl, array_filter(['q' => $query, 'approved' => (int)$approved]));
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('library:title', $c) . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$approve = optional_param('approve', 0, PARAM_INT);
$withdraw = optional_param('withdraw', 0, PARAM_INT);
if ($approve || $withdraw) {
    require_sesskey();
    $approve ? papers::approve($courseid, $approve) : papers::withdraw($courseid, $withdraw);
    redirect(
        new moodle_url($url, ['page' => $page]),
        get_string($approve ? 'library:approved' : 'library:withdrawn', $c),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$found = papers::search($courseid, $query, $approved, $page);
$list = [];
foreach ($found['papers'] as $paper) {
    $list[] = preview::sample($paper) + ['id' => (int)$paper->id, 'library' => \local_privateai\helper::name($paper->library),
        'approved' => (bool)$paper->useid, 'fulltext' => (int)$paper->textstatus === papers::TEXT_READ];
}
$count = papers::count_approved($courseid);
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_privateai/library', [
    'available' => papers::is_available(),
    'papers' => $list,
    'haspapers' => (bool)$list,
    'total' => $found['total'],
    'approvedcount' => $count,
    'max' => papers::MAX,
    'full' => $count >= papers::MAX,
    'query' => $query,
    'approvedonly' => (bool)$approved,
    'page' => $page,
    'courseid' => $courseid,
    'actionurl' => $baseurl->out(false),
    'sesskey' => sesskey(),
    'paging' => $OUTPUT->paging_bar($found['total'], $page, papers::PAGE, $url),
]);
echo $OUTPUT->footer();
