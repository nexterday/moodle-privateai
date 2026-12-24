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
 * A worker that makes videos or clips. Work takes minutes, so it is handed in and asked for.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface background_interface extends worker_interface {
    /** @var string The worker has not started yet. */
    public const QUEUED = 'queued';

    /** @var string The worker is making the video. */
    public const WORKING = 'working';

    /** @var string The video can be fetched. */
    public const DONE = 'done';

    /** @var string The worker gave up. */
    public const FAILED = 'failed';

    /** @var string The worker does not know the video, for example because it lost its files. */
    public const GONE = 'gone';

    /**
     * How far a video is.
     *
     * @param string $id Id from submit().
     * @return array Keys status (one of the constants), progress (0 to 100) and error (technical text, empty for none).
     * @throws \moodle_exception When the worker does not answer.
     */
    public function state(string $id): array;

    /**
     * Fetch a finished video.
     *
     * @param string $id Id from submit().
     * @return string Path of a temporary MP4 file, removed at the end of the request.
     * @throws \moodle_exception When there is no usable video.
     */
    public function fetch(string $id): string;

    /**
     * Let the worker forget a video. Stops the work on it.
     *
     * @param string $id Id from submit().
     * @throws \moodle_exception When the worker does not answer.
     */
    public function remove(string $id): void;
}
