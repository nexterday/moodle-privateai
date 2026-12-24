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

/**
 * Settings form of the simulation activity.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

use mod_aisimulator\local\criteria;
use mod_aisimulator\local\simulation;
use mod_aisimulator\local\template;

/**
 * Settings form. A template fills in the texts, so a teacher starts from something that works.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_aisimulator_mod_form extends moodleform_mod {
    /** @var string Component of the strings. */
    private const C = 'mod_aisimulator';

    /** @var int[] Choices for the number of times something is said or written, 0 for no rule. */
    private const ENTRIES = [0, 1, 2, 3, 4, 5, 6, 8, 10, 15, 20, 30, 40, 60];

    #[\Override]
    public function definition() {
        $mform = $this->_form;
        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => 64, 'maxlength' => 255]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $this->standard_intro_elements();
        $this->define_scene();
        $this->define_criteria();
        $this->define_availability();
        $this->standard_grading_coursemodule_elements();
        $this->define_grading();
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * What happens in the simulation.
     */
    private function define_scene(): void {
        global $PAGE;
        $mform = $this->_form;
        $mform->addElement('header', 'scenehdr', get_string('form:scene', self::C));
        $mform->setExpanded('scenehdr');
        $mform->addElement('select', 'template', get_string('form:template', self::C), template::names());
        $mform->addHelpButton('template', 'form:template', self::C);
        $templates = [];
        foreach (array_keys(template::names()) as $key) {
            $templates[$key] = template::get($key);
        }
        $json = json_encode($templates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
        $mform->addElement('html', '<script type="application/json" data-region="asim-templates">' . $json . '</script>');
        $mform->addElement('static', 'templateabout', '', html_writer::div(
            s($templates['examiner']['about']),
            'text-body-secondary',
            ['data-region' => 'asim-about', 'role' => 'status']
        ));
        $PAGE->requires->js_call_amd('mod_aisimulator/template_picker', 'init');

        foreach (['role', 'situation', 'goals', 'briefing'] as $name) {
            $mform->addElement('textarea', $name, get_string("form:$name", self::C), ['rows' => 4, 'cols' => 70,
                'maxlength' => simulation::MAX[$name]]);
            $mform->setType($name, PARAM_TEXT);
            $mform->addHelpButton($name, "form:$name", self::C);
        }
        $mform->addRule('role', null, 'required', null, 'client');

        $mform->addElement('select', 'maxturns', get_string('form:maxturns', self::C), array_combine(
            simulation::TURNS,
            simulation::TURNS
        ));
        $mform->addHelpButton('maxturns', 'form:maxturns', self::C);
        foreach (['usecourse', 'allowvoice'] as $name) {
            $mform->addElement('selectyesno', $name, get_string("form:$name", self::C));
            $mform->addHelpButton($name, "form:$name", self::C);
        }
        $mform->hideIf('allowvoice', 'template', 'eq', template::LOGBOOK);

        $languages = array_filter(
            get_string_manager()->get_list_of_languages(),
            static fn(string|int $code): bool => strlen((string)$code) === 2,
            ARRAY_FILTER_USE_KEY
        );
        $mform->addElement(
            'select',
            'language',
            get_string('form:language', self::C),
            ['' => get_string('form:language_any', self::C)] + $languages
        );
        $mform->addHelpButton('language', 'form:language', self::C);
        $mform->setAdvanced('language');
        $mform->addElement('select', 'level', get_string('form:level', self::C), ['' => get_string('form:level_any', self::C)]
            + array_combine(simulation::LEVELS, simulation::LEVELS));
        $mform->addHelpButton('level', 'form:level', self::C);
        $mform->setAdvanced('level');
    }

    /**
     * What is assessed.
     */
    private function define_criteria(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'criteriahdr', get_string('form:criteria', self::C));
        $mform->setExpanded('criteriahdr');
        $mform->addElement('static', 'criteriaabout', '', get_string('form:criteria_about', self::C));
        $fields = [
            $mform->createElement('text', 'critname', get_string('form:critname', self::C), ['size' => 50,
                'maxlength' => criteria::MAX_TITLE]),
            $mform->createElement('textarea', 'critabout', get_string('form:critabout', self::C), ['rows' => 2, 'cols' => 70,
                'maxlength' => criteria::MAX_DESCRIPTION]),
            $mform->createElement('text', 'critpoints', get_string('form:critpoints', self::C), ['size' => 4]),
        ];
        $options = ['critname' => ['type' => PARAM_TEXT], 'critabout' => ['type' => PARAM_TEXT],
            'critpoints' => ['type' => PARAM_INT, 'default' => 10]];
        $stored = (array)json_decode((string)($this->current->criteria ?? ''), true);
        $this->repeat_elements(
            $fields,
            max(4, count($stored)),
            $options,
            'critcount',
            'critadd',
            2,
            get_string('form:critadd', self::C),
            true
        );
    }

    /**
     * When and how often learners take part.
     */
    private function define_availability(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'availabilityhdr', get_string('availability'));
        foreach (['timeopen', 'timeclose'] as $name) {
            $mform->addElement('date_time_selector', $name, get_string("form:$name", self::C), ['optional' => true]);
        }
        $mform->addHelpButton('timeclose', 'form:timeclose', self::C);
        $numbers = [1, 2, 3, 4, 5, 6, 8, 10];
        $mform->addElement(
            'select',
            'maxattempts',
            get_string('form:maxattempts', self::C),
            [0 => get_string('unlimited')] + array_combine($numbers, $numbers)
        );
        $mform->hideIf('maxattempts', 'template', 'eq', template::LOGBOOK);
    }

    /**
     * How results reach learners and the gradebook.
     */
    private function define_grading(): void {
        $mform = $this->_form;
        $mform->addElement('select', 'autorelease', get_string('form:autorelease', self::C), [
            0 => get_string('form:autorelease_teacher', self::C), 1 => get_string('form:autorelease_auto', self::C)]);
        $mform->addHelpButton('autorelease', 'form:autorelease', self::C);
        $mform->addElement('select', 'grademethod', get_string('form:grademethod', self::C), [
            simulation::HIGHEST => get_string('form:grademethod_highest', self::C),
            simulation::LATEST => get_string('form:grademethod_latest', self::C)]);
        $mform->hideIf('grademethod', 'template', 'eq', template::LOGBOOK);
        foreach (['autorelease', 'grademethod'] as $name) {
            $mform->hideIf($name, 'grade[modgrade_type]', 'eq', 'none');
        }
    }

    #[\Override]
    public function data_preprocessing(&$defaultvalues) {
        parent::data_preprocessing($defaultvalues);
        if (empty($this->current->instance)) {
            $template = template::get('examiner');
            $defaultvalues += ['template' => 'examiner', 'allowvoice' => 1]
                + array_intersect_key($template, array_flip([...template::TEXTS, 'maxturns', 'usecourse']));
            $list = $template['criteria'];
        } else {
            $list = criteria::clean((array)json_decode((string)$defaultvalues['criteria'], true));
        }
        foreach ($list as $i => $criterion) {
            $defaultvalues["critname[$i]"] = $criterion['title'];
            $defaultvalues["critabout[$i]"] = $criterion['description'];
            $defaultvalues["critpoints[$i]"] = $criterion['points'];
        }
        // Another plugin may have chosen a number that is not in the list.
        $turns = (int)($defaultvalues['maxturns'] ?? 0);
        if ($turns && !in_array($turns, simulation::TURNS, true)) {
            $this->_form->getElement('maxturns')->addOption($turns, $turns);
        }
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim($data['role']) === '') {
            $errors['role'] = get_string('required');
        }
        if ($data['timeopen'] && $data['timeclose'] && $data['timeclose'] <= $data['timeopen']) {
            $errors['timeclose'] = get_string('error:dates', self::C);
        }
        $errors += self::check_criteria($data);
        $entries = 'completionentries' . $this->get_suffix();
        if (!empty($data[$entries]) && $data['template'] === template::LOGBOOK && $data[$entries] > $data['maxturns']) {
            $errors[$entries] = get_string('error:entries', self::C);
        }
        return $errors;
    }

    /**
     * Check the criteria.
     *
     * @param array $data Data of the form.
     * @return string[] Errors by field.
     */
    private static function check_criteria(array $data): array {
        $errors = [];
        $names = array_filter($data['critname'] ?? [], static fn(string $name): bool => trim($name) !== '');
        if (!$names) {
            $errors['critname[0]'] = get_string('error:nocriteria', self::C);
        } else if (count($names) > criteria::MAX) {
            $errors['critname[0]'] = get_string('error:manycriteria', self::C, criteria::MAX);
        }
        foreach (array_keys($names) as $i) {
            if ($data['critpoints'][$i] < 1 || $data['critpoints'][$i] > criteria::MAX_POINTS) {
                $errors["critpoints[$i]"] = get_string('error:points', self::C, criteria::MAX_POINTS);
            }
        }
        return $errors;
    }

    #[\Override]
    public function add_completion_rules() {
        $mform = $this->_form;
        $finish = 'completionfinish' . $this->get_suffix();
        $entries = 'completionentries' . $this->get_suffix();
        $mform->addElement('advcheckbox', $finish, '', get_string('completion:finish', self::C));
        $choices = array_combine(self::ENTRIES, self::ENTRIES);
        $choices[0] = get_string('completion:entries_none', self::C);
        $mform->addElement('select', $entries, get_string('completion:entries', self::C), $choices);
        return [$finish, $entries];
    }

    #[\Override]
    public function completion_rule_enabled($data) {
        return !empty($data['completionfinish' . $this->get_suffix()]) || !empty($data['completionentries' . $this->get_suffix()]);
    }

    #[\Override]
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        if (!empty($data->completionunlocked)) {
            $suffix = $this->get_suffix();
            $isautomatic = ($data->{'completion' . $suffix} ?? 0) == COMPLETION_TRACKING_AUTOMATIC;
            foreach (['completionfinish', 'completionentries'] as $rule) {
                $data->{$rule . $suffix} = $isautomatic ? (int)($data->{$rule . $suffix} ?? 0) : 0;
            }
        }
    }
}
