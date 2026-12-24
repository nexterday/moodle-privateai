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

use local_aivideo\local\chapters;
use local_aivideo\local\engine;
use local_aivideo\local\jobs;
use local_aivideo\local\planner;
use local_aivideo\local\production;
use local_aivideo\local\storyboard;
use local_aivideo\local\video_projects;
use local_aivideo\permanent_exception;
use local_privateai\api;
use local_privateai\policy_exception;

/**
 * Plans a video: reads the material piece by piece, then writes the storyboard. The job then waits for the teacher. When they are
 * content with it, the video is made, see \local_aivideo\local\production.
 *
 * While it plans, contextbundle holds the material (keys next, waits, parts, skipped, and pieces and notes when it is long) and
 * storyboardjson the outline and the scenes written so far.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class create implements pipeline_interface {
    /** @var int Characters of material the model gets for the storyboard. More is turned into notes first. */
    public const BUDGET = 12000;

    /** @var int Characters turned into notes in one step. */
    public const PIECE = 8000;

    /** @var int Pieces that are read. What is beyond that is left out. */
    public const MAX_PIECES = 20;

    /** @var int Scenes written in one step. */
    public const BATCH = 3;

    /** @var int Times to wait for text recognition, one minute each. */
    public const MAX_WAITS = 60;

    #[\Override]
    public function run(\stdClass $job): step {
        return match ($job->status) {
            jobs::EXTRACTING => $this->read_next($job),
            jobs::PLANNING => $this->plan_next($job),
            jobs::SUBMITTING => production::prepare($job),
            jobs::POLLING => production::wait($job),
            jobs::IMPORTING => production::store($job),
            default => throw new permanent_exception('error:unexpected', 'local_aivideo'),
        };
    }

    #[\Override]
    public function lease(\stdClass $job): int {
        return match ($job->status) {
            jobs::PLANNING => 30 * MINSECS,
            // One text is read aloud, one drawing is planned, or everything is sent.
            jobs::SUBMITTING => max(30 * MINSECS, api::get_capabilities()['media']['speech']['timeout'] + 5 * MINSECS),
            default => 15 * MINSECS,
        };
    }

    #[\Override]
    public function is_heavy(\stdClass $job): bool {
        return in_array($job->status, [jobs::PLANNING, jobs::SUBMITTING], true);
    }

    /**
     * Read the next source.
     *
     * @param \stdClass $job Job.
     * @return step
     */
    private function read_next(\stdClass $job): step {
        $state = self::state($job);
        $sources = video_projects::sources($job);
        if (isset($sources[$state['next']])) {
            [$kind, $source] = $sources[$state['next']];
            $label = self::label($kind, $source, $job);
            try {
                $parts = $this->read($job, $kind, $source);
            } catch (policy_exception $e) {
                throw $e;
            } catch (\moodle_exception $e) {
                if ($kind === 'file' && $job->attempts < engine::MAX_ATTEMPTS) {
                    // The model that looks at pictures may be back in a moment.
                    throw $e;
                }
                // The rest of the material is still good for a video. The teacher sees what is missing.
                $parts = [];
                $state['skipped'][] = ['label' => $label, 'reason' => clean_param($e->getMessage(), PARAM_TEXT)];
            }
            if ($parts === null && $state['waits'] < self::MAX_WAITS) {
                $state['waits']++;
                return new step(jobs::EXTRACTING, 2, ['contextbundle' => self::encode($state)], MINSECS);
            }
            $found = array_filter($parts ?? [], static fn(array $part): bool => trim($part['text']) !== '');
            if (!$found && !in_array($label, array_column($state['skipped'], 'label'), true)) {
                $state['skipped'][] = ['label' => $label, 'reason' => get_string('storyboard:notext', 'local_aivideo')];
            }
            foreach ($found as $part) {
                // More than that is never used, and the job is stored after every step. One character more shows that it was cut.
                $text = \core_text::substr(trim($part['text']), 0, self::PIECE * self::MAX_PIECES + 1);
                $state['parts'][] = ['label' => shorten_text($part['label'], 200, true), 'text' => $text];
            }
            $state['next']++;
            $state['waits'] = 0;
        }
        if (isset($sources[$state['next']])) {
            $progress = 2 + intdiv(18 * $state['next'], count($sources));
            return new step(jobs::EXTRACTING, $progress, ['contextbundle' => self::encode($state)]);
        }
        return new step(jobs::PLANNING, 20, ['contextbundle' => self::encode(self::divide($state))]);
    }

    /**
     * Read one source.
     *
     * @param \stdClass $job Job.
     * @param string $kind Kind of the source: file, url or cm.
     * @param \stored_file|string|int $source File, address or course module id.
     * @return array[]|null List of label and text. Null while text recognition is still working on it.
     */
    private function read(\stdClass $job, string $kind, \stored_file|string|int $source): ?array {
        if ($kind === 'cm') {
            $context = \context_module::instance($source, IGNORE_MISSING);
            // The activity may have been moved to another course or deleted.
            if (!$context || $context->get_course_context()->id !== $job->contextid) {
                throw new \moodle_exception('error:activitygone', 'local_aivideo');
            }
            return api::read_activity($context, $job->userid);
        }
        if ($kind === 'url') {
            return [api::read_url($source)];
        }
        $name = $source->get_filename();
        if (video_projects::is_image($source)) {
            return [['label' => $name, 'text' => $this->describe($job, $source)]];
        }
        $text = api::read_file($source);
        return $text === null ? null : [['label' => $name, 'text' => $text]];
    }

    /**
     * What can be seen in a picture. Without a model for pictures only its name is known, and it can still be shown.
     *
     * @param \stdClass $job Job.
     * @param \stored_file $image Picture.
     * @return string
     */
    private function describe(\stdClass $job, \stored_file $image): string {
        $seen = '';
        if (in_array('vision', api::get_capabilities()['features'], true)) {
            $seen = (new planner($job))->picture($image);
        }
        return 'Picture "' . $image->get_filename() . '" of the teacher. ' . $seen;
    }

    /**
     * Decide whether the material can be used as it is, or is turned into notes first. Then every source gets its turn, so that one
     * long document does not push out the others.
     *
     * @param array $state State after reading.
     * @return array State with notes, and pieces when there is work to do.
     */
    private static function divide(array $state): array {
        $parts = $state['parts'];
        $length = array_sum(array_map(static fn(array $part): int => \core_text::strlen($part['text']), $parts));
        $state = ['skipped' => $state['skipped'], 'next' => 0, 'parts' => [], 'pieces' => [], 'notes' => $parts];
        if ($length <= self::BUDGET) {
            return $state;
        }
        $queues = array_map(static fn(array $part): array => mb_str_split($part['text'], self::PIECE), $parts);
        $chosen = [];
        for ($round = 0; $round < max(array_map('count', $queues)); $round++) {
            foreach (array_keys(array_filter($queues, static fn(array $queue): bool => isset($queue[$round]))) as $i) {
                $chosen[] = [$i, $round];
            }
        }
        // The labels are the keys, because an activity can have several texts with the same name.
        $cut = [];
        foreach (array_slice($chosen, self::MAX_PIECES) as [$i]) {
            $cut[$parts[$i]['label']] = ['label' => $parts[$i]['label'],
                'reason' => get_string('storyboard:partly', 'local_aivideo')];
        }
        $chosen = array_slice($chosen, 0, self::MAX_PIECES);
        sort($chosen);
        $state['notes'] = [];
        $state['skipped'] = [...$state['skipped'], ...array_values($cut)];
        $state['pieces'] = array_map(static fn(array $place): array =>
            ['label' => $parts[$place[0]]['label'], 'text' => $queues[$place[0]][$place[1]]], $chosen);
        return $state;
    }

    /**
     * Do the next part of the plan: notes, outline or scenes.
     *
     * @param \stdClass $job Job.
     * @return step
     */
    private function plan_next(\stdClass $job): step {
        $state = self::state($job);
        $planner = new planner($job, array_keys(video_projects::images($job)));
        $pieces = $state['pieces'];
        if (isset($pieces[$state['next']])) {
            ['label' => $label, 'text' => $text] = $pieces[$state['next']];
            $notes = $planner->notes($label, $text, intdiv(self::BUDGET, count($pieces)));
            if ($notes !== '') {
                $state['notes'][] = ['label' => $label, 'text' => $notes];
            }
            $state['next']++;
            $progress = 20 + intdiv(30 * $state['next'], count($pieces));
            return new step(jobs::PLANNING, $progress, ['contextbundle' => self::encode($state)]);
        }
        $plan = json_decode((string)$job->storyboardjson, true);
        if (!is_array($plan)) {
            $plan = $planner->outline($state['notes']) + ['written' => []];
            return new step(jobs::PLANNING, 55, ['storyboardjson' => storyboard::encode($plan)]);
        }
        $new = $planner->scenes($state['notes'], $plan['scenes'], $plan['written'], self::BATCH);
        $plan['written'] = [...$plan['written'], ...$new];
        if (count($plan['written']) < count($plan['scenes'])) {
            $progress = 55 + intdiv(40 * count($plan['written']), count($plan['scenes']));
            return new step(jobs::PLANNING, $progress, ['storyboardjson' => storyboard::encode($plan)]);
        }
        return $this->hand_over($job, $plan, $state['skipped']);
    }

    /**
     * Give the finished storyboard to the teacher. The collected material is not needed any more.
     *
     * @param \stdClass $job Job.
     * @param array $plan Title and written scenes.
     * @param array[] $skipped Material that could not be read.
     * @return step
     */
    private function hand_over(\stdClass $job, array $plan, array $skipped): step {
        $title = $plan['title'] === '' || !empty($job->optionsjson['named']) ? $job->title : $plan['title'];
        $storyboard = ['version' => 1, 'title' => chapters::tidy($title, storyboard::MAX_TITLE), 'skipped' => $skipped,
            'scenes' => $plan['written']];
        return new step(jobs::REVIEW, 99, ['title' => $storyboard['title'], 'contextbundle' => null,
            'storyboardjson' => storyboard::encode($storyboard)]);
    }

    /**
     * What to call a source that could not be read.
     *
     * @param string $kind Kind of the source.
     * @param \stored_file|string|int $source Source.
     * @param \stdClass $job Job.
     * @return string
     */
    private static function label(string $kind, \stored_file|string|int $source, \stdClass $job): string {
        if ($kind === 'cm') {
            $cm = get_fast_modinfo($job->courseid)->get_cms()[$source] ?? null;
            return $cm ? $cm->get_formatted_name(['escape' => false]) : get_string('activity');
        }
        return $kind === 'url' ? $source : $source->get_filename();
    }

    /**
     * What is known so far.
     *
     * @param \stdClass $job Job.
     * @return array
     */
    private static function state(\stdClass $job): array {
        return (array)json_decode((string)$job->contextbundle, true)
            + ['next' => 0, 'waits' => 0, 'parts' => [], 'skipped' => [], 'pieces' => [], 'notes' => []];
    }

    /**
     * The state, to store it with the job.
     *
     * @param array $state State.
     * @return string
     */
    private static function encode(array $state): string {
        return json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
