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

namespace local_paperexams\form;

use local_paperexams\local\exam;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Upload of scans.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $c = exam::COMPONENT;
        $form = $this->_form;
        ['reading' => $reading, 'outside' => $outside, 'types' => $types] = $this->_customdata;
        $form->addElement('filemanager', 'scans', get_string('upload:scans', $c), null, ['subdirs' => 0, 'maxfiles' => 50,
            'accepted_types' => $types]);
        $form->addRule('scans', null, 'required');
        if ($reading) {
            $form->addElement('advcheckbox', 'reading', '', get_string('upload:reading', $c));
            $form->setDefault('reading', $outside ? 0 : 1);
            if ($outside) {
                $form->addElement('advcheckbox', 'allowed', '', get_string('upload:allowed', $c));
                $form->hideIf('allowed', 'reading');
            }
        }
        $this->add_action_buttons(true, get_string('upload', $c));
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!empty($data['reading']) && $this->_customdata['outside'] && empty($data['allowed'])) {
            $errors['allowed'] = get_string('upload:confirm', exam::COMPONENT);
        }
        return $errors;
    }
}
