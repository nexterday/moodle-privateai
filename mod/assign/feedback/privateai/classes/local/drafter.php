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

namespace assignfeedback_privateai\local;

use local_privateai\api;

/**
 * Has feedback on a submission drafted, one criterion at a time.
 *
 * The Private AI Engine says what to ask the model and checks the answer. One task for each criterion shows the first result early.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class drafter {
    /** @var string Task of the engine. */
    public const TASK = 'draft_feedback';

    /** @var int Longest feedback and quotation that is kept, in characters. */
    private const MAX_DRAFT = 4000;

    /** @var work|null The work, read once. */
    private ?work $work = null;

    /**
     * Constructor.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $submission Submission.
     * @param int $learnerid Learner, or one member of the group.
     * @param int $graderid Who asks.
     */
    public function __construct(
        /** @var \assign Assignment. */
        private readonly \assign $assign,
        /** @var \stdClass Submission. */
        private readonly \stdClass $submission,
        /** @var int Learner. */
        private readonly int $learnerid,
        /** @var int Who asks. */
        private readonly int $graderid,
    ) {
    }

    /**
     * Draft the feedback for one criterion and store it for graders, in place of an earlier draft.
     *
     * @param criterion $criterion Criterion.
     * @return \stdClass Draft.
     */
    public function draft(criterion $criterion): \stdClass {
        // Taken before reading: when the learner changes the work meanwhile, the draft counts as outdated.
        $start = time();
        $this->work ??= work::read($this->assign, $this->submission, $this->learnerid);
        $answer = api::run_task(self::TASK, $this->input($criterion), [
            'component' => gate::COMPONENT,
            'userid' => $this->graderid,
            'context' => $this->assign->get_context(),
        ]);
        $text = self::text($answer['feedback'] ?? null);
        if ($text === '') {
            throw new \moodle_exception('error:noanswer', gate::COMPONENT);
        }
        return drafts::store($this->assign, $this->submission, $criterion, [
            'draft' => $text,
            'evidence' => self::text($answer['quote'] ?? null) ?: null,
            'suggestedlevel' => self::level($criterion, $answer['level'] ?? null),
            'suggestedscore' => self::score($criterion, $answer['points'] ?? null),
            'incomplete' => (int)$this->work->incomplete,
            'draftedby' => $this->graderid,
            'timemodified' => $start,
        ]);
    }

    /**
     * What the engine needs to know. It gets no names and no ids.
     *
     * @param criterion $criterion Criterion.
     * @return array
     */
    private function input(criterion $criterion): array {
        $instance = $this->assign->get_instance();
        $plugin = gate::plugin($this->assign);
        $input = [
            'method' => $criterion->method,
            'title' => $instance->name,
            'task' => html_to_text($instance->intro . "\n" . ($instance->activity ?? ''), 0, false),
            'notes' => $plugin ? (string)$plugin->get_config('guidance') : '',
            'work' => $this->work->text,
        ];
        return $criterion->method === criterion::OVERALL ? $input : $input + [
            'criterion' => $criterion->title,
            'description' => $criterion->description,
            'levels' => array_column($criterion->levels, 'text'),
            'points' => $criterion->maxscore,
        ];
    }

    /**
     * The level the model chose.
     *
     * @param criterion $criterion Criterion.
     * @param mixed $number Number of the level, starting at 1.
     * @return int|null Level id, null when there is no such level.
     */
    private static function level(criterion $criterion, mixed $number): ?int {
        return is_int($number) ? array_keys($criterion->levels)[$number - 1] ?? null : null;
    }

    /**
     * The points the model gave.
     *
     * @param criterion $criterion Criterion.
     * @param mixed $points Points.
     * @return float|null Null when they are not possible.
     */
    private static function score(criterion $criterion, mixed $points): ?float {
        $possible = $criterion->method === criterion::GUIDE && is_numeric($points) && $points >= 0
            && $points <= $criterion->maxscore;
        return $possible ? round((float)$points, 2) : null;
    }

    /**
     * Plain text of limited length.
     *
     * @param mixed $text Text from the engine.
     * @return string
     */
    private static function text(mixed $text): string {
        return is_string($text) ? \core_text::substr(trim($text), 0, self::MAX_DRAFT) : '';
    }
}
