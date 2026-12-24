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

namespace local_paperexams\local;

use local_privateai\api;
use local_privateai\policy_exception;

/**
 * Has pages read by the vision model, led by the engine.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reader {
    /** @var string Task that reads a page. */
    public const TASK = 'read_page';

    /** @var string Task that sorts the pages. */
    private const SORT = 'sort_pages';

    /** @var int Tries before a page is given up. */
    private const TRIES = 2;

    /**
     * Why pages cannot be read right now. Everything else works without it.
     *
     * @param exam $exam Exam.
     * @return array Keys message (empty when they can be read) and url (page where the user can change that, or null).
     */
    public static function obstacle(exam $exam): array {
        if (!api::is_enabled_for($exam->context, 'teachertools') || !api::is_client_enabled(exam::COMPONENT)) {
            return ['message' => get_string('off', exam::COMPONENT), 'url' => null];
        }
        $engine = api::get_engine_state(self::TASK);
        if (!$engine['ready']) {
            return ['message' => $engine['message'], 'url' => $engine['url']];
        }
        if (api::get_capabilities(exam::COMPONENT)['models']['vision'] === '') {
            return ['message' => get_string('novision', exam::COMPONENT), 'url' => null];
        }
        return ['message' => '', 'url' => null];
    }

    /**
     * Whether exams would leave the servers of the institution.
     *
     * @return bool
     */
    public static function sends_outside(): bool {
        return !api::get_capabilities(exam::COMPONENT)['local'];
    }

    /**
     * Have pages read that were not read before, or could not be read.
     *
     * @param exam $exam Exam.
     * @param int $userid Who asks for it.
     */
    public static function start(exam $exam, int $userid): void {
        global $DB;
        $DB->execute(
            'UPDATE {' . pages::TABLE . '} SET state = ?, attempts = 0 WHERE cmid = ? AND state IN (?, ?)',
            [pages::WAITING, $exam->cm->id, pages::UNREAD, pages::FAILED]
        );
        \local_paperexams\task\read_pages::queue((int)$exam->cm->id, $userid, self::sends_outside());
    }

    /**
     * Read waiting pages until the time is up.
     *
     * @param exam $exam Exam.
     * @param int $userid Who asked for it.
     * @param int $until When to stop.
     * @return bool Whether all pages are done.
     */
    public static function work(exam $exam, int $userid, int $until): bool {
        global $DB;
        while (
            $page = $DB->get_records(pages::TABLE, ['cmid' => $exam->cm->id, 'state' => pages::WAITING], 'attempts, id', '*', 0, 1)
        ) {
            if (time() >= $until) {
                return false;
            }
            self::read($exam, reset($page), $userid);
        }
        self::sort($exam, $userid);
        return true;
    }

    /**
     * Read a page.
     *
     * @param exam $exam Exam.
     * @param \stdClass $page Page.
     * @param int $userid Who asked for it.
     */
    private static function read(exam $exam, \stdClass $page, int $userid): void {
        global $DB;
        $values = ['id' => $page->id, 'attempts' => $page->attempts + 1];
        try {
            $file = pages::file($exam, (int)$page->id);
            if (!$file) {
                throw new \moodle_exception('filenotfound', 'error');
            }
            $found = api::run_task(self::TASK, [], ['component' => exam::COMPONENT, 'userid' => $userid,
                'context' => $exam->context, 'images' => [$file]]);
            $values += ['state' => pages::READ, 'content' => json_encode(self::clean($found), JSON_UNESCAPED_UNICODE)];
            $booklet = $found['sheet']['booklet'] ?? 0;
            $number = $found['sheet']['page'] ?? 0;
            // What a person said counts more than what a model read.
            if ((int)$page->placed !== pages::PERSON && self::is_place($exam, $booklet, $number)) {
                $values += ['booklet' => $booklet, 'page' => $number, 'placed' => pages::CODE];
                suggestions::forget($exam, [(int)$page->booklet, $booklet]);
            }
        } catch (policy_exception $e) {
            throw $e;
        } catch (\Throwable $e) {
            mtrace('local_paperexams: page ' . $page->id . ' failed: ' . \local_privateai\server_exception::detail_of($e));
            if ($values['attempts'] >= self::TRIES) {
                $values['state'] = pages::FAILED;
            }
        }
        $DB->update_record(pages::TABLE, (object)$values);
    }

    /**
     * Whether there is such a page.
     *
     * @param exam $exam Exam.
     * @param mixed $booklet Number from the engine.
     * @param mixed $page Page from the engine.
     * @return bool
     */
    private static function is_place(exam $exam, mixed $booklet, mixed $page): bool {
        global $DB;
        return is_int($booklet) && is_int($page) && $page >= 1 && $page <= (int)$exam->record->length
            && $DB->record_exists(booklets::TABLE, ['cmid' => $exam->cm->id, 'number' => $booklet]);
    }

    /**
     * Suggest a place for pages without a readable code.
     *
     * @param exam $exam Exam.
     * @param int $userid Who asked for it.
     */
    private static function sort(exam $exam, int $userid): void {
        global $DB;
        $rows = array_values($DB->get_records(
            pages::TABLE,
            ['cmid' => $exam->cm->id],
            'stackid, position',
            'id, booklet, page, placed'
        ));
        $loose = array_filter($rows, static fn(\stdClass $row): bool => (int)$row->placed < pages::CODE);
        if (!$loose) {
            return;
        }
        try {
            $found = api::run_task(self::SORT, [
                'length' => (int)$exam->record->length,
                'booklets' => array_map('intval', $DB->get_fieldset_select(booklets::TABLE, 'number', 'cmid = ?', [$exam->cm->id])),
                'pages' => array_map(static fn(\stdClass $row): ?array => (int)$row->placed >= pages::CODE
                    ? ['booklet' => (int)$row->booklet, 'page' => (int)$row->page] : null, $rows),
            ], ['component' => exam::COMPONENT, 'userid' => $userid, 'context' => $exam->context]);
        } catch (\Throwable $e) {
            // A person can do it as well.
            mtrace('local_paperexams: no suggestions: ' . \local_privateai\server_exception::detail_of($e));
            return;
        }
        foreach ($loose as $i => $row) {
            $place = is_array($found['pages'][$i] ?? null) ? $found['pages'][$i] : [];
            $guess = ($place['state'] ?? '') === 'guess' && self::is_place($exam, $place['booklet'] ?? 0, $place['page'] ?? 0);
            $DB->update_record(pages::TABLE, (object)['id' => $row->id, 'booklet' => $guess ? $place['booklet'] : 0,
                'page' => $guess ? $place['page'] : 0, 'placed' => $guess ? pages::GUESS : pages::NOWHERE]);
        }
    }

    /**
     * Keep only what the page of a teacher shows.
     *
     * @param array $found Answer of the engine.
     * @return array Lines with text, crossed and doubtful.
     */
    private static function clean(array $found): array {
        $lines = [];
        foreach (is_array($found['lines'] ?? null) ? $found['lines'] : [] as $line) {
            if (is_array($line) && is_string($line['text'] ?? null)) {
                $marks = array_filter(is_array($line['doubtful'] ?? null) ? $line['doubtful'] : [], static fn(mixed $mark): bool
                    => is_array($mark) && is_int($mark[0] ?? null) && is_int($mark[1] ?? null) && $mark[0] < $mark[1]);
                $lines[] = ['text' => \core_text::substr($line['text'], 0, 1000), 'crossed' => !empty($line['crossed']),
                    'doubtful' => array_values($marks)];
            }
        }
        $second = is_string($found['second'] ?? null) ? trim($found['second']) : '';
        if (!$lines && $second !== '') {
            // Only one of two readings found something, so all of it is doubtful.
            foreach (array_slice(explode("\n", $second), 0, 200) as $text) {
                $text = \core_text::substr(trim($text), 0, 1000);
                $lines[] = ['text' => $text, 'crossed' => false, 'doubtful' => [[0, \core_text::strlen($text)]]];
            }
        }
        return $lines;
    }
}
