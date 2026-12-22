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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Steps for local_privateai.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_privateai extends behat_base {
    /**
     * Pages for "I am on the ... page".
     *
     * | Page              | Description                                      |
     * | Settings Studio   | All settings in sections                         |
     * | Settings category | The core page that leads to the Settings Studio  |
     * | Mission Control   | Home of the admin pages                          |
     *
     * @param string $page Page name.
     * @return moodle_url
     */
    protected function resolve_page_url(string $page): moodle_url {
        return match (strtolower($page)) {
            'settings studio' => new moodle_url('/local/privateai/settings_studio.php'),
            'settings category' => new moodle_url('/admin/category.php', ['category' => 'local_privateai']),
            'mission control' => new moodle_url('/local/privateai/missioncontrol.php'),
            default => throw new Exception('Unknown page "' . $page . '"'),
        };
    }

    /**
     * Named selectors of the plugin.
     *
     * @return behat_component_named_selector[]
     */
    public static function get_partial_named_selectors(): array {
        return [
            new behat_component_named_selector('Section', [
                ".//*[@role='tab'][@data-section][contains(normalize-space(.), %locator%)]",
            ]),
        ];
    }
}
