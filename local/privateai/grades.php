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
 * How the course total of a learner comes about, and settings of the gradebook that are worth a look.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/gradelib.php');

use local_privateai\config;
use local_privateai\local\grade_breakdown;
use local_privateai\local\gradebook_review;

$courseid = required_param('courseid', PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('moodle/grade:viewall', $context);
if ($courseid === (int)SITEID || !config::is_enabled() || !config::tool_enabled('explain')) {
    throw new moodle_exception('error:notavailablehere', 'local_privateai');
}

$url = new moodle_url('/local/privateai/grades.php', ['courseid' => $courseid]);
$PAGE->set_url($url, $userid ? ['userid' => $userid] : []);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('why:title', 'local_privateai') . ': '
    . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$groups = [0];
if ((int)groups_get_course_groupmode($course) === SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups', $context)) {
    $groups = array_keys(groups_get_all_groups($courseid, (int)$USER->id, $course->defaultgroupingid, 'g.id', false, true));
}
$learners = [];
$namefields = implode(', ', array_map(static fn(string $name): string => 'u.' . $name, \core_user\fields::get_name_fields()));
foreach ($groups as $group) {
    $found = get_role_users(
        explode(',', $CFG->gradebookroles),
        $context,
        false,
        'ra.id AS raid, u.id, ' . $namefields,
        'u.lastname, u.firstname, u.id',
        true,
        $group ?: ''
    );
    foreach ($found as $learner) {
        $learners[(int)$learner->id] = $learner;
    }
}
$data = ['notes' => gradebook_review::of($courseid), 'chosen' => false];
$data['hasnotes'] = (bool)$data['notes'];
if ($userid) {
    if (!isset($learners[$userid])) {
        throw new moodle_exception('error:notavailablehere', 'local_privateai');
    }
    $breakdown = grade_breakdown::for_teacher($courseid, $userid);
    $rows = [];
    foreach ($breakdown?->get_rows() ?? [] as $label => $value) {
        $rows[] = ['label' => $label, 'value' => $value];
    }
    $data = array_merge($data, ['chosen' => true, 'title' => fullname($learners[$userid]), 'possible' => (bool)$breakdown,
        'result' => $breakdown?->get_total() ?? get_string('why:cannot', 'local_privateai', $PAGE->heading), 'rows' => $rows,
        'plain' => true, 'wording' => '', 'source' => get_string('why:report', 'local_privateai'),
        'url' => (new moodle_url('/grade/report/user/index.php', ['id' => $courseid, 'userid' => $userid]))->out(false),
        'learnersees' => (bool)grade_breakdown::for_learner($courseid, $userid)]);
}
// The list prints the names as they are.
$names = array_map(static fn(stdClass $user): string => s(fullname($user)), $learners);
$select = new single_select($url, 'userid', $names, $userid, ['' => get_string('choosedots')]);
$select->set_label(get_string('why:learner', 'local_privateai'));
$data['select'] = $OUTPUT->render($select);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_privateai/grades', $data);
echo $OUTPUT->footer();
