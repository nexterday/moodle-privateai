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

namespace local_aivideo\local;

use local_aivideo\event\dialogue_deleted;
use local_aivideo\event\dialogue_finished;
use local_aivideo\event\dialogue_started;
use local_privateai\api;

/**
 * Dialogues of learners with the partner of a speaking exercise.
 *
 * A dialogue belongs to its learner alone: teachers see how many people practised, nothing else. What the learner says is only
 * stored as text; the recording is gone as soon as it is written down.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dialogues {
    /** @var string Table. */
    public const TABLE = 'local_aivideo_dialogues';

    /** @var string Table with what is said. */
    public const TURNS = 'local_aivideo_turns';

    /** @var string Status: the learner can go on talking. */
    public const OPEN = 'open';

    /** @var string Status: there is feedback. */
    public const FINISHED = 'finished';

    /** @var string Speaker: the learner. */
    public const LEARNER = 'learner';

    /** @var string Speaker: the partner. */
    public const PARTNER = 'partner';

    /** @var string File area of a recording while it is written down, never served. */
    public const AREA = 'speech';

    /** @var int How long dialogues are kept. */
    public const KEEP = 180 * DAYSECS;

    /** @var int Characters of one turn. */
    public const MAX_TEXT = 1000;

    /** @var int Seconds of one recording. */
    public const MAX_SECONDS = 60;

    /** @var int Largest recording in bytes. */
    public const MAX_BYTES = 4 * 1024 * 1024;

    /**
     * Begin a dialogue. An unfinished one goes on instead.
     *
     * @param \stdClass $practice Exercise.
     * @param int $userid Learner.
     * @return int Id.
     */
    public static function start(\stdClass $practice, int $userid): int {
        global $DB;
        $conditions = ['practiceid' => $practice->id, 'userid' => $userid, 'status' => self::OPEN];
        $open = $DB->get_records(self::TABLE, $conditions, 'id DESC', 'id', 0, 1);
        if ($open) {
            return (int)reset($open)->id;
        }
        $now = jobs::now();
        $id = (int)$DB->insert_record(self::TABLE, (object)($conditions + ['timecreated' => $now, 'timemodified' => $now]));
        dialogue_started::create_for($id, $practice, $userid)->trigger();
        return $id;
    }

    /**
     * One dialogue.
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
     * What was said, in order.
     *
     * @param int $id Dialogue.
     * @return \stdClass[]
     */
    public static function turns(int $id): array {
        global $DB;
        return array_values($DB->get_records(self::TURNS, ['dialogueid' => $id], 'itemid ASC'));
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
     * Dialogues of a learner in a course, the newest first.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @return \stdClass[]
     */
    public static function of_user(int $courseid, int $userid): array {
        global $DB;
        return array_map(self::cast(...), $DB->get_records_sql(
            'SELECT d.*
               FROM {' . self::TABLE . '} d
               JOIN {' . practices::TABLE . '} p ON p.id = d.practiceid
              WHERE p.courseid = :courseid AND d.userid = :userid
           ORDER BY d.timecreated DESC, d.id DESC',
            ['courseid' => $courseid, 'userid' => $userid]
        ));
    }

    /**
     * Let the learner say something and the partner answer. Without a text the partner opens the conversation.
     *
     * Both turns are stored together, so a failure leaves nothing behind and the learner can say it again.
     *
     * @param \stdClass $practice Exercise.
     * @param int $id Dialogue.
     * @param string $text What the learner says.
     * @return \stdClass[] New turns.
     */
    public static function say(\stdClass $practice, int $id, string $text): array {
        $text = chapters::tidy($text, self::MAX_TEXT);
        return self::locked($id, static function (\stdClass $dialogue) use ($practice, $text): array {
            $turns = self::turns($dialogue->id);
            if ($text === '' && $turns) {
                throw new \moodle_exception('error:nothingsaid', 'local_aivideo');
            }
            self::require_turn($practice, $dialogue);
            $new = $text === '' ? [] : [self::turn($dialogue, count($turns), self::LEARNER, $text)];
            $said = [...$turns, ...$new];
            $reply = (new partner($practice, $dialogue->userid))->reply($said);
            $new[] = self::turn($dialogue, count($said), self::PARTNER, $reply);
            return self::store($dialogue, $new);
        });
    }

    /**
     * Stop when the learner cannot say anything more in a dialogue.
     *
     * @param \stdClass $practice Exercise.
     * @param \stdClass $dialogue Dialogue.
     */
    private static function require_turn(\stdClass $practice, \stdClass $dialogue): void {
        if ($dialogue->status !== self::OPEN) {
            throw new \moodle_exception('error:dialogueover', 'local_aivideo');
        }
        if (self::count_learner(self::turns($dialogue->id)) >= $practice->maxturns) {
            throw new \moodle_exception('error:dialoguefull', 'local_aivideo');
        }
    }

    /**
     * Give the learner feedback and end the dialogue.
     *
     * @param \stdClass $practice Exercise.
     * @param int $id Dialogue.
     */
    public static function finish(\stdClass $practice, int $id): void {
        self::locked($id, static function (\stdClass $dialogue) use ($practice): void {
            global $DB;
            $turns = self::turns($dialogue->id);
            if (!self::count_learner($turns)) {
                throw new \moodle_exception('error:nothingsaid', 'local_aivideo');
            }
            $feedback = (new partner($practice, $dialogue->userid))->feedback($turns);
            if (!$DB->record_exists(self::TABLE, ['id' => $dialogue->id])) {
                // The learner deleted the dialogue meanwhile.
                return;
            }
            $DB->update_record(self::TABLE, (object)['id' => $dialogue->id, 'status' => self::FINISHED,
                'feedback' => json_encode($feedback, JSON_UNESCAPED_UNICODE), 'timemodified' => jobs::now()]);
            dialogue_finished::create_for($dialogue->id, $practice, $dialogue->userid)->trigger();
        });
    }

    /**
     * Write down what a learner said. The recording is deleted in any case.
     *
     * @param \stdClass $practice Exercise.
     * @param \stdClass $dialogue Dialogue.
     * @param string $audio Recording as base64.
     * @return string Text.
     */
    public static function listen(\stdClass $practice, \stdClass $dialogue, string $audio): string {
        self::require_turn($practice, $dialogue);
        $data = strlen($audio) <= self::MAX_BYTES * 4 / 3 + 4 ? base64_decode($audio, true) : false;
        $extension = is_string($data) ? self::extension($data) : '';
        if ($extension === '') {
            throw new \moodle_exception('error:recording', 'local_aivideo');
        }
        $context = \context_course::instance($practice->courseid);
        $file = get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => 'local_aivideo',
            'filearea' => self::AREA, 'itemid' => 0, 'filepath' => '/',
            'filename' => random_string(20) . '.' . $extension], $data);
        try {
            $heard = api::transcribe($file, ['component' => 'local_aivideo', 'userid' => $dialogue->userid,
                'context' => $context, 'language' => $practice->language]);
        } finally {
            $file->delete();
        }
        $text = chapters::tidy($heard['text'], self::MAX_TEXT);
        if (!preg_match('/[\p{L}\p{N}]/u', $text)) {
            throw new \moodle_exception('error:notheard', 'local_aivideo');
        }
        return $text;
    }

    /**
     * Have a turn of the partner read aloud. The sound is not stored.
     *
     * @param \stdClass $practice Exercise.
     * @param \stdClass $dialogue Dialogue.
     * @param int $turnid Turn.
     * @return string MP3.
     */
    public static function speak(\stdClass $practice, \stdClass $dialogue, int $turnid): string {
        global $DB;
        $text = $DB->get_field(self::TURNS, 'turntext', ['id' => $turnid, 'dialogueid' => $dialogue->id,
            'speaker' => self::PARTNER], MUST_EXIST);
        return api::speak($text, ['component' => 'local_aivideo', 'userid' => $dialogue->userid,
            'context' => \context_course::instance($practice->courseid), 'language' => $practice->language])['audio'];
    }

    /**
     * Remove a dialogue because its learner wants that.
     *
     * @param \stdClass $practice Exercise.
     * @param \stdClass $dialogue Dialogue.
     */
    public static function delete(\stdClass $practice, \stdClass $dialogue): void {
        self::delete_where('id = :id', ['id' => $dialogue->id]);
        dialogue_deleted::create_for($dialogue->id, $practice, $dialogue->userid)->trigger();
    }

    /**
     * Remove dialogues with everything that was said.
     *
     * @param string $where Condition on the table of dialogues.
     * @param array $params Named parameters.
     * @return int How many.
     */
    public static function delete_where(string $where, array $params): int {
        global $DB;
        $ids = $DB->get_fieldset_select(self::TABLE, 'id', $where, $params);
        foreach (array_chunk($ids, 500) as $chunk) {
            [$insql, $inparams] = $DB->get_in_or_equal($chunk);
            $transaction = $DB->start_delegated_transaction();
            $DB->delete_records_select(self::TURNS, "dialogueid $insql", $inparams);
            $DB->delete_records_select(self::TABLE, "id $insql", $inparams);
            $transaction->allow_commit();
        }
        return count($ids);
    }

    /**
     * Remove old dialogues, and recordings an interrupted request left behind.
     *
     * @return int Number of dialogues.
     */
    public static function clean_up(): int {
        global $DB;
        $files = $DB->get_fieldset_select(
            'files',
            'id',
            'component = :component AND filearea = :area AND timecreated < :before',
            ['component' => 'local_aivideo', 'area' => self::AREA, 'before' => time() - HOURSECS]
        );
        foreach ($files as $fileid) {
            get_file_storage()->get_file_by_id((int)$fileid)?->delete();
        }
        return self::delete_where('timemodified < :before', ['before' => jobs::now() - self::KEEP]);
    }

    /**
     * Work on an open dialogue while no other request does.
     *
     * @param int $id Dialogue.
     * @param callable $work Receives the dialogue.
     * @return mixed What the work returns.
     */
    private static function locked(int $id, callable $work): mixed {
        $lock = \core\lock\lock_config::get_lock_factory('local_aivideo_dialogue')->get_lock((string)$id, 0);
        if (!$lock) {
            throw new \moodle_exception('error:dialoguebusy', 'local_aivideo');
        }
        try {
            $dialogue = self::get($id);
            if (!$dialogue || $dialogue->status !== self::OPEN) {
                throw new \moodle_exception('error:dialogueover', 'local_aivideo');
            }
            return $work($dialogue);
        } finally {
            $lock->release();
        }
    }

    /**
     * A turn that is not stored yet.
     *
     * @param \stdClass $dialogue Dialogue.
     * @param int $itemid Position.
     * @param string $speaker Speaker.
     * @param string $text Text.
     * @return \stdClass
     */
    private static function turn(\stdClass $dialogue, int $itemid, string $speaker, string $text): \stdClass {
        return (object)['dialogueid' => $dialogue->id, 'itemid' => $itemid, 'speaker' => $speaker, 'turntext' => $text,
            'timecreated' => jobs::now()];
    }

    /**
     * Store new turns.
     *
     * @param \stdClass $dialogue Dialogue.
     * @param \stdClass[] $turns Turns.
     * @return \stdClass[] The same turns with their ids.
     */
    private static function store(\stdClass $dialogue, array $turns): array {
        global $DB;
        if (!$DB->record_exists(self::TABLE, ['id' => $dialogue->id])) {
            // The learner deleted the dialogue while the partner was thinking.
            throw new \moodle_exception('error:dialogueover', 'local_aivideo');
        }
        $transaction = $DB->start_delegated_transaction();
        foreach ($turns as $turn) {
            $turn->id = (int)$DB->insert_record(self::TURNS, $turn);
        }
        $DB->set_field(self::TABLE, 'timemodified', jobs::now(), ['id' => $dialogue->id]);
        $transaction->allow_commit();
        return $turns;
    }

    /**
     * Kind of a recording, by its first bytes. Browsers record WebM, Ogg or MP4.
     *
     * @param string $data Recording.
     * @return string File extension, empty when it is none of them.
     */
    private static function extension(string $data): string {
        return match (true) {
            str_starts_with($data, "\x1A\x45\xDF\xA3") => 'webm',
            str_starts_with($data, 'OggS') => 'ogg',
            substr($data, 4, 4) === 'ftyp' => 'm4a',
            default => '',
        };
    }

    /**
     * A record with numbers as numbers and feedback as an array.
     *
     * @param \stdClass $record Record.
     * @return \stdClass
     */
    private static function cast(\stdClass $record): \stdClass {
        foreach (['id', 'practiceid', 'userid', 'timecreated', 'timemodified'] as $name) {
            $record->$name = (int)$record->$name;
        }
        $record->feedback = json_decode((string)$record->feedback, true) ?: null;
        return $record;
    }
}
