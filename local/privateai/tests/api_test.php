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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

use local_privateai\local\clients;

#[\PHPUnit\Framework\Attributes\CoversClass(api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(clients::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(backend\factory::class)]
/**
 * The public API used by other plugins.
 *
 * @covers     \local_privateai\api
 * @covers     \local_privateai\local\clients
 * @covers     \local_privateai\backend\factory
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class api_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Calls are logged per component, and policies switch components off or limit them.
     */
    public function test_policies_and_logging(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $this->assertTrue(api::is_available());
        $this->assertSame(api::VERSION, api::get_capabilities()['version']);

        $text = api::complete('Say hello', ['component' => 'mod_example']);
        $this->assertNotSame('', $text);
        $this->assertTrue($DB->record_exists('local_privateai_usage', ['component' => 'mod_example', 'success' => 1]));
        $data = api::complete_structured('List terms', ['type' => 'object', 'properties' => ['terms' => ['type' => 'array',
            'items' => ['type' => 'string']]]], ['component' => 'mod_example']);
        $this->assertCount(2, $data['terms']);
        $this->assertCount(64, api::embed(['Median'], ['component' => 'mod_example'])[0]);

        clients::set_policy('mod_example', ['enabled' => 1, 'dailyquota' => 3]);
        try {
            api::complete('Again', ['component' => 'mod_example']);
            $this->fail('Quota not enforced.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:clientquota', $e->errorcode);
        }
        clients::set_policy('mod_example', ['enabled' => 0]);
        $this->expectExceptionMessage(get_string('error:clientdisabled', 'local_privateai', 'mod_example'));
        api::complete('Again', ['component' => 'mod_example']);
    }

    /**
     * A remote endpoint is refused unless the connection allows it explicitly.
     */
    public function test_remote_connection_needs_opt_in(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $id = local\connections::save((object)['name' => 'University AI centre', 'kind' => 'backend', 'driver' => 'openai',
            'enabled' => 1, 'allowremote' => 0, 'config' => ['endpoint' => 'http://8.8.8.8/v1', 'chatmodel' => 'big'],
            'mapping' => []]);
        set_config('route_chat', $id, 'local_privateai');
        backend\factory::reset();
        try {
            api::complete('Hello', ['component' => 'mod_example']);
            $this->fail('Remote endpoint was not refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:endpointnotlocal', $e->errorcode);
        }
        $connection = local\connections::get($id);
        $connection->allowremote = 1;
        local\connections::save($connection);
        backend\factory::reset();
        $this->assertFalse(backend\factory::for_purpose('chat')->is_local());
        $this->assertNotSame('', api::complete('Hello', ['component' => 'mod_example']));
    }

    /**
     * Registries: every built-in source, tool and job handler can be created.
     */
    public function test_registries(): void {
        $this->resetAfterTest();
        $this->assertGreaterThanOrEqual(8, count(source\registry::get_all()));
        foreach (source\registry::get_all() as $provider) {
            $this->assertInstanceOf(source\provider_interface::class, $provider);
        }
        foreach (['complete', 'complete_structured', 'vision_analyze', 'reindex_course'] as $type) {
            $this->assertNotNull(job\registry::get_handler($type), $type);
        }
        $this->assertNull(job\registry::get_handler('nope'));
    }
}
