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
 * Reads MP3 audio far enough to join several pieces into one file and to know how long they last.
 *
 * Encoders put a frame with the length of the piece in front. Players would believe the first one and stop early or show a
 * wrong time, so tags and such frames are left out. What remains can be appended to another piece of the same voice.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mp3 {
    /** @var int[] Kilobits per second by index, MPEG 1. */
    private const RATES1 = [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320];

    /** @var int[] Kilobits per second by index, MPEG 2 and 2.5. */
    private const RATES2 = [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];

    /** @var int[] Samples per second by index, MPEG 1. The other versions use a half and a quarter of it. */
    private const SAMPLING = [44100, 48000, 32000];

    /**
     * The sound in a piece of MP3 audio.
     *
     * @param string $bytes Answer of a worker.
     * @return array|null Keys audio (frames only) and duration (seconds), null when it is not MP3.
     */
    public static function read(string $bytes): ?array {
        $position = self::after_tag($bytes);
        $length = strlen($bytes);
        $audio = '';
        $duration = 0.0;
        $first = true;
        while ($position < $length) {
            $frame = self::frame($bytes, $position);
            if (!$frame || $position + $frame['size'] > $length) {
                // Not the start of a frame: look for the next one.
                $next = strpos($bytes, "\xFF", $position + 1);
                if ($next === false) {
                    break;
                }
                $position = $next;
                continue;
            }
            $data = substr($bytes, $position, $frame['size']);
            $position += $frame['size'];
            $isinfo = $first && preg_match('/Xing|Info|VBRI/', substr($data, 4, 40));
            $first = false;
            if (!$isinfo) {
                $audio .= $data;
                $duration += $frame['seconds'];
            }
        }
        return $audio === '' ? null : ['audio' => $audio, 'duration' => $duration];
    }

    /**
     * Where the sound starts: after the ID3 tag, if there is one.
     *
     * @param string $bytes Audio.
     * @return int
     */
    private static function after_tag(string $bytes): int {
        if (!str_starts_with($bytes, 'ID3') || strlen($bytes) < 10) {
            return 0;
        }
        $size = 0;
        foreach (str_split(substr($bytes, 6, 4)) as $byte) {
            $size = $size * 128 + (ord($byte) & 0x7F);
        }
        return 10 + $size;
    }

    /**
     * The frame at a position. The next frame, or the end, must follow it, because sound can look like the start of one.
     *
     * @param string $bytes Audio.
     * @param int $position Position.
     * @return array|null Keys size (bytes) and seconds, null when no frame starts here.
     */
    private static function frame(string $bytes, int $position): ?array {
        $frame = self::header(substr($bytes, $position, 4));
        if (!$frame) {
            return null;
        }
        $next = substr($bytes, $position + $frame['size'], 4);
        return strlen($next) < 4 || str_starts_with($next, 'TAG') || self::header($next) ? $frame : null;
    }

    /**
     * Read the header of a frame.
     *
     * @param string $header Four bytes.
     * @return array|null Keys size (bytes) and seconds, null when it is no MP3 header.
     */
    private static function header(string $header): ?array {
        if (strlen($header) < 4) {
            return null;
        }
        [1 => $sync, 2 => $kind, 3 => $rates] = unpack('C4', $header);
        $version = ($kind >> 3) & 3;
        $rate = $rates >> 4;
        $sampling = ($rates >> 2) & 3;
        $islayer3 = $sync === 0xFF && ($kind & 0xE6) === 0xE2;
        if (!$islayer3 || $version === 1 || $rate === 0 || $rate === 15 || $sampling === 3) {
            return null;
        }
        $ismpeg1 = $version === 3;
        $frequency = intdiv(self::SAMPLING[$sampling], $ismpeg1 ? 1 : ($version === 2 ? 2 : 4));
        $samples = $ismpeg1 ? 1152 : 576;
        $bits = ($ismpeg1 ? self::RATES1 : self::RATES2)[$rate] * 1000;
        return ['size' => intdiv(intdiv($samples, 8) * $bits, $frequency) + (($rates >> 1) & 1),
            'seconds' => $samples / $frequency];
    }
}
