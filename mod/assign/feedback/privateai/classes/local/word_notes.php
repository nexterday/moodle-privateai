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

namespace assignfeedback_privateai\local;

use local_privateai\api;

/**
 * Turns the short notes of a grader into sentences for the learner.
 *
 * The grader has judged the work already. So the model gets the notes and never the work, for which it would invent praise and
 * faults of its own. Nothing is stored: the sentences go to the browser of the grader, who checks them.
 *
 * @package    assignfeedback_privateai
 * @copyright  2027 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class word_notes {
    /** @var string Task of the engine. */
    public const TASK = 'word_notes';

    /** @var int Most characters of the notes. The engine refuses more. */
    public const MOST = 4000;

    /**
     * Put notes into sentences.
     *
     * @param \assign $assign Assignment.
     * @param criterion $criterion What the notes are about.
     * @param string $notes Notes as typed.
     * @param int $graderid Who wrote them.
     * @return array Keys sentences (note, text and check, which is true when the sentence may not say the same) and missing (notes
     *               without a sentence).
     */
    public static function write(\assign $assign, criterion $criterion, string $notes, int $graderid): array {
        $notes = trim(fix_utf8($notes));
        if ($notes === '') {
            throw new \moodle_exception('error:nonotes', gate::COMPONENT);
        }
        if (\core_text::strlen($notes) > self::MOST) {
            throw new \moodle_exception('error:longnotes', gate::COMPONENT, '', self::MOST);
        }
        $answer = api::run_task(self::TASK, [
            'notes' => $notes,
            'title' => \core_text::substr($assign->get_instance()->name, 0, 250),
            'criterion' => $criterion->id ? \core_text::substr($criterion->title, 0, 250) : '',
            // Small models slip into English when nobody names the language.
            'language' => strtok($assign->get_course()->lang ?: current_language(), '_'),
        ], [
            'component' => gate::COMPONENT,
            'userid' => $graderid,
            'context' => $assign->get_context(),
        ]);
        $sentences = [];
        foreach (is_array($answer['sentences'] ?? null) ? $answer['sentences'] : [] as $sentence) {
            $text = self::text($sentence['text'] ?? null);
            if ($text !== '') {
                // Without a clear answer of the engine the grader is asked to look.
                $sentences[] = ['note' => self::text($sentence['note'] ?? null), 'text' => $text,
                    'check' => ($sentence['check'] ?? true) !== false];
            }
        }
        if (!$sentences) {
            throw new \moodle_exception('error:noanswer', gate::COMPONENT);
        }
        $missing = is_array($answer['missing'] ?? null) ? $answer['missing'] : [];
        return ['sentences' => $sentences, 'missing' => array_values(array_filter(array_map(self::text(...), $missing)))];
    }

    /**
     * A text of the engine.
     *
     * @param mixed $text What came back.
     * @return string Plain text, empty when it was no text.
     */
    private static function text(mixed $text): string {
        return is_string($text) ? \core_text::substr(trim($text), 0, self::MOST) : '';
    }
}
