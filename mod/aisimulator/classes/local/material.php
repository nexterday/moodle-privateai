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

namespace mod_aisimulator\local;

use local_privateai\api;

/**
 * Passages of the course that fit what is talked about. Only what the learner may read is found.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class material {
    /** @var int Passages for one request. */
    private const LIMIT = 4;

    /** @var int Characters of one passage. */
    private const MAX_PASSAGE = 1500;

    /** @var int Characters of the question to the search. */
    private const MAX_QUERY = 1000;

    /**
     * Passages for a text.
     *
     * @param simulation $simulation Simulation.
     * @param int $userid Learner.
     * @param string $text What is talked about.
     * @return array[] List of label, url and text, starting at 1. Empty when the simulation does not use the course.
     */
    public static function find(simulation $simulation, int $userid, string $text): array {
        $query = text::clean($text, self::MAX_QUERY);
        if (!$simulation->record->usecourse || $query === '') {
            return [];
        }
        $found = api::search($query, ['userid' => $userid, 'courseid' => (int)$simulation->cm->course, 'limit' => self::LIMIT,
            'component' => gate::COMPONENT]);
        $passages = [];
        foreach ($found as $chunk) {
            $passages[count($passages) + 1] = ['label' => $chunk['label'], 'url' => $chunk['url'],
                'text' => text::clean($chunk['text'], self::MAX_PASSAGE)];
        }
        return $passages;
    }

    /**
     * Passages for the engine. Those of the same page get the same number as their source.
     *
     * @param array[] $passages Passages from find().
     * @return array[]
     */
    public static function export(array $passages): array {
        $pages = [];
        return array_map(static function (array $passage) use (&$pages): array {
            $source = $pages[$passage['url'] . '|' . $passage['label']] ??= count($pages) + 1;
            return ['label' => $passage['label'], 'text' => $passage['text'], 'source' => $source];
        }, array_values($passages));
    }
}
