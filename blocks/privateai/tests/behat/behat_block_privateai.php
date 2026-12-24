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

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Pages that browser tests can name.
 *
 * @package    block_privateai
 * @category   test
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_block_privateai extends behat_base {
    /**
     * Address of a page of the block in a course, for steps such as: I am on the "C1" "block_privateai > Lesson" page.
     *
     * @param string $type Lesson, Tickets, Discussions or Warmup.
     * @param string $identifier Short name of the course.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $type = strtolower($type);
        if (!in_array($type, ['lesson', 'tickets', 'discussions', 'warmup'], true)) {
            throw new Exception('Unknown page: ' . $type);
        }
        return new moodle_url("/blocks/privateai/$type.php", ['courseid' => $this->get_course_id($identifier)]);
    }
}
