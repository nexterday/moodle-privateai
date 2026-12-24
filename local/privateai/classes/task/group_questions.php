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

namespace local_privateai\task;

use local_privateai\api;
use local_privateai\config;
use local_privateai\context_collector;
use local_privateai\local\policy;
use local_privateai\local\scrubber;
use local_privateai\local\teacher_questions;
use local_privateai\server_exception;

/**
 * Finds open questions to the teacher that are alike, so that one answer can do for several learners.
 *
 * Needs the Private AI Engine. Without it, or when anything fails, the questions are listed one by one.
 * Custom data: courseid.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class group_questions extends \core\task\adhoc_task {
    /** @var string Task of the engine. */
    public const TASK = 'group_texts';

    /**
     * Queue the comparison for a course. Many questions before cron runs cost one task.
     *
     * @param int $courseid Course.
     */
    public static function queue(int $courseid): void {
        $task = new self();
        $task->set_custom_data(['courseid' => $courseid]);
        $task->set_component('local_privateai');
        \core\task\manager::queue_adhoc_task($task, true);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:groupquestions', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $courseid = (int)($this->get_custom_data()->courseid ?? 0);
        $context = \context_course::instance($courseid, IGNORE_MISSING);
        if (!$context || !config::is_enabled() || !api::get_engine_state(self::TASK)['ready']) {
            return;
        }
        if (policy::defer_when_paused($this)) {
            return;
        }
        $questions = $DB->get_records_menu(
            teacher_questions::TABLE,
            ['courseid' => $courseid, 'status' => 'open'],
            'timecreated, id',
            'id, question',
            0,
            teacher_questions::MAX_LISTED
        );
        if (count($questions) < 2) {
            return;
        }
        try {
            $groups = $this->compare(array_values($questions), $context);
        } catch (\moodle_exception $e) {
            // The list works without groups, so this is not worth another try of the task.
            mtrace('local_privateai: questions were not compared: ' . server_exception::detail_of($e));
            return;
        }
        $ids = array_keys($questions);
        foreach ($groups as $numbers) {
            $members = is_array($numbers) ? array_values(array_intersect_key($ids, array_flip(array_map(
                static fn(mixed $number): int => (int)$number - 1,
                $numbers
            )))) : [];
            foreach ($members as $id) {
                $DB->set_field(teacher_questions::TABLE, 'firstid', count($members) > 1 ? $members[0] : 0, ['id' => $id]);
            }
        }
    }

    /**
     * Compare questions.
     *
     * @param string[] $questions Questions.
     * @param \context_course $context Course.
     * @return array Lists of numbers, from 1.
     */
    private function compare(array $questions, \context_course $context): array {
        $backend = \local_privateai\backend\factory::for_purpose('embed');
        $collector = new context_collector(null, $backend);
        $scrubber = scrubber::for_vectors($backend, 0, $context);
        $vectors = array_map(static fn(string $question): array => array_map(
            static fn(float|int $value): float => round((float)$value, 4),
            array_values($collector->embed_query($scrubber ? $scrubber->mask($question) : $question))
        ), $questions);
        $result = api::run_task(self::TASK, ['vectors' => $vectors], ['component' => 'local_privateai', 'userid' => 0,
            'context' => $context]);
        return is_array($result['groups'] ?? null) ? $result['groups'] : [];
    }
}
