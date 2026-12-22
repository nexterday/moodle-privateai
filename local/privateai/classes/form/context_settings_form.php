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

use local_privateai\local\context_settings;

/**
 * AI settings of a course, activity, resource or block.
 *
 * Every value can be left on "Inherit", in which case the course (for activities) or the site default applies.
 * Groups the administrator did not open to teachers are shown read-only with their effective value.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class context_settings_form extends \moodleform {
    use explained_switch;

    /** @var string[] Group order. */
    public const GROUPS = ['general', 'features', 'persona', 'guardrails', 'availability', 'knowledge'];

    /**
     * Form definition. Custom data: context (\context), parent (array of inherited values).
     */
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        /** @var \context $context */
        $context = $this->_customdata['context'];
        $parent = $this->_customdata['parent'];
        $level = context_settings::level($context);
        $defs = context_settings::definitions();

        $mform->addElement('hidden', 'contextid', $context->id);
        $mform->setType('contextid', PARAM_INT);

        foreach (self::GROUPS as $group) {
            $keys = array_keys(array_filter($defs, fn($def) => $def[2] === $group && in_array($level, $def[3], true)));
            if (!$keys) {
                continue;
            }
            $mform->addElement('header', 'group_' . $group, get_string('group_' . $group, $c));
            $mform->setExpanded('group_' . $group, in_array($group, ['general', 'features'], true));
            $locked = !context_settings::group_overridable($group);
            if ($locked) {
                $mform->addElement(
                    'static',
                    'locked_' . $group,
                    '',
                    \html_writer::div(get_string('form:locked', $c), 'alert alert-info mb-0')
                );
            }
            foreach ($keys as $key) {
                $this->add_setting($key, $defs[$key], $parent[$key] ?? null, $locked);
            }
        }
        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Add one setting element.
     *
     * @param string $key Key.
     * @param array $def Definition.
     * @param mixed $inherited Inherited value.
     * @param bool $locked Whether teachers may change it.
     */
    private function add_setting(string $key, array $def, mixed $inherited, bool $locked): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $name = 's_' . $key;
        $label = get_string(str_starts_with($key, 'feature_') ? $key : 'cfg_' . $key, $c);
        $inheritlabel = get_string('inheritvalue', $c, self::describe($key, $def, $inherited));
        $help = str_starts_with($key, 'feature_') ? $key : 'cfg_' . $key;
        switch ($def[0]) {
            case 'bool':
                $select = $mform->createElement('select', $name, $label, ['' => $inheritlabel, '1' => get_string('on', $c),
                    '0' => get_string('off', $c)]);
                $name = $this->add_explained($select, $label, $key === 'useglobalknowledge' ? 'globalknowledge' : $help, $help);
                break;
            case 'choice':
                $options = ['' => $inheritlabel];
                foreach ($def[4] as $choice) {
                    if ($choice === '') {
                        continue;
                    }
                    $options[$choice] = self::choice_label($key, (string)$choice);
                }
                $mform->addElement('select', $name, $label, $options);
                break;
            case 'int':
                $mform->addElement('text', $name, $label, ['size' => 6, 'placeholder' => (string)$inherited]);
                $mform->setType($name, PARAM_RAW_TRIMMED);
                break;
            case 'date':
                $mform->addElement('date_time_selector', $name, $label, ['optional' => true]);
                break;
            case 'text':
                $mform->addElement('text', $name, $label, ['size' => 40, 'maxlength' => 100,
                    'placeholder' => (string)$inherited]);
                $mform->setType($name, PARAM_TEXT);
                break;
            default:
                $mform->addElement('textarea', $name, $label, ['rows' => 3, 'cols' => 60,
                    'placeholder' => shorten_text((string)$inherited, 200)]);
                $mform->setType($name, PARAM_TEXT);
        }
        if ($def[0] !== 'bool') {
            $mform->addHelpButton($name, $help, $c);
        }
        if ($locked) {
            $mform->freeze($name);
        }
        if ($key !== 'enabled') {
            $mform->hideIf($name, 's_enabled', 'eq', '0');
        }
    }

    /**
     * Human readable label of a choice.
     *
     * @param string $key Setting key.
     * @param string $choice Choice.
     * @return string
     */
    public static function choice_label(string $key, string $choice): string {
        if ($key === 'language') {
            if ($choice === '') {
                return get_string('lang_auto', 'local_privateai');
            }
            return get_string_manager()->get_list_of_translations(true)[$choice] ?? $choice;
        }
        return get_string('opt_' . $key . '_' . $choice, 'local_privateai');
    }

    /**
     * Short description of an inherited value.
     *
     * @param string $key Key.
     * @param array $def Definition.
     * @param mixed $value Value.
     * @return string
     */
    public static function describe(string $key, array $def, mixed $value): string {
        $c = 'local_privateai';
        return match ($def[0]) {
            'bool' => get_string(empty($value) ? 'off' : 'on', $c),
            'choice' => self::choice_label($key, (string)$value),
            'date' => $value ? userdate((int)$value, get_string('strftimedatetimeshort', 'langconfig')) : get_string('none'),
            'int' => (string)(int)$value,
            default => trim((string)$value) === '' ? get_string('none') : shorten_text((string)$value, 40),
        };
    }

    /**
     * Turn stored overrides into form defaults.
     *
     * @param array $overrides Stored overrides.
     * @return array
     */
    public static function to_form(array $overrides): array {
        $data = [];
        foreach ($overrides as $key => $value) {
            $data['s_' . $key] = is_int($value) && !in_array($key, ['availablefrom', 'availableuntil', 'dailylimit'], true)
                ? (string)$value : $value;
        }
        return $data;
    }

    /**
     * Turn submitted data into overrides (null = inherit).
     *
     * @param \stdClass $data Submitted data.
     * @param \context $context Context.
     * @return array
     */
    public static function to_overrides(\stdClass $data, \context $context): array {
        $level = context_settings::level($context);
        $values = [];
        foreach (context_settings::definitions() as $key => $def) {
            if (
                !in_array($level, $def[3], true) || !context_settings::group_overridable($def[2])
                    || !property_exists($data, 's_' . $key)
            ) {
                // Date selectors that are switched off are missing from the data: treat them as inherit.
                if ($def[0] === 'date' && in_array($level, $def[3], true) && context_settings::group_overridable($def[2])) {
                    $values[$key] = null;
                }
                continue;
            }
            $value = $data->{'s_' . $key};
            if ($def[0] === 'date') {
                $values[$key] = empty($value) ? null : (int)$value;
            } else {
                $values[$key] = (is_string($value) && trim($value) === '') ? null : $value;
            }
        }
        return $values;
    }

    /**
     * Validate numbers and the availability window.
     *
     * @param array $data Data.
     * @param array $files Files.
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $c = 'local_privateai';
        if (
            isset($data['s_dailylimit']) && $data['s_dailylimit'] !== ''
                && (!ctype_digit((string)$data['s_dailylimit']) || (int)$data['s_dailylimit'] > 10000)
        ) {
            $errors['s_dailylimit'] = get_string('form:invalidlimit', $c);
        }
        if (
            !empty($data['s_availablefrom']) && !empty($data['s_availableuntil'])
                && $data['s_availableuntil'] <= $data['s_availablefrom']
        ) {
            $errors['s_availableuntil'] = get_string('form:invalidwindow', $c);
        }
        foreach (['blockedtopics', 'suggestions'] as $key) {
            if (!empty($data['s_' . $key]) && count(preg_split('/\R/', trim($data['s_' . $key]))) > 50) {
                $errors['s_' . $key] = get_string('form:toomanylines', $c, 50);
            }
        }
        return $errors;
    }
}
