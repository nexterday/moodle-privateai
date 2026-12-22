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
