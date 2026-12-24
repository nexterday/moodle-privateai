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
 * Who the learner talks to: somebody in the role a teacher described, or the coach who reads a logbook. The Private AI Engine says
 * what to ask the model and checks the answer.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class partner {
    /** @var string Task of the engine for somebody in a role. */
    public const ROLE = 'play_role';

    /** @var string Task of the engine for the coach of a logbook. */
    public const COACH = 'coach_entry';

    /** @var int Characters of a reply. */
    private const MAX_REPLY = 2000;

    /**
     * Constructor.
     *
     * @param simulation $simulation Simulation.
     * @param int $userid Learner.
     */
    public function __construct(
        /** @var simulation Simulation. */
        private readonly simulation $simulation,
        /** @var int Learner. */
        private readonly int $userid,
    ) {
    }

    /**
     * What comes next.
     *
     * @param \stdClass[] $turns What was said, empty to open the conversation.
     * @return array Keys text and sources (list of label and url).
     */
    public function reply(array $turns): array {
        $last = $turns ? end($turns)->turntext : '';
        $passages = material::find($this->simulation, $this->userid, $last !== '' && $this->simulation->is_logbook() ? $last
            : trim($this->simulation->record->goals . "\n" . $last));
        $answer = api::run_task(self::task($this->simulation), $this->input($turns, $passages), [
            'component' => gate::COMPONENT, 'userid' => $this->userid, 'context' => $this->simulation->context]);
        $text = text::clean($answer['text'] ?? null, self::MAX_REPLY);
        if ($text === '') {
            throw new \moodle_exception('error:noreply', gate::COMPONENT);
        }
        $sources = [];
        foreach (is_array($answer['sources'] ?? null) ? $answer['sources'] : [] as $number) {
            $passage = is_int($number) ? $passages[$number] ?? null : null;
            if ($passage) {
                $sources[] = ['number' => count($sources) + 1, 'label' => $passage['label'], 'url' => $passage['url']];
            }
        }
        return ['text' => $text, 'sources' => $sources];
    }

    /**
     * The task of the engine a simulation needs.
     *
     * @param simulation $simulation Simulation.
     * @return string
     */
    public static function task(simulation $simulation): string {
        return $simulation->is_logbook() ? self::COACH : self::ROLE;
    }

    /**
     * What the engine needs to know. It gets no names and no ids.
     *
     * @param \stdClass[] $turns What was said.
     * @param array[] $passages Passages of the course.
     * @return array
     */
    private function input(array $turns, array $passages): array {
        $languages = get_string_manager()->get_list_of_languages('en');
        $input = $this->simulation->scene() + ['language' => $this->simulation->language_name(),
            'passages' => material::export($passages), 'turns' => attempts::export($turns)];
        return $this->simulation->is_logbook() ? $input : $input + [
            'fallback' => $languages[substr(current_language(), 0, 2)] ?? 'English',
            'last' => attempts::count_learner($turns) >= $this->simulation->record->maxturns,
        ];
    }
}
