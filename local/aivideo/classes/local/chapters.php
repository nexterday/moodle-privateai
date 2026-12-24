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

use local_aivideo\event\chapters_updated;

/**
 * Chapters of a transcript, each with a question for learners at its end.
 *
 * The title of a chapter is stored with the sentence it starts at. Suggested questions are drafts until a teacher releases
 * them.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class chapters {
    /** @var string Table of questions. */
    public const TABLE = 'local_aivideo_checkpoints';

    /** @var int Characters of a title. */
    public const MAX_TITLE = 120;

    /** @var int Characters of a question. */
    public const MAX_QUESTION = 500;

    /**
     * Have chapters and questions suggested for a transcript. While that is going on, it is not started twice.
     *
     * @param \stdClass $transcript Finished transcript job.
     * @param int $userid Who asks for it.
     * @return int Job id.
     * @throws \moodle_exception When the transcript has no times, or the user may not do this.
     */
    public static function start(\stdClass $transcript, int $userid): int {
        if (!self::is_possible($transcript)) {
            throw new \moodle_exception('error:notimes', 'local_aivideo');
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_aivideo')->get_lock('chapters' . $transcript->id, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $job = self::latest_job($transcript->id);
            if ($job && jobs::is_active($job)) {
                return $job->id;
            }
            return jobs::create('chapters', \context::instance_by_id($transcript->contextid), [
                'title' => $transcript->title,
                'language' => $transcript->language,
                'parentid' => $transcript->id,
            ], $userid);
        } finally {
            $lock->release();
        }
    }

    /**
     * Whether a transcript can have chapters: it is ready, and the worker said when the sentences start.
     *
     * @param \stdClass $transcript Job.
     * @return bool
     */
    public static function is_possible(\stdClass $transcript): bool {
        return $transcript->jobkind === 'transcribe' && $transcript->status === jobs::READY
            && passages::has_times(captions::records($transcript->id));
    }

    /**
     * Whether a user may change the chapters of a transcript. They are course material, so every teacher may.
     *
     * @param \stdClass $transcript Transcript job.
     * @param int $userid User.
     * @return bool
     */
    public static function can_edit(\stdClass $transcript, int $userid): bool {
        $context = \context::instance_by_id($transcript->contextid, IGNORE_MISSING);
        return $context && has_capability('local/aivideo:transcribe', $context, $userid);
    }

    /**
     * The latest job that suggested chapters for a transcript.
     *
     * @param int $transcriptid Transcript job id.
     * @return \stdClass|null
     */
    public static function latest_job(int $transcriptid): ?\stdClass {
        global $DB;
        $found = $DB->get_records(jobs::TABLE, ['parentid' => $transcriptid, 'jobkind' => 'chapters'], 'id DESC', 'id', 0, 1);
        return $found ? jobs::get((int)reset($found)->id) : null;
    }

    /**
     * The chapters of a transcript.
     *
     * @param int $transcriptid Transcript job id.
     * @return array[] In order, by the position of the first sentence. Keys start (seconds), title, question (empty for none)
     *                 and visible (whether learners get the question).
     */
    public static function get(int $transcriptid): array {
        global $DB;
        $records = $DB->get_records_sql(
            'SELECT s.itemid, s.starttime, s.chapter, c.question, c.visible
               FROM {' . jobs::SEGMENTS . '} s
          LEFT JOIN {' . self::TABLE . '} c ON c.jobid = s.jobid AND c.itemid = s.itemid
              WHERE s.jobid = :jobid AND s.chapter IS NOT NULL
           ORDER BY s.itemid',
            ['jobid' => $transcriptid]
        );
        return array_map(static fn(\stdClass $row): array => [
            'start' => (float)$row->starttime,
            'title' => $row->chapter,
            'question' => (string)$row->question,
            'visible' => (bool)$row->visible,
        ], $records);
    }

    /**
     * Replace the chapters of a transcript.
     *
     * @param int $transcriptid Transcript job id.
     * @param array[] $chapters By the position of the first sentence: title, question and visible. One without a title is
     *                          left out, and so is an empty question.
     */
    public static function save(int $transcriptid, array $chapters): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $DB->set_field(jobs::SEGMENTS, 'chapter', null, ['jobid' => $transcriptid]);
        $DB->delete_records(self::TABLE, ['jobid' => $transcriptid]);
        foreach ($chapters as $position => $chapter) {
            $title = self::tidy((string)$chapter['title'], self::MAX_TITLE);
            $sentence = ['jobid' => $transcriptid, 'itemid' => (int)$position];
            if ($title === '' || !$DB->record_exists(jobs::SEGMENTS, $sentence)) {
                continue;
            }
            $DB->set_field(jobs::SEGMENTS, 'chapter', $title, $sentence);
            $question = self::tidy((string)$chapter['question'], self::MAX_QUESTION);
            if ($question !== '') {
                $DB->insert_record(self::TABLE, (object)($sentence + ['question' => $question,
                    'visible' => empty($chapter['visible']) ? 0 : 1, 'timemodified' => jobs::now()]));
            }
        }
        $transaction->allow_commit();
    }

    /**
     * Store what a teacher changed.
     *
     * @param \stdClass $transcript Transcript job.
     * @param array[] $chapters See save().
     */
    public static function edit(\stdClass $transcript, array $chapters): void {
        self::save($transcript->id, $chapters);
        chapters_updated::create_from_job($transcript, jobs::actor())->trigger();
    }

    /**
     * A question as learners see it: with a field for their answer and feedback, or as text where that is not possible.
     *
     * @param string $question Question.
     * @param \context $context Activity or course of the recording.
     * @return string HTML
     */
    public static function render_question(string $question, \context $context): string {
        $widget = '';
        if (class_exists(\filter_privateai\text_filter::class)) {
            $widget = (new \filter_privateai\text_filter($context, []))->filter(self::code($question));
        }
        return $widget !== '' ? $widget : \html_writer::tag('p', s($question), ['class' => 'fw-bold']);
    }

    /**
     * The short code of filter_privateai for a question.
     *
     * @param string $question Question.
     * @return string
     */
    public static function code(string $question): string {
        // Brackets end the code and double quotes end the attribute, in every form an editor may write them.
        $question = str_replace(['[', ']'], ['(', ')'], $question);
        $question = str_replace(['"', "\u{201C}", "\u{201D}", "\u{201E}"], "'", $question);
        return '[privateai mode="checkpoint" prompt="' . s($question) . '"]';
    }

    /**
     * One line of text of limited length.
     *
     * @param string $text Text.
     * @param int $length Characters.
     * @return string
     */
    public static function tidy(string $text, int $length): string {
        $text = trim(preg_replace('/[\s\p{Cc}]+/u', ' ', fix_utf8($text)));
        return \core_text::strlen($text) > $length ? rtrim(\core_text::substr($text, 0, $length - 1)) . "\u{2026}" : $text;
    }
}
