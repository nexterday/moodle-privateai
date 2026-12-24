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

namespace local_privateai\form;

use local_privateai\local\model_change;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Courses that try a new model before everybody gets it.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class trial_courses_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $mform->addElement('course', 'courses', get_string('change:courses', $c), ['multiple' => true]);
        $mform->addRule('courses', null, 'required');
        if ($this->_customdata['outside']) {
            $mform->addElement('advcheckbox', 'outside', get_string('change:outside', $c), get_string('change:outside_tick', $c));
        }
        $this->add_action_buttons(false, get_string($this->_customdata['running'] ? 'change:savecourses' : 'change:try', $c));
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (count((array)($data['courses'] ?? [])) > model_change::MAX_COURSES) {
            $errors['courses'] = get_string('error:changecourses', 'local_privateai', model_change::MAX_COURSES);
        }
        if ($this->_customdata['outside'] && empty($data['outside'])) {
            $errors['outside'] = get_string('error:changeoutside', 'local_privateai');
        }
        return $errors;
    }
}
