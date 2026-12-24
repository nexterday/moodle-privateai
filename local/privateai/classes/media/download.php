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

use Psr\Http\Message\StreamInterface;

/**
 * Saves the videos that media workers send.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class download {
    /** @var int Largest video fetched. */
    private const MAX_BYTES = 2 * 1024 * 1024 * 1024;

    /**
     * Save a video in the temporary folder of this request.
     *
     * @param StreamInterface $body Answer of the worker.
     * @param string $error String to show when this is not an MP4 file.
     * @return string Path.
     * @throws \moodle_exception When there is no usable video or no space for it.
     */
    public static function mp4(StreamInterface $body, string $error): string {
        $path = make_request_directory() . '/video.mp4';
        $file = fopen($path, 'wb');
        $size = 0;
        $start = '';
        while (!$body->eof() && $size <= self::MAX_BYTES) {
            $piece = $body->read(64 * 1024);
            if (fwrite($file, $piece) !== strlen($piece)) {
                fclose($file);
                throw new \moodle_exception('error:videosave', 'local_privateai');
            }
            $size += strlen($piece);
            $start = strlen($start) < 8 ? substr($start . $piece, 0, 8) : $start;
        }
        fclose($file);
        // Every MP4 file starts with a box called "ftyp".
        if ($size > self::MAX_BYTES || substr($start, 4) !== 'ftyp') {
            throw new \moodle_exception($error, 'local_privateai');
        }
        return $path;
    }
}
