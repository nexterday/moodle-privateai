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

namespace tool_privateai_workflows\form;

use tool_privateai_workflows\local\recipe;

/**
 * Shows a draft that a teacher can change, and then posts, sends or throws it away.
 *
 * Custom data: recipe (key), draft (HTML).
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = recipe::COMPONENT;
        $key = $this->_customdata['recipe'];
        $mform->addElement('editor', 'draft', get_string('draft:' . $key, $c), ['rows' => 14], ['maxfiles' => 0]);
        $mform->setType('draft', PARAM_RAW);
        $mform->setDefault('draft', ['text' => $this->_customdata['draft'], 'format' => FORMAT_HTML]);
        $mform->addElement('advcheckbox', 'note', get_string('note', $c), get_string('note:add', $c));
        $mform->setDefault('note', 1);
        $mform->addHelpButton('note', 'note', $c);
        $mform->addGroup([
            $mform->createElement('submit', 'submitbutton', get_string('release:' . $key, $c)),
            $mform->createElement('submit', 'dismissbutton', get_string('dismiss', $c), null, null, [
                'customclassoverride' => 'btn-outline-danger']),
            $mform->createElement('cancel'),
        ], 'buttons', '', ' ', false);
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (empty($data['dismissbutton']) && html_is_blank($data['draft']['text'])) {
            $errors['draft'] = get_string('error:empty', recipe::COMPONENT);
        }
        return $errors;
    }
}
