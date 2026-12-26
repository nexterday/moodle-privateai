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
 * Points lost by late work: from the penalty rules set in Moodle, otherwise from a rule in the course material.
 *
 * The model only reads the numbers. A limit in the same rule, such as "not marked after four days", is found by code. When
 * the rule holds something that is not understood, there is no result.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class late_penalty extends calculation_base {
    /** @var string Name of the switch in the settings, without "tool_". */
    protected const SWITCH = 'penalty';

    /** @var string Words that say that something is not done. */
    private const NEGATION = '/(?<!\p{L})(?:not|no|never|cannot|won\'t|zero|nicht|keine?[nrs]?|null|'
        . 'pas|plus|aucune?|z[ée]ro|non|nessuna?|niet|geen|não|nunca|ning[uú]n)(?!\p{L})/iu';

    /** @var string Words that name a limit. */
    private const LIMIT = '/(?<!\p{L})(?:most|max\p{L}*|limit\p{L}*|up to|höchstens|bis zu|'
        . 'jusqu\p{L}*|au plus|hasta|al massimo|fino|hoogstens|tot|até)(?!\p{L})/iu';

    /** @var string Words that speak of work that comes late. */
    private const LATE = '/(?<!\p{L})(?:late|later|lateness|after|overdue|delay\p{L}*|past|more than|spät\p{L}*|verspät\p{L}*|'
        . 'nach|mehr als|verzug|retard|tard|après|plus de|tarde|después|retraso|más de|ritardo|'
        . 'dopo|oltre|più di|laat|later|na|meer dan|atraso|depois|mais de)(?!\p{L})/iu';

    /** @var string Words for days that are not all days. These are not counted here. */
    private const WORKDAYS = '/(?<!\p{L})(?:working|business|school|week)[ -]?days?|werktag|arbeitstag|schultag|jours? ouvr|'
        . 'd[ií]as? (?:h[aá]bil|laboral|úte|uti)|giorn[oi] lavorativ|werkdag/iu';

    /** @var string A number as a rank, such as "the 5th day". */
    private const RANK = '/\d\s*(?:\.|st|nd|rd|th|º|e|er|ème)\s+\p{L}/iu';

    /** @var string Words that say that only full units count. */
    private const FULL = '/(?<!\p{L})(?:full|whole|complete[d]?|ganze[nrs]?|volle[nrs]?|vollendete[nrs]?|'
        . 'enti[eè]re?s?|compl[eè]te?s?|completos?|enteros?|inter[oi]|volledige?)(?!\p{L})/iu';

    #[\Override]
    public function get_name(): string {
        return 'late_penalty';
    }

    #[\Override]
    public function get_description(): string {
        return 'Calculate how many points or percent are lost when work is handed in late. Always use this for questions about '
            . 'late work instead of calculating yourself.';
    }

    #[\Override]
    public function get_parameters(): array {
        $number = static fn(string $text): array => ['type' => 'number', 'description' => $text];
        return [
            'type' => 'object',
            'properties' => [
                'days' => $number('How many days late, from the question. "two days and one hour late" is 2'),
                'hours' => $number('Additional hours late, from the question. "two days and one hour late" is 1'),
                'points' => $number('Points or percent lost for each unit, from the rule in the course material'),
                'per' => ['type' => 'string', 'enum' => ['day', 'hour', 'week'], 'description' => 'Unit of the rule'],
                'activity' => ['type' => 'string', 'description' => 'Name of the assignment, if the question names one'],
            ],
            'required' => ['days', 'hours', 'points', 'per', 'activity'],
        ];
    }

    #[\Override]
    public function calculate(array $arguments, int $userid, int $courseid, stated_facts $facts): calculation {
        $value = static fn(string $key): float => is_numeric($arguments[$key] ?? null) ? (float)$arguments[$key] : 0.0;
        // Some models write a loss as a negative number.
        $points = abs($value('points'));
        $late = array_filter(['days' => $value('days'), 'hours' => $value('hours')]);
        $seconds = (int)round($value('days') * DAYSECS + $value('hours') * HOURSECS);
        if (!$late || min($late) < 0) {
            return $this->impossible(get_string('calc:howlate', 'local_privateai'), 'Ask how late the work is.');
        }
        $activity = (string)($arguments['activity'] ?? '');
        $unit = in_array($arguments['per'] ?? '', ['hour', 'day', 'week'], true) ? $arguments['per'] : '';
        // A question that names a time must be read completely: "two days and one hour" is not two days.
        $asked = $facts->asked_duration();
        $isknown = (!isset($late['days']) || $facts->has_duration($late['days'], 'day'))
            && (!isset($late['hours']) || $facts->has_duration($late['hours'], 'hour'));
        $rule = $facts->find_rule($points, $unit, $activity);
        if ($asked === null || $rule?->name === '' ? !$isknown : abs($asked - $seconds) > 1) {
            return $this->impossible(
                get_string('calc:wronglate', 'local_privateai'),
                'Pass all days and hours the question names. If it names a date, call count_time first and pass its days and '
                    . 'hours.'
            );
        }
        $rows = [get_string('calc:late', 'local_privateai') => self::duration($value('days'), $value('hours'))];
        return $this->from_moodle($seconds, $rows, $activity, $userid, $courseid)
            ?? $this->from_text($seconds, $rows, $rule, $activity, $facts);
    }

    /**
     * Use the penalty rules of Moodle, when they are switched on for the assignment.
     *
     * @param int $seconds How late.
     * @param string[] $rows Rows of the card.
     * @param string $name Name of the assignment.
     * @param int $userid User.
     * @param int $courseid Course.
     * @return calculation|null Null when Moodle has no such rule.
     */
    private function from_moodle(int $seconds, array $rows, string $name, int $userid, int $courseid): ?calculation {
        global $DB;
        $calculator = '\\gradepenalty_duedate\\penalty_calculator';
        $name = \core_text::strtolower(trim($name));
        if (
            $name === '' || !$courseid || $courseid === (int)SITEID || !class_exists($calculator)
                || !\core\plugininfo\gradepenalty::is_plugin_enabled('duedate')
                || !\core_grades\penalty_manager::is_penalty_enabled_for_module('assign')
        ) {
            return null;
        }
        $found = [];
        foreach (get_fast_modinfo($courseid, $userid)->get_instances_of('assign') as $cm) {
            $title = \core_text::strtolower($cm->name);
            if ($cm->uservisible && (str_contains($title, $name) || str_contains($name, $title))) {
                $found[] = $cm;
            }
        }
        if (count($found) !== 1 || !$DB->get_field('assign', 'gradepenalty', ['id' => $found[0]->instance])) {
            return null;
        }
        $percent = $calculator::get_penalty_from_rules($found[0], $seconds, 0);
        if (!$percent) {
            // Without a rule in Moodle the course may still have one in a text.
            return null;
        }
        return $this->done(get_string('calc:percentofmax', 'local_privateai', self::number((float)$percent)), $rows)
            ->from(
                $found[0]->get_formatted_name(['escape' => false]),
                get_string('calc:moodlerule', 'local_privateai'),
                $found[0]->url?->out(false) ?? ''
            );
    }

    /**
     * Use a rule from the course material or the question.
     *
     * @param int $seconds How late.
     * @param string[] $rows Rows of the card.
     * @param \stdClass|null $rule Rule.
     * @param string $activity Name of the task.
     * @param stated_facts $facts Facts.
     * @return calculation
     */
    private function from_text(int $seconds, array $rows, ?\stdClass $rule, string $activity, stated_facts $facts): calculation {
        if (!$rule) {
            $known = implode(' / ', array_column(array_slice($facts->rules($activity), 0, 5), 'quote'));
            return $known === ''
                ? $this->impossible(get_string('calc:norule', 'local_privateai'), 'The course material has no such rule. Say so.')
                : $this->impossible(
                    get_string('calc:whichrule', 'local_privateai', $known),
                    'Call the tool again with the points for ONE unit and the unit exactly as in the rule of this task. '
                        . 'If you do not know which task it is, ask.'
                );
        }
        [$points, $unit] = [$rule->points, $rule->unit];
        $limits = $this->limits($rule, $points, $unit, $rule->name === '' ? $seconds : 0, $facts);
        if ($limits === null) {
            return $this->impossible(get_string('calc:hardrule', 'local_privateai'))
                ->from($rule->name, $rule->quote, $rule->url);
        }
        [$latest, $most] = $limits;
        if ($latest !== null && $seconds > $latest) {
            return $this->done(get_string('calc:toolate', 'local_privateai'), $rows)->from($rule->name, $rule->quote, $rule->url);
        }
        $full = (bool)preg_match(self::FULL, $rule->sentences[$rule->rule]);
        $units = (int)($full ? floor($seconds / stated_facts::SECONDS[$unit]) : ceil($seconds / stated_facts::SECONDS[$unit]));
        $lost = $units * $points;
        $name = get_string('calc:unit_' . $unit, 'local_privateai');
        $rows[get_string($full ? 'calc:fullunits' : 'calc:startedunits', 'local_privateai', $name)] = (string)$units;
        $rows[get_string('calc:formula', 'local_privateai')] = self::number((float)$units) . ' × ' . self::number($points) . ' = '
            . self::number($lost);
        if ($most !== null && $lost > $most) {
            $lost = $most;
            $rows[get_string('calc:most', 'local_privateai')] = self::number($most);
        }
        return $this->done(get_string('calc:' . $rule->share, 'local_privateai', self::number($lost)), $rows)
            ->from($rule->name, $rule->quote, $rule->url);
    }

    /**
     * Limits that belong to a rule.
     *
     * @param \stdClass $rule Rule, see stated_facts::find_rule().
     * @param float $points Points for each unit.
     * @param string $unit Unit.
     * @param int $asked How late, when the rule stands in the question itself.
     * @param stated_facts $facts Facts.
     * @return array|null Latest moment in seconds and most points, each null without a limit. Null when it is not understood.
     */
    private function limits(\stdClass $rule, float $points, string $unit, int $asked, stated_facts $facts): ?array {
        $latest = null;
        $most = null;
        if (preg_match(self::WORKDAYS, $rule->quote)) {
            return null;
        }
        foreach ($rule->sentences as $key => $sentence) {
            $isrule = $key === $rule->rule;
            $negated = (bool)preg_match(self::NEGATION, $sentence) && stated_facts::speaks_of_time($sentence)
                && preg_match(self::LATE, $sentence);
            $limited = (bool)preg_match(self::LIMIT, $sentence);
            $times = [];
            foreach ($facts->quantities($sentence) as $quantity) {
                if ($quantity['kind'] === 'time') {
                    $length = $quantity['values'][0] * stated_facts::SECONDS[$quantity['unit']];
                    // No limits: "for each day", "for every 24 hours" and the time in the question itself.
                    if ((!$isrule || $length !== (float)stated_facts::SECONDS[$unit]) && !($asked && $length <= $asked)) {
                        $times[] = $length;
                    }
                } else if (!stated_facts::contains($quantity['values'], $points)) {
                    if ($limited && $most === null) {
                        $most = $quantity['values'][0];
                    } else if ($isrule || $limited) {
                        return null;
                    }
                }
            }
            if ($negated && !($isrule && !$times)) {
                if (count($times) !== 1 || $latest !== null || preg_match(self::RANK, $sentence)) {
                    return null;
                }
                $latest = $times[0];
            } else if ($isrule && $times) {
                return null;
            }
        }
        return [$latest, $most];
    }

    /**
     * How late, in words.
     *
     * @param float $days Days.
     * @param float $hours Hours.
     * @return string
     */
    private static function duration(float $days, float $hours): string {
        return format_time((int)round($days * DAYSECS + $hours * HOURSECS));
    }
}
