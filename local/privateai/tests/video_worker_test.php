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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\media\video_worker::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\media::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\form\connection_form::class)]
/**
 * Video workers: connection, health check, handing in and fetching videos.
 *
 * @covers     \local_privateai\media\video_worker
 * @covers     \local_privateai\local\media
 * @covers     \local_privateai\api
 * @covers     \local_privateai\form\connection_form
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class video_worker_test extends \advanced_testcase {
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
     * A video is handed in, asked for, fetched and forgotten, and only handing in counts as a call.
     */
    public function test_video(): void {
        global $DB;
        $id = $this->pai()->create_video_connection();
        $this->assertContains('render', api::get_capabilities()['features']);
        $this->assertSame(HOURSECS, api::get_capabilities()['media']['video']['timeout']);
        $picture = get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id,
            'component' => 'local_privateai', 'filearea' => 'test', 'itemid' => 0, 'filepath' => '/',
            'filename' => 'Class of Ada Example.png'], 'picture');
        $result = api::render_video(['version' => 1, 'title' => 'Rain'], ['sound0' => 'mp3', 'image1' => $picture], [
            'component' => 'mod_example', 'trace' => true]);
        $this->assertSame($id . ':mock', $result['id']);
        $request = end($this->mock->requests);
        $this->assertSame(['POST', '/video/videos'], [$request['method'], $request['path']]);
        $this->assertSame(['sound0', 'image1'], $request['body']['files'], 'The names of files stay in Moodle.');
        $this->assertSame('ok', local\tracer::get($result['traceid'])->status);

        // Another worker that comes first does not get questions about videos it does not know.
        connections::save((object)['name' => 'A first one', 'kind' => 'media', 'driver' => 'video_worker', 'enabled' => 1,
            'allowremote' => 0, 'config' => ['url' => 'http://8.8.8.8', 'renderer' => 'slides']]);
        $this->mock->video = ['status' => 'working', 'progress' => 140, 'error' => '<b>none</b>'];
        $state = api::get_video($result['id']);
        $this->assertSame(['status' => 'working', 'progress' => 100, 'error' => 'none'], $state);
        $this->assertSame('ftyp', substr(file_get_contents(api::fetch_video($result['id'])), 4, 4));
        api::remove_video($result['id']);
        $this->assertSame('DELETE', end($this->mock->requests)['method']);
        $this->mock->video = [];
        $this->assertSame('gone', api::get_video($result['id'])['status']);
        api::remove_video($result['id']);

        $usage = $DB->get_records('local_privateai_usage', ['component' => 'mod_example']);
        $this->assertSame(['render'], array_column($usage, 'purpose'));
        $this->assertSame(['slides'], array_column($usage, 'model'));

        connections::delete($id);
        $this->expectExceptionMessage(get_string('error:novideoworker', 'local_privateai'));
        api::get_video($result['id']);
    }

    /**
     * Answers that make no sense are refused.
     */
    public function test_wrong_answers(): void {
        $id = $this->pai()->create_video_connection();
        $errors = [];
        foreach ([['status' => 'dancing'], ['progress' => 5]] as $answer) {
            $this->mock->video = $answer + ['status' => 'x'];
            try {
                api::get_video("$id:mock");
            } catch (\moodle_exception $e) {
                $errors[] = $e->errorcode;
            }
        }
        $this->assertSame(['error:videoresponse', 'error:videoresponse'], $errors);
        foreach (['../status', '', 'a/b', "a\n"] as $wrong) {
            try {
                api::get_video("$id:$wrong");
                $this->fail('Accepted as an id: ' . $wrong);
            } catch (\coding_exception $e) {
                $this->assertStringContainsString('Not the id of a video', $e->getMessage());
            }
        }
        $this->mock->answers['/video/videos'] = new Response(507, [], '{"error": "Disk <full>"}');
        try {
            api::render_video([], []);
            $this->fail('An error was taken for a video.');
        } catch (server_exception $e) {
            $this->assertSame('error:videorefused', $e->errorcode);
            $this->assertStringContainsString('HTTP 507: Disk &lt;full&gt;', $e->detail);
            $this->assertStringNotContainsString('HTTP', $e->getMessage());
        }
        $this->mock->answers['/video/videos/mock/file'] = new Response(200, [], '<html>Not a video</html>');
        $this->expectExceptionMessage(get_string('error:videoresponse', 'local_privateai'));
        api::fetch_video("$id:mock");
    }

    /**
     * Without a video worker, plugins can see that before they ask, and a call says what to do.
     */
    public function test_not_set_up(): void {
        $this->pai()->create_media_connection();
        $this->pai()->create_speech_connection();
        $this->assertNotContains('render', api::get_capabilities()['features']);
        $this->expectExceptionMessage(get_string('error:novideoworker', 'local_privateai'));
        api::render_video([], []);
    }

    /**
     * The health check covers every worker, and explains a wrong address.
     */
    public function test_health_check(): void {
        $this->pai()->create_speech_connection();
        $id = $this->pai()->create_video_connection();
        $status = static fn(): array => array_intersect_key(
            array_column(diagnostics::checks(), 'status', 'id'),
            ['media' => 1, 'media_speech' => 1, 'media_video' => 1]
        );
        $this->assertSame(['media' => 'ok', 'media_video' => 'ok'], $status());
        $this->mock->errors['/video/status'] = 'HTTP 404';
        $this->assertSame(['media' => 'ok', 'media_video' => 'error'], $status());
        $this->assertSame(
            get_string('media:wrongvideoaddress', 'local_privateai'),
            media::check(connections::get($id))['message']
        );
        $this->mock->errors = [];
        $this->mock->answers['/video/status'] = new Response(200, [], '{"renderers": ["other"]}');
        $this->assertStringContainsString('other', media::check(connections::get($id))['message']);
    }

    /**
     * A worker outside the network needs permission.
     */
    public function test_remote(): void {
        $id = $this->pai()->create_video_connection('http://8.8.8.8');
        $this->assertFalse(api::get_capabilities()['local']);
        $message = media::check(connections::get($id))['message'];
        $this->assertSame(get_string('explain:notlocal', 'local_privateai'), $message);
        $this->assertSame([], $this->mock->requests);
        connections::delete($id);
        $id = $this->pai()->create_video_connection('http://8.8.8.8', true);
        $this->assertTrue(media::check(connections::get($id))['ok']);
    }

    /**
     * A video worker needs an address and no models.
     */
    public function test_form(): void {
        $form = new connection_form(null, ['kind' => 'media', 'id' => 0]);
        $data = ['id' => 0, 'kind' => 'media', 'driver' => 'video_worker', 'name' => 'Videos', 'enabled' => 1,
            'allowremote' => 0, 'url' => '', 'model' => '', 'speechmodel' => '', 'voices' => '', 'language' => '', 'minutes' => 0];
        $this->assertSame(['url'], array_keys($form->validation($data, [])));
        $data['url'] = 'http://127.0.0.1:8090/';
        $this->assertSame([], $form->validation($data, []));
        connections::save(connection_form::to_connection((object)$data));
        $this->assertSame(['render'], array_keys(media::in_use()));
        $this->assertSame(MINSECS, api::get_capabilities()['media']['video']['timeout']);
    }
}
