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

namespace local_privateai\local;

/**
 * Collects an answer and notices when the model says the same thing again and again. Small models do that at times, and a
 * text in the course can ask for it. Without a limit, one question would keep the AI server busy until the time is up.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class endless_text {
    /** @var int Longest piece that counts as repeated, in bytes. */
    private const LONGEST = 160;

    /** @var int Times a piece has to follow itself. */
    private const TIMES = 8;

    /** @var int Bytes that the repetition has to fill. Shorter ones occur in tables, songs and lists of numbers. */
    private const ENOUGH = 320;

    /** @var int New bytes before the text is looked at again. */
    private const STEP = 80;

    /** @var string The text so far. */
    public string $text = '';

    /** @var int Length at the last look. */
    private int $seen = 0;

    /**
     * Constructor.
     *
     * @param bool $iswatched Whether to look for repetitions. JSON has to stay whole, and has a limit of its own.
     */
    public function __construct(
        /** @var bool Whether to look for repetitions. */
        private readonly bool $iswatched = true
    ) {
    }

    /**
     * Take the next piece of the answer.
     *
     * @param string $piece Piece.
     * @return bool True when the answer repeats itself and was cut. Nothing more should be read then.
     */
    public function add(string $piece): bool {
        $this->text .= $piece;
        if (!$this->iswatched || strlen($this->text) - $this->seen < self::STEP) {
            return false;
        }
        $this->seen = strlen($this->text);
        $cut = self::cut($this->text);
        $isendless = $cut !== $this->text;
        $this->text = $cut;
        return $isendless;
    }

    /**
     * Take away a repetition at the end of a text, except for its first piece.
     *
     * @param string $text Text.
     * @return string
     */
    public static function cut(string $text): string {
        $length = strlen($text);
        for ($size = 1; $size <= self::LONGEST && $size * self::TIMES <= $length; $size++) {
            $piece = substr($text, -$size);
            // Lines in tables and rows of dots are no words.
            if (substr($text, -2 * $size, $size) !== $piece || !preg_match('/[\p{L}\p{N}]/u', mb_scrub($piece, 'UTF-8'))) {
                continue;
            }
            $start = $length - $size;
            while ($start >= $size && substr_compare($text, $piece, $start - $size, $size) === 0) {
                $start -= $size;
            }
            // The repetition can begin in the middle of a piece.
            while ($start > 0 && $text[$start - 1] === $text[$start - 1 + $size]) {
                $start--;
            }
            if ($length - $start >= max(self::ENOUGH, self::TIMES * $size)) {
                return rtrim(mb_strcut($text, 0, $start + $size, 'UTF-8'));
            }
        }
        return $text;
    }
}
