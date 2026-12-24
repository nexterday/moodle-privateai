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

namespace local_privateai\tool;

use local_privateai\config;
use local_privateai\local\calculation;
use local_privateai\local\stated_facts;

/**
 * What all built-in calculations share.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class calculation_base implements calculation_interface {
    /** @var string Name of the switch in the settings, without "tool_". */
    protected const SWITCH = '';

    #[\Override]
    public function is_available(int $userid, int $courseid): bool {
        return config::tool_enabled(static::SWITCH);
    }

    #[\Override]
    public function execute(array $arguments, int $userid, int $courseid): array {
        return $this->calculate($arguments, $userid, $courseid, new stated_facts([], []))->for_model();
    }

    /**
     * A calculation that is not possible.
     *
     * @param string $reason Reason for the user.
     * @param string $hint What the model can do about it, in English.
     * @return calculation
     */
    protected function impossible(string $reason, string $hint = ''): calculation {
        return calculation::impossible($this->get_name(), get_string('tool_' . static::SWITCH, 'local_privateai'), $reason, $hint);
    }

    /**
     * Start a result.
     *
     * @param string $result Result for the user.
     * @param string[] $rows Inputs and steps: text by label.
     * @return calculation
     */
    protected function done(string $result, array $rows): calculation {
        return new calculation($this->get_name(), get_string('tool_' . static::SWITCH, 'local_privateai'), $result, $rows);
    }

    /**
     * A number in the format of the user, without needless zeros.
     *
     * @param float $number Number.
     * @param int $decimals Most decimals.
     * @return string
     */
    protected static function number(float $number, int $decimals = 4): string {
        return format_float($number, $decimals, true, true);
    }

    /**
     * Refuse numbers the model made up.
     *
     * @param float[] $numbers Numbers.
     * @param stated_facts $facts Facts.
     * @return calculation|null Null when all are known.
     */
    protected function unknown_numbers(array $numbers, stated_facts $facts): ?calculation {
        $unknown = array_filter($numbers, static fn(float $number): bool => !$facts->has_number($number)
            // 15 % is written as 0.15 in a formula.
            && !($number < 1 && $facts->has_number(round($number * 100, 6))));
        return $unknown ? $this->impossible(
            get_string('calc:unknown', 'local_privateai', implode(', ', array_map(self::number(...), $unknown))),
            'Use only numbers from the question and the course material.'
        ) : null;
    }
}
