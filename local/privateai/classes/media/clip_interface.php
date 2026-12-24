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
 * A worker that films short silent clips from a description.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface clip_interface extends background_interface {
    /**
     * Ask for a clip.
     *
     * @param string $prompt What the clip shows, in English.
     * @return string Id of the clip at the worker.
     * @throws \moodle_exception When the worker does not take the clip; the message says what to do.
     */
    public function submit(string $prompt): string;

    /**
     * How long the clips of this worker are.
     *
     * @return float Seconds.
     */
    public function get_seconds(): float;
}
