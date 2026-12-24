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

namespace mod_aisimulator\local;

use local_privateai\api;

/**
 * Has an attempt assessed, one criterion at a time.
 *
 * The Private AI Engine says what to ask the model and checks the answers. Every answer is stored at once, so work that is
 * interrupted goes on where it stopped.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class assessor {
    /** @var string Task of the engine. */
    public const TASK = 'assess_practice';

    /** @var array|null What is the same for every criterion, made once. */
    private ?array $input = null;

    /**
     * Constructor.
     *
     * @param simulation $simulation Simulation.
     * @param \stdClass $attempt Attempt that was handed in.
     */
    public function __construct(
        /** @var simulation Simulation. */
        private readonly simulation $simulation,
        /** @var \stdClass Attempt. */
        private readonly \stdClass $attempt,
    ) {
    }

    /**
     * Do what is still missing.
     */
    public function run(): void {
        $assessment = $this->attempt->assessment;
        foreach ($assessment['criteria'] as $i => $criterion) {
            if ($criterion['remark'] !== '') {
                continue;
            }
            $assessment['criteria'][$i] = $this->judge($criterion) + $criterion;
            attempts::update($this->attempt, ['assessment' => $assessment]);
        }
        if ($assessment['summary'] === '') {
            $answer = $this->ask();
            $assessment['summary'] = self::required($answer['summary'] ?? null);
            $assessment['next'] = text::clean($answer['next'] ?? null, results::MAX_REMARK);
            $assessment['incomplete'] = empty($answer['complete']);
        }
        $assessment['error'] = '';
        attempts::update($this->attempt, ['assessment' => $assessment]);
    }

    /**
     * Assess one criterion.
     *
     * @param array $criterion Criterion.
     * @return array Keys given, remark and quote.
     */
    private function judge(array $criterion): array {
        $answer = $this->ask(array_intersect_key($criterion, ['title' => 1, 'description' => 1, 'points' => 1]));
        $points = $answer['points'] ?? null;
        $isusable = (is_int($points) || is_float($points)) && $points >= 0 && $points <= $criterion['points'];
        return [
            'given' => $isusable ? round((float)$points, 2) : null,
            'remark' => self::required($answer['remark'] ?? null),
            'quote' => text::clean($answer['quote'] ?? null, 500),
        ];
    }

    /**
     * Have the engine work on the attempt.
     *
     * @param array|null $criterion Title, description and points, or null for the attempt as a whole.
     * @return array
     */
    private function ask(?array $criterion = null): array {
        $this->input ??= $this->input();
        return api::run_task(self::TASK, $this->input + ['criterion' => $criterion], ['component' => gate::COMPONENT, 'userid' => 0,
            'context' => $this->simulation->context]);
    }

    /**
     * What the engine needs to know about the attempt. It gets no names and no ids.
     *
     * @return array
     */
    private function input(): array {
        $settings = $this->simulation->record;
        $passages = material::find($this->simulation, $this->attempt->userid, $settings->goals . "\n" . $settings->situation);
        return $this->simulation->scene() + ['form' => $this->simulation->is_logbook() ? 'logbook' : 'conversation',
            'language' => $this->language(), 'passages' => material::export($passages),
            'turns' => attempts::export(attempts::turns($this->attempt->id))];
    }

    /**
     * Language of the feedback: the one the learner uses Moodle in, because a foreign language may still be hard to read.
     *
     * @return string English name.
     */
    private function language(): string {
        $user = \core_user::get_user($this->attempt->userid, 'id, lang');
        $code = substr($user && $user->lang !== '' ? $user->lang : get_newuser_language(), 0, 2);
        return (string)(get_string_manager()->get_list_of_languages('en')[$code] ?? 'English');
    }

    /**
     * Text the model has to give.
     *
     * @param mixed $text What it gave.
     * @return string
     */
    private static function required(mixed $text): string {
        $text = text::clean($text, results::MAX_REMARK);
        return $text !== '' ? $text : throw new \moodle_exception('error:noassessment', gate::COMPONENT);
    }
}
