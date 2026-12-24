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

/**
 * Data generator for local_privateai.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_privateai_generator extends component_generator_base {
    /**
     * Switch the plugin on with the offline mock backend and small vectors.
     *
     * @return \local_privateai\local\mock_backend
     */
    public function setup_mock(): \local_privateai\local\mock_backend {
        set_config('enabled', 1, 'local_privateai');
        set_config('embeddingdims', 64, 'local_privateai');
        set_config('chatmodel', 'mock-chat', 'local_privateai');
        set_config('embedmodel', 'mock-embed', 'local_privateai');
        set_config('endpoint', 'http://127.0.0.1:11434', 'local_privateai');
        $mock = new \local_privateai\local\mock_backend();
        \local_privateai\local\transport::set_mock($mock);
        \local_privateai\backend\factory::reset();
        \local_privateai\db_manager::reset();
        \local_privateai\local\context_settings::reset();
        \local_privateai\local\ocr::reset();
        \local_privateai\local\media::reset();
        \local_privateai\local\engine::reset();
        return $mock;
    }

    /**
     * A text recognition connection.
     *
     * @param string $driver tesseract_http or vision.
     * @return int Connection id.
     */
    public function create_ocr_connection(string $driver = 'tesseract_http'): int {
        return \local_privateai\local\connections::save((object)['name' => 'Scans', 'kind' => 'ocr', 'driver' => $driver,
            'enabled' => 1, 'allowremote' => 0, 'config' => ['url' => 'http://127.0.0.1:8884/ocr', 'apikey' => '',
            'languages' => 'eng+deu', 'maxpages' => 5]]);
    }

    /**
     * A media worker connection.
     *
     * @param array $config Config that differs from the default.
     * @param bool $allowremote Whether a host outside the network is allowed.
     * @return int Connection id.
     */
    public function create_media_connection(array $config = [], bool $allowremote = false): int {
        return \local_privateai\local\connections::save((object)['name' => $config['name'] ?? 'Whisper', 'kind' => 'media',
            'driver' => 'openai_audio', 'enabled' => 1, 'allowremote' => (int)$allowremote, 'config' => $config + [
            'url' => 'http://127.0.0.1:8000/v1', 'apikey' => '', 'model' => 'mock-whisper', 'language' => '', 'minutes' => 60]]);
    }

    /**
     * A media worker connection that only reads aloud.
     *
     * @param array $config Config that differs from the default.
     * @param bool $allowremote Whether a host outside the network is allowed.
     * @return int Connection id.
     */
    public function create_speech_connection(array $config = [], bool $allowremote = false): int {
        return $this->create_media_connection($config + ['name' => 'Voice', 'model' => '', 'speechmodel' => 'mock-voice',
            'voices' => "heart\nde = thorsten"], $allowremote);
    }

    /**
     * A connection to a video worker.
     *
     * @param string $url Address.
     * @param bool $allowremote Whether a host outside the network is allowed.
     * @return int Connection id.
     */
    public function create_video_connection(string $url = 'http://127.0.0.1:8090', bool $allowremote = false): int {
        return \local_privateai\local\connections::save((object)['name' => 'Videos', 'kind' => 'media',
            'driver' => 'video_worker', 'enabled' => 1, 'allowremote' => (int)$allowremote, 'config' => [
            'url' => $url, 'apikey' => '', 'renderer' => 'slides', 'minutes' => 60]]);
    }

    /**
     * A connection to a Private AI Engine, checked once so that its tasks are known.
     *
     * @param string $url Address.
     * @param bool $allowremote Whether an engine outside the network is allowed.
     * @return int Connection id.
     */
    public function create_engine_connection(string $url = 'http://127.0.0.1:8090', bool $allowremote = false): int {
        $id = \local_privateai\local\connections::save((object)['name' => 'Engine', 'kind' => 'engine', 'driver' => 'engine',
            'enabled' => 1, 'allowremote' => (int)$allowremote, 'config' => ['url' => $url, 'apikey' => 'a key for these tests']]);
        \local_privateai\local\engine::test(\local_privateai\local\connections::get($id));
        return $id;
    }

    /**
     * A connection to ComfyUI.
     *
     * @param string $model Key of comfyui::PRESETS.
     * @param string $url Address.
     * @return int Connection id.
     */
    public function create_clip_connection(string $model = 'wan21', string $url = 'http://127.0.0.1:8188'): int {
        return \local_privateai\local\connections::save((object)['name' => 'Clips', 'kind' => 'media',
            'driver' => 'comfyui', 'enabled' => 1, 'allowremote' => 0, 'config' => [
            'url' => $url, 'apikey' => '', 'clipmodel' => $model, 'minutes' => 60]]);
    }

    /**
     * A research library with a preset, switched on, as after the first import was asked for.
     *
     * @param string $preset epfl or eth.
     * @param array $mapping Rules that differ from the preset.
     * @return int Connection id.
     */
    public function create_library(string $preset = 'epfl', array $mapping = []): int {
        $connection = \local_privateai\library\presets::discover($preset, '', true, '');
        $connection->enabled = 1;
        $connection->mapping = $mapping + $connection->mapping;
        return \local_privateai\local\connections::save($connection);
    }

    /**
     * Import a library completely.
     *
     * @param int $id Connection id.
     * @return stdClass The connection afterwards.
     */
    public function import_library(int $id): stdClass {
        do {
            $connection = \local_privateai\local\connections::get($id);
            $delay = (new \local_privateai\library\harvester($connection))->work(time() + MINSECS, fn() => null);
        } while ($delay === 0);
        return \local_privateai\local\connections::get($id);
    }

    /**
     * Create a chunk directly in the Moodle store.
     *
     * @param array $data Fields; courseid and chunktext are required.
     * @return stdClass
     */
    public function create_chunk(array $data): stdClass {
        global $DB;
        $text = (string)$data['chunktext'];
        $record = (object)array_merge([
            'generation' => \local_privateai\config::generation(),
            'cmid' => 0,
            'userid' => 0,
            'groupid' => 0,
            'sourcetype' => 'test',
            'sourceid' => random_int(1, 1000000),
            'chunkindex' => 0,
            'isprivate' => 0,
            'sourcelabel' => 'Test source',
            'sourceurl' => 'https://example.com/',
            'timemodified' => time(),
        ], $data);
        $record->contenthash = sha1('mock-embed|' . $record->sourcelabel . '|' . $text);
        $record->embedding = json_encode(\local_privateai\local\mock_backend::vector($record->sourcelabel . "\n" . $text));
        $record->id = $DB->insert_record('local_privateai_chunks', $record);
        return $record;
    }

    /**
     * A quiz of a course with an attempt in progress, without running the question engine.
     *
     * @param int $courseid Course.
     * @param int $userid User.
     * @return int Attempt.
     */
    public function create_open_quiz_attempt(int $courseid, int $userid): int {
        global $DB;
        $quiz = $this->datagenerator->create_module('quiz', ['course' => $courseid]);
        return (int)$DB->insert_record('quiz_attempts', (object)['quiz' => $quiz->id, 'userid' => $userid, 'attempt' => 1,
            'uniqueid' => random_int(100000, 999999), 'layout' => '', 'currentpage' => 0, 'preview' => 0,
            'state' => 'inprogress', 'timestart' => time() - 60, 'timefinish' => 0, 'timemodified' => time(),
            'timemodifiedoffline' => 0, 'timecheckstate' => null, 'sumgrades' => null]);
    }

    /**
     * Create a conversation message.
     *
     * @param array $data Fields; userid and courseid are required.
     * @return stdClass
     */
    public function create_message(array $data): stdClass {
        global $DB;
        $record = (object)array_merge([
            'role' => 'user',
            'mode' => 'tutor',
            'content' => 'What is the median?',
            'sources' => null,
            'timecreated' => time(),
        ], $data);
        $record->id = $DB->insert_record('local_privateai_messages', $record);
        return $record;
    }
}
