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
     * | Setup             | First step of the setup assistant                |
     * | Safety controls   | Pause, exam lockdown and grounded answers        |
     * | Model Manager     | Models on the AI server                          |
     * | X-ray             | Recent requests                                  |
     * | Model tests       | Demo course and test runs                        |
     *
     * @param string $page Page name.
     * @return moodle_url
     */
    protected function resolve_page_url(string $page): moodle_url {
        return match (strtolower($page)) {
            'settings studio' => new moodle_url('/local/privateai/settings_studio.php'),
            'settings category' => new moodle_url('/admin/category.php', ['category' => 'local_privateai']),
            'mission control' => new moodle_url('/local/privateai/missioncontrol.php'),
            'setup' => new moodle_url('/local/privateai/setup.php'),
            'safety controls' => new moodle_url('/local/privateai/breakers.php'),
            'model manager' => new moodle_url('/local/privateai/models.php'),
            'x-ray' => new moodle_url('/local/privateai/xray.php'),
            'model tests' => new moodle_url('/local/privateai/evaluation.php'),
            default => throw new Exception('Unknown page "' . $page . '"'),
        };
    }

    /**
     * Pages of a course for "I am on the "C1" "local_privateai > ..." page".
     *
     * | Page           | Identifier        | Description              |
     * | AI settings    | Course short name | AI settings of a course  |
     * | Test questions | Course short name | Test questions for AI    |
     *
     * @param string $type Page name.
     * @param string $identifier Course short name.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $courseid = $this->get_course_id($identifier);
        return match (strtolower($type)) {
            'ai settings' => new moodle_url(
                '/local/privateai/course_settings.php',
                ['contextid' => context_course::instance($courseid)->id]
            ),
            'test questions' => new moodle_url('/local/privateai/golden_questions.php', ['courseid' => $courseid]),
            default => throw new Exception('Unknown page "' . $type . '"'),
        };
    }

    /**
     * Answer every request to an AI server from the built-in stand-in, so no scenario needs a real model.
     *
     * @Given a stand-in AI server is running
     */
    public function a_stand_in_ai_server_is_running(): void {
        set_config('behatmock', 1, 'local_privateai');
    }

    /**
     * Switch Private AI on with the stand-in AI server.
     *
     * @Given Private AI is ready to use
     */
    public function private_ai_is_ready_to_use(): void {
        $this->a_stand_in_ai_server_is_running();
        $settings = ['chatmodel' => 'mock-chat', 'embedmodel' => 'mock-embed', 'embeddingdims' => 64,
            'endpoint' => 'http://127.0.0.1:11434', 'setupcomplete' => time(), 'enabled' => 1];
        foreach ($settings as $name => $value) {
            set_config($name, $value, 'local_privateai');
        }
    }

    /**
     * Read the material of a course into the search index.
     *
     * @Given /^Private AI has read the course "(?P<shortname>[^"]*)"$/
     * @param string $shortname Course short name.
     */
    public function private_ai_has_read_the_course(string $shortname): void {
        (new \local_privateai\indexer())->index_course(get_course($this->get_course_id($shortname)));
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
            new behat_component_named_selector('Safety control', [
                ".//section[contains(concat(' ', @class, ' '), ' local-privateai-breaker ')]"
                    . "[.//h3[contains(normalize-space(.), %locator%)]]",
            ]),
        ];
    }
}
