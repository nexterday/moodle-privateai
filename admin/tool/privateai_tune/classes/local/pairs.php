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

namespace tool_privateai_tune\local;

use local_privateai\config;
use local_privateai\local\engine;
use local_privateai\local\scrubber;
use local_privateai\local\teacher_questions;
use tool_privateai_tune\event\pair_changed;

/**
 * Examples of a course: a question and the answer a model should give. Only a teacher of the course can release them.
 *
 * @package    tool_privateai_tune
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pairs {
    /** @var string Component. */
    public const COMPONENT = 'tool_privateai_tune';

    /** @var string Table. */
    public const TABLE = 'tool_privateai_tune_pair';

    /** @var string Capability to release examples of a course. */
    public const CAPABILITY = 'tool/privateai_tune:approve';

    /** @var int Longest question, as in the engine. */
    public const MAX_QUESTION = 2000;

    /** @var int Longest answer, as in the engine. */
    public const MAX_ANSWER = 8000;

    /** @var int Most examples of a course. */
    public const MAX_PAIRS = 2000;

    /** @var scrubber[] Scrubbers by course, because a training looks at many examples. */
    private static array $scrubbers = [];

    /**
     * Whether a teacher sees the page: the engine can train models, or there are examples from before.
     *
     * @param \context_course $context Course.
     * @return bool
     */
    public static function is_offered(\context_course $context): bool {
        global $DB;
        return (int)$context->instanceid !== (int)SITEID && has_capability(self::CAPABILITY, $context) && config::is_enabled()
            && (engine::tuning()['available'] || $DB->record_exists(self::TABLE, ['courseid' => $context->instanceid]));
    }

    /**
     * Page of a course.
     *
     * @param int $courseid Course.
     * @param array $params More parameters.
     * @return \moodle_url
     */
    public static function url(int $courseid, array $params = []): \moodle_url {
        return new \moodle_url('/admin/tool/privateai_tune/pairs.php', ['courseid' => $courseid] + $params);
    }

    /**
     * Examples of a course.
     *
     * @param int $courseid Course.
     * @return \stdClass[]
     */
    public static function of_course(int $courseid): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['courseid' => $courseid], 'timecreated DESC, id DESC');
    }

    /**
     * An example of a course.
     *
     * @param \context_course $context Course.
     * @param int $id Example.
     * @return \stdClass
     */
    public static function get(\context_course $context, int $id): \stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id, 'courseid' => $context->instanceid], '*', MUST_EXIST);
    }

    /**
     * Numbers of examples by course, for administrators.
     *
     * @return int[]
     */
    public static function counts(): array {
        global $DB;
        return array_map('intval', $DB->get_records_sql_menu(
            'SELECT p.courseid, COUNT(1) FROM {' . self::TABLE . '} p JOIN {course} c ON c.id = p.courseid GROUP BY p.courseid'
        ));
    }

    /**
     * Answers teachers have shared with the whole course that are no examples yet.
     *
     * Answers for one group or for the people who asked stay out: a trained model can repeat them to everybody.
     *
     * @param \context_course $context Course.
     * @return \stdClass[]
     */
    public static function suggestions(\context_course $context): array {
        global $DB;
        $answers = $DB->get_records_sql(
            'SELECT a.id, a.question, a.answer
               FROM {' . teacher_questions::ANSWERS . '} a
              WHERE a.courseid = :courseid AND a.shared = 1 AND a.groupid = 0 AND (a.timeend = 0 OR a.timeend > :now)
                    AND NOT EXISTS (SELECT 1 FROM {' . self::TABLE . '} p WHERE p.answerid = a.id)
           ORDER BY a.timemodified DESC, a.id DESC',
            ['courseid' => $context->instanceid, 'now' => time()],
            0,
            50
        );
        return array_filter($answers, static fn(\stdClass $answer): bool
            => !self::is_personal($context, $answer->question . "\n" . $answer->answer));
    }

    /**
     * Whether a text holds a detail of a person that can be recognised: a name of the course, an email address, a phone or id
     * number. It does not find everything, so a person has to read the text as well.
     *
     * @param \context_course $context Course.
     * @param string $text Text.
     * @return bool
     */
    public static function is_personal(\context_course $context, string $text): bool {
        $scrubber = self::$scrubbers[$context->id] ??= new scrubber(scrubber::id_examples(), scrubber::people(0, $context));
        return $scrubber->scrub($text) !== $text;
    }

    /**
     * Forget the names looked up, for tests.
     */
    public static function reset(): void {
        self::$scrubbers = [];
    }

    /**
     * Why a text cannot be an example.
     *
     * @param \context_course $context Course.
     * @param string $question Question.
     * @param string $answer Answer.
     * @return string[] Messages by field.
     */
    public static function problems(\context_course $context, string $question, string $answer): array {
        $problems = [];
        $fields = ['question' => [$question, self::MAX_QUESTION], 'answer' => [$answer, self::MAX_ANSWER]];
        foreach ($fields as $field => [$text, $most]) {
            if (trim($text) === '') {
                $problems[$field] = get_string('required');
            } else if (\core_text::strlen($text) > $most) {
                $problems[$field] = get_string('error:toolong', self::COMPONENT, $most);
            } else if (self::is_personal($context, $text)) {
                $problems[$field] = get_string('error:personal', self::COMPONENT);
            }
        }
        return $problems;
    }

    /**
     * Release an example, or change one.
     *
     * @param \context_course $context Course.
     * @param string $question Question.
     * @param string $answer Answer.
     * @param int $id Example to change, 0 for a new one.
     * @param int $answerid Shared answer it was taken from.
     * @return int Id of the example.
     */
    public static function save(\context_course $context, string $question, string $answer, int $id = 0, int $answerid = 0): int {
        global $DB, $USER;
        require_capability(self::CAPABILITY, $context);
        if ($problems = self::problems($context, $question, $answer)) {
            throw new \invalid_parameter_exception(reset($problems));
        }
        $record = (object)['question' => trim($question), 'answer' => trim($answer), 'usermodified' => (int)$USER->id,
            'timemodified' => time()];
        if ($id) {
            $record->id = (int)self::get($context, $id)->id;
            $DB->update_record(self::TABLE, $record);
        } else {
            if ($DB->count_records(self::TABLE, ['courseid' => $context->instanceid]) >= self::MAX_PAIRS) {
                throw new \moodle_exception('error:toomany', self::COMPONENT, '', self::MAX_PAIRS);
            }
            $record->courseid = (int)$context->instanceid;
            $record->answerid = $answerid;
            $record->timecreated = $record->timemodified;
            $record->id = (int)$DB->insert_record(self::TABLE, $record);
        }
        self::log($context, $record->id, $id ? 'change' : 'release');
        return $record->id;
    }

    /**
     * Release the answer of a suggestion as it is.
     *
     * @param \context_course $context Course.
     * @param int $answerid Shared answer.
     */
    public static function take(\context_course $context, int $answerid): void {
        $answer = self::suggestions($context)[$answerid] ?? null;
        if (!$answer) {
            throw new \moodle_exception('error:gone', self::COMPONENT);
        }
        self::save($context, $answer->question, $answer->answer, 0, $answerid);
    }

    /**
     * Take an example back. Models that have learned it keep it.
     *
     * @param \context_course $context Course.
     * @param int $id Example.
     */
    public static function delete(\context_course $context, int $id): void {
        global $DB;
        require_capability(self::CAPABILITY, $context);
        $DB->delete_records(self::TABLE, ['id' => self::get($context, $id)->id]);
        self::log($context, $id, 'delete');
    }

    /**
     * Examples for a training. The names in a course can have changed, so every text is checked again.
     *
     * @param int[] $courseids Courses.
     * @return array List of question and answer, and how many were left out.
     */
    public static function for_training(array $courseids): array {
        $list = [];
        $skipped = 0;
        foreach ($courseids as $courseid) {
            $context = \context_course::instance((int)$courseid, IGNORE_MISSING);
            foreach ($context ? self::of_course((int)$courseid) : [] as $pair) {
                if (self::is_personal($context, $pair->question . "\n" . $pair->answer)) {
                    $skipped++;
                    continue;
                }
                $list[] = ['question' => $pair->question, 'answer' => $pair->answer];
            }
        }
        return [$list, $skipped];
    }

    /**
     * Log a change.
     *
     * @param \context_course $context Course.
     * @param int $id Example.
     * @param string $action release, change or delete.
     */
    private static function log(\context_course $context, int $id, string $action): void {
        pair_changed::create(['context' => $context, 'objectid' => $id, 'other' => ['action' => $action]])->trigger();
    }
}
