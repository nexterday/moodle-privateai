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

use local_privateai\local\course_plan;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * What the text of a page should be written from. Custom data: points.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_material_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $mform->addElement('filemanager', 'files', get_string('fill:files', $c), null, course_plan::file_options());
        $mform->addHelpButton('files', 'fill:files', $c);
        $mform->addElement('textarea', 'material', get_string('fill:material', $c), ['rows' => 6, 'cols' => 60]);
        $mform->setType('material', PARAM_RAW);
        $mform->addElement('textarea', 'points', get_string('fill:points', $c), ['rows' => 5, 'cols' => 60]);
        $mform->setType('points', PARAM_TEXT);
        $mform->addHelpButton('points', 'fill:points', $c);
        $mform->setDefault('points', implode("\n", $this->_customdata['points']));
        $this->add_action_buttons(true, get_string('fill:start', $c));
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (trim($data['material']) === '' && !file_get_draft_area_info((int)$data['files'])['filecount']) {
            $errors['material'] = get_string('fill:nomaterial', 'local_privateai');
        }
        return $errors;
    }
}
