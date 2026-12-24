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

namespace tool_privateai_checkup\local;

/**
 * Saves a changed text of a course in the way the page for editing it does.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class text_store {
    /**
     * Save a text.
     *
     * @param int $courseid Course.
     * @param array $text Text, see course_scan::texts().
     * @param string $html New text.
     */
    public static function save(int $courseid, array $text, string $html): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        ['table' => $table, 'field' => $field, 'id' => $id] = $text['store'];
        if ($DB->get_field($table, $field, ['id' => $id], MUST_EXIST) !== $text['html']) {
            throw new \moodle_exception('alt:changed', checkup::COMPONENT);
        }
        if ($table === 'course') {
            update_course((object)['id' => $id, $field => $html]);
            return;
        }
        if ($table === 'course_sections') {
            $section = get_fast_modinfo($courseid)->get_section_info_by_id($id, MUST_EXIST);
            course_update_section($courseid, $section, [$field => $html]);
            return;
        }
        $row = ['id' => $id, $field => $html];
        if (isset($DB->get_columns($table)['timemodified'])) {
            $row['timemodified'] = time();
        }
        $DB->update_record($table, (object)$row);
        $cm = get_coursemodule_from_id('', $text['cmid'], $courseid, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        if ($table === 'book_chapters') {
            $DB->execute('UPDATE {book} SET revision = revision + 1 WHERE id = ?', [$cm->instance]);
            \mod_book\event\chapter_updated::create_from_chapter(
                $DB->get_record('book', ['id' => $cm->instance]),
                $context,
                $DB->get_record($table, ['id' => $id])
            )->trigger();
        } else {
            \core\event\course_module_updated::create_from_cm($cm, $context)->trigger();
        }
        rebuild_course_cache($courseid, true);
    }
}
