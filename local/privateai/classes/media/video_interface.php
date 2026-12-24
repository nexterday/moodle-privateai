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
 * A worker that makes videos from a storyboard, sound and pictures.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface video_interface extends background_interface {
    /**
     * Hand in a video.
     *
     * @param array $storyboard Storyboard, see SDK.md. Scenes name their sound and picture by the keys of $files.
     * @param array $files MP3 sound (string) and pictures (\stored_file) by name.
     * @return string Id of the video at the worker.
     * @throws \moodle_exception When the worker does not take the video; the message says what to do.
     */
    public function submit(array $storyboard, array $files): string;
}
