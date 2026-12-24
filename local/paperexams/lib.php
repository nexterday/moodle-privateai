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
 * Callbacks for exams on paper.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_paperexams\local\exam;
use local_paperexams\local\pages;

/**
 * Offer the pages for teachers in the menu of an assignment.
 *
 * @param settings_navigation $settings Settings.
 * @param context|null $context Context.
 */
function local_paperexams_extend_settings_navigation(settings_navigation $settings, ?context $context): void {
    global $USER;
    if (!$context instanceof context_module || $settings->get_page()->activityname !== 'assign' || !isloggedin()) {
        return;
    }
    $node = $settings->find('modulesettings', navigation_node::TYPE_SETTING);
    if (!$node || exam::page_for($context, (int)$USER->id) !== 'index') {
        return;
    }
    $node->add(
        get_string('pluginname', 'local_paperexams'),
        new moodle_url('/local/paperexams/index.php', ['id' => $context->instanceid]),
        navigation_node::TYPE_SETTING,
        null,
        'local_paperexams',
        new pix_icon('i/report', '')
    );
}

/**
 * Send a scanned page.
 *
 * @param stdClass $course Course.
 * @param stdClass $cm Assignment.
 * @param context $context Context.
 * @param string $filearea File area.
 * @param array $args Id of the page and name of the file.
 * @param bool $forcedownload Whether to download it.
 * @param array $options Options.
 * @return bool False when it is not there.
 */
function local_paperexams_pluginfile(
    $course,
    $cm,
    $context,
    string $filearea,
    array $args,
    bool $forcedownload,
    array $options = []
): bool {
    global $USER;
    if (!$context instanceof context_module || $filearea !== pages::AREA || count($args) !== 2) {
        return false;
    }
    require_login($course, false, $cm);
    $exam = exam::open((int)$context->instanceid);
    $page = pages::get((int)$args[0], $exam);
    if (!$page || !pages::may_see($exam, $page, (int)$USER->id)) {
        return false;
    }
    $file = pages::file($exam, (int)$page->id);
    if (!$file) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, ['cacheability' => 'private'] + $options);
    return true;
}
