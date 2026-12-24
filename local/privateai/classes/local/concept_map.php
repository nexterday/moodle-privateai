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

namespace local_privateai\local;

use local_privateai\api;

/**
 * Concept maps: ideas joined by short labels.
 *
 * A map is a list of links with the keys from, label and to. It is drawn on the server as a picture that adapts to the theme,
 * with the same links as text below it, so it can be read without seeing it and no diagram library is needed. Teachers can keep
 * a map in any text as a code, which filter_privateai draws:
 *
 *   [privateai mode="map" map="Sun > warms > Water; Water > becomes > Vapour"]
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class concept_map {
    /** @var string Task of the engine that finds the links. */
    public const TASK = 'draw_map';

    /** @var int Links in a map. More cannot be read. */
    public const MAX_LINKS = 18;

    /** @var int Characters of an idea. */
    private const MAX_IDEA = 60;

    /** @var int Characters of a label. */
    private const MAX_LABEL = 28;

    /** @var int Width of a box. */
    private const WIDTH = 150;

    /** @var int Height of a box. */
    private const HEIGHT = 56;

    /** @var int Space between columns, wide enough for a label. */
    private const GAP = 170;

    /** @var int Space between boxes above each other. */
    private const SPACE = 18;

    /** @var int Margin of the picture. */
    private const MARGIN = 8;

    /** @var int Letters in a line of a box. */
    private const LINE = 20;

    /**
     * Have the Private AI Engine find the links of a text.
     *
     * @param array $input Keys: material (text, or numbered passages), and optional language (code), level and focus.
     * @param array $options Options for the API: component, userid, context.
     * @return array[] Links.
     * @throws \moodle_exception When no engine is connected, or the answer holds no usable link.
     */
    public static function create(array $input, array $options): array {
        try {
            $links = self::clean(api::run_task(self::TASK, $input, $options)['links'] ?? null);
        } catch (\moodle_exception $e) {
            $links = $e->errorcode === 'error:structured' ? [] : throw $e;
        }
        return $links ?: throw new \moodle_exception('map:failed', 'local_privateai');
    }

    /**
     * Usable links out of anything.
     *
     * @param mixed $links Links from a model or a code.
     * @return array[] Links. Two ideas are joined only once.
     */
    public static function clean(mixed $links): array {
        $clean = [];
        $names = [];
        foreach (is_array($links) ? $links : [] as $link) {
            if (!is_array($link)) {
                continue;
            }
            $from = self::words($link['from'] ?? '', self::MAX_IDEA);
            $to = self::words($link['to'] ?? '', self::MAX_IDEA);
            $keys = ['i' . \core_text::strtolower($from), 'i' . \core_text::strtolower($to)];
            if ($from === '' || $to === '' || $keys[0] === $keys[1]) {
                continue;
            }
            // An idea keeps the spelling it had first.
            $names += [$keys[0] => $from, $keys[1] => $to];
            [$from, $to] = [$names[$keys[0]], $names[$keys[1]]];
            sort($keys);
            $clean[implode("\n", $keys)] ??= ['from' => $from, 'label' => self::words($link['label'] ?? '', self::MAX_LABEL),
                'to' => $to];
        }
        return array_slice(array_values($clean), 0, self::MAX_LINKS);
    }

    /**
     * Plain words without the signs that have a meaning in a code.
     *
     * @param mixed $text Text.
     * @param int $length Most characters.
     * @return string
     */
    private static function words(mixed $text, int $length): string {
        $text = is_scalar($text) ? (string)$text : '';
        $text = preg_replace('/[\[\]<>;"\x{201C}-\x{201E}\s]+/u', ' ', $text) ?? '';
        return trim(\core_text::substr(trim($text), 0, $length));
    }

    /**
     * The code of a map, for any text.
     *
     * @param array[] $links Links.
     * @return string
     */
    public static function to_code(array $links): string {
        return '[privateai mode="map" map="' . implode('; ', array_map(
            static fn(array $link): string => $link['from'] . ' > ' . $link['label'] . ' > ' . $link['to'],
            self::clean($links)
        )) . '"]';
    }

    /**
     * Read the links of a code. The label can be left out: "Sun > Water".
     *
     * @param string $code Value of the attribute "map".
     * @return array[] Links.
     */
    public static function from_code(string $code): array {
        $links = [];
        foreach (explode(';', $code) as $part) {
            $ideas = array_map('trim', explode('>', $part));
            if (count($ideas) >= 2) {
                $links[] = ['from' => $ideas[0], 'label' => isset($ideas[2]) ? $ideas[1] : '', 'to' => $ideas[2] ?? $ideas[1]];
            }
        }
        return self::clean($links);
    }

    /**
     * Draw a map.
     *
     * @param array[] $links Links, at least one.
     * @param string $title Name of the map, empty for a general one.
     * @return string HTML. The page needs local_privateai/concept_map to make the ideas clickable.
     */
    public static function render(array $links, string $title = ''): string {
        global $OUTPUT;
        return $OUTPUT->render_from_template('local_privateai/concept_map', self::export($links, $title));
    }

    /**
     * Places of all boxes and lines.
     *
     * @param array[] $links Clean links, at least one.
     * @param string $title Name of the map.
     * @return array Context of the template.
     */
    public static function export(array $links, string $title = ''): array {
        $ideas = array_values(array_unique(array_merge(...array_map(
            static fn(array $link): array => [$link['from'], $link['to']],
            $links
        ))));
        $index = array_flip($ideas);
        $columns = self::columns($links, $index);
        $full = max(array_map('count', $columns)) * (self::HEIGHT + self::SPACE) - self::SPACE;
        $boxes = [];
        foreach ($columns as $column => $members) {
            $top = self::MARGIN + intdiv($full - count($members) * (self::HEIGHT + self::SPACE) + self::SPACE, 2);
            foreach ($members as $row => $id) {
                $boxes[$id] = ['x' => self::MARGIN + $column * (self::WIDTH + self::GAP),
                    'y' => $top + $row * (self::HEIGHT + self::SPACE), 'column' => $column];
            }
        }
        $lines = [];
        foreach ($links as $link) {
            $from = $index[$link['from']];
            $to = $index[$link['to']];
            $lines[] = self::line($boxes[$from], $boxes[$to]) + ['fromid' => $from, 'toid' => $to] + $link;
        }
        ksort($boxes);
        return [
            'uniqid' => \html_writer::random_id('lpaimap'),
            'title' => $title !== '' ? $title : get_string('map:title', 'local_privateai'),
            // Ideas of one column are joined by a bow at their right side, which needs room after the last column.
            'width' => 2 * self::MARGIN + count($columns) * (self::WIDTH + self::GAP) - self::GAP
                + (array_filter($lines, static fn(array $line): bool => $line['bow']) ? 100 : 0),
            'height' => 2 * self::MARGIN + $full,
            'boxwidth' => self::WIDTH,
            'boxheight' => self::HEIGHT,
            'ideas' => array_map(static fn(int $id, array $box): array => [
                'id' => $id,
                'name' => $ideas[$id],
                'x' => $box['x'],
                'y' => $box['y'],
                'central' => $id === $columns[0][0],
                'lines' => self::lines($ideas[$id], $box),
            ], array_keys($boxes), $boxes),
            'links' => $lines,
        ];
    }

    /**
     * Sort the ideas into columns: the one with most links first, then those joined to it, and so on.
     *
     * @param array[] $links Links.
     * @param int[] $index Number of every idea by its name.
     * @return array[] Ideas by column.
     */
    private static function columns(array $links, array $index): array {
        $neighbours = array_fill(0, count($index), []);
        foreach ($links as $link) {
            $neighbours[$index[$link['from']]][] = $index[$link['to']];
            $neighbours[$index[$link['to']]][] = $index[$link['from']];
        }
        $order = array_keys($neighbours);
        usort($order, static fn(int $a, int $b): int => [count($neighbours[$b]), $a] <=> [count($neighbours[$a]), $b]);
        $columns = [];
        $placed = [];
        foreach ($order as $start) {
            // Ideas without any connection to the central one begin in the first column again.
            $queue = isset($placed[$start]) ? [] : [[$start, 0]];
            $placed[$start] = true;
            while ($queue) {
                [$id, $column] = array_shift($queue);
                $columns[$column][] = $id;
                foreach ($neighbours[$id] as $next) {
                    if (!isset($placed[$next])) {
                        $placed[$next] = true;
                        $queue[] = [$next, $column + 1];
                    }
                }
            }
        }
        return $columns;
    }

    /**
     * The line between two boxes, with the place of its label.
     *
     * @param array $from Box.
     * @param array $to Box.
     * @return array Keys path, labelx, labely and bow (whether both are in one column).
     */
    private static function line(array $from, array $to): array {
        $y1 = $from['y'] + intdiv(self::HEIGHT, 2);
        $y2 = $to['y'] + intdiv(self::HEIGHT, 2);
        $labely = intdiv($y1 + $y2, 2) - 4;
        if ($from['column'] === $to['column']) {
            $x = $from['x'] + self::WIDTH;
            $bend = $x + 60;
            return ['path' => "M$x $y1 C$bend $y1 $bend $y2 " . ($x + 3) . " $y2", 'labelx' => $x + 50, 'labely' => $labely,
                'bow' => true];
        }
        $right = $from['column'] < $to['column'];
        $x1 = $from['x'] + ($right ? self::WIDTH : 0);
        // The arrow ends just before the box.
        $x2 = $to['x'] + ($right ? -3 : self::WIDTH + 3);
        $half = intdiv($x1 + $x2, 2);
        return ['path' => "M$x1 $y1 C$half $y1 $half $y2 $x2 $y2", 'labelx' => $half, 'labely' => $labely, 'bow' => false];
    }

    /**
     * Break the name of an idea into lines that fit into its box.
     *
     * @param string $name Name.
     * @param array $box Place of the box.
     * @return array[] List of text, x and y.
     */
    private static function lines(string $name, array $box): array {
        $lines = [''];
        foreach (explode(' ', $name) as $word) {
            $last = array_key_last($lines);
            if ($lines[$last] !== '' && \core_text::strlen($lines[$last] . ' ' . $word) > self::LINE) {
                $lines[] = $word;
            } else {
                $lines[$last] = trim($lines[$last] . ' ' . $word);
            }
        }
        if (count($lines) > 3) {
            $lines = [$lines[0], $lines[1], $lines[2] . '…'];
        }
        $first = $box['y'] + intdiv(self::HEIGHT, 2) - (count($lines) - 1) * 8 + 5;
        return array_map(static fn(string $text, int $i): array => [
            'text' => \core_text::strlen($text) > self::LINE + 1 ? \core_text::substr($text, 0, self::LINE) . '…' : $text,
            'x' => $box['x'] + intdiv(self::WIDTH, 2),
            'y' => $first + $i * 16,
        ], $lines, array_keys($lines));
    }
}
