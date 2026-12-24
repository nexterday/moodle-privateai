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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../../lib/behat/behat_base.php');

/**
 * Parts of the page that browser tests can name.
 *
 * @package    quiz_privateai
 * @category   test
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_quiz_privateai extends behat_base {
    /**
     * Address of the report of a quiz, for steps such as: I am on the "Quiz 1" "quiz_privateai > Report" page.
     *
     * @param string $type Only "Report".
     * @param string $identifier Name of the quiz.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;
        if (strtolower($type) !== 'report') {
            throw new Exception('Unknown page: ' . $type);
        }
        $quiz = $DB->get_record('quiz', ['name' => $identifier], 'id, course', MUST_EXIST);
        $cm = get_coursemodule_from_instance('quiz', $quiz->id, $quiz->course, false, MUST_EXIST);
        return new moodle_url('/mod/quiz/report.php', ['id' => $cm->id, 'mode' => 'privateai']);
    }

    #[\Override]
    public static function get_partial_named_selectors(): array {
        return [new behat_component_named_selector('Answer', [
            ".//form[contains(concat(' ', @class, ' '), ' card ')][.//h3[normalize-space() = %locator%]]",
        ])];
    }
}
