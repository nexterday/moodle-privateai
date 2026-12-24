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

namespace local_privateai\local;

use local_privateai\config;

/**
 * Anonymous course insights for teachers: what learners ask, when, and where the course material falls short.
 *
 * No names or user ids leave this class. Terms and question texts are only shown when at least
 * {@see self::MIN_LEARNERS} different learners used the assistant in the period, so a single learner cannot be
 * recognised from the list. In a course with separate groups, teachers only see figures of learners in their own groups.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class insights {
    /** @var int Smallest number of learners for which details are shown. */
    public const MIN_LEARNERS = 3;

    /** @var string Message table. */
    private const TABLE = 'local_privateai_messages';

    /** @var int Messages read for term statistics. */
    private const SAMPLE = 2000;

    /** @var string[] Short words ignored in the term list (English and German, the most common course languages here). */
    private const STOPWORDS = ['about', 'also', 'and', 'are', 'can', 'could', 'does', 'explain', 'for', 'from', 'have', 'how',
        'into', 'is', 'mean', 'means', 'please', 'should', 'tell', 'than', 'that', 'the', 'their', 'there', 'this', 'what',
        'when', 'where', 'which', 'who', 'why', 'will', 'with', 'would', 'you', 'your', 'aber', 'auch', 'bitte', 'das', 'dem',
        'den', 'der', 'die', 'ein', 'eine', 'einer', 'erkläre', 'für', 'ist', 'kann', 'mit', 'oder', 'und', 'was', 'welche',
        'wie', 'wieso', 'warum', 'wird', 'zum', 'zur'];

    /**
     * Collect the insights of a course.
     *
     * @param int $courseid Course.
     * @param int $days Period in days.
     * @return array
     */
    public static function for_course(int $courseid, int $days): array {
        global $DB;
        $since = time() - $days * DAYSECS;
        [$own, $ownparams] = self::own_learners($courseid);
        $params = ['courseid' => $courseid, 'since' => $since, 'role' => 'user'] + $ownparams;
        $base = 'courseid = :courseid AND timecreated >= :since AND role = :role' . $own;

        $questions = $DB->count_records_select(self::TABLE, $base, $params);
        $learners = (int)$DB->count_records_sql(
            'SELECT COUNT(DISTINCT userid) FROM {local_privateai_messages} WHERE ' . $base,
            $params
        );
        if ($learners < self::MIN_LEARNERS) {
            // Even the days and the kinds of questions could tell what one of them did.
            return ['questions' => 0, 'learners' => 0, 'modes' => [], 'perday' => [], 'unsourced' => 0, 'details' => false,
                'terms' => [], 'gaps' => [], 'usage' => []];
        }

        $modes = [];
        $rs = $DB->get_recordset_sql('SELECT mode, COUNT(1) AS n FROM {local_privateai_messages} WHERE ' . $base
            . ' GROUP BY mode', $params);
        foreach ($rs as $row) {
            $modes[(string)$row->mode] = (int)$row->n;
        }
        $rs->close();

        // Questions per day, bucketed in PHP to stay portable across databases.
        $perday = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $perday[userdate(time() - $i * DAYSECS, '%Y-%m-%d')] = 0;
        }
        $rs = $DB->get_recordset_select(self::TABLE, $base, $params, '', 'id, timecreated');
        foreach ($rs as $row) {
            $day = userdate((int)$row->timecreated, '%Y-%m-%d');
            if (isset($perday[$day])) {
                $perday[$day]++;
            }
        }
        $rs->close();

        // Answers without any course source point at gaps in the material.
        $unsourced = (int)$DB->count_records_select(
            self::TABLE,
            "courseid = :courseid AND timecreated >= :since AND role = :role AND cards IS NULL AND (sources IS NULL OR "
            . $DB->sql_compare_text('sources', 10) . " = :empty)" . $own,
            ['courseid' => $courseid, 'since' => $since, 'role' => 'assistant', 'empty' => '[]'] + $ownparams
        );
        $gaps = config::get('insightsquestiontext', 1) ? self::unanswered($courseid, $since) : [];

        $usage = [];
        $context = \context_course::instance($courseid);
        $rs = $DB->get_recordset_sql('SELECT purpose, COUNT(1) AS n, AVG(durationms) AS ms
                                        FROM {local_privateai_usage}
                                       WHERE contextid = :ctx AND timecreated >= :since' . $own . '
                                    GROUP BY purpose', ['ctx' => $context->id, 'since' => $since] + $ownparams);
        foreach ($rs as $row) {
            $usage[(string)$row->purpose] = ['calls' => (int)$row->n, 'ms' => (int)round((float)$row->ms)];
        }
        $rs->close();

        return [
            'questions' => $questions,
            'learners' => $learners,
            'modes' => $modes,
            'perday' => $perday,
            'unsourced' => $unsourced,
            'details' => true,
            'terms' => self::top_terms($courseid, $since),
            'gaps' => $gaps,
            'usage' => $usage,
        ];
    }

    /**
     * Most frequent terms in learner questions, counted once per learner.
     *
     * @param int $courseid Course.
     * @param int $since Start time.
     * @return array term => number of learners
     */
    public static function top_terms(int $courseid, int $since): array {
        global $DB;
        [$own, $ownparams] = self::own_learners($courseid);
        $byterm = [];
        $rs = $DB->get_recordset_select(
            self::TABLE,
            'courseid = :courseid AND timecreated >= :since AND role = :role' . $own,
            ['courseid' => $courseid, 'since' => $since, 'role' => 'user'] + $ownparams,
            'timecreated DESC',
            'id, userid, content',
            0,
            self::SAMPLE
        );
        foreach ($rs as $row) {
            foreach (self::terms((string)$row->content) as $term) {
                $byterm[$term][(int)$row->userid] = true;
            }
        }
        $rs->close();
        $counts = [];
        foreach ($byterm as $term => $users) {
            // A term asked by fewer learners than the threshold could identify one of them.
            if (count($users) >= self::MIN_LEARNERS) {
                $counts[$term] = count($users);
            }
        }
        arsort($counts);
        return array_slice($counts, 0, 20, true);
    }

    /**
     * Terms of a question.
     *
     * @param string $text Question.
     * @return string[] Unique lower-case terms.
     */
    public static function terms(string $text): array {
        $words = preg_split('/[^\p{L}\p{N}\-]+/u', \core_text::strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $terms = [];
        foreach ($words as $word) {
            $word = trim($word, '-');
            if (\core_text::strlen($word) >= 4 && !in_array($word, self::STOPWORDS, true) && !ctype_digit($word)) {
                $terms[$word] = true;
            }
        }
        return array_keys($terms);
    }

    /**
     * Recent questions whose answer had no course source, without any reference to the learner.
     *
     * @param int $courseid Course.
     * @param int $since Start time.
     * @return string[]
     */
    public static function unanswered(int $courseid, int $since): array {
        global $DB;
        [$own, $ownparams] = self::own_learners($courseid);
        $answers = $DB->get_records_select(
            self::TABLE,
            "courseid = :courseid AND timecreated >= :since AND role = :role AND cards IS NULL AND (sources IS NULL OR "
            . $DB->sql_compare_text('sources', 10) . " = :empty)" . $own,
            ['courseid' => $courseid, 'since' => $since, 'role' => 'assistant', 'empty' => '[]'] + $ownparams,
            'timecreated DESC',
            'id, userid, timecreated',
            0,
            30
        );
        $questions = [];
        foreach ($answers as $answer) {
            // The question is the user message stored just before the answer.
            $question = $DB->get_records_select(
                self::TABLE,
                'userid = :userid AND courseid = :courseid AND role = :role AND id < :id',
                ['userid' => $answer->userid, 'courseid' => $courseid, 'role' => 'user', 'id' => $answer->id],
                'id DESC',
                'id, content',
                0,
                1
            );
            if ($question) {
                $text = \local_privateai\helper::shorten(strip_tags((string)reset($question)->content), 160);
                $questions[\core_text::strtolower($text)] = $text;
            }
            if (count($questions) >= 10) {
                break;
            }
        }
        return array_values($questions);
    }

    /**
     * Whether learners are told that a report can reach their teachers.
     *
     * @param array $settings Settings of the course.
     * @return bool
     */
    public static function takes_reports(array $settings): bool {
        return !empty($settings['feature_insights']) && config::get('insightsquestiontext', 1) && config::get('storehistory', 1);
    }

    /**
     * Remember that a learner found the answer to their question wrong.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @param string $question Question.
     * @return bool False when the question is not stored any more.
     */
    public static function report(int $courseid, int $userid, string $question): bool {
        global $DB;
        $key = ['courseid' => $courseid, 'userid' => $userid, 'role' => 'user'];
        foreach ($DB->get_records(self::TABLE, $key, 'id DESC', 'id, content', 0, 50) as $message) {
            if (trim((string)$message->content) === trim($question)) {
                return $DB->set_field(self::TABLE, 'reported', 1, ['id' => $message->id]);
            }
        }
        return false;
    }

    /**
     * Questions learners reported a wrong answer to, without any reference to the learner. None when too few learners used the
     * assistant, or when the site does not show questions.
     *
     * @param int $courseid Course.
     * @param int $since Start time.
     * @return string[]
     */
    public static function reported(int $courseid, int $since): array {
        global $DB;
        [$own, $params] = self::own_learners($courseid);
        $select = 'courseid = :courseid AND timecreated >= :since AND role = :role AND reported = 1' . $own;
        $params += ['courseid' => $courseid, 'since' => $since, 'role' => 'user'];
        $questions = [];
        foreach ($DB->get_records_select(self::TABLE, $select, $params, 'timecreated DESC', 'id, content', 0, 30) as $message) {
            $text = \local_privateai\helper::shorten(strip_tags((string)$message->content), 160);
            $questions[\core_text::strtolower($text)] = $text;
        }
        return array_values(array_slice($questions, 0, 10));
    }

    /**
     * Whether enough learners used the assistant to show their questions.
     *
     * @param int $courseid Course.
     * @param int $since Start time.
     * @return bool
     */
    public static function shows_questions(int $courseid, int $since): bool {
        global $DB;
        [$own, $ownparams] = self::own_learners($courseid);
        return config::get('insightsquestiontext', 1) && $DB->count_records_select(
            self::TABLE,
            'courseid = :courseid AND timecreated >= :since AND role = :role' . $own,
            ['courseid' => $courseid, 'since' => $since, 'role' => 'user'] + $ownparams,
            'COUNT(DISTINCT userid)'
        ) >= self::MIN_LEARNERS;
    }

    /**
     * Limit a query to the learners the current user may see. A teacher without a group sees nobody in separate groups.
     *
     * @param int $courseid Course.
     * @return array [SQL that starts with AND or is empty, parameters]
     */
    private static function own_learners(int $courseid): array {
        global $DB, $USER;
        $context = \context_course::instance($courseid);
        if (
            groups_get_course_groupmode(get_course($courseid)) != SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $context)
        ) {
            return ['', []];
        }
        $groups = array_keys(groups_get_all_groups($courseid, (int)$USER->id, 0, 'g.id', false, true));
        [$insql, $params] = $DB->get_in_or_equal($groups, SQL_PARAMS_NAMED, 'owngroup', true, 0);
        return [" AND userid IN (SELECT gm.userid FROM {groups_members} gm WHERE gm.groupid $insql)", $params];
    }
}
