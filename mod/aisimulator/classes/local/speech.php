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

namespace mod_aisimulator\local;

use local_privateai\api;

/**
 * Speech in a simulation. Recordings are gone as soon as they are written down, and what is read aloud is not stored.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class speech {
    /** @var string File area of a recording while it is written down, never served. */
    public const AREA = 'speech';

    /** @var int Seconds of one recording. */
    public const MAX_SECONDS = 120;

    /** @var int Largest recording in bytes. */
    private const MAX_BYTES = 8 * 1024 * 1024;

    /**
     * What is possible in a simulation now.
     *
     * @param simulation $simulation Simulation.
     * @return bool[] Keys record and listen.
     */
    public static function features(simulation $simulation): array {
        $features = $simulation->allows_voice() ? api::get_capabilities()['features'] : [];
        return ['record' => in_array('transcribe', $features, true), 'listen' => in_array('speak', $features, true)];
    }

    /**
     * Write down what a learner said. The recording is deleted in any case.
     *
     * @param simulation $simulation Simulation.
     * @param int $userid Learner.
     * @param string $audio Recording as base64.
     * @return string Text.
     */
    public static function listen(simulation $simulation, int $userid, string $audio): string {
        $data = strlen($audio) <= self::MAX_BYTES * 4 / 3 + 4 ? base64_decode($audio, true) : false;
        $extension = is_string($data) ? self::extension($data) : '';
        if ($extension === '' || !$simulation->allows_voice()) {
            throw new \moodle_exception('error:recording', gate::COMPONENT);
        }
        $file = get_file_storage()->create_file_from_string(['contextid' => $simulation->context->id,
            'component' => gate::COMPONENT, 'filearea' => self::AREA, 'itemid' => 0, 'filepath' => '/',
            'filename' => random_string(20) . '.' . $extension], $data);
        try {
            $heard = api::transcribe($file, self::options($simulation, $userid));
        } finally {
            $file->delete();
        }
        $text = text::clean($heard['text'], $simulation->max_text());
        if (!preg_match('/[\p{L}\p{N}]/u', $text)) {
            throw new \moodle_exception('error:notheard', gate::COMPONENT);
        }
        return $text;
    }

    /**
     * Have a turn of the partner read aloud.
     *
     * @param simulation $simulation Simulation.
     * @param \stdClass $attempt Attempt.
     * @param int $turnid Turn.
     * @return string MP3.
     */
    public static function speak(simulation $simulation, \stdClass $attempt, int $turnid): string {
        global $DB;
        if (!$simulation->allows_voice()) {
            throw new \moodle_exception('error:recording', gate::COMPONENT);
        }
        $text = $DB->get_field(attempts::TURNS, 'turntext', ['id' => $turnid, 'attemptid' => $attempt->id,
            'speaker' => attempts::PARTNER], MUST_EXIST);
        return api::speak($text, self::options($simulation, $attempt->userid))['audio'];
    }

    /**
     * Remove recordings an interrupted request left behind.
     */
    public static function clean_up(): void {
        global $DB;
        $files = $DB->get_fieldset_select(
            'files',
            'id',
            'component = :component AND filearea = :area AND timecreated < :before',
            ['component' => gate::COMPONENT, 'area' => self::AREA, 'before' => time() - HOURSECS]
        );
        foreach ($files as $fileid) {
            get_file_storage()->get_file_by_id((int)$fileid)?->delete();
        }
    }

    /**
     * Options for the hub.
     *
     * @param simulation $simulation Simulation.
     * @param int $userid Learner.
     * @return array
     */
    private static function options(simulation $simulation, int $userid): array {
        return ['component' => gate::COMPONENT, 'userid' => $userid, 'context' => $simulation->context]
            + ($simulation->record->language !== '' ? ['language' => $simulation->record->language] : []);
    }

    /**
     * Kind of a recording, by its first bytes. Browsers record WebM, Ogg or MP4.
     *
     * @param string $data Recording.
     * @return string File extension, empty when it is none of them.
     */
    private static function extension(string $data): string {
        return match (true) {
            str_starts_with($data, "\x1A\x45\xDF\xA3") => 'webm',
            str_starts_with($data, 'OggS') => 'ogg',
            substr($data, 4, 4) === 'ftyp' => 'm4a',
            default => '',
        };
    }
}
