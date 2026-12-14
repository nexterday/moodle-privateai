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
    /** @var int Maximum characters of a tool result sent back to the model. */
    private const MAX_RESULT = 8000;

    /**
     * All tools keyed by name.
     *
     * @return tool_interface[]
     */
    public static function get_all(): array {
        $tools = [];
        $builtin = [new tool\upcoming_deadlines(), new tool\my_grades(), new tool\missing_submissions()];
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
     * Run a tool call and return the JSON text for the model.
     *
     * @param tool_interface[] $tools Tools available for this request.
     * @param string $name Tool name requested by the model.
     * @param array $arguments Arguments.
     * @param int $userid User id.
     * @param int $courseid Course scope.
     * @return string
     */
    public static function execute(array $tools, string $name, array $arguments, int $userid, int $courseid): string {
        if (!isset($tools[$name])) {
            return json_encode(['error' => 'Unknown tool']);
        }
        try {
            $result = $tools[$name]->execute($arguments, $userid, $courseid);
        } catch (\Throwable $e) {
            debugging('local_privateai: tool ' . $name . ' failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $result = ['error' => 'The tool failed.'];
        }
        $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
        return \core_text::substr($json, 0, self::MAX_RESULT);
    }
}
