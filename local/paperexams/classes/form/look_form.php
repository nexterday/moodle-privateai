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
 * Points of a second look.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class look_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $c = exam::COMPONENT;
        $form = $this->_form;
        foreach (['points', 'maxpoints'] as $name) {
            $form->addElement('float', $name, get_string("review:$name", $c), ['size' => 6]);
            $form->addRule($name, null, 'required');
        }
        $this->add_action_buttons(false, get_string('review:look', $c));
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if ($data['points'] < 0 || $data['maxpoints'] <= 0 || $data['maxpoints'] > 9999 || $data['points'] > $data['maxpoints']) {
            $errors['points'] = get_string('review:points_wrong', exam::COMPONENT);
        }
        return $errors;
    }
}
