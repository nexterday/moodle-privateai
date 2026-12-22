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

namespace local_privateai;

use local_privateai\local\mission_control;
use local_privateai\local\setting_value;
use local_privateai\local\settings_catalogue;
use local_privateai\local\settings_studio;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(setting_value::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(settings_catalogue::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(settings_studio::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(hook_callbacks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\settings_save::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\settings_review::class)]
/**
 * Settings Studio: a complete catalogue, reviewed saving and nothing missed after an update.
 *
 * @covers     \local_privateai\local\setting_value
 * @covers     \local_privateai\local\settings_catalogue
 * @covers     \local_privateai\local\settings_studio
 * @covers     \local_privateai\hook_callbacks
 * @covers     \local_privateai\external\settings_save
 * @covers     \local_privateai\external\settings_review
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class settings_studio_test extends \advanced_testcase {
    use \local_privateai\testcase_trait;

    /**
     * Load the admin tree with every setting.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        admin_get_root(true, true);
    }

    /**
     * Form fields of a setting, encoded like the browser does. The separator is given, because Moodle 4.5 changes it.
     *
     * @param string $name Setting.
     * @param string|array $value Value, or values by key.
     * @return string
     */
    private function encode(string $name, string|array $value): string {
        return http_build_query(['s_local_privateai_' . $name => $value], '', '&');
    }

    /**
     * Change of a setting with one value.
     *
     * @param string $name Setting.
     * @param string $value Value.
     * @return array Setting => data.
     */
    private function change(string $name, string $value): array {
        return [$name => $this->encode($name, $value)];
    }

    /**
     * Guard: a setting in settings.php that is missing from the catalogue would never show in the Studio.
     */
    public function test_catalogue_is_complete(): void {
        $settings = settings_studio::settings();
        $this->assertSame([], array_diff(array_keys($settings), array_keys(settings_catalogue::SETTINGS)), 'Not in catalogue');
        $this->assertSame([], array_diff(array_keys(settings_catalogue::SETTINGS), array_keys($settings)), 'No such setting');
        foreach (settings_catalogue::SETTINGS as $name => [$section, $risk]) {
            $this->assertArrayHasKey($section, settings_catalogue::SECTIONS, $name);
            $this->assertContains($risk, [settings_catalogue::LOW, settings_catalogue::REVIEW, settings_catalogue::SERIOUS]);
            $this->assertSame($risk === settings_catalogue::SERIOUS, settings_catalogue::affects($name) !== '', $name);
        }
        foreach (array_keys(settings_catalogue::ACKNOWLEDGE) as $name) {
            $this->assertSame(settings_catalogue::SERIOUS, settings_catalogue::SETTINGS[$name][1], $name);
        }
    }

    /**
     * Guard: the catalogue hides the same settings as hide_if() on the core settings pages.
     */
    public function test_dependencies_match_settings_pages(): void {
        $expected = [];
        foreach (admin_get_root()->locate('local_privateai')->get_children() as $page) {
            if (!$page instanceof \admin_settingpage) {
                continue;
            }
            foreach ($page->get_dependencies_for_javascript() as $on => $conditions) {
                foreach ($conditions as $values) {
                    foreach ($values as $dependents) {
                        foreach ($dependents as $dependent) {
                            $strip = fn(string $name): string => preg_replace('/^s_local_privateai_+/', '', $name);
                            $expected[$strip((string)(is_array($dependent) ? reset($dependent) : $dependent))] = $strip($on);
                        }
                    }
                }
            }
        }
        $actual = array_map(fn(array $entry): string => $entry[0], settings_catalogue::DEPENDS);
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual);
    }

    /**
     * The page has every section, serious settings apart, and opens the requested section.
     */
    public function test_export(): void {
        global $OUTPUT, $PAGE;
        $PAGE->set_url('/local/privateai/settings_studio.php');
        $data = settings_studio::export('privacy');
        $sections = array_column($data['sections'], null, 'key');
        $this->assertSame(array_keys(settings_catalogue::SECTIONS), array_keys($sections));
        $this->assertTrue($sections['privacy']['current']);
        $this->assertFalse($sections['connect']['current']);
        $serious = array_column($sections['privacy']['serious'], 'name');
        $this->assertSame(['scrubber', 'historyretention', 'usageretention'], $serious);
        $this->assertNotContains('scrubber', array_column($sections['privacy']['settings'], 'name'));
        $this->assertTrue(array_column(settings_studio::export('nonsense')['sections'], 'current', 'key')['connect']);

        $html = $OUTPUT->render_from_template('local_privateai/settings_studio', $data);
        foreach (array_keys(settings_catalogue::SETTINGS) as $name) {
            $this->assertStringContainsString('data-setting="' . $name . '"', $html);
        }
    }

    /**
     * A plan names what changes, puts serious changes first and never shows a password.
     */
    public function test_plan(): void {
        $changes = $this->change('temperature', '0.5') + $this->change('scrubber', '0') + $this->change('ratelimit', '60')
            + $this->change('ext_pass', 'topsecret') + $this->change('coursepolicy', 'optin')
            + ['timeout' => $this->encode('timeout', ['v' => 5, 'u' => MINSECS])]
            + ['teacheroverride' => $this->encode('teacheroverride', ['xxxxx' => 1, 'persona' => 1])];
        $plan = settings_studio::plan($changes);
        $this->assertSame([true, true, false, false, false, false], array_column($plan, 'serious'));
        $plan = array_column($plan, null, 'name');
        // The same value is no change.
        $this->assertArrayNotHasKey('ratelimit', $plan);
        $this->assertSame(['On', 'Off'], [$plan['scrubber']['before'], $plan['scrubber']['after']]);
        $this->assertTrue($plan['scrubber']['acknowledge']);
        $this->assertNotSame('', $plan['scrubber']['affects']);
        $this->assertSame(['0.2', '0.5'], [$plan['temperature']['before'], $plan['temperature']['after']]);
        $this->assertSame(format_time(300), $plan['timeout']['after']);
        $this->assertSame(get_string('coursepolicy_optin', 'local_privateai'), $plan['coursepolicy']['after']);
        $this->assertSame(get_string('group_persona', 'local_privateai'), $plan['teacheroverride']['after']);
        $this->assertStringNotContainsString('topsecret', json_encode($plan));
        $this->assertSame([''], array_values(array_unique(array_column($plan, 'error'))));
        // Nothing is saved by looking.
        $this->assertEquals('0.2', get_config('local_privateai', 'temperature'));
    }

    /**
     * Values are checked by the settings themselves; one that is wrong keeps everything from being saved.
     */
    public function test_invalid_saves_nothing(): void {
        $changes = $this->change('temperature', '0.5') + $this->change('endpoint', 'https://ai.example.com')
            + $this->change('coursepolicy', 'nonsense') + ['chatmodel' => ''];
        $result = settings_studio::save($changes, []);
        $this->assertFalse($result['ok']);
        $this->assertSame(0, $result['saved']);
        $errors = array_filter(array_column($result['changes'], 'error', 'name'));
        $this->assertEqualsCanonicalizing(['endpoint', 'coursepolicy', 'chatmodel'], array_keys($errors));
        $this->assertEquals('0.2', get_config('local_privateai', 'temperature'));
    }

    /**
     * The most serious changes need their own confirmation; saving writes the config log.
     */
    public function test_acknowledge_and_save(): void {
        global $DB;
        $changes = $this->change('scrubber', '0') + $this->change('temperature', '0.5');
        $result = settings_studio::save($changes, []);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Privacy filter', $result['message']);
        $this->assertEquals(1, get_config('local_privateai', 'scrubber'));

        $result = settings_studio::save($changes, ['scrubber']);
        $this->assertTrue($result['ok']);
        $this->assertSame(2, $result['saved']);
        $this->assertSame('0', get_config('local_privateai', 'scrubber'));
        $this->assertSame('0.5', get_config('local_privateai', 'temperature'));
        $log = array_column($DB->get_records('config_log', ['plugin' => 'local_privateai'], 'id'), 'value', 'name');
        $this->assertSame('0', $log['scrubber']);
        $this->assertSame('0.5', $log['temperature']);

        // Switching the filter on again is no risk.
        $this->assertTrue(settings_studio::save($this->change('scrubber', '1'), [])['ok']);
    }

    /**
     * Callbacks of the settings run as on the core pages: another storage asks for a new index.
     */
    public function test_callbacks_run(): void {
        unset_config('needsrebuild', 'local_privateai');
        $this->assertTrue(settings_studio::save($this->change('backend', 'external'), ['backend'])['ok']);
        $this->assertEquals(1, get_config('local_privateai', 'needsrebuild'));
    }

    /**
     * Settings fixed in config.php are refused.
     */
    public function test_forced_setting(): void {
        global $CFG;
        $CFG->forced_plugin_settings['local_privateai']['temperature'] = '0.1';
        $result = settings_studio::save($this->change('temperature', '0.5'), []);
        unset($CFG->forced_plugin_settings['local_privateai']);
        $this->assertFalse($result['ok']);
        $this->assertSame(get_string('studio:locked', 'local_privateai'), $result['changes'][0]['error']);
    }

    /**
     * A confirmed section stays confirmed until an update adds a setting; Mission Control then points there.
     */
    public function test_reviewed_sections(): void {
        $c = 'local_privateai';
        set_config('setupcomplete', 1, $c);
        $this->assertSame(get_string('studio:pill_review', $c), settings_studio::pills('storage')[0]['label']);
        $this->assertSame('', settings_studio::first_fresh_section());

        settings_studio::mark_reviewed('storage');
        $this->assertSame([get_string('studio:pill_default', $c)], array_column(settings_studio::pills('storage'), 'label'));
        set_config('scanlimit', 100, $c);
        $this->assertSame([get_string('studio:pill_changed', $c, 1)], array_column(settings_studio::pills('storage'), 'label'));
        $this->assertSame('', mission_control::next_action([], [])['url']);

        $reviewed = json_decode(get_config($c, 'studio_reviewed'), true);
        $reviewed['storage']['settings'] = array_values(array_diff($reviewed['storage']['settings'], ['tsconfig']));
        set_config('studio_reviewed', json_encode($reviewed), $c);
        $this->assertSame(['tsconfig'], settings_studio::fresh('storage'));
        $this->assertSame(get_string('studio:pill_new', $c, 1), settings_studio::pills('storage')[0]['label']);
        $this->assertStringContainsString('section=storage', mission_control::next_action([], [])['url']);

        $this->expectException(\invalid_parameter_exception::class);
        settings_studio::mark_reviewed('nonsense');
    }

    /**
     * The web services check, save and confirm for administrators only.
     */
    public function test_web_services(): void {
        $changes = [['name' => 'temperature', 'data' => 's_local_privateai_temperature=0.5']];
        $response = $this->ws('local_privateai_settings_save', ['changes' => $changes, 'preview' => true]);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertTrue($response['data']['ok']);
        $this->assertSame('0.5', $response['data']['changes'][0]['after']);
        $this->assertEquals('0.2', get_config('local_privateai', 'temperature'));

        $response = $this->ws('local_privateai_settings_save', ['changes' => $changes]);
        $this->assertSame(1, $response['data']['saved']);
        $this->assertSame('0.5', get_config('local_privateai', 'temperature'));
        $response = $this->ws('local_privateai_settings_review', ['section' => 'connect']);
        $labels = array_column($response['data']['pills'], 'label');
        $this->assertSame([get_string('studio:pill_changed', 'local_privateai', 1)], $labels);

        $manager = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->role_assign('manager', $manager->id, \context_system::instance()->id);
        $this->setUser($manager);
        $this->assertTrue($this->ws('local_privateai_settings_save', ['changes' => $changes])['error']);
        $this->assertTrue($this->ws('local_privateai_settings_review', ['section' => 'connect'])['error']);
    }

    /**
     * Only the core category page of this plugin leads to the Studio.
     */
    public function test_category_page_is_recognised(): void {
        $_GET['category'] = 'local_privateai';
        $this->assertTrue(hook_callbacks::is_settings_category('/admin/category.php'));
        $this->assertFalse(hook_callbacks::is_settings_category('/admin/settings.php'));
        $_GET['category'] = 'localplugins';
        $this->assertFalse(hook_callbacks::is_settings_category('/admin/category.php'));
        unset($_GET['category']);
        $this->assertFalse(hook_callbacks::is_settings_category('/admin/category.php'));
    }
}
