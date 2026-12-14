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
 * Print the Private AI health checks, for monitoring and support.
 *
 * Exit code 0 when everything is fine, 1 with warnings, 2 with errors.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options] = cli_get_params(['json' => false, 'help' => false], ['j' => 'json', 'h' => 'help']);
if ($options['help']) {
    echo "Print the Private AI health checks.

Options:
  -j, --json   Print JSON for monitoring tools.
  -h, --help   Show this help.
";
    exit(0);
}
$checks = \local_privateai\local\diagnostics::checks();
$worst = 0;
foreach ($checks as $check) {
    $worst = max($worst, ['ok' => 0, 'warn' => 1, 'error' => 2][$check['status']] ?? 0);
}
if ($options['json']) {
    echo json_encode(
        array_map(fn($c) => array_map(fn($v) => html_to_text((string)$v, 0, false), $c), $checks),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    ) . PHP_EOL;
} else {
    foreach ($checks as $check) {
        printf(
            "[%-5s] %s: %s%s\n",
            strtoupper($check['status']),
            $check['name'],
            html_to_text($check['message'], 0, false),
            $check['fix'] ? "\n        -> " . html_to_text($check['fix'], 0, false) : ''
        );
    }
}
exit($worst);
