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

namespace local_privateai\media;

/**
 * A worker that listens to audio and video, reads texts aloud, or both.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface driver_interface extends worker_interface {
    /**
     * Whether the worker can listen to a file.
     *
     * @param \stored_file $file File.
     * @return bool
     */
    public function supports(\stored_file $file): bool;

    /**
     * Write down what is said in a file.
     *
     * @param \stored_file $file Audio or video file.
     * @param string $language Two or three letter language code, empty to let the worker find out.
     * @return array Keys text, language, duration (seconds) and segments (list of start, end, text).
     * @throws \moodle_exception When the file cannot be read; the message says what to do.
     */
    public function transcribe(\stored_file $file, string $language = ''): array;

    /**
     * Read a short text aloud.
     *
     * @param string $text Plain text.
     * @param string $language Two or three letter language code that decides about the voice, empty for the usual voice.
     * @return array Keys audio (MP3 frames without tags, so pieces can be joined) and duration (seconds).
     * @throws \moodle_exception When the text cannot be read aloud; the message says what to do.
     */
    public function speak(string $text, string $language = ''): array;
}
