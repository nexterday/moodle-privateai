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
 * Maps records of any shape (JSON from an API, rows from a database) to indexable documents.
 *
 * Paths use dots and brackets: "data.items", "subject.code", "authors[0].name", "tags[*]" (all items, joined).
 * Templates insert paths in double braces: "{{title}} ({{subject.code}})". Filters keep a record only when every
 * rule matches. Course rules decide which Moodle course a record belongs to.
 *
 * Mapping keys: records (path to the record list), id, title, text (template), url (template), updated (path),
 * coursemode (site, fixed or field), courseids (fixed list), coursefield (path), coursematch (idnumber, shortname,
 * id or category), valuemap (lines "external value = course shortname"), filters (list of path, op, value),
 * interval (hours between syncs).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mapper {
    /** @var array Course lookups of the current sync, by match type and value. */
    private static array $coursecache = [];

    /**
     * Forget cached course lookups, at the start of each sync.
     */
    public static function reset_cache(): void {
        self::$coursecache = [];
    }

    /** @var string[] Filter operators. */
    public const OPERATORS = ['eq', 'neq', 'contains', 'notcontains', 'in', 'gt', 'lt', 'exists', 'empty', 'regex'];

    /**
     * Read a path from a record.
     *
     * @param mixed $data Record.
     * @param string $path Path.
     * @return mixed Value, a list for wildcard paths, or null.
     */
    public static function get(mixed $data, string $path): mixed {
        $path = trim($path);
        if ($path === '' || $path === '.') {
            return $data;
        }
        $tokens = preg_split('/\.|(?=\[)/', $path, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $current = [$data];
        $wild = false;
        foreach ($tokens as $token) {
            $next = [];
            if (preg_match('/^\[(\d+|\*)\]$/', $token, $m)) {
                foreach ($current as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    if ($m[1] === '*') {
                        $wild = true;
                        foreach ($item as $value) {
                            $next[] = $value;
                        }
                    } else if (array_key_exists((int)$m[1], $item)) {
                        $next[] = $item[(int)$m[1]];
                    }
                }
            } else {
                foreach ($current as $item) {
                    if (is_array($item) && array_key_exists($token, $item)) {
                        $next[] = $item[$token];
                    } else if (is_object($item) && isset($item->$token)) {
                        $next[] = $item->$token;
                    }
                }
            }
            $current = $next;
        }
        if ($wild) {
            return $current;
        }
        return $current[0] ?? null;
    }

    /**
     * Read a path as text (lists are joined with commas, objects are JSON encoded).
     *
     * @param mixed $data Record.
     * @param string $path Path.
     * @return string
     */
    public static function text(mixed $data, string $path): string {
        $value = self::get($data, $path);
        if ($value === null) {
            return '';
        }
        if (is_array($value)) {
            $flat = array_map(fn($v) => is_scalar($v) ? (string)$v : json_encode($v), $value);
            return array_is_list($value) ? implode(', ', $flat) : json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        return is_scalar($value) ? (string)$value : json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Fill a template. A template without braces is read as a single path.
     *
     * @param mixed $data Record.
     * @param string $template Template.
     * @return string
     */
    public static function render(mixed $data, string $template): string {
        if (!str_contains($template, '{{')) {
            return self::text($data, $template);
        }
        return trim(preg_replace_callback('/\{\{\s*([^}]+?)\s*\}\}/', fn($m) => self::text($data, $m[1]), $template) ?? '');
    }

    /**
     * Whether a record passes all filters.
     *
     * @param mixed $data Record.
     * @param array $filters List of ['path' => ..., 'op' => ..., 'value' => ...].
     * @return bool
     */
    public static function matches(mixed $data, array $filters): bool {
        foreach ($filters as $filter) {
            $path = (string)($filter['path'] ?? '');
            if ($path === '') {
                continue;
            }
            $actual = self::text($data, $path);
            $expected = (string)($filter['value'] ?? '');
            $ok = match ((string)($filter['op'] ?? 'eq')) {
                'neq' => $actual !== $expected,
                'contains' => $expected === '' || stripos($actual, $expected) !== false,
                'notcontains' => $expected === '' || stripos($actual, $expected) === false,
                'in' => in_array($actual, array_map('trim', explode(',', $expected)), true),
                'gt' => is_numeric($actual) && is_numeric($expected) ? (float)$actual > (float)$expected : strcmp(
                    $actual,
                    $expected
                ) > 0,
                'lt' => is_numeric($actual) && is_numeric($expected) ? (float)$actual < (float)$expected : strcmp(
                    $actual,
                    $expected
                ) < 0,
                'exists' => self::get($data, $path) !== null,
                'empty' => trim($actual) === '',
                'regex' => self::safe_regex($expected, $actual),
                default => $actual === $expected,
            };
            if (!$ok) {
                return false;
            }
        }
        return true;
    }

    /**
     * Match a user-supplied regular expression without raising warnings.
     *
     * @param string $pattern Pattern without delimiters.
     * @param string $subject Subject.
     * @return bool
     */
    private static function safe_regex(string $pattern, string $subject): bool {
        $regex = '~' . str_replace('~', '\~', $pattern) . '~ui';
        $result = @preg_match($regex, $subject);
        return $result === 1;
    }

    /**
     * Resolve the Moodle courses of a record.
     *
     * @param mixed $data Record.
     * @param array $mapping Mapping.
     * @return int[] Course ids; [(int)SITEID] for site-wide knowledge.
     */
    public static function courses(mixed $data, array $mapping): array {
        global $DB;
        $mode = (string)($mapping['coursemode'] ?? 'site');
        if ($mode === 'fixed') {
            return array_values(array_filter(array_map('intval', (array)($mapping['courseids'] ?? []))));
        }
        if ($mode !== 'field') {
            return [(int)SITEID];
        }
        $values = self::get($data, (string)($mapping['coursefield'] ?? ''));
        $values = is_array($values) ? array_map('strval', $values) : [(string)$values];
        $valuemap = self::value_map((string)($mapping['valuemap'] ?? ''));
        $ids = [];
        foreach (array_filter(array_map('trim', $values)) as $value) {
            $match = (string)($mapping['coursematch'] ?? 'idnumber');
            if (isset($valuemap[$value])) {
                // Explicit mapping table: external value to course short name.
                $value = $valuemap[$value];
                $match = 'shortname';
            }
            $key = $match . '|' . $value;
            if (!isset(self::$coursecache[$key])) {
                self::$coursecache[$key] = match ($match) {
                    'id' => $DB->get_fieldset_select('course', 'id', 'id = :v AND id <> :s', ['v' => (int)$value,
                        's' => (int)SITEID]),
                    'shortname' => $DB->get_fieldset_select('course', 'id', 'shortname = :v', ['v' => $value]),
                    'category' => $DB->get_fieldset_sql('SELECT c.id FROM {course} c JOIN {course_categories} cc
                        ON cc.id = c.category WHERE cc.idnumber = :v', ['v' => $value]),
                    default => $value === '' ? [] : $DB->get_fieldset_select('course', 'id', 'idnumber = :v', ['v' => $value]),
                };
            }
            $ids = array_merge($ids, array_map('intval', self::$coursecache[$key]));
        }
        return array_values(array_unique($ids));
    }

    /**
     * Parse "external = shortname" lines.
     *
     * @param string $text Lines.
     * @return array
     */
    public static function value_map(string $text): array {
        $map = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            if (str_contains($line, '=')) {
                [$from, $to] = array_map('trim', explode('=', $line, 2));
                if ($from !== '' && $to !== '') {
                    $map[$from] = $to;
                }
            }
        }
        return $map;
    }

    /**
     * Stable 60-bit integer id for an external id string.
     *
     * @param string $externalid External id.
     * @param int $courseid Course the copy belongs to.
     * @return int
     */
    public static function numeric_id(string $externalid, int $courseid): int {
        return (int)hexdec(substr(sha1($externalid . '#' . $courseid), 0, 15));
    }
}
