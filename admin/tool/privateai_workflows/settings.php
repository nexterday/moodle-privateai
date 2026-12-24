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
 * Settings of the workflow recipes.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('tool_privateai_workflows', new lang_string('pluginname', 'tool_privateai_workflows'));
    $settings->add(new admin_setting_configcheckbox(
        'tool_privateai_workflows/paused',
        new lang_string('paused', 'tool_privateai_workflows'),
        new lang_string('paused_desc', 'tool_privateai_workflows'),
        0
    ));
    $choices = [];
    foreach (\tool_privateai_workflows\local\recipe::KEYS as $key) {
        $choices[$key] = new lang_string('recipe:' . $key, 'tool_privateai_workflows');
    }
    $settings->add(new admin_setting_configmulticheckbox(
        'tool_privateai_workflows/allowed',
        new lang_string('allowed', 'tool_privateai_workflows'),
        new lang_string('allowed_desc', 'tool_privateai_workflows'),
        array_fill_keys(array_keys($choices), 1),
        $choices
    ));
    $settings->add(new admin_setting_configtext(
        'tool_privateai_workflows/keepdays',
        new lang_string('keepdays', 'tool_privateai_workflows'),
        new lang_string('keepdays_desc', 'tool_privateai_workflows'),
        180,
        PARAM_INT
    ));
    $ADMIN->add('tools', $settings);
}
