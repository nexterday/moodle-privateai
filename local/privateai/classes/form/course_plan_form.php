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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use local_privateai\local\course_plan;

/**
 * Syllabus for a new course plan.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_plan_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $mform->addElement('text', 'name', get_string('builder:name', $c), ['size' => 60,
            'maxlength' => course_plan::MAX['name']]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', get_string('required'), 'required');
        $mform->setDefault('name', $this->_customdata['name']);
        $mform->addElement('filemanager', 'files', get_string('builder:files', $c), null, course_plan::file_options());
        $mform->addHelpButton('files', 'builder:files', $c);
        $mform->addElement('textarea', 'syllabus', get_string('builder:syllabus', $c), ['rows' => 8, 'cols' => 60]);
        $mform->setType('syllabus', PARAM_RAW);
        $mform->addElement('textarea', 'wishes', get_string('builder:wishes', $c), ['rows' => 2, 'cols' => 60,
            'maxlength' => course_plan::MAX['wishes'], 'placeholder' => get_string('builder:wishes_example', $c)]);
        $mform->setType('wishes', PARAM_TEXT);
        $this->add_action_buttons(false, get_string('builder:start', $c));
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $draft = file_get_draft_area_info((int)$data['files']);
        if (trim($data['syllabus']) === '' && !$draft['filecount']) {
            $errors['syllabus'] = get_string('builder:nosyllabus', 'local_privateai');
        } else if (\core_text::strlen($data['syllabus']) > course_plan::MAX['syllabus']) {
            $errors['syllabus'] = get_string('maximumchars', '', course_plan::MAX['syllabus']);
        }
        return $errors;
    }
}
