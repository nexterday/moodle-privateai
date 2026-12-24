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

use GuzzleHttp\Psr7\Response;
use local_privateai\form\connection_form;
use local_privateai\local\connections;
use local_privateai\local\diagnostics;
use local_privateai\local\media;
use local_privateai\media\comfyui;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\media\comfyui::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\media\download::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\media::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\form\connection_form::class)]
/**
 * Film clips from ComfyUI: connection, health check, workflows, asking for clips and fetching them.
 *
 * @covers     \local_privateai\media\comfyui
 * @covers     \local_privateai\media\download
 * @covers     \local_privateai\local\media
 * @covers     \local_privateai\api
 * @covers     \local_privateai\form\connection_form
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class comfyui_test extends \advanced_testcase {
    use testcase_trait;

    /** @var local\mock_backend Stand-in for the servers. */
    private local\mock_backend $mock;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->mock = $this->pai()->setup_mock();
    }

    /**
     * A clip is asked for, waited for, fetched and forgotten, and only asking for it counts as a call.
     */
    public function test_clip(): void {
        global $DB;
        $this->assertNotContains('clip', api::get_capabilities()['features']);
        $id = $this->pai()->create_clip_connection();
        $this->assertContains('clip', api::get_capabilities()['features']);
        $this->assertSame(HOURSECS, api::get_capabilities()['media']['clip']['timeout']);
        $result = api::make_clip('Rain falls on a lake', ['component' => 'mod_example', 'trace' => true]);
        $this->assertSame([$id . ':mock-clip', 5.06], [$result['id'], $result['seconds']]);
        $this->assertSame('ok', local\tracer::get($result['traceid'])->status);
        $request = end($this->mock->requests);
        $this->assertSame(['POST', '/clip/prompt'], [$request['method'], $request['path']]);
        $this->assertSame('Rain falls on a lake', $request['body']['prompt']['positive']['inputs']['text']);

        $expected = ['queued' => 0, 'working' => 50, 'done' => 100, 'failed' => 0];
        foreach ($expected as $status => $progress) {
            $this->mock->clip = $status;
            $state = api::get_video($result['id']);
            $this->assertSame([$status, $progress], [$state['status'], $state['progress']]);
        }
        $this->assertSame('Out of memory', $state['error']);
        $this->mock->clip = '';
        $this->assertSame('gone', api::get_video($result['id'])['status']);

        $this->mock->clip = 'done';
        $this->assertSame('ftyp', substr(file_get_contents(api::fetch_video($result['id'])), 4, 4));
        $this->assertSame('/clip/view?filename=clip_1.mp4&subfolder=privateai&type=output', end($this->mock->requests)['path']);

        $usage = $DB->get_records('local_privateai_usage', ['component' => 'mod_example']);
        $this->assertSame(['clip'], array_column($usage, 'purpose'));
        $this->assertSame(['wan2.1_t2v_1.3B_fp16.safetensors'], array_column($usage, 'model'));
    }

    /**
     * Forgetting a clip stops the work on it, but never the work on something else.
     */
    public function test_remove(): void {
        $id = $this->pai()->create_clip_connection() . ':mock-clip';
        $paths = function () use ($id): array {
            $this->mock->requests = [];
            api::remove_video($id);
            return array_column(array_filter($this->mock->requests, fn($request) => $request['method'] === 'POST'), 'path');
        };
        $this->mock->clip = 'working';
        $this->assertSame(['/clip/interrupt', '/clip/queue', '/clip/history'], $paths());
        $this->mock->clip = 'queued';
        $this->assertSame(['/clip/queue', '/clip/history'], $paths());
    }

    /**
     * Every link in a workflow leads to a node, and the workflow loads the files of the model.
     *
     * @dataProvider models
     * @param string $model Key of comfyui::PRESETS.
     * @param string $latent Node that decides about the size.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('models')]
    public function test_workflows(string $model, string $latent): void {
        $this->pai()->create_clip_connection($model);
        api::make_clip('Rain');
        $nodes = end($this->mock->requests)['body']['prompt'];
        $texts = [];
        foreach ($nodes as $node) {
            foreach ($node['inputs'] as $input) {
                if (is_array($input)) {
                    $this->assertArrayHasKey($input[0], $nodes);
                } else {
                    $texts[] = $input;
                }
            }
        }
        $this->assertSame([], array_diff(array_values(comfyui::PRESETS[$model]['files']), $texts));
        $this->assertSame($latent, $nodes['latent']['class_type']);
        $this->assertSame('SaveVideo', $nodes['save']['class_type']);
        $this->assertTrue(media::check(media::connection('clip'))['ok']);
    }

    /**
     * Models for test_workflows().
     *
     * @return array[]
     */
    public static function models(): array {
        return [
            'Wan 2.1' => ['wan21', 'EmptyHunyuanLatentVideo'],
            'Wan 2.2' => ['wan22', 'Wan22ImageToVideoLatent'],
            'LTX-Video' => ['ltxv', 'EmptyLTXVLatentVideo'],
        ];
    }

    /**
     * The health check names missing files, an old version and a wrong address.
     */
    public function test_health_check(): void {
        $id = $this->pai()->create_clip_connection();
        $status = static fn(): string => array_column(diagnostics::checks(), 'status', 'id')['media_clip'];
        $message = static fn(): string => media::check(connections::get($id))['message'];
        $this->assertSame('ok', $status());
        $this->mock->answers = ['/clip/object_info/UNETLoader' => new Response(
            200,
            [],
            '{"UNETLoader": {"input": {"required": {"unet_name": [["other.safetensors"], {}]}}}}'
        )];
        $this->assertSame('error', $status());
        $this->mock->answers['/clip/object_info/UNETLoader']->getBody()->rewind();
        $this->assertStringContainsString('wan2.1_t2v_1.3B_fp16.safetensors', $message());
        $this->mock->answers = ['/clip/object_info/SaveVideo' => new Response(200, [], '{}')];
        $this->assertSame(get_string('error:clipversion', 'local_privateai', 'SaveVideo'), $message());
        $this->mock->answers = ['/clip/object_info/UNETLoader' => new Response(404)];
        $this->assertSame(get_string('media:wrongclipaddress', 'local_privateai'), $message());
        $this->mock->answers = ['/clip/object_info/UNETLoader' => new Response(200, [], '<html>')];
        $this->assertSame(get_string('error:clipresponse', 'local_privateai'), $message());
    }

    /**
     * A video worker that cannot show clips has to be updated once the site makes some.
     */
    public function test_old_video_worker(): void {
        $connection = connections::get($this->pai()->create_video_connection());
        $this->mock->answers['/video/status'] = new Response(200, [], '{"version": "1.0.0", "renderers": ["slides"]}');
        $this->assertTrue(media::check($connection)['ok']);
        $this->mock->answers['/video/status']->getBody()->rewind();
        $this->pai()->create_clip_connection();
        $this->assertSame(
            ['ok' => false, 'message' => get_string('media:oldvideoworker', 'local_privateai')],
            media::check($connection)
        );
        $this->mock->answers = [];
        $this->assertTrue(media::check($connection)['ok']);
    }

    /**
     * Answers that make no sense are refused, and the reason of ComfyUI is shown.
     */
    public function test_wrong_answers(): void {
        $id = $this->pai()->create_clip_connection();
        foreach (['../queue', '', "a\n"] as $wrong) {
            try {
                api::get_video("$id:$wrong");
                $this->fail('Accepted as an id: ' . $wrong);
            } catch (\coding_exception $e) {
                $this->assertStringContainsString('Not the id of a clip', $e->getMessage());
            }
        }
        $answers = [
            'error:cliprefused' => new Response(400, [], '{"error": {"message": "Bad <prompt>"}, "node_errors": {}}'),
            'error:clipresponse' => new Response(200, [], '{"prompt_id": "../a"}'),
        ];
        foreach ($answers as $code => $answer) {
            $this->mock->answers = ['/clip/prompt' => $answer];
            try {
                api::make_clip('Rain');
                $this->fail('Accepted: ' . $code);
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode);
                $this->assertStringNotContainsString('<prompt>', $e->getMessage());
            }
        }
        $this->mock->clip = 'failed';
        $this->expectExceptionMessage(get_string('error:clipresponse', 'local_privateai'));
        api::fetch_video("$id:mock-clip");
    }

    /**
     * The form needs an address and stores the chosen model. Without a connection, a call says what to do.
     */
    public function test_form(): void {
        $form = new connection_form(null, ['kind' => 'media', 'id' => 0]);
        $data = ['id' => 0, 'kind' => 'media', 'driver' => 'comfyui', 'name' => 'Clips', 'enabled' => 1, 'allowremote' => 0,
            'url' => '', 'clipmodel' => 'wan22', 'minutes' => 5];
        $this->assertSame(['url'], array_keys($form->validation($data, [])));
        $data['url'] = 'http://8.8.8.8:8188';
        $this->assertSame(['url'], array_keys($form->validation($data, [])));
        $data['url'] = 'http://127.0.0.1:8188';
        $this->assertSame([], $form->validation($data, []));
        $connection = connection_form::to_connection((object)$data);
        $this->assertSame('wan22', $connection->config['clipmodel']);
        $this->assertSame('wan21', connection_form::to_connection((object)(['clipmodel' => 'x'] + $data))->config['clipmodel']);
        $id = connections::save($connection);
        $this->assertSame(['clip'], array_keys(media::in_use()));
        connections::delete($id);
        $this->expectExceptionMessage(get_string('error:noclipworker', 'local_privateai'));
        api::make_clip('Rain');
    }
}
