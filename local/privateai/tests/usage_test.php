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

namespace local_privateai;

use local_privateai\local\clients;
use local_privateai\local\usage;

#[\PHPUnit\Framework\Attributes\CoversClass(usage::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(config::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(admin\setting_password::class)]
/**
 * Usage by course, plugin and model, and passwords that cannot be read.
 *
 * @covers     \local_privateai\local\usage
 * @covers     \local_privateai\config
 * @covers     \local_privateai\admin\setting_password
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class usage_test extends \advanced_testcase {
    /**
     * Requests in an activity count for its course, people are counted once, and old requests are left out.
     */
    public function test_table(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Statistics']);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $incourse = (int)\context_course::instance($course->id)->id;
        $inpage = (int)\context_module::instance($page->cmid)->id;
        $tokens = ['prompttokens' => 100, 'completiontokens' => 7];
        $log = static function (string $component, int $user, int $context, string $model, bool $success) use ($tokens): void {
            clients::log($component, 'chat', $user, $context, 'ollama', $model, $tokens, microtime(true), $success);
        };
        $log('local_privateai', 5, $incourse, 'small', true);
        $log('local_privateai', 5, $inpage, 'small', false);
        $log('mod_unknown', 6, $inpage, 'big', true);
        $log('mod_unknown', 6, 0, 'big', true);
        $DB->insert_record(clients::TABLE, (object)['component' => 'mod_old', 'purpose' => 'chat',
            'timecreated' => time() - 8 * DAYSECS]);

        $rows = usage::table('course', 7);
        $this->assertSame(['Statistics', get_string('usage:nocourse', 'local_privateai')], array_column($rows, 'name'));
        $this->assertSame([3, 1, 2, 300, 21], [$rows[0]['calls'], $rows[0]['failed'], $rows[0]['people'], $rows[0]['tokensin'],
            $rows[0]['tokensout']]);
        $this->assertStringContainsString('id=' . $course->id, $rows[0]['url']);
        $this->assertNull($rows[1]['url']);

        $rows = usage::table('component', 7);
        $this->assertEqualsCanonicalizing(
            [get_string('pluginname', 'local_privateai') . ' (local_privateai)', 'mod_unknown'],
            array_column($rows, 'name')
        );
        $this->assertCount(3, usage::table('component', 30));
        $this->assertCount(1, usage::table('component', 30, 1));
        $this->assertSame(['big (ollama)', 'small (ollama)'], array_column(usage::table('model', 7), 'name'));
    }

    /**
     * A password is stored encrypted, its field is empty, and an empty field changes nothing.
     */
    public function test_password(): void {
        $this->resetAfterTest();
        unset_config('ext_pass', 'local_privateai');
        $setting = new admin\setting_password('local_privateai/ext_pass', 'Password', '', '');
        $this->assertNull($setting->get_setting());
        $this->assertSame('', $setting->write_setting('top<secret'));
        $this->assertStringNotContainsString('secret', get_config('local_privateai', 'ext_pass'));
        $this->assertSame('top<secret', $setting->get_setting());
        $this->assertStringNotContainsString('secret', $setting->output_html($setting->get_setting()));
        $this->assertSame('', $setting->write_setting(''));
        $this->assertSame('top<secret', config::get_secret('ext_pass'));
        // Written in config.php, or encrypted on another server.
        set_config('ext_pass', 'plain', 'local_privateai');
        $this->assertSame('plain', config::get_secret('ext_pass'));
        set_config('ext_pass', 'enc:broken', 'local_privateai');
        $this->assertSame('', config::get_secret('ext_pass'));
    }
}
