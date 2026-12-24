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

namespace local_privateai;

use local_privateai\hook\register_extensions;
use local_privateai\local\stated_facts;
use local_privateai\tool\calculation_interface;
use local_privateai\tool\tool_interface;

/**
 * Registry and runner for live tools.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class agent_tools {
    /** @var int Most places in Moodle to link to. */
    private const MAX_LINKS = 5;

    /** @var int Maximum characters of a tool result sent back to the model. */
    private const MAX_RESULT = 8000;

    /**
     * All tools keyed by name.
     *
     * @return tool_interface[]
     */
    public static function get_all(): array {
        $tools = [];
        $builtin = [new tool\upcoming_deadlines(), new tool\whats_new(), new tool\activity_requirements(),
            new tool\find_place(), new tool\my_grades(), new tool\missing_submissions(), new tool\late_penalty(),
            new tool\explain_grade(), new tool\grade_needed(), new tool\count_time(), new tool\calculator()];
        foreach (array_merge($builtin, register_extensions::dispatch_once()->get_tools()) as $tool) {
            $name = $tool->get_name();
            if (!preg_match('/^[a-z][a-z0-9_]{2,63}$/', $name) || isset($tools[$name])) {
                debugging("local_privateai: tool '$name' skipped (invalid or duplicate name).", DEBUG_DEVELOPER);
                continue;
            }
            $tools[$name] = $tool;
        }
        return $tools;
    }

    /**
     * Tools the user may use in a scope.
     *
     * @param int $userid User id.
     * @param int $courseid Course scope.
     * @return tool_interface[]
     */
    public static function get_available(int $userid, int $courseid): array {
        if (!config::get('toolsenabled', 1)) {
            return [];
        }
        return array_filter(self::get_all(), function (tool_interface $tool) use ($userid, $courseid) {
            try {
                return $tool->is_available($userid, $courseid);
            } catch (\Throwable $e) {
                debugging('local_privateai: tool availability check failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
                return false;
            }
        });
    }

    /**
     * Tool definitions in the format Ollama expects.
     *
     * @param tool_interface[] $tools Tools.
     * @return array
     */
    public static function definitions(array $tools): array {
        $definitions = [];
        foreach ($tools as $tool) {
            $definitions[] = [
                'type' => 'function',
                'function' => [
                    'name' => $tool->get_name(),
                    'description' => $tool->get_description(),
                    'parameters' => $tool->get_parameters(),
                ],
            ];
        }
        return $definitions;
    }

    /**
     * Instruction to leave calculations to code. Small models often try them alone otherwise.
     *
     * @param tool_interface[] $tools Tools of this request.
     * @return string Empty without a tool that calculates.
     */
    public static function calculation_hint(array $tools): string {
        $cases = array_intersect_key([
            'late_penalty' => 'what late work costs or what happens to late work, not until when it is accepted',
            'explain_grade' => 'why a course total is what it is, or how it is calculated',
            'grade_needed' => 'which grade is still needed, or whether a course total can still be reached',
            'count_time' => 'how long it is between two dates or until a date (write "now" for today, you do not know the date)',
            'calculate' => 'any other sum, difference, average or percentage',
        ], $tools);
        if (!$cases) {
            return '';
        }
        $lines = ['Never calculate yourself. Call the tool first, in every language, and then repeat its result. Never '
            . 'mention tools or functions in the answer.'];
        foreach ($cases as $name => $case) {
            $lines[] = "- $name: $case.";
        }
        return implode("\n", $lines);
    }

    /**
     * Run a tool call.
     *
     * @param tool_interface[] $tools Tools available for this request.
     * @param string $name Tool name requested by the model.
     * @param array $arguments Arguments.
     * @param int $userid User id.
     * @param int $courseid Course scope.
     * @param stated_facts $facts What is known in the conversation. Results are added.
     * @return array Keys: content (JSON text for the model), card (null unless something was calculated), issource and
     *               links (label and url of the places in Moodle the result comes from).
     */
    public static function execute(
        array $tools,
        string $name,
        array $arguments,
        int $userid,
        int $courseid,
        stated_facts $facts
    ): array {
        $card = null;
        $calculation = null;
        $tool = $tools[$name] ?? null;
        try {
            if ($tool instanceof calculation_interface) {
                $calculation = $tool->calculate($arguments, $userid, $courseid, $facts);
                // Without a reason for the user there is nothing to show.
                $card = $calculation->result === '' ? null : $calculation->for_user();
                $result = $calculation->for_model();
            } else {
                $result = $tool ? $tool->execute($arguments, $userid, $courseid) : ['error' => 'Unknown tool'];
            }
        } catch (\Throwable $e) {
            debugging('local_privateai: tool ' . $name . ' failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $result = ['error' => 'The tool failed.'];
        }
        $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
        $content = \core_text::substr($json, 0, self::MAX_RESULT);
        if (!isset($result['error'])) {
            $facts->add($content);
        }
        return [
            'content' => $content,
            'card' => $card,
            'issource' => $tool && (!$tool instanceof calculation_interface || $calculation?->isowndata),
            'links' => $calculation ? [] : self::links($result),
        ];
    }

    /**
     * Places in Moodle a result comes from.
     *
     * @param array $result Result of a tool: lists of entries with a name and an address.
     * @return array[] Keys: label and url.
     */
    private static function links(array $result): array {
        $links = [];
        foreach (array_filter($result, 'is_array') as $list) {
            foreach (array_filter($list, 'is_array') as $entry) {
                $label = $entry['name'] ?? $entry['assignment'] ?? $entry['course'] ?? '';
                if (is_string($label) && $label !== '' && !empty($entry['url']) && count($links) < self::MAX_LINKS) {
                    $links[] = ['label' => $label, 'url' => (string)$entry['url']];
                }
            }
        }
        return $links;
    }
}
