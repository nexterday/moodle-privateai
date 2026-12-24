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
 * What is known in a conversation: the words of the user, the passages that were found and results of other tools.
 *
 * Calculations check here that a model did not make up a number or a date.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class stated_facts {
    /** @var string[] Languages whose words for numbers and time are known, besides the language of the user. */
    private const LANGUAGES = ['en', 'de', 'fr', 'es', 'it', 'nl', 'pt'];

    /** @var int Highest number that is recognised as a word. */
    private const HIGHEST_WORD = 60;

    /** @var string A number in digits. */
    private const DIGITS = '\d+(?:[.,\x{a0}\x{202f}\']\d+)*';

    /** @var string[] Words for units, as beginnings of a pattern. */
    private const UNITS = [
        'minute' => 'min|minutes?|minuten?|minutos?|minut[oi]|minuut',
        'hour' => 'hours?|hrs?|h|hourly|stunden?|stündlich|heures?|horas?|or[ae]|uur|uren',
        'day' => 'days?|daily|tage?n?|tages|täglich|kalendertage?n?|jours?|d[ií]as?|giorn[oi]|dag(?:en)?',
        'week' => 'weeks?|weekly|wochen?|wöchentlich|semaines?|semanas?|settiman[ae]|weken',
    ];

    /** @var string What follows a number of percentage points. */
    private const PERCENTAGE_POINTS = '/^\s*-?(?:percentage[ -]points?|prozentpunkte?n?|'
        . 'points? de pourcentage|puntos porcentuales)/iu';

    /** @var string What follows a percentage. */
    private const PERCENT = '/^\s*-?(?:%|per ?cent|prozent|pour ?cent|por ?cien|per cento|procent|por ?cento)/iu';

    /** @var string What follows a number of points. */
    private const POINTS = '/^\s*-?(?:\p{L}+\s+)?(?:points?|punkte?n?|puntos?|punti|punten|pontos?|marks?)(?!\p{L})/iu';

    /** @var int[] Seconds by unit. */
    public const SECONDS = ['minute' => MINSECS, 'hour' => HOURSECS, 'day' => DAYSECS, 'week' => WEEKSECS];

    /** @var string[] Results of tools. */
    private array $results = [];

    /** @var array Words for numbers: number by word. */
    private array $words = [];

    /**
     * Constructor.
     *
     * @param string[] $questions What the user wrote, the last question at the end.
     * @param array[] $passages Passages with the keys name, text and url.
     */
    public function __construct(
        /** @var string[] What the user wrote, the last question at the end. */
        private readonly array $questions,
        /** @var array[] Passages with the keys name, text and url. */
        private readonly array $passages
    ) {
    }

    /**
     * Add the result of a tool.
     *
     * @param string $text Text.
     */
    public function add(string $text): void {
        $this->results[] = $text;
    }

    /**
     * Whether somebody stated a number, in digits or as a word.
     *
     * @param float $number Number.
     * @return bool
     */
    public function has_number(float $number): bool {
        foreach ($this->all_texts() as $text) {
            foreach ($this->numbers_in($text) as [$values]) {
                if (self::contains($values, $number)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * How long, in seconds, the last question says that something takes or is late.
     *
     * @return float|null Null when it names no days or hours.
     */
    public function asked_duration(): ?float {
        $question = $this->questions[array_key_last($this->questions)] ?? '';
        $times = array_filter($this->quantities($question), static fn(array $q): bool => $q['kind'] === 'time');
        return $times ? (float)array_sum(array_map(static fn(array $q): float
            => $q['values'][0] * self::SECONDS[$q['unit']], $times)) : null;
    }

    /**
     * Whether the user or a tool stated a number of days or hours. The course material does not count.
     *
     * @param float $number Number.
     * @param string $unit Unit: hour or day.
     * @return bool
     */
    public function has_duration(float $number, string $unit): bool {
        foreach (array_merge($this->questions, $this->results) as $text) {
            foreach ($this->quantities($text) as $quantity) {
                if (($quantity['unit'] ?? '') === $unit && self::contains($quantity['values'], $number)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Whether a year is named anywhere.
     *
     * @param int $year Year.
     * @return bool
     */
    public function has_year(int $year): bool {
        return (bool)preg_grep('/(?<!\d)' . $year . '(?!\d)/', $this->all_texts());
    }

    /**
     * Sentences of a text.
     *
     * @param string $text Text.
     * @return string[]
     */
    private static function sentences(string $text): array {
        $sentences = preg_split('/(?<=[.!?])\s+(?=[\p{Lu}¿¡"„«])|\R+/u', $text) ?: [];
        return array_values(array_filter(array_map('trim', $sentences), 'strlen'));
    }

    /**
     * Whether somebody stated a day and time. The year is not checked, see has_year().
     *
     * @param \DateTimeImmutable $moment Moment in the time zone of the user.
     * @return bool
     */
    public function has_moment(\DateTimeImmutable $moment): bool {
        [$month, $day, $hour, $minute] = array_map('intval', explode(' ', $moment->format('n j G i')));
        $months = $this->month_names($moment);
        foreach ($this->all_texts() as $text) {
            // Both 14/3 and 3/14 are written for the same day; the card shows the date that was understood.
            $pattern = '/(?<!\d)(?:0?' . $day . '\s?[.\/-]\s?0?' . $month . '|0?' . $month . '\s?[\/-]\s?0?' . $day
                . '|\d{4}-0?' . $month . '-0?' . $day . ')(?!\d)/';
            $named = '/(?<!\d)0?' . $day . '(?:st|nd|rd|th|\.|º|er)?\s+(?:of\s+|de\s+)?(?:' . $months . ')(?!\p{L})'
                . '|(?<!\p{L})(?:' . $months . ')\.?\s+0?' . $day . '(?!\d)/iu';
            if (!preg_match($pattern, $text) && !preg_match($named, $text)) {
                continue;
            }
            if (($hour || $minute) && !self::has_time($text, $hour, $minute)) {
                continue;
            }
            return true;
        }
        return false;
    }

    /**
     * Whether a time of the day stands in a text.
     *
     * @param string $text Text.
     * @param int $hour Hour.
     * @param int $minute Minute.
     * @return bool
     */
    private static function has_time(string $text, int $hour, int $minute): bool {
        $minutes = str_pad((string)$minute, 2, '0', STR_PAD_LEFT);
        $twelve = $hour % 12 ?: 12;
        $half = $hour < 12 ? 'a' : 'p';
        $patterns = [
            '0?' . $hour . '\s?[:.h]\s?' . $minutes . '(?!\d)',
            '0?' . $twelve . '[:.]' . $minutes . '\s?' . $half . '\.?m',
        ];
        if (!$minute) {
            $patterns[] = '0?' . $hour . '\s?(?:h|uhr|uur|heures?|horas?)(?!\p{L})';
            $patterns[] = $twelve . '\s?' . $half . '\.?m';
        }
        return (bool)preg_match('/(?<!\d)(?:' . implode('|', $patterns) . ')/iu', $text);
    }

    /**
     * Rules that take something away for each unit of time.
     *
     * @param string $activity Name of a task. When rules name it, only these are returned.
     * @param bool $stated Whether to look at what the user wrote instead of the course material.
     * @return \stdClass[] Fields: sentences (the rule and its neighbours), rule (key of the rule), quote, shares, units, name and
     *                     url.
     */
    public function rules(string $activity = '', bool $stated = false): array {
        $places = !$stated ? $this->passages : array_map(static fn(string $text): array
            => ['name' => '', 'text' => $text, 'url' => ''], $this->questions);
        $rules = [];
        foreach ($places as $place) {
            $sentences = self::sentences($place['text']);
            foreach ($sentences as $key => $sentence) {
                $shares = array_values(array_filter($this->quantities($sentence), static fn(array $q): bool
                    => $q['kind'] !== 'time'));
                $units = array_keys(array_filter(self::UNITS, static fn(string $unit): bool
                    => (bool)preg_match('/(?<!\p{L})(?:' . $unit . ')(?!\p{L})/iu', $sentence)));
                if (!$shares || !$units) {
                    continue;
                }
                $around = array_slice($sentences, max(0, $key - 1), $key ? 3 : 2);
                $rule = (object)['sentences' => $around, 'rule' => $key ? 1 : 0, 'quote' => implode(' ', $around),
                    'shares' => $shares, 'units' => $units, 'name' => $place['name'], 'url' => $place['url']];
                // Passages of one text overlap. The one with more around the rule may also hold its limit.
                $id = $place['name'] . "\n" . $sentence;
                if (!isset($rules[$id]) || strlen($rules[$id]->quote) < strlen($rule->quote)) {
                    $rules[$id] = $rule;
                }
            }
        }
        $activity = trim($activity);
        $named = $activity === '' ? [] : array_filter($rules, static fn(\stdClass $rule): bool
            => mb_stripos($rule->name . ' ' . $rule->quote, $activity) !== false);
        return array_values($named ?: $rules);
    }

    /**
     * The one rule about being late that fits.
     *
     * @param float $points Points that are lost for each unit, 0 when the model did not say.
     * @param string $unit Unit: hour, day or week. Empty when the model did not say.
     * @param string $activity Name of the task.
     * @return \stdClass|null See rules(), with points, unit and share. Null when no rule fits, or more than one.
     */
    public function find_rule(float $points, string $unit, string $activity = ''): ?\stdClass {
        foreach ([false, true] as $stated) {
            $found = [];
            foreach ($this->rules($activity, $stated) as $rule) {
                $shares = array_values(array_filter($rule->shares, static fn(array $q): bool
                    => $points == 0 || self::contains($q['values'], $points)));
                $units = $unit === '' ? $rule->units : array_values(array_intersect($rule->units, [$unit]));
                // Without points from the model the rule must be plain: one number and one unit.
                if (!$shares || !$units || ($points == 0 && count($shares) > 1) || ($unit === '' && count($units) > 1)) {
                    continue;
                }
                $rule->points = $points ?: $shares[0]['values'][0];
                $rule->unit = $units[0];
                $rule->share = $shares[0]['kind'];
                $found[$rule->quote] = $rule;
            }
            if ($found) {
                return count($found) === 1 ? reset($found) : null;
            }
        }
        return null;
    }

    /**
     * Numbers with a unit of time or a share of a grade.
     *
     * @param string $text Text.
     * @return array[] Keys: values (possible readings), kind (time, percent, percentagepoints, points) and unit for a time.
     */
    public function quantities(string $text): array {
        $found = [];
        foreach ($this->numbers_in($text) as [$values, $after]) {
            if (preg_match('/^\s*-?(?:\p{L}+\s+)??(' . implode('|', self::UNITS) . ')(?!\p{L})/iu', $after, $match)) {
                foreach (self::UNITS as $unit => $pattern) {
                    if (preg_match('/^(?:' . $pattern . ')$/iu', $match[1])) {
                        $found[] = ['values' => $values, 'kind' => 'time', 'unit' => $unit];
                        break;
                    }
                }
            } else if (preg_match(self::PERCENTAGE_POINTS, $after)) {
                $found[] = ['values' => $values, 'kind' => 'percentagepoints'];
            } else if (preg_match(self::PERCENT, $after)) {
                $found[] = ['values' => $values, 'kind' => 'percent'];
            } else if (preg_match(self::POINTS, $after)) {
                $found[] = ['values' => $values, 'kind' => 'points'];
            }
        }
        return $found;
    }

    /**
     * Whether a text speaks of a unit of time.
     *
     * @param string $text Text.
     * @return bool
     */
    public static function speaks_of_time(string $text): bool {
        return (bool)preg_match('/(?<!\p{L})(?:' . implode('|', self::UNITS) . ')(?!\p{L})/iu', $text);
    }

    /**
     * Whether a number is one of the readings.
     *
     * @param float[] $values Readings.
     * @param float $number Number.
     * @return bool
     */
    public static function contains(array $values, float $number): bool {
        foreach ($values as $value) {
            if (abs($value - $number) < 0.000001) {
                return true;
            }
        }
        return false;
    }

    /**
     * All texts.
     *
     * @return string[]
     */
    private function all_texts(): array {
        return array_merge($this->questions, $this->results, array_column($this->passages, 'text'));
    }

    /**
     * Numbers in a text.
     *
     * @param string $text Text.
     * @return array[] Possible readings of the number, and the text after it.
     */
    private function numbers_in(string $text): array {
        $this->words = $this->words ?: self::number_words();
        $words = implode('|', array_map(static fn(string $word): string => preg_quote($word, '/'), array_keys($this->words)));
        $found = [];
        $pattern = '/(?<![\p{L}\d])(?:(' . self::DIGITS . ')|(' . $words . ')(?!\p{L}))/iu';
        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $match) {
            $values = $match[1][0] !== '' ? self::readings($match[1][0])
                : [(float)$this->words[\core_text::strtolower($match[2][0])]];
            $found[] = [$values, substr($text, $match[0][1] + strlen($match[0][0]), 80)];
        }
        return $found;
    }

    /**
     * What a number in digits can mean: 1.500 is one and a half or fifteen hundred.
     *
     * @param string $digits Digits with separators.
     * @return float[]
     */
    private static function readings(string $digits): array {
        $parts = preg_split('/[^\d]+/', $digits);
        $values = [(float)implode('', $parts)];
        if (count($parts) === 1) {
            return $values;
        }
        $grouped = strlen(implode('', array_slice($parts, 1))) === 3 * (count($parts) - 1);
        $last = array_pop($parts);
        $decimal = (float)(implode('', $parts) . '.' . $last);
        return $grouped ? [$values[0], $decimal] : [$decimal];
    }

    /**
     * Words for numbers in the known languages.
     *
     * @return int[] Number by word in lower case, the longest word first.
     */
    private static function number_words(): array {
        $words = ['eine' => 1, 'einen' => 1, 'einem' => 1, 'einer' => 1, 'une' => 1, 'una' => 1, 'uma' => 1];
        foreach (array_unique([...self::LANGUAGES, substr(current_language(), 0, 2)]) as $language) {
            $speller = new \NumberFormatter($language, \NumberFormatter::SPELLOUT);
            for ($number = 1; $number <= self::HIGHEST_WORD; $number++) {
                $word = str_replace("\u{ad}", '', (string)$speller->format($number));
                if (preg_match('/^\p{L}/u', $word)) {
                    $words += [\core_text::strtolower($word) => $number];
                }
            }
        }
        uksort($words, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
        return $words;
    }

    /**
     * Names of a month in the known languages.
     *
     * @param \DateTimeImmutable $moment Day in that month.
     * @return string Pattern.
     */
    private function month_names(\DateTimeImmutable $moment): string {
        $names = [];
        foreach (array_unique([...self::LANGUAGES, substr(current_language(), 0, 2)]) as $language) {
            foreach (['MMMM', 'LLLL', 'MMM'] as $pattern) {
                $format = new \IntlDateFormatter($language, 0, 0, $moment->getTimezone(), null, $pattern);
                $names[] = rtrim((string)$format->format($moment), '.');
            }
        }
        usort($names, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
        return implode('|', array_map(static fn(string $name): string => preg_quote($name, '/'), array_unique($names)));
    }
}
