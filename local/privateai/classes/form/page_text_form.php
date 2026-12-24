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

/**
 * The draft of a page, before it is saved. Custom data: options of the editor.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_text_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $mform->addElement('hidden', 'before');
        $mform->setType('before', PARAM_ALPHANUM);
        $mform->addElement('editor', 'text', get_string('fill:text', $c), ['rows' => 20], $this->_customdata['options']);
        $mform->setType('text', PARAM_RAW);
        $mform->addRule('text', get_string('required'), 'required');
        $mform->addElement('advcheckbox', 'label', '', get_string('fill:label', $c));
        $mform->setDefault('label', 1);
        $this->add_action_buttons(true, get_string('fill:save', $c));
    }
}
