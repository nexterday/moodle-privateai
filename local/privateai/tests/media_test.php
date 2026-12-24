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

use local_privateai\form\connection_form;
use local_privateai\local\connections;
use local_privateai\local\diagnostics;
use local_privateai\local\media;
use local_privateai\media\mp3;
use local_privateai\media\openai_audio;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(media::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(openai_audio::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mp3::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(connection_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(diagnostics::class)]
/**
 * Media workers: connection, health check, transcripts and reading aloud.
 *
 * @covers     \local_privateai\local\media
 * @covers     \local_privateai\media\openai_audio
 * @covers     \local_privateai\media\mp3
 * @covers     \local_privateai\api
 * @covers     \local_privateai\form\connection_form
 * @covers     \local_privateai\local\diagnostics
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class media_test extends \advanced_testcase {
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
     * A stored file.
     *
     * @param string $filename File name.
     * @return \stored_file
     */
    private function recording(string $filename = 'Lecture by Ada Example.mp4'): \stored_file {
        return get_file_storage()->create_file_from_string(['contextid' => \context_system::instance()->id,
            'component' => 'local_privateai', 'filearea' => 'test', 'itemid' => 0, 'filepath' => '/',
            'filename' => $filename], 'recorded bytes');
    }

    /**
     * Health checks about media workers by id.
     *
     * @return array
     */
    private function checks(): array {
        $checks = array_column(diagnostics::checks(), null, 'id');
        return array_intersect_key($checks, ['media' => 1, 'media_speech' => 1, 'remote_media' => 1]);
    }

    /**
     * A recording becomes text with times, and the call is logged like every other AI call.
     */
    public function test_transcribe(): void {
        global $DB;
        $id = $this->pai()->create_media_connection();
        $file = $this->recording();
        $result = api::transcribe($file, ['component' => 'mod_example', 'language' => 'pt_br', 'trace' => true]);
        $this->assertSame('Water evaporates. Then it rains.', $result['text']);
        $this->assertSame('pt', $result['language']);
        $this->assertSame(7.5, $result['duration']);
        $this->assertSame([['start' => 0.0, 'end' => 3.2, 'text' => 'Water evaporates.'],
            ['start' => 3.2, 'end' => 7.5, 'text' => 'Then it rains.']], $result['segments']);

        $request = end($this->mock->requests);
        $this->assertSame('/media/audio/transcriptions', $request['path']);
        $this->assertSame('mock-whisper', $request['body']['model']);
        $this->assertSame('media.mp4', $request['body']['file'], 'The name of the file stays in Moodle.');

        $usage = $DB->get_record('local_privateai_usage', ['purpose' => 'transcribe'], '*', MUST_EXIST);
        $this->assertSame(
            ['mod_example', 'conn' . $id, 'mock-whisper', '1'],
            [$usage->component, $usage->backend, $usage->model, (string)$usage->success]
        );
        $this->assertSame('ok', local\tracer::get($result['traceid'])->status);
    }

    /**
     * The language of the connection is used when the caller names none.
     */
    public function test_language(): void {
        $this->pai()->create_media_connection(['language' => 'de']);
        api::transcribe($this->recording());
        $this->assertSame('de', end($this->mock->requests)['body']['language']);
        api::transcribe($this->recording('b.mp3'), ['language' => '']);
        $this->assertArrayNotHasKey('language', end($this->mock->requests)['body']);
        $this->assertSame(['de', 'pt', 'haw', '', ''], array_map(
            [openai_audio::class, 'language_code'],
            ['de-AT', 'pt_br', 'HAW', 'german', '']
        ));
    }

    /**
     * Answers of different workers are brought into one form.
     */
    public function test_answers(): void {
        $this->pai()->create_media_connection();
        $file = $this->recording();
        $this->mock->transcript = ['text' => ' Only text. '];
        $this->assertSame([['start' => 0.0, 'end' => 0.0, 'text' => 'Only text.']], api::transcribe($file)['segments']);

        $this->mock->transcript = ['segments' => [['start' => 5, 'end' => 4, 'text' => 'One'], ['text' => ' '], 'broken',
            ['start' => 6, 'end' => 9, 'text' => 'two']]];
        $result = api::transcribe($file);
        $this->assertSame('One two', $result['text']);
        $this->assertSame(9.0, $result['duration']);
        $this->assertSame([5.0, 6.0], array_column($result['segments'], 'start'));
        $this->assertSame([5.0, 9.0], array_column($result['segments'], 'end'));

        $this->mock->transcript = ['text' => '', 'segments' => [], 'duration' => 60];
        $this->assertSame([], api::transcribe($file)['segments'], 'Silence is not an error.');

        $this->mock->transcript = ['status' => 'fine'];
        $this->expectExceptionMessage(get_string('error:mediaresponse', 'local_privateai'));
        api::transcribe($file);
    }

    /**
     * Without a worker, plugins can see that before they ask, and a call says what to do.
     */
    public function test_not_set_up(): void {
        $this->assertNotContains('transcribe', api::get_capabilities()['features']);
        $this->assertSame([], $this->checks());
        $id = $this->pai()->create_media_connection();
        $this->assertContains('transcribe', api::get_capabilities()['features']);
        connections::delete($id);
        $this->assertNotContains('transcribe', api::get_capabilities()['features']);
        $this->expectExceptionMessage(get_string('error:nomedia', 'local_privateai'));
        api::transcribe($this->recording());
    }

    /**
     * Plugins learn what can be read and how long it may take.
     */
    public function test_limits(): void {
        $this->assertSame(HOURSECS, api::get_capabilities()['media']['timeout']);
        $this->pai()->create_media_connection(['minutes' => 90]);
        $media = api::get_capabilities()['media'];
        $this->assertSame(90 * MINSECS, $media['timeout']);
        $this->assertContains('mp4', $media['extensions']);
    }

    /**
     * Files a worker cannot read are not sent.
     */
    public function test_file_type(): void {
        $this->pai()->create_media_connection();
        try {
            api::transcribe($this->recording('slides.pdf'));
            $this->fail('A PDF was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:mediatype', $e->errorcode);
        }
        $this->assertSame([], $this->mock->requests);
    }

    /**
     * A pause of all AI also stops transcription.
     */
    public function test_pause(): void {
        $this->pai()->create_media_connection();
        local\policy::set('pause', true);
        $this->expectException(policy_exception::class);
        api::transcribe($this->recording(), ['userid' => 0]);
    }

    /**
     * The health check tells a working worker from the usual problems.
     */
    public function test_health_check(): void {
        $id = $this->pai()->create_media_connection();
        $this->assertSame('ok', $this->checks()['media']['status']);

        $this->mock->mediamodels = ['large-v3', 'tiny'];
        $check = $this->checks()['media'];
        $this->assertSame('error', $check['status']);
        $this->assertStringContainsString('large-v3, tiny', $check['message']);
        $this->assertStringContainsString('Whisper', $check['fix']);

        $connection = connections::get($id);
        $problems = ['Connection refused' => 'unreachable', 'HTTP 404' => 'wrongaddress', 'HTTP 401' => 'refused'];
        foreach ($problems as $error => $string) {
            $this->mock->errors['/media/models'] = $error;
            $expected = ['ok' => false, 'message' => get_string('media:' . $string, 'local_privateai')];
            $this->assertSame($expected, media::check($connection));
        }
        $this->mock->errors['/media/models'] = 'The URL is blocked.';
        $message = media::check($connection)['message'];
        $this->assertStringContainsString('127.0.0.1', $message);
        $this->assertStringContainsString('8000', $message);

        media::test($connection);
        $this->assertStringContainsString($message, connections::get($id)->laststatus);
    }

    /**
     * A worker outside the network needs permission and is labelled.
     */
    public function test_remote(): void {
        $this->pai()->create_media_connection(['url' => 'http://8.8.8.8/v1']);
        $check = $this->checks()['media'];
        $this->assertSame(get_string('explain:notlocal', 'local_privateai'), $check['message']);
        $this->assertSame([], array_filter($this->mock->requests, fn($r) => str_starts_with($r['path'], '/media')));

        connections::delete(media::connection()->id);
        $this->assertTrue(api::get_capabilities()['local']);
        $this->pai()->create_media_connection(['url' => 'http://8.8.8.8/v1'], true);
        $this->assertSame(['media' => 'ok', 'remote_media' => 'warn'], array_column($this->checks(), 'status', 'id'));
        $this->assertFalse(api::get_capabilities()['local']);
    }

    /**
     * A text becomes sound without tags, with the voice for its language, and the call is logged.
     */
    public function test_speak(): void {
        global $DB;
        $id = $this->pai()->create_speech_connection(['voices' => "heart\r\nde = thorsten | piper-de\nfr=siwis"]);
        $result = api::speak(' Water evaporates. ', ['component' => 'mod_example', 'trace' => true]);
        $this->assertEqualsWithDelta(17 * 3 * 0.024, $result['duration'], 0.001);
        $this->assertStringStartsWith("\xFF\xF3", $result['audio']);
        $this->assertStringNotContainsString('Info', $result['audio']);
        $body = end($this->mock->requests)['body'];
        $this->assertSame(['mock-voice', 'Water evaporates.', 'heart', 'mp3'], array_values($body));
        $usage = $DB->get_record('local_privateai_usage', ['purpose' => 'speak'], '*', MUST_EXIST);
        $this->assertSame(['conn' . $id, 'mock-voice'], [$usage->backend, $usage->model]);
        $this->assertSame('ok', local\tracer::get($result['traceid'])->status);

        $voices = ['de_du' => ['piper-de', 'thorsten'], 'fr' => ['mock-voice', 'siwis'], 'it' => ['mock-voice', 'heart']];
        foreach ($voices as $language => $expected) {
            api::speak('Hallo', ['language' => $language]);
            $body = end($this->mock->requests)['body'];
            $this->assertSame($expected, [$body['model'], $body['voice']]);
        }

        $this->mock->speech = 'RIFF....WAVEfmt ';
        $this->expectExceptionMessage(get_string('error:speechformat', 'local_privateai'));
        api::speak('Hallo');
    }

    /**
     * Listening and speaking are found separately, on one worker or on two.
     */
    public function test_two_workers(): void {
        $voice = $this->pai()->create_speech_connection();
        $this->assertContains('speak', api::get_capabilities()['features']);
        $this->assertNotContains('transcribe', api::get_capabilities()['features']);
        $this->assertSame(['media' => 'ok'], array_column($this->checks(), 'status', 'id'));

        $whisper = $this->pai()->create_media_connection();
        $this->assertSame([$whisper, $voice], [media::connection()->id, media::connection('speak')->id]);
        $this->assertSame(['media', 'media_speech'], array_keys($this->checks()));
        $this->mock->mediamodels = ['mock-whisper'];
        $this->assertSame(['ok', 'error'], array_column($this->checks(), 'status'));

        connections::delete($voice);
        $this->assertNotContains('speak', api::get_capabilities()['features']);
        $this->assertArrayHasKey('maxchars', api::get_capabilities()['media']['speech']);
        $this->expectExceptionMessage(get_string('error:nospeech', 'local_privateai'));
        api::speak('Hello');
    }

    /**
     * MP3 of different encoders is read frame by frame.
     */
    public function test_mp3(): void {
        // MPEG 1, 128 kbit/s, 44.1 kHz: 417 bytes, one more with padding.
        $frame = str_pad("\xFF\xFB\x90\x00", 417, "\0");
        $padded = str_pad("\xFF\xFB\x92\x00", 418, "\0");
        $sound = $frame . $padded . $frame;
        $result = mp3::read("junk\xFF" . $sound . str_pad('TAG', 128));
        $this->assertSame($sound, $result['audio']);
        $this->assertEqualsWithDelta(3 * 1152 / 44100, $result['duration'], 0.0001);
        $this->assertSame($sound, mp3::read($sound . substr($frame, 0, 100))['audio'], 'A cut frame is left out.');
        $this->assertSame($sound, mp3::read(substr_replace($frame, 'Xing', 36, 4) . $sound)['audio']);
        foreach (['', "\xFF", 'ID3', 'RIFF....WAVE', str_repeat("\xFF", 50), '{"error": "no"}'] as $other) {
            $this->assertNull(mp3::read($other));
        }
    }

    /**
     * A worker needs a model, and a model that speaks needs a voice.
     */
    public function test_form_speech(): void {
        $form = new connection_form(null, ['kind' => 'media', 'id' => 0]);
        $data = ['id' => 0, 'kind' => 'media', 'driver' => 'openai_audio', 'name' => 'Voice', 'enabled' => 1, 'allowremote' => 0,
            'url' => 'http://127.0.0.1:8000/v1', 'model' => '', 'speechmodel' => '', 'voices' => '', 'language' => ''];
        $errors = fn(array $changes): array => array_keys($form->validation($changes + $data, []));
        $this->assertSame(['model'], $errors([]));
        $this->assertSame(['voices'], $errors(['speechmodel' => 'kokoro']));
        $this->assertSame(['voices'], $errors(['speechmodel' => 'kokoro', 'voices' => 'de = thorsten']));
        $this->assertSame(['voices'], $errors(['speechmodel' => 'kokoro', 'voices' => "heart\ngerman = thorsten"]));
        $data = ['speechmodel' => 'kokoro', 'voices' => "heart\nde = thorsten"] + $data;
        $this->assertSame([], $form->validation($data, []));
        $id = connections::save(connection_form::to_connection((object)$data));
        $this->assertSame($data['voices'], connection_form::to_form(connections::get($id))['voices']);
        $this->assertSame(['kokoro'], media::driver(connections::get($id))->get_models());
    }

    /**
     * The form checks its values, and the key is stored encrypted and never sent back.
     */
    public function test_form(): void {
        global $DB;
        $data = ['id' => 0, 'kind' => 'media', 'driver' => 'openai_audio', 'name' => 'Whisper', 'enabled' => 1,
            'allowremote' => 0, 'url' => 'http://8.8.8.8/v1', 'apikey' => 'secret', 'model' => 'small', 'language' => 'german',
            'minutes' => 0];
        $form = new connection_form(null, ['kind' => 'media', 'id' => 0]);
        $this->assertEqualsCanonicalizing(['url', 'language'], array_keys($form->validation($data, [])));
        $data = ['url' => 'http://127.0.0.1:8000/v1', 'language' => 'de-AT'] + $data;
        $this->assertSame([], $form->validation($data, []));

        $id = connections::save(connection_form::to_connection((object)$data));
        $this->assertStringNotContainsString('secret', $DB->get_field(connections::TABLE, 'config', ['id' => $id]));
        $stored = connections::get($id);
        $this->assertSame(['secret', 'de', 1], [$stored->config['apikey'], $stored->config['language'],
            $stored->config['minutes']]);
        $values = connection_form::to_form($stored);
        $this->assertSame(['', 'small'], [$values['apikey'], $values['model']]);
    }
}
