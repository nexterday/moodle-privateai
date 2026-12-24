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

namespace quiz_privateai\local;

/**
 * One answer of one attempt, without the name of the person.
 *
 * @package    quiz_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer {
    /**
     * Constructor.
     *
     * @param int $usageid Question usage of the attempt.
     * @param int $steps Number of the last step, to notice a change.
     * @param string $text Text as it was written.
     * @param \question_state $state State.
     * @param float|null $mark Points it has.
     */
    public function __construct(
        /** @var int Question usage of the attempt. */
        public readonly int $usageid,
        /** @var int Number of the last step. */
        public readonly int $steps,
        /** @var string Text as it was written. */
        public readonly string $text,
        /** @var \question_state State. */
        public readonly \question_state $state,
        /** @var float|null Points it has. */
        public readonly ?float $mark,
    ) {
    }

    /**
     * Whether a person gave the points.
     *
     * @return bool
     */
    public function is_marked(): bool {
        return $this->state->is_commented();
    }
}
