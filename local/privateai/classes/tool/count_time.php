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
 * Days and hours between two moments, in the time zone of the user. The change to summer time is included.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class count_time extends calculation_base {
    /** @var string Name of the switch in the settings, without "tool_". */
    protected const SWITCH = 'time';

    #[\Override]
    public function get_name(): string {
        return 'count_time';
    }

    #[\Override]
    public function get_description(): string {
        return 'Count the days and hours between two dates. Use this for "how many days until" or "how late is it" '
            . 'when two dates are known, instead of counting yourself.';
    }

    #[\Override]
    public function get_parameters(): array {
        $text = '"now", or a date from the question or the material as YYYY-MM-DD HH:MM';
        return [
            'type' => 'object',
            'properties' => [
                'from' => ['type' => 'string', 'description' => $text],
                'to' => ['type' => 'string', 'description' => $text],
            ],
            'required' => ['from', 'to'],
        ];
    }

    #[\Override]
    public function calculate(array $arguments, int $userid, int $courseid, stated_facts $facts): calculation {
        $zone = \core_date::get_user_timezone_object(\core_user::get_user($userid, '*', MUST_EXIST));
        $moments = [];
        $near = $this->start_of($courseid, $zone);
        foreach (['from', 'to'] as $key) {
            $value = trim((string)($arguments[$key] ?? ''));
            $moment = self::read($value, $zone);
            if (!$moment) {
                return $this->impossible(get_string('calc:baddate', 'local_privateai'), 'Write dates as YYYY-MM-DD HH:MM.');
            }
            if ($value !== 'now' && !$facts->has_year((int)$moment->format('Y'))) {
                // Texts often leave out the year, and models then make one up. The card shows the date with its year.
                $moment = self::closest($moment, $near);
            }
            if ($value !== 'now' && !$facts->has_moment($moment)) {
                return $this->impossible(
                    get_string('calc:unknown', 'local_privateai', self::format($moment, $value)),
                    'Use only dates from the question and the course material. Write "now" for today, never a guessed date.'
                );
            }
            $moments[] = [$moment, self::format($moment, $value)];
            $near = $moment;
        }
        // The order a model gives them in means nothing.
        usort($moments, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        [[$early, $from], [$late, $to]] = $moments;
        $rows = [get_string('calc:from', 'local_privateai') => $from, get_string('calc:to', 'local_privateai') => $to];
        $full = (int)$early->diff($late)->days;
        $rest = intdiv($late->getTimestamp() - $early->modify('+' . $full . ' days')->getTimestamp(), MINSECS);
        $rows[get_string('calc:starteddays', 'local_privateai')] = (string)($full + ($rest > 0 ? 1 : 0));
        $hours = ($late->getTimestamp() - $early->getTimestamp()) / HOURSECS;
        $rows[get_string('calc:allhours', 'local_privateai')] = self::number($hours, 2);
        return $this->done(format_time($full * DAYSECS + $rest * MINSECS), $rows);
    }

    /**
     * The middle of the first year of a course, or now.
     *
     * @param int $courseid Course.
     * @param \DateTimeZone $zone Time zone.
     * @return \DateTimeImmutable
     */
    private function start_of(int $courseid, \DateTimeZone $zone): \DateTimeImmutable {
        $start = $courseid && $courseid !== (int)SITEID ? (int)get_course($courseid)->startdate : 0;
        // A course that started long ago is used again each year.
        $now = \core\di::get(\core\clock::class)->time();
        $time = $start > $now - YEARSECS ? $start + intdiv(YEARSECS, 2) - 30 * DAYSECS : $now;
        return (new \DateTimeImmutable('@' . $time))->setTimezone($zone);
    }

    /**
     * The same day in the year that is closest to a moment.
     *
     * @param \DateTimeImmutable $moment Day with a year nobody named.
     * @param \DateTimeImmutable $near Moment.
     * @return \DateTimeImmutable
     */
    private static function closest(\DateTimeImmutable $moment, \DateTimeImmutable $near): \DateTimeImmutable {
        $best = null;
        foreach ([-1, 0, 1] as $offset) {
            $year = (int)$near->format('Y') + $offset;
            $other = $moment->setDate($year, (int)$moment->format('n'), (int)$moment->format('j'));
            $gap = abs($other->getTimestamp() - $near->getTimestamp());
            if (!$best || $gap < abs($best->getTimestamp() - $near->getTimestamp())) {
                $best = $other;
            }
        }
        return $best;
    }

    /**
     * Read a moment.
     *
     * @param string $value Date from the model.
     * @param \DateTimeZone $zone Time zone.
     * @return \DateTimeImmutable|null Null when it is no date.
     */
    private static function read(string $value, \DateTimeZone $zone): ?\DateTimeImmutable {
        if ($value === 'now') {
            return (new \DateTimeImmutable('@' . \core\di::get(\core\clock::class)->time()))->setTimezone($zone);
        }
        $pattern = '/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::\d{2})?)?$/';
        if (!preg_match($pattern, $value, $p) || !checkdate((int)$p[2], (int)$p[3], (int)$p[1])) {
            return null;
        }
        if ((int)($p[4] ?? 0) > 23 || (int)($p[5] ?? 0) > 59) {
            return null;
        }
        return new \DateTimeImmutable("$p[1]-$p[2]-$p[3] " . ($p[4] ?? '00') . ':' . ($p[5] ?? '00'), $zone);
    }

    /**
     * Moment for the card.
     *
     * @param \DateTimeImmutable $moment Moment.
     * @param string $value Date from the model.
     * @return string
     */
    private static function format(\DateTimeImmutable $moment, string $value): string {
        $format = strlen($value) === 10 ? 'strftimedate' : 'strftimedatetime';
        return userdate($moment->getTimestamp(), get_string($format, 'langconfig'), $moment->getTimezone()->getName());
    }
}
