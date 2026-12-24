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

namespace local_aivideo\pipeline;

use local_aivideo\local\captions;
use local_aivideo\local\chapters as store;
use local_aivideo\local\engine;
use local_aivideo\local\jobs;
use local_aivideo\permanent_exception;
use local_privateai\api;

/**
 * Finds the chapters of a transcript and suggests a question for each.
 *
 * A lecture is longer than what a small model can read at once. It is read in parts, one per step, and what was found so far
 * is kept in the plan of the job. The Private AI Engine decides how much is read at once and says what to ask the model.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class chapters implements pipeline_interface {
    /** @var string Task of the engine. */
    public const TASK = 'find_chapters';

    #[\Override]
    public function run(\stdClass $job): step {
        $transcript = jobs::get($job->parentid);
        if (!$transcript || !store::is_possible($transcript)) {
            throw new permanent_exception('error:notranscript', 'local_aivideo');
        }
        return match ($job->status) {
            jobs::EXTRACTING => new step(jobs::PLANNING, 5, ['storyboardjson' => self::encode(0, [])]),
            jobs::PLANNING => $this->read_part($job),
            jobs::IMPORTING => $this->store_chapters($job),
            default => throw new permanent_exception('error:unexpected', 'local_aivideo'),
        };
    }

    #[\Override]
    public function lease(\stdClass $job): int {
        return ($job->status === jobs::PLANNING ? 30 : 5) * MINSECS;
    }

    #[\Override]
    public function is_heavy(\stdClass $job): bool {
        return $job->status === jobs::PLANNING;
    }

    /**
     * Read the next part of the transcript.
     *
     * @param \stdClass $job Job.
     * @return step
     */
    private function read_part(\stdClass $job): step {
        ['next' => $from, 'chapters' => $chapters] = self::decode($job);
        $sentences = array_values(captions::records($job->parentid));
        $to = count($sentences);
        if ($from < $to) {
            [$to, $found] = $this->ask($job, $sentences, $from, $chapters);
            $chapters = [...$chapters, ...$found];
        }
        $data = ['storyboardjson' => self::encode($to, $chapters)];
        if ($to < count($sentences)) {
            return new step(jobs::PLANNING, 5 + intdiv(85 * $to, count($sentences)), $data);
        }
        if (!$chapters) {
            throw new permanent_exception('error:nochapters', 'local_aivideo');
        }
        return new step(jobs::IMPORTING, 95, $data);
    }

    /**
     * Store what was found, in place of earlier chapters. The questions wait for a teacher.
     *
     * @param \stdClass $job Job.
     * @return step
     */
    private function store_chapters(\stdClass $job): step {
        // Somebody may have cancelled the job or deleted the transcript meanwhile.
        if (engine::owns($job)) {
            store::save($job->parentid, array_column(self::decode($job)['chapters'], null, 'line'));
        }
        return new step(jobs::READY, 100);
    }

    /**
     * Have the engine find the chapters of the next part.
     *
     * @param \stdClass $job Job.
     * @param \stdClass[] $sentences All sentences.
     * @param int $from First sentence of the part.
     * @param array[] $chapters Chapters found before.
     * @return array First sentence after the part, and the list of new chapters with line, title and question.
     */
    private function ask(\stdClass $job, array $sentences, int $from, array $chapters): array {
        $last = $chapters ? end($chapters) : null;
        try {
            $answer = api::run_task(self::TASK, [
                'first' => $from,
                'before' => $last ? ['title' => $last['title'], 'start' => (float)$sentences[$last['line']]->starttime] : null,
                'sentences' => array_map(static fn(\stdClass $sentence): array =>
                    ['text' => $sentence->segmenttext, 'start' => (float)$sentence->starttime], array_slice($sentences, $from)),
            ], ['component' => 'local_aivideo', 'userid' => $job->userid,
                'context' => \context::instance_by_id($job->contextid)]);
        } catch (\moodle_exception $e) {
            throw $e->errorcode === 'error:structured' ? new \moodle_exception('error:nochapters', 'local_aivideo') : $e;
        }
        $next = (int)($answer['next'] ?? 0);
        if ($next <= $from || $next > count($sentences)) {
            throw new \moodle_exception('error:nochapters', 'local_aivideo');
        }
        return [$next, self::check($answer['chapters'] ?? null, $from, $next)];
    }

    /**
     * Chapters of the engine in the form they are stored in.
     *
     * @param mixed $answer List of chapters.
     * @param int $from First sentence of the part.
     * @param int $to Sentence after the last one.
     * @return array[] List of line, title and question.
     */
    private static function check(mixed $answer, int $from, int $to): array {
        $found = [];
        foreach (is_array($answer) ? $answer : [] as $chapter) {
            $line = $chapter['sentence'] ?? null;
            $title = is_string($chapter['title'] ?? null) ? store::tidy($chapter['title'], store::MAX_TITLE) : '';
            if (is_int($line) && $line >= $from && $line < $to && $title !== '') {
                $question = is_string($chapter['question'] ?? null) ? $chapter['question'] : '';
                $found[] = ['line' => $line, 'title' => $title, 'question' => store::tidy($question, store::MAX_QUESTION)];
            }
        }
        return $found;
    }

    /**
     * The state of the work, to store it with the job.
     *
     * @param int $next First sentence of the next part.
     * @param array[] $chapters Chapters found so far.
     * @return string
     */
    private static function encode(int $next, array $chapters): string {
        return json_encode(['next' => $next, 'chapters' => $chapters], JSON_UNESCAPED_UNICODE);
    }

    /**
     * The state of the work.
     *
     * @param \stdClass $job Job.
     * @return array Keys next and chapters.
     */
    private static function decode(\stdClass $job): array {
        return (array)json_decode((string)$job->storyboardjson, true) + ['next' => 0, 'chapters' => []];
    }
}
