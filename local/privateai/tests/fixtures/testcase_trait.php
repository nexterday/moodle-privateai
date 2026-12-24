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

namespace local_privateai;

/**
 * Shared helpers for local_privateai tests.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait testcase_trait {
    /**
     * Plugin generator.
     *
     * @return \local_privateai_generator
     */
    protected function pai(): \local_privateai_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_privateai');
    }

    /**
     * Call a web service the way the AJAX endpoint does, with a session key.
     *
     * @param string $function Function name.
     * @param array $args Arguments.
     * @return array Response with error, data and exception.
     */
    protected function ws(string $function, array $args): array {
        $_POST['sesskey'] = sesskey();
        return \core_external\external_api::call_external_function($function, $args);
    }

    /**
     * Course with a page, a teacher and a student.
     *
     * @return array [course, page cm, teacher, student]
     */
    protected function course_with_page(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Grundlagen der Statistik', 'shortname' => 'STAT1']);
        $page = $gen->create_module('page', ['course' => $course->id, 'name' => 'Lagemaße',
            'content' => '<p>The median is the middle value of an ordered list. It is robust against outliers.</p>']);
        $teacher = $gen->create_and_enrol($course, 'editingteacher', ['firstname' => 'Lena', 'lastname' => 'Müller']);
        $student = $gen->create_and_enrol($course, 'student', ['firstname' => 'James', 'lastname' => 'Carter']);
        return [$course, get_fast_modinfo($course)->get_cm($page->cmid), $teacher, $student];
    }

    /**
     * Insert an attempt in progress without running the question engine.
     *
     * @param int $quizid Quiz.
     * @param int $userid User.
     */
    protected function insert_open_attempt(int $quizid, int $userid): void {
        global $DB;
        $DB->insert_record('quiz_attempts', (object)['quiz' => $quizid, 'userid' => $userid, 'attempt' => 1,
            'uniqueid' => random_int(100000, 999999), 'layout' => '', 'currentpage' => 0, 'preview' => 0,
            'state' => 'inprogress', 'timestart' => time() - 60, 'timefinish' => 0, 'timemodified' => time(),
            'timemodifiedoffline' => 0, 'timecheckstate' => null, 'sumgrades' => null]);
    }
}
