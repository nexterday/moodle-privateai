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
 * Anonymous AI usage insights of a course for teachers.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_privateai\local\context_settings;
use local_privateai\local\insights;

$courseid = required_param('courseid', PARAM_INT);
$days = optional_param('days', 30, PARAM_INT);
$days = in_array($days, [7, 30, 90], true) ? $days : 30;
$c = 'local_privateai';
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/privateai:viewinsights', $context);
if (!\local_privateai\config::is_enabled() || !context_settings::is_available($context, 'insights')) {
    throw new moodle_exception('error:featureoff', $c);
}

$url = new moodle_url('/local/privateai/insights.php', ['courseid' => $course->id, 'days' => $days]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('nav:insights', $c));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$data = insights::for_course((int)$course->id, $days);
\local_privateai\event\insights_viewed::create(['context' => $context, 'userid' => (int)$USER->id,
    'other' => ['days' => $days]])->trigger();

$max = max([1, ...array_values($data['perday'])]);
$perday = [];
foreach ($data['perday'] as $day => $count) {
    $perday[] = ['day' => userdate(strtotime($day), get_string('strftimedateshort', 'langconfig')), 'count' => $count,
        'percent' => (int)round($count / $max * 100)];
}
$modes = [];
foreach ($data['modes'] as $mode => $count) {
    $key = 'opt_defaultmode_' . $mode;
    $modes[] = ['label' => get_string_manager()->string_exists($key, $c) ? get_string($key, $c) : s($mode), 'count' => $count];
}
$terms = [];
$maxterm = max([1, ...array_values($data['terms'])]);
foreach ($data['terms'] as $term => $count) {
    $terms[] = ['term' => $term, 'count' => $count, 'percent' => (int)round($count / $maxterm * 100)];
}
$usage = [];
foreach ($data['usage'] as $purpose => $row) {
    $usage[] = ['purpose' => s($purpose), 'calls' => $row['calls'], 'time' => format_time(max(1, (int)round($row['ms'] / 1000)))];
}
$periods = [];
foreach ([7, 30, 90] as $option) {
    $periods[] = ['url' => (new moodle_url($url, ['days' => $option]))->out(false), 'label' => get_string(
        'insights:days',
        $c,
        $option
    ),
        'active' => $option === $days];
}

$template = [
    'periods' => $periods,
    'stats' => [
        ['label' => get_string('insights:questions', $c), 'value' => $data['questions']],
        ['label' => get_string('insights:learners', $c), 'value' => $data['learners']],
        ['label' => get_string('insights:unsourced', $c), 'value' => $data['unsourced']],
    ],
    'perday' => $perday,
    'modes' => $modes,
    'hasmodes' => (bool)$modes,
    'details' => $data['details'],
    'minlearners' => insights::MIN_LEARNERS,
    'terms' => $terms,
    'hasterms' => (bool)$terms,
    'gaps' => array_map(fn($q) => ['text' => $q], $data['gaps']),
    'hasgaps' => (bool)$data['gaps'],
    'usage' => $usage,
    'hasusage' => (bool)$usage,
    'improveurl' => has_capability('local/privateai:configure', $context)
        ? (new moodle_url('/local/privateai/improve.php', ['courseid' => $course->id]))->out(false) : '',
    'settingsurl' => (new moodle_url('/local/privateai/course_settings.php', ['contextid' => $context->id]))->out(false),
];

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('nav:insights', $c));
echo $OUTPUT->render_from_template('local_privateai/insights', $template);
echo $OUTPUT->footer();
