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

namespace local_privateai\local;

/**
 * Values of admin settings, whatever their type: read from form data, compared, checked and put into words.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class setting_value {
    /**
     * Form data of one setting, in the shape its write_setting() expects.
     *
     * @param \admin_setting $setting Setting.
     * @param string $encoded URL encoded fields.
     * @return mixed String or array; null when the fields of the setting are missing.
     */
    public static function decode(\admin_setting $setting, string $encoded): mixed {
        parse_str($encoded, $fields);
        return $fields[$setting->get_full_name()] ?? null;
    }

    /**
     * One comparable string for a value, whether it was stored, submitted or is the default.
     *
     * @param \admin_setting $setting Setting.
     * @param mixed $value Value.
     * @return string
     */
    public static function canonical(\admin_setting $setting, mixed $value): string {
        if ($setting instanceof \admin_setting_configmulticheckbox) {
            $setting->load_choices();
            $on = array_filter(is_array($value) ? $value : []);
            return implode(',', array_keys(array_intersect_key($setting->choices, $on)));
        }
        if ($setting instanceof \admin_setting_configduration) {
            return (string)(is_array($value) ? (int)($value['v'] ?? 0) * (int)($value['u'] ?? 0) : (int)$value);
        }
        return self::canonical_text($setting, is_array($value) ? '' : (string)$value);
    }

    /**
     * One comparable string for a value that is a single text.
     *
     * @param \admin_setting $setting Setting.
     * @param string $value Value.
     * @return string
     */
    private static function canonical_text(\admin_setting $setting, string $value): string {
        if ($setting instanceof \admin_setting_configcheckbox) {
            return $value === (string)$setting->yes ? '1' : '0';
        }
        if ($setting instanceof \admin_setting_configtext && $setting->paramtype === PARAM_INT && $value === '') {
            return '0';
        }
        return str_replace("\r\n", "\n", $value);
    }

    /**
     * A value in words. Passwords are never shown.
     *
     * @param \admin_setting $setting Setting.
     * @param string $value Value of canonical().
     * @return string
     */
    public static function display(\admin_setting $setting, string $value): string {
        $c = 'local_privateai';
        if ($setting instanceof \admin_setting_configcheckbox) {
            return get_string($value === '1' ? 'on' : 'off', $c);
        }
        if ($setting instanceof \admin_setting_configduration) {
            return format_time((int)$value);
        }
        if ($setting instanceof \admin_setting_configmulticheckbox) {
            $labels = array_intersect_key($setting->choices, array_flip(explode(',', $value)));
            return $labels ? implode(', ', array_map('strval', $labels)) : get_string('none');
        }
        if ($setting instanceof \admin_setting_configselect) {
            $setting->load_choices();
            return (string)($setting->choices[$value] ?? $value);
        }
        if ($value === '') {
            return get_string('studio:empty', $c);
        }
        return $setting instanceof \admin_setting_configpasswordunmask ? get_string('studio:secret', $c) : $value;
    }

    /**
     * Why a value cannot be saved.
     *
     * @param \admin_setting $setting Setting.
     * @param mixed $data Submitted data.
     * @param string $value Value of canonical().
     * @return string Empty when it can.
     */
    public static function problem(\admin_setting $setting, mixed $data, string $value): string {
        global $CFG;
        if (
            $data === null || $setting->is_readonly()
                || ($setting instanceof \admin_setting_configexecutable && !empty($CFG->preventexecpath))
        ) {
            return get_string('studio:locked', 'local_privateai');
        }
        if ($setting instanceof \admin_setting_configselect) {
            return array_key_exists($value, $setting->choices) ? '' : get_string('validateerror', 'admin');
        }
        if ($setting instanceof \admin_setting_configtext) {
            $valid = is_array($data) ? get_string('validateerror', 'admin') : $setting->validate($value);
            return $valid === true ? '' : (string)$valid;
        }
        return '';
    }
}
