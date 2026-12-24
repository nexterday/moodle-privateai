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

namespace assignfeedback_privateai\output;

use assignfeedback_privateai\local\criterion;
use assignfeedback_privateai\local\drafts;
use assignfeedback_privateai\local\gate;

/**
 * One criterion with its draft, for the template assignfeedback_privateai/card and for the web service.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class card {
    /**
     * Data of a card.
     *
     * @param criterion $criterion Criterion.
     * @param \stdClass|null $draft Draft, null when there is none.
     * @param \stdClass $submission Submission.
     * @return array
     */
    public static function export(criterion $criterion, ?\stdClass $draft, \stdClass $submission): array {
        $level = $criterion->levels[$draft->suggestedlevel ?? 0] ?? null;
        $points = isset($draft->suggestedscore) ? format_float($draft->suggestedscore, 2, true, true) : '';
        return [
            'criterionid' => $criterion->id,
            'title' => $criterion->title,
            'hasdraft' => $draft !== null,
            'draftid' => $draft->id ?? 0,
            'text' => $draft->draft ?? '',
            'evidence' => $draft->evidence ?? '',
            'suggestion' => self::suggestion($criterion, $level, $points),
            'level' => $level ? $draft->suggestedlevel : 0,
            // Marking guides take numbers with a point in every language.
            'points' => isset($draft->suggestedscore) ? (string)(float)$draft->suggestedscore : '',
            'approved' => $draft && $draft->status === drafts::APPROVED,
            'outdated' => $draft && drafts::is_outdated($draft, $submission),
            'incomplete' => !empty($draft->incomplete),
        ];
    }

    /**
     * The suggested level or points in words.
     *
     * @param criterion $criterion Criterion.
     * @param array|null $level Level.
     * @param string $points Points.
     * @return string
     */
    private static function suggestion(criterion $criterion, ?array $level, string $points): string {
        if ($level) {
            return get_string('suggestion:level', gate::COMPONENT, (object)['text' => $level['text'],
                'points' => format_float($level['score'], 2, true, true)]);
        }
        return $points === '' ? '' : get_string('suggestion:points', gate::COMPONENT, (object)['points' => $points,
            'max' => format_float($criterion->maxscore, 2, true, true)]);
    }
}
