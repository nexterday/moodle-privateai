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

use block_privateai\local\gate;
use block_privateai\local\tickets;
use block_privateai\local\warmup;

/**
 * The classroom block: a warm-up and exit tickets for learners, and what helps teachers to prepare the next lesson.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_privateai extends block_base {
    /**
     * Set the title.
     */
    public function init() {
        $this->title = get_string('title', 'block_privateai');
    }

    /**
     * Where the block can be added.
     *
     * @return array
     */
    public function applicable_formats() {
        return ['all' => false, 'course-view' => true];
    }

    /**
     * Content of the block.
     *
     * @return stdClass
     */
    public function get_content() {
        global $OUTPUT, $USER;
        if ($this->content !== null) {
            return $this->content;
        }
        $this->content = (object)['text' => '', 'footer' => ''];
        $course = $this->page->course;
        if ((int)$course->id === (int)SITEID || !isloggedin() || isguestuser()) {
            return $this->content;
        }
        $context = context_course::instance($course->id);
        $data = [
            'courseid' => (int)$course->id,
            'wwwroot' => (new moodle_url('/blocks/privateai'))->out(false),
            'teaches' => has_capability(gate::TEACH, $context),
            'practises' => has_capability(gate::PRACTISE, $context, null, false),
        ];
        if ($data['practises']) {
            $data['waiting'] = warmup::count_waiting($course, (int)$USER->id);
            $data['tickets'] = array_values(array_map(static fn(stdClass $ticket): array => [
                'id' => (int)$ticket->id,
                'title' => format_string($ticket->title, true, ['context' => $context, 'escape' => false]),
            ], tickets::waiting((int)$course->id, (int)$USER->id)));
        }
        if ($data['teaches'] || $data['practises']) {
            $this->content->text = $OUTPUT->render_from_template('block_privateai/block', $data);
        }
        return $this->content;
    }
}
