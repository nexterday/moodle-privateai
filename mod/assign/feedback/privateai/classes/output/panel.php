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

namespace assignfeedback_privateai\output;

use assignfeedback_privateai\local\ai_log;
use assignfeedback_privateai\local\criterion;
use assignfeedback_privateai\local\drafter;
use assignfeedback_privateai\local\drafts;
use assignfeedback_privateai\local\gate;
use assignfeedback_privateai\local\hints;
use assignfeedback_privateai\local\requests;
use assignfeedback_privateai\local\word_notes;

/**
 * The part of the grading panel with drafts and with what the learner says about AI.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class panel implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \assign $assign Assignment.
     * @param int $learnerid Learner.
     * @param int $attempt Attempt, -1 for the latest.
     */
    public function __construct(
        /** @var \assign Assignment. */
        private readonly \assign $assign,
        /** @var int Learner. */
        private readonly int $learnerid,
        /** @var int Attempt. */
        private readonly int $attempt,
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        global $USER;
        $cmid = (int)$this->assign->get_course_module()->id;
        $submission = gate::submission($this->assign, $this->learnerid, $this->attempt);
        $data = [
            'cmid' => $cmid,
            'userid' => $this->learnerid,
            'attempt' => $this->attempt,
            'candraft' => gate::can_draft($this->assign, (int)$USER->id),
            'overviewurl' => (new \moodle_url('/mod/assign/feedback/privateai/overview.php', ['id' => $cmid]))->out(false),
            'log' => $this->export_log($submission),
            'hints' => $this->export_hints(),
        ];
        if (!$data['candraft']) {
            return $data;
        }
        $criteria = criterion::all($this->assign);
        $data['notes'] = $this->export_notes($criteria);
        if (!gate::is_submitted($submission)) {
            return $data + ['notice' => get_string('error:nosubmission', gate::COMPONENT)];
        }
        $found = drafts::of_submission((int)$submission->id, $criteria);
        $obstacle = gate::obstacle($this->assign->get_context(), (int)$USER->id, drafter::TASK)['message'];
        $cards = array_map(static fn(criterion $c): array => card::export($c, $found[$c->id] ?? null, $submission), $criteria);
        return $data + [
            'cards' => array_values($cards),
            'hasdrafts' => (bool)$found,
            'canask' => $obstacle === '',
            'notice' => $obstacle !== '' ? $obstacle : self::background(requests::of_submission((int)$submission->id)),
        ];
    }

    /**
     * The field for short notes. It needs no submission, because teachers also grade talks and work on paper.
     *
     * @param criterion[] $criteria Criteria by id.
     * @return array|null Null when notes cannot be put into sentences now, for example with an older engine.
     */
    private function export_notes(array $criteria): ?array {
        global $USER;
        if (gate::obstacle($this->assign->get_context(), (int)$USER->id, word_notes::TASK)['message'] !== '') {
            return null;
        }
        $choices = array_map(static fn(criterion $c): array => ['id' => $c->id, 'title' => $c->title], array_values($criteria));
        return ['most' => word_notes::MOST, 'choices' => $choices, 'haschoice' => count($choices) > 1];
    }

    /**
     * What happens to the submission in the background.
     *
     * @param \stdClass|null $request Request.
     * @return string Empty when nothing does.
     */
    private static function background(?\stdClass $request): string {
        return match ($request->status ?? '') {
            requests::QUEUED => get_string('panel:waiting', gate::COMPONENT),
            requests::FAILED => get_string('panel:failed', gate::COMPONENT, $request->error),
            default => '',
        };
    }

    /**
     * How often the learner used hints, and the hints they knew teachers can read.
     *
     * @return array|null Null when there were none.
     */
    private function export_hints(): ?array {
        $rows = array_filter(
            hints::of_learner($this->assign, $this->learnerid),
            static fn(\stdClass $row): bool => $row->status === hints::READY
        );
        $shared = array_filter($rows, static fn(\stdClass $row): bool => (bool)$row->shared);
        return $rows ? ['count' => count($rows), 'results' => hints::export($shared, null)] : null;
    }

    /**
     * What the learner, or the members of the group, say about their use of AI.
     *
     * @param \stdClass|null $submission Submission.
     * @return array|null Null when the assignment does not ask.
     */
    private function export_log(?\stdClass $submission): ?array {
        if (!ai_log::is_on($this->assign)) {
            return null;
        }
        $userids = [$this->learnerid];
        if ($submission && $this->assign->get_instance()->teamsubmission) {
            $members = $this->assign->get_submission_group_members((int)$submission->groupid, true);
            $userids = array_merge($userids, array_map(static fn(\stdClass $user): int => (int)$user->id, $members));
        }
        $entries = ai_log::entries((int)$this->assign->get_instance()->id, array_values(array_unique($userids)));
        return ['entries' => ai_log::export($entries), 'hasentries' => (bool)$entries];
    }
}
