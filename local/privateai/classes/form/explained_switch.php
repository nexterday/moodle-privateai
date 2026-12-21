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

/**
 * Adds on/off settings to a form together with what they do, why to use them and what they cost the server.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait explained_switch {
    /**
     * Add a switch with its three lines.
     *
     * @param \HTML_QuickForm_element $element Checkbox or select element, not yet added to the form.
     * @param string $label Label.
     * @param string $key Base of the language strings with the endings _what, _why and _impact.
     * @param string $help Help string, empty for none.
     * @return string Name of the group, for hideIf() and freeze().
     */
    protected function add_explained(\HTML_QuickForm_element $element, string $label, string $key, string $help = ''): string {
        global $OUTPUT;
        $mform = $this->_form;
        $c = 'local_privateai';
        $name = $element->getName();
        $about = $OUTPUT->render_from_template('local_privateai/toggle_about', [
            'id' => 'lpai-' . $name,
            'what' => get_string($key . '_what', $c),
            'why' => get_string($key . '_why', $c),
            'impact' => get_string($key . '_impact', $c),
        ]);
        $element->updateAttributes(['aria-describedby' => 'lpai-' . $name . '-about']);
        $mform->addGroup(
            [$element, $mform->createElement('static', $name . '_about', '', \html_writer::div($about, 'local-privateai w-100'))],
            $name . '_group',
            $label,
            '',
            false
        );
        if ($help !== '') {
            $mform->addHelpButton($name . '_group', $help, $c);
        }
        return $name . '_group';
    }
}
