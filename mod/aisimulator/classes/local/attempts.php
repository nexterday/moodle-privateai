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

use local_privateai\server_exception;
use mod_aisimulator\event\attempt_deleted;
use mod_aisimulator\event\attempt_started;
use mod_aisimulator\event\attempt_submitted;
use mod_aisimulator\task\assess_attempt;

/**
 * Attempts: a conversation or logbook of a learner, from the start until it is handed in.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempts {
    /** @var string Table. */
    public const TABLE = 'aisimulator_attempts';

    /** @var string Table with what is said. */
    public const TURNS = 'aisimulator_turns';

    /** @var string State: the learner can go on. */
    public const OPEN = 'open';

    /** @var string State: handed in, the assessment is being written. */
    public const SUBMITTED = 'submitted';

    /** @var string State: a teacher has to look at the assessment. */
    public const ASSESSED = 'assessed';

    /** @var string State: the learner sees the result. */
    public const RELEASED = 'released';

    /** @var string Speaker: the learner. */
    public const LEARNER = 'learner';

    /** @var string Speaker: the partner or coach. */
    public const PARTNER = 'partner';

    /**
     * Begin an attempt. An open one goes on instead.
     *
     * @param simulation $simulation Simulation.
     * @param int $userid Learner.
     * @return int Id.
     */
    public static function start(simulation $simulation, int $userid): int {
        return self::locked("start-{$simulation->record->id}-$userid", 5, static function () use ($simulation, $userid): int {
            global $DB;
            $all = self::of_user($simulation, $userid);
            $open = array_filter($all, static fn(\stdClass $attempt): bool => $attempt->state === self::OPEN);
            if ($open) {
                return reset($open)->id;
            }
            $obstacle = self::obstacle($simulation, $userid, $all);
            if ($obstacle !== '') {
                throw new \moodle_exception('error:cannotstart', gate::COMPONENT, '', $obstacle);
            }
            $now = self::now();
            $id = (int)$DB->insert_record(self::TABLE, (object)['aisimulator' => $simulation->record->id, 'userid' => $userid,
                'attempt' => max([0, ...array_column($all, 'attempt')]) + 1,
                'preview' => (int)gate::is_grader($simulation, $userid),
                'state' => self::OPEN, 'timecreated' => $now, 'timemodified' => $now]);
            attempt_started::create_for(self::get($id), $simulation)->trigger();
            return $id;
        });
    }

    /**
     * Why somebody cannot begin another attempt.
     *
     * @param simulation $simulation Simulation.
     * @param int $userid User.
     * @param \stdClass[] $all Attempts of the user.
     * @return string Message, empty when they can.
     */
    public static function obstacle(simulation $simulation, int $userid, array $all): string {
        if (gate::is_grader($simulation, $userid)) {
            return '';
        }
        $most = $simulation->record->maxattempts;
        return match (true) {
            $simulation->record->timeopen > self::now() =>
                get_string('notice:notopen', gate::COMPONENT, userdate($simulation->record->timeopen)),
            self::is_over($simulation) => get_string('notice:closed', gate::COMPONENT),
            $most > 0 && count($all) >= $most => get_string('notice:noattempts', gate::COMPONENT),
            default => '',
        };
    }

    /**
     * Whether the time for learners is over.
     *
     * @param simulation $simulation Simulation.
     * @return bool
     */
    public static function is_over(simulation $simulation): bool {
        return $simulation->record->timeclose > 0 && $simulation->record->timeclose <= self::now();
    }

    /**
     * One attempt.
     *
     * @param int $id Id.
     * @return \stdClass|null
     */
    public static function get(int $id): ?\stdClass {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['id' => $id]);
        return $record ? self::cast($record) : null;
    }

    /**
     * Attempts of somebody, the newest first.
     *
     * @param simulation $simulation Simulation.
     * @param int $userid User.
     * @return \stdClass[]
     */
    public static function of_user(simulation $simulation, int $userid): array {
        global $DB;
        return array_map(self::cast(...), array_values($DB->get_records(
            self::TABLE,
            ['aisimulator' => $simulation->record->id, 'userid' => $userid],
            'attempt DESC'
        )));
    }

    /**
     * What was said, in order.
     *
     * @param int $id Attempt.
     * @return \stdClass[] With sources as an array.
     */
    public static function turns(int $id): array {
        global $DB;
        return array_map(static function (\stdClass $turn): \stdClass {
            $turn->id = (int)$turn->id;
            $turn->timecreated = (int)$turn->timecreated;
            $turn->sources = (array)json_decode((string)$turn->sources, true);
            return $turn;
        }, array_values($DB->get_records(self::TURNS, ['attemptid' => $id], 'turnno ASC')));
    }

    /**
     * What was said, for the engine. It learns the day of a turn, but not who the learner is.
     *
     * @param \stdClass[] $turns Turns.
     * @return array[]
     */
    public static function export(array $turns): array {
        return array_map(static fn(\stdClass $turn): array => ['speaker' => $turn->speaker, 'text' => $turn->turntext,
            'date' => gmdate('Y-m-d', (int)$turn->timecreated)], array_values($turns));
    }

    /**
     * How often the learner spoke.
     *
     * @param \stdClass[] $turns Turns.
     * @return int
     */
    public static function count_learner(array $turns): int {
        return count(array_filter($turns, static fn(\stdClass $turn): bool => $turn->speaker === self::LEARNER));
    }

    /**
     * Let the learner say something and get the answer. Without a text the partner opens the conversation.
     *
     * Both turns are stored together, so a failure leaves nothing behind and the learner can say it again.
     *
     * @param simulation $simulation Simulation.
     * @param int $id Attempt.
     * @param string $text What the learner says.
     * @param bool $spoken Whether speech recognition wrote it down.
     * @return \stdClass[] New turns.
     */
    public static function say(simulation $simulation, int $id, string $text, bool $spoken = false): array {
        $text = text::clean($text, $simulation->max_text());
        return self::working_on($id, static function (\stdClass $attempt) use ($simulation, $text, $spoken): array {
            $turns = self::turns($attempt->id);
            self::require_turn($simulation, $attempt);
            if ($text === '' && ($turns || $simulation->is_logbook())) {
                throw new \moodle_exception('error:nothingsaid', gate::COMPONENT);
            }
            $new = $text === '' ? [] : [self::turn($attempt, count($turns), self::LEARNER, $text, $spoken)];
            $said = [...$turns, ...$new];
            $reply = (new partner($simulation, $attempt->userid))->reply($said);
            $new[] = self::turn($attempt, count($said), self::PARTNER, $reply['text'], false, $reply['sources']);
            self::store($attempt, $new);
            if ($text !== '' && $simulation->record->completionentries) {
                self::update_completion($simulation, $attempt);
            }
            return $new;
        });
    }

    /**
     * Stop when the learner cannot say anything more in an attempt.
     *
     * @param simulation $simulation Simulation.
     * @param \stdClass $attempt Attempt.
     */
    public static function require_turn(simulation $simulation, \stdClass $attempt): void {
        $error = match (true) {
            $attempt->state !== self::OPEN => 'error:over',
            !$attempt->preview && self::is_over($simulation) => 'notice:closed',
            self::count_learner(self::turns($attempt->id)) >= $simulation->record->maxturns => 'error:full',
            default => '',
        };
        if ($error !== '') {
            throw new \moodle_exception($error, gate::COMPONENT);
        }
    }

    /**
     * Hand an attempt in. The assessment is written in the background, so this works while AI rests.
     *
     * @param simulation $simulation Simulation.
     * @param int $id Attempt.
     * @param bool $automatic Whether nobody did it by hand.
     */
    public static function submit(simulation $simulation, int $id, bool $automatic = false): void {
        self::working_on($id, static function (\stdClass $attempt) use ($simulation, $automatic): void {
            if (!self::count_learner(self::turns($attempt->id))) {
                throw new \moodle_exception('error:nothingsaid', gate::COMPONENT);
            }
            // The criteria of this moment count, also when a teacher changes them later.
            self::update($attempt, ['state' => self::SUBMITTED, 'timesubmitted' => self::now(),
                'assessment' => results::blank($simulation->record->criteria)]);
            assess_attempt::queue($attempt->id);
            attempt_submitted::create_for($attempt, $simulation, $automatic)->trigger();
            self::update_completion($simulation, $attempt);
        });
    }

    /**
     * Hand in what learners left open when the time was over.
     *
     * @return int How many.
     */
    public static function submit_overdue(): int {
        global $DB;
        $rows = $DB->get_records_sql(
            'SELECT a.id, a.aisimulator
               FROM {' . self::TABLE . '} a
               JOIN {' . simulation::TABLE . '} s ON s.id = a.aisimulator
              WHERE a.state = :state AND a.preview = 0 AND s.timeclose > 0 AND s.timeclose <= :now
                    AND EXISTS (SELECT 1 FROM {' . self::TURNS . '} t WHERE t.attemptid = a.id AND t.speaker = :speaker)',
            ['state' => self::OPEN, 'now' => self::now(), 'speaker' => self::LEARNER]
        );
        $count = 0;
        foreach ($rows as $row) {
            try {
                self::submit(simulation::from_instance((int)$row->aisimulator), (int)$row->id, true);
                $count++;
            } catch (\moodle_exception $e) {
                // One attempt that is busy or half deleted must not stop the others. The next run tries again.
                mtrace('mod_aisimulator: attempt ' . $row->id . ' could not be handed in: ' . server_exception::detail_of($e));
            }
        }
        return $count;
    }

    /**
     * Remove an attempt because a teacher wants that, so the learner can begin again.
     *
     * @param simulation $simulation Simulation.
     * @param \stdClass $attempt Attempt.
     */
    public static function delete(simulation $simulation, \stdClass $attempt): void {
        self::delete_where('id = :id', ['id' => $attempt->id]);
        attempt_deleted::create_for($attempt, $simulation)->trigger();
        if (!$attempt->preview) {
            grades::update($simulation->record, $attempt->userid);
        }
        self::update_completion($simulation, $attempt);
    }

    /**
     * Remove attempts with everything that was said. Grades stay as they are.
     *
     * @param string $where Condition on the table of attempts.
     * @param array $params Named parameters.
     */
    public static function delete_where(string $where, array $params): void {
        global $DB;
        foreach (array_chunk($DB->get_fieldset_select(self::TABLE, 'id', $where, $params), 500) as $chunk) {
            [$insql, $inparams] = $DB->get_in_or_equal($chunk);
            $transaction = $DB->start_delegated_transaction();
            $DB->delete_records_select(self::TURNS, "attemptid $insql", $inparams);
            $DB->delete_records_select(self::TABLE, "id $insql", $inparams);
            $transaction->allow_commit();
        }
    }

    /**
     * Change an attempt, in the database and in memory.
     *
     * @param \stdClass $attempt Attempt.
     * @param array $changes Values by field. Assessment and result are arrays.
     */
    public static function update(\stdClass $attempt, array $changes): void {
        global $DB;
        $changes['timemodified'] = self::now();
        $record = ['id' => $attempt->id];
        foreach ($changes as $name => $value) {
            $attempt->$name = $value;
            $record[$name] = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
        }
        $DB->update_record(self::TABLE, (object)$record);
    }

    /**
     * Work on an open attempt while no other request does.
     *
     * @param int $id Attempt.
     * @param callable $work Receives the attempt.
     * @return mixed What the work returns.
     */
    private static function working_on(int $id, callable $work): mixed {
        return self::locked("attempt-$id", 0, static function () use ($id, $work): mixed {
            $attempt = self::get($id);
            if (!$attempt || $attempt->state !== self::OPEN) {
                throw new \moodle_exception('error:over', gate::COMPONENT);
            }
            return $work($attempt);
        });
    }

    /**
     * Do something that no other request does at the same time.
     *
     * @param string $key What is locked.
     * @param int $timeout Seconds to wait for the other request.
     * @param callable $work Work.
     * @return mixed What the work returns.
     */
    private static function locked(string $key, int $timeout, callable $work): mixed {
        $lock = \core\lock\lock_config::get_lock_factory('mod_aisimulator')->get_lock($key, $timeout);
        if (!$lock) {
            throw new \moodle_exception('error:busy', gate::COMPONENT);
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /**
     * A turn that is not stored yet.
     *
     * @param \stdClass $attempt Attempt.
     * @param int $number Position.
     * @param string $speaker Speaker.
     * @param string $text Text.
     * @param bool $spoken Whether speech recognition wrote it down.
     * @param array[] $sources Material the coach refers to.
     * @return \stdClass
     */
    private static function turn(
        \stdClass $attempt,
        int $number,
        string $speaker,
        string $text,
        bool $spoken,
        array $sources = []
    ): \stdClass {
        return (object)['attemptid' => $attempt->id, 'turnno' => $number, 'speaker' => $speaker, 'turntext' => $text,
            'spoken' => (int)$spoken, 'sources' => $sources, 'timecreated' => self::now()];
    }

    /**
     * Store new turns and give them their ids.
     *
     * @param \stdClass $attempt Attempt.
     * @param \stdClass[] $turns Turns.
     */
    private static function store(\stdClass $attempt, array $turns): void {
        global $DB;
        if (!$DB->record_exists(self::TABLE, ['id' => $attempt->id])) {
            // A teacher deleted the attempt while the partner was thinking.
            throw new \moodle_exception('error:over', gate::COMPONENT);
        }
        $transaction = $DB->start_delegated_transaction();
        foreach ($turns as $turn) {
            $record = clone $turn;
            $record->sources = $turn->sources ? json_encode($turn->sources, JSON_UNESCAPED_UNICODE) : null;
            $turn->id = (int)$DB->insert_record(self::TURNS, $record);
        }
        self::update($attempt, []);
        $transaction->allow_commit();
    }

    /**
     * Let Moodle find out whether the activity is complete for the learner.
     *
     * @param simulation $simulation Simulation.
     * @param \stdClass $attempt Attempt.
     */
    private static function update_completion(simulation $simulation, \stdClass $attempt): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $completion = new \completion_info($simulation->cm->get_course());
        if (!$attempt->preview && $completion->is_enabled($simulation->cm)) {
            $completion->update_state($simulation->cm, COMPLETION_UNKNOWN, $attempt->userid);
        }
    }

    /**
     * Current time.
     *
     * @return int
     */
    public static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * A record with numbers as numbers, and assessment and result as arrays.
     *
     * @param \stdClass $record Record.
     * @return \stdClass
     */
    public static function cast(\stdClass $record): \stdClass {
        foreach (
            ['id', 'aisimulator', 'userid', 'attempt', 'preview', 'gradedby', 'timecreated', 'timesubmitted', 'timereleased',
                'timemodified'] as $name
        ) {
            $record->$name = (int)$record->$name;
        }
        $record->finalpercent = $record->finalpercent === null ? null : (float)$record->finalpercent;
        $record->assessment = json_decode((string)$record->assessment, true) ?: null;
        $record->result = json_decode((string)$record->result, true) ?: null;
        return $record;
    }
}
