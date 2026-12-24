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
 * Usage of AI by course, plugin or model.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\local\admin_nav;
use local_privateai\local\usage;

admin_externalpage_setup('local_privateai_usage');
$c = 'local_privateai';
$group = optional_param('group', 'course', PARAM_ALPHA);
$group = in_array($group, usage::GROUPS, true) ? $group : 'course';
$days = optional_param('days', 30, PARAM_INT);
$days = in_array($days, usage::DAYS, true) ? $days : 30;
$url = new moodle_url('/local/privateai/usage.php', ['group' => $group, 'days' => $days]);
$PAGE->set_url($url);
$columns = ['calls', 'failed', 'people', 'tokensin', 'tokensout', 'seconds'];

if (optional_param('download', 0, PARAM_BOOL)) {
    require_sesskey();
    require_once($CFG->libdir . '/csvlib.class.php');
    $csv = new csv_export_writer();
    $csv->set_filename('ai-usage');
    $csv->add_data(array_map(static fn(string $name): string => get_string("usage:$name", $c), [$group, ...$columns]));
    foreach (usage::table($group, $days, 0) as $row) {
        // A name must not become a formula in a spreadsheet.
        $name = preg_replace('/^(?=[=+\-@\t\r])/', "'", $row['name']);
        $csv->add_data([$name, ...array_map(static fn(string $column): int => $row[$column], $columns)]);
    }
    $csv->download_file();
}

$choice = static fn(string $name, array $options, mixed $current): array => ['name' => $name,
    'label' => get_string("usage:by$name", $c), 'options' => array_map(static fn(string $label, mixed $value): array
        => ['value' => $value, 'label' => $label, 'selected' => $value === $current], $options, array_keys($options))];
$rows = usage::table($group, $days);
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('usage:title', $c));
echo admin_nav::top('usage');
echo $OUTPUT->render_from_template('local_privateai/usage', [
    'actionurl' => $url->out_omit_querystring(),
    'choices' => [
        $choice('group', array_combine(usage::GROUPS, array_map(
            static fn(string $name): string => get_string("usage:$name", $c),
            usage::GROUPS
        )), $group),
        $choice('days', array_combine(usage::DAYS, array_map(
            static fn(int $count): string => get_string('usage:lastdays', $c, $count),
            usage::DAYS
        )), $days),
    ],
    'column' => get_string("usage:$group", $c),
    'rows' => $rows,
    'hasrows' => (bool)$rows,
    'full' => count($rows) >= usage::ROWS,
    'downloadurl' => (new moodle_url($url, ['download' => 1, 'sesskey' => sesskey()]))->out(false),
]);
echo admin_nav::bottom('usage');
echo $OUTPUT->footer();
