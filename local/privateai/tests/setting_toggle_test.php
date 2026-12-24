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

use local_privateai\admin\setting_toggle;

#[\PHPUnit\Framework\Attributes\CoversClass(setting_toggle::class)]
/**
 * Switches that explain themselves.
 *
 * @covers     \local_privateai\admin\setting_toggle
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class setting_toggle_test extends \advanced_testcase {
    /**
     * Load the admin tree of the plugin and return its switches.
     *
     * @return setting_toggle[]
     */
    private function toggles(): array {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $root = admin_get_root(true, true);
        $toggles = [];
        foreach (['general', 'sources', 'tools'] as $name) {
            foreach ((array)$root->locate('local_privateai_' . $name)->settings as $setting) {
                if ($setting instanceof setting_toggle) {
                    $toggles[$setting->name] = $setting;
                }
            }
        }
        return $toggles;
    }

    /**
     * Every switch has its three lines in the language file.
     */
    public function test_every_switch_explains_itself(): void {
        $toggles = $this->toggles();
        $this->assertCount(28, $toggles);
        foreach (array_keys($toggles) as $key) {
            foreach (['', '_what', '_why', '_impact'] as $suffix) {
                $this->assertTrue(get_string_manager()->string_exists($key . $suffix, 'local_privateai'), $key . $suffix);
            }
        }
    }

    /**
     * The switch renders its state and lines, and saves like a core checkbox.
     */
    public function test_render_and_save(): void {
        $toggle = $this->toggles()['streaming'];
        $html = $toggle->output_html('1');
        $this->assertMatchesRegularExpression('/<input type="checkbox"[^>]* checked/', $html);
        $this->assertStringContainsString(s(get_string('streaming_why', 'local_privateai')), $html);
        $this->assertStringContainsString(s(get_string('streaming_impact', 'local_privateai')), $html);
        $this->assertDoesNotMatchRegularExpression('/<input type="checkbox"[^>]* checked/', $toggle->output_html('0'));

        $this->assertSame('', $toggle->write_setting('0'));
        $this->assertSame('0', get_config('local_privateai', 'streaming'));
        $this->assertSame('', $toggle->write_setting('1'));
        $this->assertSame('1', get_config('local_privateai', 'streaming'));
    }
}
