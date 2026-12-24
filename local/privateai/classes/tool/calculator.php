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

use local_privateai\local\calculation;
use local_privateai\local\stated_facts;

/**
 * Sums, percentages and rounding.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calculator extends calculation_base {
    /** @var string Name of the switch in the settings, without "tool_". */
    protected const SWITCH = 'calculate';

    /** @var string[] Functions that can be used. */
    private const FUNCTIONS = ['round', 'sum', 'average', 'min', 'max', 'sqrt', 'abs'];

    #[\Override]
    public function get_name(): string {
        return 'calculate';
    }

    #[\Override]
    public function get_description(): string {
        return 'Calculate a formula exactly. Use this for every sum, average or percentage instead of calculating yourself. '
            . 'Not for points lost by late work and not for the grade that is needed.';
    }

    #[\Override]
    public function get_parameters(): array {
        return [
            'type' => 'object',
            'properties' => [
                'formula' => ['type' => 'string', 'description' => 'Numbers from the question or the material with + - * / ( ), '
                    . 'or average(), sum(), round(), min(), max(). A dot for decimals. Example: average(70, 85, 92). '
                    . '17 of 20 in percent: 17 / 20 * 100'],
            ],
            'required' => ['formula'],
        ];
    }

    #[\Override]
    public function calculate(array $arguments, int $userid, int $courseid, stated_facts $facts): calculation {
        global $CFG;
        require_once($CFG->libdir . '/mathslib.php');
        $formula = \core_text::strtolower(trim((string)($arguments['formula'] ?? ''), " =\t\n"));
        preg_match_all('/[a-z_]+/', $formula, $names);
        if (is_numeric($formula)) {
            return $this->impossible('', 'Nothing has to be calculated here. Answer the question.');
        }
        if (
            $formula === '' || strlen($formula) > 200 || preg_match('/[^a-z0-9_+\-*\/().,\s]/', $formula)
                || array_diff($names[0], self::FUNCTIONS)
        ) {
            return $this->impossible(get_string('calc:badformula', 'local_privateai'), 'Write numbers and + - * / ( ) only.');
        }
        preg_match_all('/\d+(?:\.\d+)?/', $formula, $numbers);
        $numbers = array_map('floatval', $numbers[0]);
        // A percentage needs 100, and a mean the count of its numbers. Neither has to be stated.
        $count = count($numbers) - 1;
        $check = array_filter($numbers, static fn(float $number): bool => $number !== 100.0);
        if ($count > 1 && preg_match('/\/\s*' . $count . '\s*\)?$/', $formula)) {
            array_pop($check);
        }
        if ($unknown = $this->unknown_numbers($check, $facts)) {
            return $unknown;
        }
        $value = $numbers ? (new \calc_formula('=' . $formula))->evaluate() : false;
        if (!is_numeric($value) || !is_finite((float)$value)) {
            return $this->impossible(get_string('calc:badformula', 'local_privateai'), 'Write numbers and + - * / ( ) only.');
        }
        return $this->done(self::number((float)$value), [get_string('calc:formula', 'local_privateai') => $formula]);
    }
}
