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

namespace local_privateai_mobile\local;

/**
 * Cards and questions that wait until the app collects them.
 *
 * @package    local_privateai_mobile
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class items {
    /**
     * Keep the items of a result.
     *
     * @param int $userid Owner.
     * @param string $requestid Id chosen by the app.
     * @param array[] $items Items of a study tool.
     */
    public static function keep(int $userid, string $requestid, array $items): void {
        $plain = array_map(static fn(array $item): array => [
            'front' => (string)($item['front'] ?? ''),
            'back' => (string)($item['back'] ?? ''),
            'question' => (string)($item['question'] ?? ''),
            'options' => array_map('strval', array_values((array)($item['options'] ?? []))),
            'correct' => (int)($item['correct'] ?? 0),
            'explanation' => (string)($item['explanation'] ?? ''),
        ], array_values($items));
        \cache::make('local_privateai_mobile', 'items')->set($userid . '_' . $requestid, $plain);
    }

    /**
     * Items of a result. They stay for a few minutes, because a phone can lose the answer on its way.
     *
     * @param int $userid Owner.
     * @param string $requestid Id.
     * @return array[]
     */
    public static function get(int $userid, string $requestid): array {
        $items = \cache::make('local_privateai_mobile', 'items')->get($userid . '_' . $requestid);
        return is_array($items) ? $items : [];
    }
}
