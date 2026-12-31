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
     * | Connections       | AI servers, knowledge sources and workers        |
     * | Model Manager     | Models on the AI server                          |
     * | X-ray             | Recent requests                                  |
     * | Model tests       | Demo course and test runs                        |
     * | Model change      | Steps of a model change                          |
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
            'connections' => new moodle_url('/local/privateai/connections.php'),
            'model manager' => new moodle_url('/local/privateai/models.php'),
            'x-ray' => new moodle_url('/local/privateai/xray.php'),
            'model change' => new moodle_url('/local/privateai/modelchange.php'),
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
     * | Questions to the teacher | Course short name | Questions and answers |
     * | Improve answers | Course short name | Weak answers and changes |
     * | Research papers | Course short name | Papers from libraries   |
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
            'course builder' => new moodle_url('/local/privateai/coursebuilder.php', ['courseid' => $courseid]),
            'questions to the teacher' => new moodle_url('/local/privateai/questions.php', ['courseid' => $courseid]),
            'improve answers' => new moodle_url('/local/privateai/improve.php', ['courseid' => $courseid]),
            'research papers' => new moodle_url('/local/privateai/library.php', ['courseid' => $courseid]),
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
     * Let the stand-in AI server think before each answer.
     *
     * @Given the AI server needs :seconds seconds to answer
     * @param string $seconds Seconds.
     */
    public function the_ai_server_needs_seconds(string $seconds): void {
        set_config('behatdelay', (int)$seconds, 'local_privateai');
    }

    /**
     * Switch the stand-in AI server off or on again, as in an outage.
     *
     * @Given /^the AI server is (?P<state>off|on again)$/
     * @param string $state off or on again.
     */
    public function the_ai_server_is(string $state): void {
        set_config('behatoutage', (int)($state === 'off'), 'local_privateai');
    }

    /**
     * Press Enter twice in the field for a question, faster than the page can answer.
     *
     * @When I press Enter twice in the question field
     */
    public function i_press_enter_twice(): void {
        $this->execute_script("[1, 2].forEach(() => document.querySelector('[data-region=input]').dispatchEvent(
            new KeyboardEvent('keydown', {key: 'Enter', bubbles: true, cancelable: true})));");
    }

    /**
     * Try the pages of a course by their address, as the person who is logged in.
     *
     * The pages are asked for in the background, because Behat takes every error page of Moodle for a fault. A page counts as
     * open when Moodle shows it, and as closed when Moodle shows an error or leads elsewhere.
     *
     * @Then /^these pages of the course "(?P<shortname>[^"]*)" are (?P<state>open|closed):$/
     * @param string $shortname Course short name.
     * @param string $state open or closed.
     * @param \Behat\Gherkin\Node\TableNode $table One address in each row, from the folder of Moodle.
     */
    public function these_pages_are(string $shortname, string $state, \Behat\Gherkin\Node\TableNode $table): void {
        $this->require_javascript();
        $id = $this->get_course_id($shortname);
        $wrong = [];
        foreach ($table->getRows() as [$page]) {
            $url = str_contains($page, 'course_settings')
                ? new moodle_url($page, ['contextid' => context_course::instance($id)->id])
                : new moodle_url($page, ['courseid' => $id]);
            $address = json_encode($url->out(false));
            $isopen = $this->evaluate_script("return (function() {
                const request = new XMLHttpRequest();
                request.open('GET', {$address}, false);
                request.send();
                const same = new URL(request.responseURL).pathname === new URL({$address}).pathname;
                return same && request.status === 200 && !request.responseText.includes('data-rel=\"fatalerror\"');
            })();");
            if ($isopen !== ($state === 'open')) {
                $wrong[] = $page;
            }
        }
        if ($wrong) {
            throw new \Behat\Mink\Exception\ExpectationException("Not $state: " . implode(', ', $wrong), $this->getSession());
        }
    }

    /**
     * End the session of a person, as after a long break or when signing out in another tab.
     *
     * @Given the session of :username has ended
     * @param string $username Username.
     */
    public function the_session_has_ended(string $username): void {
        global $DB;
        $DB->delete_records('sessions', ['userid' => $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST)]);
    }

    /**
     * Let the stand-in AI server have one more model.
     *
     * @Given the AI server also has the model :model
     * @param string $model Model.
     */
    public function the_ai_server_also_has_the_model(string $model): void {
        set_config('behatmodels', 'mock-chat,' . $model, 'local_privateai');
    }

    /**
     * Choose "Stop" as soon as it is offered. Behat itself waits for running requests, so it cannot do that without streaming.
     *
     * @Given I will stop the answer as soon as I can
     */
    public function i_will_stop_the_answer(): void {
        $this->execute_script("new MutationObserver((changes, observer) => {
            const button = document.querySelector('.local-privateai-slow [data-action=stop]');
            if (button) {
                observer.disconnect();
                button.click();
            }
        }).observe(document.body, {childList: true, subtree: true});");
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
     * Connect the stand-in for the Private AI Engine.
     *
     * @Given a Private AI Engine is connected
     */
    public function a_private_ai_engine_is_connected(): void {
        $this->a_stand_in_ai_server_is_running();
        testing_util::get_data_generator()->get_plugin_generator('local_privateai')->create_engine_connection();
    }

    /**
     * Take all engines away.
     *
     * @Given the Private AI Engine is not connected
     */
    public function the_engine_is_not_connected(): void {
        foreach (\local_privateai\local\connections::get_all(\local_privateai\local\engine::KIND) as $connection) {
            \local_privateai\local\connections::delete($connection->id);
        }
        \local_privateai\local\engine::reset();
    }

    /**
     * Connect a stand-in engine with a task that ends with a fixed result.
     *
     * @Given /^the Private AI Engine answers the task "(?P<task>[^"]*)" with:$/
     * @param string $task Name of the task.
     * @param \Behat\Gherkin\Node\PyStringNode $result Result as JSON.
     */
    public function the_engine_answers_the_task_with(string $task, \Behat\Gherkin\Node\PyStringNode $result): void {
        $results = json_decode((string)get_config('local_privateai', 'behatengine'), true) ?: [];
        $results[$task] = json_decode($result->getRaw(), true, 512, JSON_THROW_ON_ERROR);
        set_config('behatengine', json_encode($results), 'local_privateai');
        // One engine that knows all tasks, not one for each of them.
        $this->the_engine_is_not_connected();
        $this->a_private_ai_engine_is_connected();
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
