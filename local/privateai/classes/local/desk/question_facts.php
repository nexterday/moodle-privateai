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

namespace local_privateai\local\desk;

/**
 * What Moodle knows for sure about a question, found by code before the model reads it.
 *
 * Small models often answer from the course material although a setting of Moodle holds the answer, and the material can be old. So
 * the settings of an activity the question names are added to the material, as a source with a number.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class question_facts {
    /** @var string Source type of settings. They are no passage of the index, so the source opens the activity. */
    public const TYPE = 'settings';

    /** @var int Most activities. */
    private const MOST = 2;

    /** @var string Words that ask how something comes about, in five languages. */
    private const HOW = '/\b(why|how|explain|warum|wieso|weshalb|wie|erkl[äa]r\w*|pourquoi|comment|expliqu\w*|por qu[ée]|c[óo]mo|'
        . 'explica\w*|perch[ée]|come|spiega\w*)\b/iu';

    /** @var string Names of a course total. */
    private const TOTAL = '/\b(course total|my total|total grade|total mark|course grade|final grade|overall grade|gesamtnote|'
        . 'gesamtpunktzahl|endnote|kursnote|note finale|note totale|moyenne g[ée]n[ée]rale|(nota|calificaci[óo]n) (final|total)|'
        . 'voto (finale|totale))\b/iu';

    /** @var string A grade together with a word for calculating, in any order. */
    private const CALCULATED = '/^(?=.*\b(grade|mark|(meine|die|ma|la) note|(mi|la|mia) nota|calificaci[óo]n|voto)\b)'
        . '(?=.*\b(calculat\w*|made up|come about|berechne\w*|zusammen\w*|zustande|calcul\w*|compos\w*))/isu';

    /** @var string Words of a question about a grade that is still open. */
    private const STILL_NEEDED = '/\b(need|reach|brauch\w*|erreich\w*|faut|besoin|atteindre|necesit\w*|serv\w*)\b/iu';

    /**
     * Whether a question asks how a course total comes about.
     *
     * @param string $question Question.
     * @return bool
     */
    public static function asks_about_total(string $question): bool {
        return preg_match(self::HOW, $question) && !preg_match(self::STILL_NEEDED, $question)
            && (preg_match(self::TOTAL, $question) || preg_match(self::CALCULATED, $question));
    }

    /**
     * Settings of the activities a question names, in the form of course material.
     *
     * @param string $question Question.
     * @param int $userid User who asks.
     * @param int[] $courseids Courses.
     * @return \stdClass[] Fields as in the index: sourcelabel, url, sourcetype, sourceid, courseid and chunktext.
     */
    public static function find(string $question, int $userid, array $courseids): array {
        $facts = [];
        foreach (array_slice(places::activities($question, $userid, $courseids, true), 0, self::MOST) as $cm) {
            $rows = requirements::of($cm, $userid, true);
            $state = deadlines::state($cm, $userid);
            if ($state !== deadlines::UNKNOWN) {
                $rows[get_string('desk:mystate', 'local_privateai')] = get_string('desk:state_' . $state, 'local_privateai');
            }
            if (!$rows) {
                continue;
            }
            $lines = [];
            foreach ($rows as $label => $value) {
                $lines[] = $label . ': ' . $value;
            }
            $facts[] = (object)['sourcelabel' =>
                get_string('desk:settings', 'local_privateai', $cm->get_formatted_name(['escape' => false])),
                'url' => $cm->url->out(false), 'sourcetype' => self::TYPE, 'sourceid' => (int)$cm->id,
                'courseid' => (int)$cm->course, 'chunktext' => implode("\n", $lines)];
        }
        return $facts;
    }
}
