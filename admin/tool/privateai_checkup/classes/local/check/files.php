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

declare(strict_types=1);

namespace tool_privateai_checkup\local\check;

use tool_privateai_checkup\local\course_scan;
use tool_privateai_checkup\local\finding;

/**
 * Pictures and files that texts show but that do not exist, and file activities without a file.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class files implements check {
    #[\Override]
    public static function run(course_scan $scan): array {
        $found = [];
        $storage = get_file_storage();
        foreach ($scan->texts() as $text) {
            preg_match_all('~@@PLUGINFILE@@((?:/[^"\'\s<>?#/]+)+)~', $text['html'], $matches);
            foreach (array_unique($matches[1]) as $path) {
                $path = urldecode(html_entity_decode($path));
                $folder = rtrim(dirname($path), '/') . '/';
                if (!$storage->file_exists(...[...$text['files'], $folder, basename($path)])) {
                    $found[] = finding::in_text('missingfile', $text, ['file' => ltrim($path, '/')]);
                }
            }
            // Left behind when a text was copied out of an editor that was still open.
            preg_match_all('~/(?:draftfile|brokenfile)\.php(?:/[^"\'\s<>?#/]+)*/?([^"\'\s<>?#/]*)~', $text['html'], $matches);
            foreach (array_unique($matches[0]) as $path) {
                $found[] = finding::in_text('missingfile', $text, ['file' => urldecode(html_entity_decode(basename($path)))]);
            }
        }
        foreach ($scan->activities() as $cm) {
            if ($cm->modname === 'resource' && $storage->is_area_empty($cm->context->id, 'mod_resource', 'content', 0)) {
                $found[] = new finding('nofile', '/course/modedit.php?update=' . $cm->id, [], (int)$cm->id);
            }
        }
        return $found;
    }
}
