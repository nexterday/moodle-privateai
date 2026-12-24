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
 * Build or refresh the Private AI index from the command line.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognised] = cli_get_params(
    ['course' => 0, 'all' => false, 'sync' => false, 'help' => false],
    ['c' => 'course', 'a' => 'all', 's' => 'sync', 'h' => 'help']
);
if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode(PHP_EOL . '  ', $unrecognised)));
}
if ($options['help'] || (!$options['course'] && !$options['all'] && !$options['sync'])) {
    echo "Build or refresh the Private AI index.

Options:
  -c, --course=ID   Index one course.
  -a, --all         Index every course (resumable, same as the scheduled task without a time limit).
  -s, --sync        Sync all external knowledge sources now.
  -h, --help        Show this help.

Example:
  sudo -u www-data php local/privateai/cli/index.php --course=42
";
    exit(0);
}
if (!\local_privateai\config::is_enabled()) {
    cli_error(get_string('error:disabled', 'local_privateai'));
}
if (\local_privateai\local\policy::is_paused()) {
    cli_error('All AI is paused. Switch the pause off on the page "Safety controls" of Private AI, then try again.');
}
core_php_time_limit::raise();
raise_memory_limit(MEMORY_HUGE);
$log = fn(string $line) => mtrace($line);

if ($options['course']) {
    $course = get_course((int)$options['course']);
    $indexer = new \local_privateai\indexer();
    $indexer->index_course($course, $log);
    mtrace(json_encode($indexer->get_stats()));
}
if ($options['all']) {
    $indexer = new \local_privateai\indexer();
    $allow = \local_privateai\config::course_allowlist();
    $rs = $DB->get_recordset_select('course', 'id <> :site', ['site' => (int)SITEID], 'id ASC');
    foreach ($rs as $course) {
        if ($allow && !in_array((int)$course->id, $allow, true)) {
            continue;
        }
        if (!\local_privateai\local\context_settings::is_available(context_course::instance($course->id))) {
            continue;
        }
        mtrace('Course ' . $course->id . ': ' . format_string($course->shortname));
        $indexer->index_course($course, $log);
    }
    $rs->close();
    mtrace(json_encode($indexer->get_stats()));
}
if ($options['sync']) {
    foreach (\local_privateai\local\connections::get_all('source', true) as $connection) {
        mtrace('Source ' . $connection->name);
        if ($connection->driver === \local_privateai\local\connections::LIBRARY) {
            \local_privateai\task\harvest_library::queue($connection->id);
            mtrace('  queued: cron imports research libraries in the background');
            continue;
        }
        try {
            $stats = (new \local_privateai\source\connection_source($connection))->sync();
            \local_privateai\local\connections::set_status(
                (int)$connection->id,
                get_string('conn:syncstatus', 'local_privateai', $stats),
                true
            );
            mtrace(json_encode($stats));
        } catch (\Throwable $e) {
            mtrace('  failed: ' . $e->getMessage());
        }
    }
}
