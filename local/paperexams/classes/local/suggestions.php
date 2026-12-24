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

namespace local_paperexams\local;

use local_privateai\api;

/**
 * Points a model suggests, criterion by criterion. A teacher first compares the text with the scan, and decides about every point.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class suggestions {
    /** @var string Table. */
    public const TABLE = 'local_paperexams_draft';

    /** @var string Task of the engine. */
    public const TASK = 'suggest_points';

    /** @var int The model has not answered yet. */
    public const WAITING = 0;

    /** @var int There are suggestions. */
    public const DONE = 1;

    /** @var int There will be none. */
    public const FAILED = 2;

    /** @var int Teachers see the suggestions while they mark. */
    public const SHOWN = 1;

    /** @var int The suggestions stay hidden and are only compared with the points of the teacher. */
    public const COMPARED = 2;

    /** @var int Most characters of an answer. */
    public const LONGEST = 40000;

    /** @var int Most characters of the questions. */
    public const QUESTIONS = 20000;

    /** @var int Most criteria of a rubric or marking guide. */
    private const CRITERIA = 30;

    /** @var string The only model that scored well in our tests, with answers made on a computer. */
    private const TRIED = 'qwen2.5:32b';

    /** @var int Models with fewer billions of parameters count as small. */
    private const SMALL = 30;

    /**
     * Whether administrators allow suggested points on this site.
     *
     * @return bool
     */
    public static function is_allowed(): bool {
        return (bool)get_config(exam::COMPONENT, 'suggestions');
    }

    /**
     * Whether suggested points are switched on for an exam.
     *
     * @param exam $exam Exam.
     * @return bool
     */
    public static function is_on(exam $exam): bool {
        return self::is_allowed() && !empty($exam->record->suggest);
    }

    /**
     * Whether teachers see the suggestions while they mark.
     *
     * @param exam $exam Exam.
     * @return bool
     */
    public static function is_shown(exam $exam): bool {
        return self::is_on($exam) && (int)$exam->record->suggest === self::SHOWN;
    }

    /**
     * Why no points can be suggested although it is switched on.
     *
     * @param exam $exam Exam.
     * @return string Empty when they can.
     */
    public static function obstacle(exam $exam): string {
        if (!api::is_enabled_for($exam->context, 'teachertools') || !api::is_client_enabled(exam::COMPONENT)) {
            return get_string('suggest:off', exam::COMPONENT);
        }
        $engine = api::get_engine_state(self::TASK);
        if (!$engine['ready']) {
            return $engine['message'];
        }
        $criteria = count(self::criteria($exam));
        if ($criteria > self::CRITERIA) {
            return get_string('suggest:toomany', exam::COMPONENT, self::CRITERIA);
        }
        return $criteria ? '' : get_string('suggest:nocriteria', exam::COMPONENT);
    }

    /**
     * The model that answers for an exam. This plugin can have a server of its own, and a course can try a new model.
     *
     * @param exam $exam Exam.
     * @return string
     */
    public static function model(exam $exam): string {
        return (string)api::get_capabilities(exam::COMPONENT, (int)$exam->course->id)['models']['chat'];
    }

    /**
     * What a teacher has to know about the model that is connected.
     *
     * @param exam $exam Exam.
     * @return string
     */
    public static function warning(exam $exam): string {
        $model = self::model($exam);
        if (str_starts_with($model, self::TRIED)) {
            return '';
        }
        // The size is a part of most names, such as llama3.1:8b.
        $small = preg_match('/(?<![\w.])(\d+(?:\.\d+)?)b(?![a-z0-9])/i', $model, $found) && (float)$found[1] < self::SMALL;
        return get_string($small ? 'suggest:small' : 'suggest:untried', exam::COMPONENT, $model);
    }

    /**
     * Criteria of the rubric or marking guide.
     *
     * @param exam $exam Exam.
     * @return array[] By id: name, description, and either levels (from the lowest, with id, text and points) or points.
     */
    public static function criteria(exam $exam): array {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        $manager = get_grading_manager($exam->context, 'mod_assign', 'submissions');
        $method = $manager->get_active_method();
        $controller = $method ? $manager->get_active_controller() : null;
        if (!$controller || !$controller->is_form_available()) {
            return [];
        }
        $definition = $controller->get_definition();
        $criteria = [];
        foreach ($method === 'rubric' ? $definition->rubric_criteria : [] as $id => $row) {
            $levels = array_map(static fn(array $level): array => ['id' => (int)$level['id'],
                'text' => self::plain($level['definition']), 'points' => (float)$level['score']], array_values($row['levels']));
            usort($levels, static fn(array $a, array $b): int => [$a['points'], $a['id']] <=> [$b['points'], $b['id']]);
            $criteria[(int)$id] = ['name' => self::plain($row['description']) ?: (string)$id, 'description' => '',
                'levels' => $levels];
        }
        foreach ($method === 'guide' ? $definition->guide_criteria : [] as $id => $row) {
            $criteria[(int)$id] = ['name' => self::plain($row['shortname']) ?: (string)$id,
                'description' => trim(self::plain($row['description']) . "\n" . self::plain($row['descriptionmarkers'])),
                'points' => (float)$row['maxscore']];
        }
        return $criteria;
    }

    /**
     * The most points of a criterion.
     *
     * @param array $criterion Criterion.
     * @return float
     */
    public static function highest(array $criterion): float {
        return (float)($criterion['points'] ?? max(array_column($criterion['levels'], 'points')));
    }

    /**
     * Text without markup.
     *
     * @param string|null $text Text.
     * @return string
     */
    private static function plain(?string $text): string {
        return trim(html_to_text((string)$text, 0, false));
    }

    /**
     * What suggestions rest on besides the answer. When it changes, they no longer fit. The first half stands for the criteria.
     *
     * @param exam $exam Exam.
     * @param array[] $criteria Criteria.
     * @return string
     */
    public static function basis(exam $exam, array $criteria): string {
        return substr(sha1(json_encode($criteria)), 0, 20) . substr(sha1((string)$exam->record->questions), 0, 20);
    }

    /**
     * Suggestions for a booklet.
     *
     * @param exam $exam Exam.
     * @param int $booklet Number.
     * @return \stdClass|null
     */
    public static function get(exam $exam, int $booklet): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['cmid' => $exam->cm->id, 'booklet' => $booklet]) ?: null;
    }

    /**
     * Whether the rubric or the questions are others than those the suggestions were made with.
     *
     * @param exam $exam Exam.
     * @param \stdClass $draft Suggestions.
     * @return bool
     */
    public static function is_outdated(exam $exam, \stdClass $draft): bool {
        return $draft->basis !== self::basis($exam, self::criteria($exam));
    }

    /**
     * Text of a booklet for the teacher to correct. Lines the model saw crossed out are left out.
     *
     * @param exam $exam Exam.
     * @param int $booklet Number.
     * @return string
     */
    public static function text(exam $exam, int $booklet): string {
        $text = [];
        foreach (pages::of($exam, $booklet) as $page) {
            foreach (json_decode((string)$page->content, true) ?: [] as $line) {
                if (empty($line['crossed'])) {
                    $text[] = $line['text'];
                }
            }
        }
        return implode("\n", $text);
    }

    /**
     * Whether two scans claim the same place in a booklet, so that a part was written by somebody else.
     *
     * @param exam $exam Exam.
     * @param int $booklet Number.
     * @return bool
     */
    public static function is_mixed(exam $exam, int $booklet): bool {
        return (bool)array_filter(array_column(pages::of($exam, $booklet), 'double'));
    }

    /**
     * Have points suggested for a text a teacher has compared with the scan.
     *
     * @param exam $exam Exam.
     * @param int $booklet Number.
     * @param int $userid Teacher.
     * @param string $text What the learner wrote.
     */
    public static function start(exam $exam, int $booklet, int $userid, string $text): void {
        global $DB;
        $text = trim(fix_utf8($text));
        if ($text === '' || \core_text::strlen($text) > self::LONGEST || self::is_mixed($exam, $booklet)) {
            throw new \moodle_exception('suggest:refused', exam::COMPONENT);
        }
        // A new row, so that a task that still works on the old one cannot write into it.
        $old = self::get($exam, $booklet);
        $basis = self::basis($exam, self::criteria($exam));
        // Points given before anybody saw a suggestion stay valid for another model or other questions, but not for another rubric.
        $keeps = $old && $old->given !== null && substr($old->basis, 0, 20) === substr($basis, 0, 20);
        self::forget($exam, [$booklet]);
        $id = $DB->insert_record(self::TABLE, (object)['cmid' => $exam->cm->id, 'booklet' => $booklet, 'userid' => $userid,
            'state' => self::WAITING, 'answer' => $text, 'basis' => $basis, 'model' => '', 'given' => $keeps ? $old->given : null,
            'seen' => (int)($old && ($old->seen || ($old->given !== null && !$keeps))), 'timecreated' => time()]);
        \local_paperexams\task\suggest_points::queue((int)$id, $userid, reader::sends_outside());
    }

    /**
     * Ask the model.
     *
     * @param exam $exam Exam.
     * @param \stdClass $draft Row that waits.
     */
    public static function work(exam $exam, \stdClass $draft): void {
        global $DB;
        $criteria = self::criteria($exam);
        $model = self::model($exam);
        $found = api::run_task(self::TASK, [
            'questions' => $exam->record->questions,
            'answer' => $draft->answer,
            'criteria' => array_map(static fn(array $criterion): array => array_filter([
                'name' => $criterion['name'],
                'description' => $criterion['description'],
                'points' => $criterion['points'] ?? null,
                'levels' => isset($criterion['levels']) ? array_map(static fn(array $level): array => [
                    'text' => $level['text'], 'points' => $level['points']], $criterion['levels']) : null,
            ], static fn(mixed $value): bool => $value !== null), array_values($criteria)),
        ], ['component' => exam::COMPONENT, 'userid' => (int)$draft->userid, 'context' => $exam->context]);
        $values = ['state' => self::DONE, 'content' => json_encode(self::clean($criteria, $found), JSON_UNESCAPED_UNICODE),
            'model' => \core_text::substr($model, 0, 255)];
        // The teacher may have changed the text, or a page was taken out, while the model was busy.
        if (!$DB->record_exists(self::TABLE, ['id' => $draft->id])) {
            return;
        }
        $DB->update_record(self::TABLE, (object)(['id' => $draft->id] + $values));
        comparison::capture($exam, (int)$draft->booklet);
        self::note($exam, [(int)$draft->booklet]);
        \local_paperexams\event\points_suggested::create(['objectid' => $draft->id, 'context' => $exam->context,
            'userid' => (int)$draft->userid, 'other' => ['booklet' => (int)$draft->booklet, 'model' => $values['model']],
        ])->trigger();
    }

    /**
     * Keep only what fits the rubric or marking guide.
     *
     * @param array[] $criteria Criteria by id.
     * @param array $found Answer of the engine.
     * @return array[] By id of the criterion: points (null for no suggestion), level (id or 0), quote, reason and doubtful.
     */
    private static function clean(array $criteria, array $found): array {
        $rows = is_array($found['criteria'] ?? null) ? array_values($found['criteria']) : [];
        $result = [];
        foreach (array_keys($criteria) as $i => $id) {
            $row = is_array($rows[$i] ?? null) ? $rows[$i] : [];
            $level = $criteria[$id]['levels'][(int)($row['level'] ?? 0) - 1] ?? null;
            $points = $level['points'] ?? null;
            if (isset($criteria[$id]['points']) && is_numeric($row['points'] ?? null)) {
                $points = $row['points'] >= 0 && $row['points'] <= $criteria[$id]['points'] ? (float)$row['points'] : null;
            }
            $texts = [];
            foreach (['quote', 'reason'] as $key) {
                $texts[$key] = is_string($row[$key] ?? null) ? \core_text::substr($row[$key], 0, 1000) : '';
            }
            $result[$id] = ['points' => $points, 'level' => $level['id'] ?? 0, 'doubtful' => !empty($row['doubtful'])] + $texts;
        }
        return $result;
    }

    /**
     * Forget the suggestions for some booklets, because their pages have changed.
     *
     * @param exam $exam Exam.
     * @param int[] $booklets Numbers.
     */
    public static function forget(exam $exam, array $booklets): void {
        global $DB;
        foreach (array_unique($booklets) as $booklet) {
            $DB->delete_records(self::TABLE, ['cmid' => $exam->cm->id, 'booklet' => $booklet]);
        }
    }

    /**
     * Remember for good that a model suggested points, and whether teachers could see them before they gave theirs.
     *
     * @param exam $exam Exam.
     * @param int[] $booklets Numbers.
     */
    private static function note(exam $exam, array $booklets): void {
        global $DB;
        $part = self::is_shown($exam) ? self::SHOWN : self::COMPARED;
        foreach ($booklets as $booklet) {
            if (self::part($exam, $booklet) !== self::SHOWN) {
                $DB->set_field(booklets::TABLE, 'suggested', $part, ['cmid' => $exam->cm->id, 'number' => $booklet]);
            }
        }
    }

    /**
     * Call this when the settings of an exam have changed: suggestions that were hidden may be visible now.
     *
     * @param exam $exam Exam.
     */
    public static function reveal(exam $exam): void {
        global $DB;
        if (self::is_shown($exam)) {
            comparison::capture($exam);
            self::note($exam, array_map('intval', $DB->get_fieldset_select(
                self::TABLE,
                'booklet',
                'cmid = ? AND state = ?',
                [$exam->cm->id, self::DONE]
            )));
        }
    }

    /**
     * What part a model had in the points for a booklet. Learners have to know, also when the suggestions were deleted since.
     *
     * @param exam $exam Exam.
     * @param int $booklet Number.
     * @return int SHOWN, COMPARED or 0 for none.
     */
    public static function part(exam $exam, int $booklet): int {
        global $DB;
        return (int)$DB->get_field(booklets::TABLE, 'suggested', ['cmid' => $exam->cm->id, 'number' => $booklet]);
    }

    /**
     * Suggestions for the page where points are given.
     *
     * @param exam $exam Exam.
     * @param int $booklet Number.
     * @return array|null Null when suggestions are switched off for this exam.
     */
    public static function export(exam $exam, int $booklet): ?array {
        if (!self::is_on($exam)) {
            return null;
        }
        $obstacle = self::obstacle($exam);
        $draft = self::get($exam, $booklet);
        $outdated = $draft && self::is_outdated($exam, $draft);
        $state = $draft && !$outdated ? (int)$draft->state : -1;
        $hidden = !self::is_shown($exam);
        $rows = $state === self::DONE && !$hidden ? json_decode((string)$draft->content, true) ?: [] : [];
        $items = [];
        foreach ($rows ? self::criteria($exam) : [] as $id => $criterion) {
            $row = $rows[$id] ?? null;
            if (!$row) {
                continue;
            }
            $level = array_column($criterion['levels'] ?? [], 'text', 'id')[$row['level']] ?? '';
            $items[] = ['id' => $id, 'name' => $criterion['name'], 'has' => $row['points'] !== null, 'leveltext' => $level,
                'points' => $row['points'] === null ? '' : get_string('review:result', exam::COMPONENT, [
                    'points' => view::points((float)$row['points']), 'max' => view::points(self::highest($criterion))]),
                // Marking guides take numbers with a point in every language.
                'value' => $row['level'] ? '' : (string)$row['points'], 'level' => $row['level'],
                'quote' => $row['quote'], 'reason' => $row['reason'], 'doubtful' => $row['doubtful']];
        }
        return ['checkurl' => $obstacle === '' ? view::url($exam, 'check', ['booklet' => $booklet])->out(false) : null,
            'problem' => $obstacle, 'outdated' => $outdated, 'waiting' => $state === self::WAITING,
            'failed' => $state === self::FAILED, 'none' => !$draft && $obstacle === '',
            'hidden' => $hidden && $state === self::DONE,
            'compareurl' => view::url($exam, 'compare')->out(false), 'items' => $items, 'hasitems' => (bool)$items,
            'model' => $items ? $draft->model : '',
            'text' => $items ? $draft->answer : '', 'warning' => self::warning($exam)];
    }
}
