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

/**
 * What a simulation is assessed by. Each criterion has a title, a description of a good performance, and points.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class criteria {
    /** @var int Most criteria. Each costs one request to the model. */
    public const MAX = 8;

    /** @var int Most points of one criterion. */
    public const MAX_POINTS = 100;

    /** @var int Characters of a title. */
    public const MAX_TITLE = 150;

    /** @var int Characters of a description. */
    public const MAX_DESCRIPTION = 1000;

    /**
     * Usable criteria. Those without a title are left out.
     *
     * @param array $list Criteria with the keys title, description and points.
     * @return array[]
     */
    public static function clean(array $list): array {
        $criteria = [];
        foreach ($list as $item) {
            $item = (array)$item;
            $title = text::clean($item['title'] ?? '', self::MAX_TITLE);
            if ($title !== '') {
                $criteria[] = ['title' => $title,
                    'description' => text::clean($item['description'] ?? '', self::MAX_DESCRIPTION),
                    'points' => min(self::MAX_POINTS, max(1, (int)($item['points'] ?? 10)))];
            }
        }
        return array_slice($criteria, 0, self::MAX);
    }

    /**
     * Criteria from the fields of the settings form.
     *
     * @param array $titles Titles.
     * @param array $descriptions Descriptions.
     * @param array $points Points.
     * @return array[]
     */
    public static function from_fields(array $titles, array $descriptions, array $points): array {
        return self::clean(array_map(static fn(mixed $title, mixed $description, mixed $most): array =>
            ['title' => $title, 'description' => $description, 'points' => $most], $titles, $descriptions, $points));
    }

    /**
     * Criteria from lines such as "Reasoning | Gives reasons for every claim | 10".
     *
     * @param string $lines Lines.
     * @return array[]
     */
    public static function from_lines(string $lines): array {
        return self::clean(array_map(static function (string $line): array {
            $parts = array_map('trim', explode('|', $line));
            return ['title' => $parts[0], 'description' => $parts[1] ?? '', 'points' => (int)($parts[2] ?? 10)];
        }, explode("\n", $lines)));
    }
}
