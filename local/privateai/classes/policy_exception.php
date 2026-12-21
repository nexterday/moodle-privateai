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

namespace local_privateai;

/**
 * Thrown when a site-wide breaker keeps AI from answering. The message is written for learners.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class policy_exception extends \moodle_exception {
    /** @var string Breaker that stopped the request, see local\policy::BREAKERS. */
    public readonly string $breaker;

    /** @var int When AI is expected back, 0 when unknown. */
    public readonly int $until;

    /**
     * Constructor.
     *
     * @param array $block Block from local\policy::get_block().
     */
    public function __construct(array $block) {
        $this->breaker = $block['breaker'];
        $this->until = $block['until'];
        parent::__construct('error:resting_' . $block['breaker'], 'local_privateai', '', $block['returns']);
    }
}
