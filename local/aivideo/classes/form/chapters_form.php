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

namespace local_aivideo\form;

use local_aivideo\local\captions;
use local_aivideo\local\chapters;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Lets a teacher correct chapters and release their questions. Custom data: chapters, see local\chapters::get().
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chapters_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_aivideo';
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        foreach ($this->_customdata['chapters'] as $position => $chapter) {
            $heading = get_string('chapters:heading', $c, ['time' => captions::short_time($chapter['start']),
                'title' => $chapter['title']]);
            $mform->addElement('header', "chapter$position", s($heading));
            $mform->setExpanded("chapter$position");

            $mform->addElement('text', "title[$position]", get_string('chapters:name', $c), ['size' => 60,
                'maxlength' => chapters::MAX_TITLE]);
            $mform->setType("title[$position]", PARAM_RAW_TRIMMED);
            $mform->setDefault("title[$position]", $chapter['title']);

            $mform->addElement('textarea', "question[$position]", get_string('chapters:question', $c), ['rows' => 2,
                'cols' => 60, 'maxlength' => chapters::MAX_QUESTION]);
            $mform->setType("question[$position]", PARAM_RAW_TRIMMED);
            $mform->setDefault("question[$position]", $chapter['question']);

            $mform->addElement('advcheckbox', "visible[$position]", '', get_string('chapters:visible', $c));
            $mform->setDefault("visible[$position]", (int)$chapter['visible']);
        }
        $mform->addGroup([
            $mform->createElement('submit', 'submitbutton', get_string('savechanges')),
            $mform->createElement('submit', 'showall', get_string('chapters:showall', $c)),
            $mform->createElement('cancel'),
        ], 'buttonar', '', [' '], false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * What the teacher entered, for chapters::save().
     *
     * @param \stdClass $data From get_data().
     * @return array[] Chapters by position.
     */
    public function chapters(\stdClass $data): array {
        $chapters = [];
        foreach (array_keys($this->_customdata['chapters']) as $position) {
            $chapters[$position] = ['title' => $data->title[$position], 'question' => $data->question[$position],
                'visible' => !empty($data->showall) || $data->visible[$position]];
        }
        return $chapters;
    }
}
