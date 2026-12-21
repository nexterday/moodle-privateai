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

use local_privateai\local\connections;
use local_privateai\local\index_build;
use local_privateai\local\model_catalogue;
use local_privateai\local\model_manager;
use local_privateai\local\model_page;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(local\model_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(local\model_catalogue::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(local\model_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\model_pull::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\model_action::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\model_status::class)]
/**
 * Downloading, removing and choosing models.
 *
 * @covers     \local_privateai\local\model_manager
 * @covers     \local_privateai\local\model_catalogue
 * @covers     \local_privateai\local\model_page
 * @covers     \local_privateai\task\model_pull
 * @covers     \local_privateai\external\model_action
 * @covers     \local_privateai\external\model_status
 * @covers     \local_privateai\ollama_client
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class model_manager_test extends \advanced_testcase {
    use testcase_trait;

    /** @var local\mock_backend AI server. */
    private local\mock_backend $mock;

    /**
     * An administrator and an AI server.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->mock = $this->pai()->setup_mock();
    }

    /**
     * Press a button of the page.
     *
     * @param string $action Action.
     * @param array $args Other arguments.
     * @return array
     */
    private function act(string $action, array $args = []): array {
        $response = $this->ws('local_privateai_model_action', ['action' => $action] + $args);
        $this->assertFalse($response['error'], json_encode($response));
        return $response['data'];
    }

    /**
     * Progress as the page sees it.
     *
     * @return array
     */
    private function progress(): array {
        $response = $this->ws('local_privateai_model_status', []);
        $this->assertFalse($response['error'], json_encode($response));
        return $response['data'];
    }

    /**
     * A download runs in the background and reports its progress.
     */
    public function test_pull(): void {
        global $DB;
        $first = $this->act('pull', ['model' => 'gemma3:4b']);
        $this->assertTrue($first['ok']);
        // Pressing twice does not download twice.
        $this->assertSame($first['id'], $this->act('pull', ['model' => 'gemma3:4b'])['id']);
        $this->assertTrue($this->progress()['busy']);
        $this->runAdhocTasks(task\model_pull::class);
        $status = $this->progress();
        $this->assertFalse($status['busy']);
        $this->assertSame([100, false], [$status['operations'][0]['percent'], $status['operations'][0]['failed']]);
        $this->assertContains('gemma3:4b', $this->mock->installed);

        $calls = [];
        $client = new ollama_client();
        $this->assertTrue($client->pull('phi4', function (int $done, int $total) use (&$calls): bool {
            $calls[] = [$done, $total];
            return true;
        }));
        $this->assertContains([900, 900], $calls);
        $this->assertSame([1000, 1000], end($calls));
        $this->assertFalse($client->pull('phi4', fn(): bool => false));

        $DB->set_field('local_privateai_modelops', 'timemodified', time() - HOURSECS);
        $this->assertSame([], $this->progress()['operations']);
    }

    /**
     * Failures say what to do, and a download can be stopped.
     */
    public function test_pull_problems(): void {
        global $DB;
        $this->act('pull', ['model' => 'unknown-model']);
        ob_start();
        $this->runAdhocTasks(task\model_pull::class);
        ob_end_clean();
        $operation = $this->progress()['operations'][0];
        $this->assertTrue($operation['failed']);
        $this->assertStringContainsString(get_string('explain:modelunknown', 'local_privateai'), $operation['message']);

        $id = $this->act('pull', ['model' => 'phi4'])['id'];
        $this->act('cancel', ['id' => $id]);
        $this->runAdhocTasks(task\model_pull::class);
        $this->assertNotContains('phi4', $this->mock->installed);
        $this->assertFalse($this->progress()['busy']);

        // A download that nobody starts points at cron, and one whose worker died does not run for ever.
        $id = $this->act('pull', ['model' => 'mistral:7b'])['id'];
        $DB->set_field('local_privateai_modelops', 'timecreated', time() - HOURSECS, ['id' => $id]);
        $this->assertSame(get_string('modelop:nocron', 'local_privateai'), $this->progress()['operations'][0]['message']);
        $DB->update_record('local_privateai_modelops', ['id' => $id, 'status' => model_manager::RUNNING,
            'timemodified' => time() - HOURSECS]);
        $this->assertFalse($this->progress()['busy']);
        $this->assertSame(model_manager::FAILED, (int)$DB->get_field('local_privateai_modelops', 'status', ['id' => $id]));

        $this->assertFalse($this->act('pull', ['model' => '../etc/passwd'])['ok']);
        $this->assertFalse($this->act('pull', ['model' => 'phi4', 'connectionid' => 999])['ok']);
    }

    /**
     * Models in use stay on the server.
     */
    public function test_delete(): void {
        $this->mock->installed = ['phi4', 'new-embed'];
        $this->assertFalse($this->act('delete', ['model' => 'mock-chat'])['ok']);
        $this->assertFalse($this->act('delete', ['model' => 'mock-embed:latest'])['ok']);
        index_build::start('new-embed');
        $this->assertFalse($this->act('delete', ['model' => 'new-embed'])['ok']);
        $this->assertTrue($this->act('delete', ['model' => 'phi4'])['ok']);
        $this->assertSame(['new-embed'], $this->mock->installed);
        $this->assertTrue($this->act('cancelbuild')['ok']);
        $this->assertNull(index_build::get());
    }

    /**
     * Choosing a model changes the setting and the route. The search model waits for its index.
     */
    public function test_use(): void {
        $this->assertFalse($this->act('use', ['model' => 'phi4', 'purpose' => 'chat'])['ok']);
        $this->mock->installed = ['phi4', 'moondream', 'bge-m3'];
        $this->assertTrue($this->act('use', ['model' => 'phi4', 'purpose' => 'chat'])['ok']);
        $this->assertSame('phi4', config::chat_model());
        $this->assertSame(['chat'], model_manager::uses('phi4:latest', 0));

        $id = connections::save((object)['name' => 'GPU server', 'kind' => 'backend', 'driver' => 'ollama', 'enabled' => 1,
            'config' => ['endpoint' => 'http://10.0.0.7:11434']]);
        $this->assertTrue($this->act('use', ['model' => 'moondream', 'purpose' => 'vision', 'connectionid' => $id])['ok']);
        $this->assertSame($id, (int)config::get('route_vision'));
        $this->assertSame('moondream', connections::get($id)->config['visionmodel']);

        $this->pai()->create_chunk(['courseid' => 2, 'chunktext' => 'The median.']);
        $result = $this->act('use', ['model' => 'bge-m3', 'purpose' => 'embed']);
        $this->assertSame(get_string('models:useafterbuild', 'local_privateai', 'bge-m3'), $result['message']);
        $this->assertSame('mock-embed', config::embed_model());
        $this->assertTrue($this->progress()['build']['active']);
        $this->assertTrue($this->ws('local_privateai_model_action', ['action' => 'use', 'model' => 'phi4',
            'purpose' => 'other'])['error']);
    }

    /**
     * Only people who manage Private AI may do any of this.
     */
    public function test_access(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertTrue($this->ws('local_privateai_model_action', ['action' => 'pull', 'model' => 'phi4'])['error']);
        $this->assertTrue($this->ws('local_privateai_model_status', [])['error']);
        $this->expectException(\required_capability_exception::class);
        local_privateai_output_fragment_models(['connectionid' => 0]);
    }

    /**
     * The page shows what is there and what fits, and explains when the server is down.
     */
    public function test_page(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/privateai/lib.php');
        set_config('profile', 'gpu', 'local_privateai');
        $this->mock->installed = ['phi4'];
        $html = local_privateai_output_fragment_models(['connectionid' => 0]);
        $this->assertStringNotContainsString('[[', $html);
        $this->assertStringContainsString('data-modelaction="delete" data-model="phi4"', $html);
        $this->assertStringContainsString(s(get_string('modelabout:phi4', 'local_privateai')), $html);
        $this->assertStringNotContainsString('data-modelaction="pull" data-model="phi4"', $html);
        $this->assertStringNotContainsString('data-modelaction="delete" data-model="mock-chat"', $html);
        $data = model_page::export(0);
        $this->assertSame('qwen2.5:14b', $data['groups'][0]['models'][0]['name']);
        $this->assertTrue($data['groups'][0]['models'][0]['recommended']);

        $this->mock->errors['/api/tags'] = 'busy';
        $this->assertNotSame('', model_page::export(0)['error']);
    }

    /**
     * The catalogue is complete, and its profiles exist.
     */
    public function test_catalogue(): void {
        foreach (model_catalogue::MODELS as $name => $entry) {
            foreach ($entry['tags'] as $tag) {
                $this->assertTrue(get_string_manager()->string_exists('modeltag:' . $tag, 'local_privateai'), $tag);
            }
            $this->assertSame(in_array('embed', $entry['purposes'], true), isset($entry['dims']), $name);
            $this->assertNotSame('', model_page::about($name . ':latest'), $name);
        }
        foreach (local\diagnostics::PROFILES as $profile) {
            $this->assertNotNull(model_catalogue::get($profile['chatmodel']));
            $this->assertSame($profile['embeddingdims'], model_catalogue::dims($profile['embedmodel']));
            $this->assertTrue($profile['visionmodel'] === '' || model_catalogue::get($profile['visionmodel']));
        }
        $large = model_catalogue::get('qwen2.5:7b');
        $this->assertTrue(model_catalogue::is_too_large($large, 16, false));
        $this->assertFalse(model_catalogue::is_too_large($large, 31, false));
        $this->assertFalse(model_catalogue::is_too_large($large, 16, true));
        $this->assertFalse(model_catalogue::is_too_large($large, 0, false));
        $this->assertSame(['embed'], model_catalogue::purposes('my-embedder'));
        $this->assertSame(['embed'], model_catalogue::purposes('custom', 'nomic-bert'));
        $this->assertSame(['chat', 'vision'], model_catalogue::purposes('custom'));
    }
}
