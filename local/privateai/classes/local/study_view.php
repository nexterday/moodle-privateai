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

/**
 * Shows what a study tool made.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class study_view {
    /**
     * Render a result. Texts of the model are cleaned or escaped here.
     *
     * @param array $result Result of a study tool.
     * @param \context $context Where it is shown.
     * @return string HTML.
     */
    public static function render(array $result, \context $context): string {
        global $PAGE;
        $tool = $result['tool'];
        if ($tool === 'map') {
            $html = concept_map::render($result['items']);
        } else {
            $html = $result['text'] !== '' ? answer_html::render($result['text'], $context) : '';
        }
        $items = array_values($result['items']);
        return $PAGE->get_renderer('core')->render_from_template('local_privateai/study_result', [
            'uniqid' => \html_writer::random_id('lpaistudy'),
            'html' => $html,
            'flashcards' => $tool === 'flashcards' ? array_map(fn(array $item, int $i): array => [
                'n' => $i + 1,
                'front' => (string)$item['front'],
                'back' => (string)$item['back'],
            ], $items, array_keys($items)) : [],
            'practice' => $tool === 'practice' ? array_map(
                fn(array $item, int $i): array => self::question($item, $i),
                $items,
                array_keys($items)
            ) : [],
            'sources' => array_map(fn(array $source): array => [
                'index' => (int)$source['index'],
                'label' => format_string((string)$source['label'], true, ['context' => $context, 'escape' => false]),
                'url' => clean_param((string)$source['url'], PARAM_URL),
            ], array_values($result['sources'])),
        ]);
    }

    /**
     * Practice question for the template.
     *
     * @param array $item Question.
     * @param int $i Position, from 0.
     * @return array
     */
    private static function question(array $item, int $i): array {
        $options = [];
        foreach (array_values((array)$item['options']) as $index => $text) {
            $options[] = ['text' => (string)$text, 'index' => $index, 'correct' => $index === (int)$item['correct']];
        }
        return ['n' => $i + 1, 'question' => (string)$item['question'], 'explanation' => (string)($item['explanation'] ?? ''),
            'options' => $options];
    }
}
