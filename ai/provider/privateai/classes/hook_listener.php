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

namespace aiprovider_privateai;

use core_ai\hook\after_ai_provider_form_hook;

/**
 * Adds an explanation to the provider instance form. The provider has no own connection settings.
 *
 * @package    aiprovider_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_listener {
    /**
     * Provider instance form.
     *
     * @param after_ai_provider_form_hook $hook Hook.
     */
    public static function set_form_definition_for_aiprovider_privateai(after_ai_provider_form_hook $hook): void {
        if ($hook->plugin !== 'aiprovider_privateai') {
            return;
        }
        $status = \local_privateai\api::is_available()
            ? get_string('statusready', 'aiprovider_privateai')
            : get_string('statusoff', 'aiprovider_privateai', (new \moodle_url('/local/privateai/setup.php'))->out(false));
        $hook->mform->addElement(
            'static',
            'privateaiinfo',
            get_string('pluginname', 'aiprovider_privateai'),
            get_string('instanceinfo', 'aiprovider_privateai') . '<br>' . $status
        );
    }
}
