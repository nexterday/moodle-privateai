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
 * Translated captions of a video in a text.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../config.php');

use local_aitranslate\local\materials;
use local_aitranslate\local\subtitles;
use local_aitranslate\local\translations;

$id = required_param('id', PARAM_INT);
$name = required_param('file', PARAM_FILE);
$draft = optional_param('draft', 0, PARAM_BOOL);

$item = translations::by_id($id);
if (!$item) {
    send_file_not_found();
}
[$course, $cm] = get_course_and_cm_from_cmid((int)$item->cmid, '', (int)$item->courseid);
require_course_login($course, true, $cm, false, true);
$allowed = $draft ? has_capability(translations::CAPABILITY, $cm->context) : (bool)$item->shown;
if (!$allowed || !materials::can_read($cm, (int)$item->partid)) {
    send_file_not_found();
}
\core\session\manager::write_close();
foreach (materials::get($cm, (int)$item->partid)->captions() as $file) {
    if ($file->get_filename() === $name) {
        $vtt = (new subtitles($file->get_content()))->render(translations::texts($item, (bool)$draft));
        send_file($vtt, $name, 0, 0, true, false, 'text/vtt');
    }
}
send_file_not_found();
