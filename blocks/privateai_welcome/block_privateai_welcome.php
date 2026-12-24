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
 * Block with the next steps for learners, teachers and administrators.
 *
 * @package    block_privateai_welcome
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_privateai_welcome\local\welcome;

/**
 * Block with the next steps for learners, teachers and administrators.
 *
 * @package    block_privateai_welcome
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_privateai_welcome extends block_base {
    /**
     * Set the title.
     */
    public function init() {
        $this->title = get_string('title', 'block_privateai_welcome');
    }

    /**
     * Where the block can be added.
     *
     * @return array
     */
    public function applicable_formats() {
        return ['all' => false, 'my' => true, 'site-index' => true];
    }

    /**
     * Content of the block.
     *
     * @return stdClass
     */
    public function get_content() {
        global $OUTPUT;
        if ($this->content !== null) {
            return $this->content;
        }
        $this->content = (object)['text' => '', 'footer' => ''];
        if (!isloggedin() || isguestuser()) {
            return $this->content;
        }
        $data = welcome::export($this->page->url);
        if ($data['any']) {
            $this->content->text = $OUTPUT->render_from_template('block_privateai_welcome/welcome', $data);
        }
        return $this->content;
    }
}
