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

use local_aivideo\local\storyboard;
use local_aivideo\local\video_projects;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * The wizard "Make a video" in three steps. It is one form, so nothing is lost on the way back and forth; without JavaScript all
 * steps are below each other. Custom data: context (course) and userid.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class video_form extends \moodleform {
    /** @var string[] Steps in their order. */
    public const STEPS = ['topic', 'material', 'style'];

    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_aivideo';
        $mform->addElement('hidden', 'courseid');
        $mform->setType('courseid', PARAM_INT);

        $this->begin('topic');
        $mform->addElement('textarea', 'prompt', get_string('video:prompt', $c), ['rows' => 5, 'cols' => 60,
            'maxlength' => video_projects::MAX_PROMPT, 'placeholder' => get_string('video:prompt_example', $c)]);
        $mform->setType('prompt', PARAM_RAW_TRIMMED);
        $mform->addRule('prompt', get_string('error:noprompt', $c), 'required');
        $mform->addElement('text', 'audience', get_string('video:audience', $c), ['size' => 60,
            'maxlength' => video_projects::MAX_AUDIENCE, 'placeholder' => get_string('video:audience_example', $c)]);
        $mform->setType('audience', PARAM_RAW_TRIMMED);
        $mform->addElement('text', 'title', get_string('video:name', $c), ['size' => 60, 'maxlength' => storyboard::MAX_TITLE]);
        $mform->setType('title', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('title', 'video:name', $c);
        $this->end();

        $this->begin('material');
        $mform->addElement(
            'autocomplete',
            'cmids',
            get_string('video:activities', $c),
            video_projects::activities($this->_customdata['context'], $this->_customdata['userid']),
            ['multiple' => true, 'noselectionstring' => get_string('video:noactivities', $c)]
        );
        $mform->addHelpButton('cmids', 'video:activities', $c);
        $mform->addElement('filemanager', 'files', get_string('video:files', $c), null, video_projects::file_options());
        $mform->addHelpButton('files', 'video:files', $c);
        $mform->addElement('textarea', 'urls', get_string('video:urls', $c), ['rows' => 3, 'cols' => 60,
            'placeholder' => 'https://']);
        $mform->setType('urls', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('urls', 'video:urls', $c);
        $this->end();

        $this->begin('style');
        $styles = [];
        foreach (video_projects::STYLES as $style) {
            $styles[] = $mform->createElement('radio', 'style', '', get_string('video:style_' . $style, $c), $style);
        }
        $mform->addGroup($styles, 'styles', get_string('video:style', $c), '<br>', false);
        $mform->setDefault('style', video_projects::STYLES[0]);
        $minutes = [];
        foreach (video_projects::MINUTES as $count) {
            $minutes[$count] = get_string($count === 1 ? 'video:minute' : 'video:minutes', $c, $count);
        }
        $mform->addElement('select', 'minutes', get_string('video:length', $c), $minutes);
        $mform->setDefault('minutes', 3);
        $types = [];
        foreach (video_projects::types() as $type) {
            $types[$type] = get_string('video:type_' . $type, $c);
        }
        $mform->addElement('select', 'videotype', get_string('video:type', $c), $types);
        $languages = array_filter(
            get_string_manager()->get_list_of_languages(),
            static fn(string|int $code): bool => strlen((string)$code) === 2,
            ARRAY_FILTER_USE_KEY
        );
        $mform->addElement('select', 'language', get_string('video:language', $c), $languages);
        $this->end();

        $this->add_action_buttons(true, get_string('video:start', $c));
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $limits = video_projects::MAX_SOURCES;
        if (count((array)($data['cmids'] ?? [])) > $limits['cmids']) {
            $errors['cmids'] = get_string('error:toomany', 'local_aivideo', $limits['cmids']);
        }
        $urls = video_projects::urls((string)$data['urls']);
        if (count($urls) > $limits['urls']) {
            $errors['urls'] = get_string('error:toomany', 'local_aivideo', $limits['urls']);
        }
        foreach ($urls as $url) {
            if (!preg_match('~^https?://[^\s/]~i', $url) || clean_param($url, PARAM_URL) === '') {
                $errors['urls'] = get_string('error:url', 'local_aivideo', $url);
            }
        }
        return $errors;
    }

    /**
     * Begin a step.
     *
     * @param string $step Step.
     */
    private function begin(string $step): void {
        $number = array_search($step, self::STEPS, true) + 1;
        $title = get_string('video:step_' . $step, 'local_aivideo');
        $attributes = ['data-step' => $step, 'aria-labelledby' => "lav-$step"];
        $this->_form->addElement('html', \html_writer::start_tag('section', $attributes)
            . \html_writer::tag('h3', "$number. " . s($title), ['id' => "lav-$step", 'tabindex' => '-1', 'class' => 'h5'])
            . \html_writer::tag('p', get_string("video:step_{$step}_about", 'local_aivideo'), ['class' => 'text-body-secondary']));
    }

    /**
     * End a step.
     */
    private function end(): void {
        $this->_form->addElement('html', \html_writer::end_tag('section'));
    }
}
