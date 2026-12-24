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

namespace block_privateai\local;

/**
 * What people wrote in the feedback activities of a course.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class opinions {
    /** @var int Answers from which on themes are looked for. Fewer are read faster, and show who wrote them. */
    public const LEAST = 5;

    /** @var int Answers the engine takes. */
    private const MOST = 200;

    /** @var int Characters the engine reads of an answer. */
    private const LONGEST = 500;

    /**
     * Questions with free answers somebody may see, for each feedback activity.
     *
     * @param \stdClass $course Course.
     * @param int $userid Teacher.
     * @return array[] Keys: id, question, feedback, url and count.
     */
    public static function find(\stdClass $course, int $userid): array {
        global $DB;
        $found = [];
        foreach (get_fast_modinfo($course, $userid)->get_instances_of('feedback') as $cm) {
            if (!self::is_open($cm, $userid)) {
                continue;
            }
            $select = "feedback = :id AND typ IN ('textarea', 'textfield')";
            foreach ($DB->get_records_select('feedback_item', $select, ['id' => $cm->instance], 'position') as $item) {
                $count = count(self::answers($item, $cm, $course, $userid));
                if ($count >= self::LEAST) {
                    $found[] = [
                        'id' => (int)$item->id,
                        'question' => self::name($item, $cm),
                        'feedback' => $cm->get_formatted_name(),
                        'url' => (new \moodle_url('/mod/feedback/analysis.php', ['id' => $cm->id]))->out(false),
                        'count' => $count,
                    ];
                }
            }
        }
        return $found;
    }

    /**
     * The answers to a question, in an order that says nothing about who wrote them or when.
     *
     * @param int $itemid Question.
     * @param \stdClass $course Course.
     * @param int $userid Teacher.
     * @return array Keys: question, answers (from 1) and total.
     */
    public static function read(int $itemid, \stdClass $course, int $userid): array {
        global $DB;
        $item = $DB->get_record_select(
            'feedback_item',
            "id = :id AND typ IN ('textarea', 'textfield')",
            ['id' => $itemid],
            '*',
            MUST_EXIST
        );
        $cm = get_fast_modinfo($course, $userid)->get_instances_of('feedback')[$item->feedback] ?? null;
        if (!$cm || !self::is_open($cm, $userid)) {
            throw new \moodle_exception('nopermissions', '', '', get_string('feedback:viewreports', 'feedback'));
        }
        $answers = self::answers($item, $cm, $course, $userid);
        if (count($answers) < self::LEAST) {
            throw new \moodle_exception('themes:toofew', gate::COMPONENT, '', self::LEAST);
        }
        $shown = array_slice($answers, 0, self::MOST);
        return [
            'question' => self::name($item, $cm),
            'answers' => array_combine(range(1, count($shown)), $shown),
            'total' => count($answers),
        ];
    }

    /**
     * Whether somebody may see what people wrote.
     *
     * @param \cm_info $cm Feedback activity.
     * @param int $userid Teacher.
     * @return bool
     */
    private static function is_open(\cm_info $cm, int $userid): bool {
        return $cm->uservisible && has_capability('mod/feedback:viewreports', $cm->context, $userid);
    }

    /**
     * Text of a question.
     *
     * @param \stdClass $item Question.
     * @param \cm_info $cm Feedback activity.
     * @return string Not escaped.
     */
    private static function name(\stdClass $item, \cm_info $cm): string {
        return format_string((string)$item->name, true, ['context' => $cm->context, 'escape' => false]);
    }

    /**
     * Answers with at least one letter.
     *
     * @param \stdClass $item Question.
     * @param \cm_info $cm Feedback activity.
     * @param \stdClass $course Course.
     * @param int $userid Teacher.
     * @return string[]
     */
    private static function answers(\stdClass $item, \cm_info $cm, \stdClass $course, int $userid): array {
        global $DB;
        $groups = gate::groups($course, $userid, $cm);
        if ($groups === []) {
            return [];
        }
        $where = '';
        $params = ['item' => $item->id, 'feedback' => $item->feedback];
        if ($groups !== null) {
            [$sql, $more] = $DB->get_in_or_equal($groups, SQL_PARAMS_NAMED);
            $where = "AND EXISTS (SELECT 1 FROM {groups_members} m WHERE m.userid = c.userid AND m.groupid $sql)";
            $params += $more;
        }
        $answers = [];
        $rows = $DB->get_records_sql("SELECT v.id, v.value
                FROM {feedback_value} v JOIN {feedback_completed} c ON c.id = v.completed
               WHERE v.item = :item AND c.feedback = :feedback $where", $params);
        foreach ($rows as $row) {
            // Moodle keeps the answers escaped.
            $text = trim((string)preg_replace('/\s+/u', ' ', html_to_text((string)$row->value, 0, false)));
            if (preg_match('/\p{L}/u', $text)) {
                $answers[sha1($row->id . $text)] = shorten_text($text, self::LONGEST);
            }
        }
        ksort($answers);
        return array_values($answers);
    }
}
