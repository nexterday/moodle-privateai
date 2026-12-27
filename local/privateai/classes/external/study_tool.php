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

namespace local_privateai\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_privateai\local\concept_map;

/**
 * Study tools (local_privateai_study_tool).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class study_tool extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'tool' => new external_value(PARAM_ALPHA, 'summary, explain, flashcards, practice or map'),
            'courseid' => new external_value(PARAM_INT, 'Course'),
            'cmid' => new external_value(PARAM_INT, 'Activity, 0 for the whole course', VALUE_DEFAULT, 0),
            'topic' => new external_value(PARAM_TEXT, 'Optional focus', VALUE_DEFAULT, ''),
            'count' => new external_value(PARAM_INT, 'Number of cards or questions', VALUE_DEFAULT, 5),
        ]);
    }

    /**
     * Run a study tool.
     *
     * @param string $tool Tool.
     * @param int $courseid Course.
     * @param int $cmid Activity.
     * @param string $topic Topic.
     * @param int $count Count.
     * @return array
     */
    public static function execute(string $tool, int $courseid, int $cmid = 0, string $topic = '', int $count = 5): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('tool', 'courseid', 'cmid', 'topic', 'count'));
        $context = ask::scope_context((int)$params['courseid'], (int)$params['cmid']);
        self::validate_context($context);
        require_capability('local/privateai:use', $context);
        // The answer can take long. Other pages of the user do not have to wait for it.
        \core\session\manager::write_close();
        $result = \local_privateai\study_tools::run(
            $params['tool'],
            (int)$USER->id,
            (int)$params['courseid'],
            (int)$params['cmid'],
            $params['topic'],
            (int)$params['count']
        );
        $ismap = $result['tool'] === 'map';
        $items = [];
        foreach ($ismap ? [] : $result['items'] as $item) {
            $items[] = [
                'front' => (string)($item['front'] ?? ''),
                'back' => (string)($item['back'] ?? ''),
                'question' => (string)($item['question'] ?? ''),
                'options' => array_map('strval', (array)($item['options'] ?? [])),
                'correct' => (int)($item['correct'] ?? 0),
                'explanation' => (string)($item['explanation'] ?? ''),
            ];
        }
        $html = $result['text'] !== '' ? \local_privateai\local\answer_html::render($result['text'], $context) : '';
        return [
            'tool' => $result['tool'],
            'html' => $ismap ? concept_map::render($result['items']) : $html,
            'items' => $items,
            'sources' => array_map(fn($s) => ['index' => (int)$s['index'],
                'label' => \local_privateai\helper::source_label($s['label']),
                'url' => clean_param($s['url'], PARAM_URL)], $result['sources']),
        ];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'tool' => new external_value(PARAM_ALPHA, 'Tool'),
            'html' => new external_value(PARAM_RAW, 'Summary as cleaned HTML, or the drawn concept map'),
            'items' => new external_multiple_structure(new external_single_structure([
                'front' => new external_value(PARAM_RAW, 'Flashcard front, plain text'),
                'back' => new external_value(PARAM_RAW, 'Flashcard back, plain text'),
                'question' => new external_value(PARAM_RAW, 'Practice question, plain text'),
                'options' => new external_multiple_structure(new external_value(PARAM_RAW, 'Option, plain text')),
                'correct' => new external_value(PARAM_INT, 'Index of the correct option'),
                'explanation' => new external_value(PARAM_RAW, 'Explanation, plain text'),
            ])),
            'sources' => new external_multiple_structure(new external_single_structure([
                'index' => new external_value(PARAM_INT, 'Citation number'),
                'label' => new external_value(PARAM_RAW, 'Source title, plain text'),
                'url' => new external_value(PARAM_URL, 'Link'),
            ])),
        ]);
    }
}
