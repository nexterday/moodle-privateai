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
 * Background AI jobs of all connected plugins.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_privateai_jobs');

$report = \core_reportbuilder\system_report_factory::create(
    \local_privateai\reportbuilder\local\systemreports\jobs::class,
    context_system::instance(),
    'local_privateai'
);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('jobs:title', 'local_privateai'));
echo \local_privateai\local\admin_nav::top('jobs');
echo html_writer::div(get_string('jobs:intro', 'local_privateai'), 'mb-3');
echo $report->output();
echo \local_privateai\local\admin_nav::bottom('jobs');
echo $OUTPUT->footer();
