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

namespace qbank_privateai\local\kind;

use qbank_privateai\local\text;

/**
 * An open question. Graders get a list of what a good answer contains.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class essay extends base {
    #[\Override]
    public function read(array $raw): ?array {
        $question = self::read_texts($raw) + ['points' => text::clean_list($raw['points'] ?? null)];
        return $question['question'] !== '' && $question['points'] ? $question : null;
    }

    #[\Override]
    public function answers(array $question): array {
        return array_map(
            static fn(string $point): array => ['text' => $point, 'correct' => true, 'explanation' => ''],
            $question['points']
        );
    }

    #[\Override]
    public function form(array $question): array {
        $points = array_map(static fn(string $point): string => '<li>' . s($point) . '</li>', $question['points']);
        return [
            'penalty' => 0,
            'responseformat' => 'editor',
            'responserequired' => 1,
            'responsefieldlines' => 10,
            'attachments' => 0,
            'attachmentsrequired' => 0,
            'maxbytes' => 0,
            'filetypeslist' => '',
            'graderinfo' => ['text' => '<ul>' . implode('', $points) . '</ul>', 'format' => FORMAT_HTML],
            'responsetemplate' => ['text' => '', 'format' => FORMAT_HTML],
        ];
    }
}
