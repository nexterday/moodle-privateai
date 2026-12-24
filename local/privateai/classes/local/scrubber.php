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

use local_privateai\backend\backend_interface;
use local_privateai\config;

/**
 * Replaces personal details with placeholders before a prompt reaches a model, and puts them back in the answer.
 *
 * It finds e-mail addresses, phone numbers, ids in the formats the administrator gave as examples, and the full names
 * and family names of the people who share a course with the asker. Each different detail gets its own placeholder
 * such as [PERSON_1], the same one every time it appears in the request, so the model can still tell people apart.
 * Only the asker gets the answer, so the details are restored for them alone. One scrubber serves one request.
 *
 * Search vectors have no answer to restore, and a passage and a question have to look the same to be found. For them
 * mask() writes [PERSON] without a number. This happens only when the search model runs outside the network of the site.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scrubber {
    /** @var string[] Kinds of details, in the order they are looked for. */
    public const KINDS = ['email', 'id', 'phone', 'person'];

    /** @var int Most names looked for in one request. */
    public const MAX_NAMES = 5000;

    /** @var int Most courses of the asker whose people are looked for when the request belongs to no course. */
    public const MAX_COURSES = 20;

    /** @var int Shortest family name that is replaced on its own. */
    public const MIN_FAMILY_NAME = 3;

    /** @var int Names per regular expression. */
    private const NAMES_PER_PATTERN = 300;

    /** @var string Letters and digits that may not touch a detail, so parts of words are left alone. */
    private const EDGE = '\p{L}\p{N}';

    /** @var string Placeholder pattern. */
    private const PLACEHOLDER = '/\[(EMAIL|ID|PHONE|PERSON)_(\d{1,4})\]/';

    /** @var int Most placeholders that are listed for the model. */
    private const LISTED = 20;

    /** @var string[] Regular expressions for ids. */
    private array $idpatterns;

    /** @var string[] Regular expressions for full names, case-insensitive. */
    private array $fullnames = [];

    /** @var string[] Regular expressions for family names, case-sensitive. */
    private array $familynames = [];

    /** @var string[] Original text by placeholder. */
    private array $originals = [];

    /** @var string[] Placeholder by kind and lower-case text. */
    private array $placeholders = [];

    /** @var int[] Placeholders made per kind. */
    private array $numbers = [];

    /** @var int Details replaced, counting every occurrence. */
    private int $replaced = 0;

    /** @var int Placeholders put back. */
    private int $restored = 0;

    /** @var string Streamed text held back because it may be the start of a placeholder. */
    private string $pending = '';

    /** @var bool Whether placeholders are written without a number and not remembered. */
    private bool $masking = false;

    /**
     * Constructor.
     *
     * @param string[] $idexamples Examples of id formats, see id_pattern().
     * @param array $people List of [first name, family name].
     */
    public function __construct(array $idexamples = [], array $people = []) {
        $this->idpatterns = array_values(array_filter(array_map([self::class, 'id_pattern'], $idexamples)));
        $full = [];
        $family = [];
        foreach (array_slice($people, 0, self::MAX_NAMES) as [$first, $last]) {
            $first = trim((string)$first);
            $last = trim((string)$last);
            if ($first !== '' && $last !== '') {
                $full[\core_text::strtolower($first . ' ' . $last)] = preg_replace('/\s+/u', '\s+', preg_quote($first . ' '
                    . $last, '/'));
            }
            // One capital letter is enough, as in "van der Berg". Without any, the name could be an ordinary word.
            if (\core_text::strlen($last) >= self::MIN_FAMILY_NAME && preg_match('/(?<!\p{L})\p{Lu}/u', $last)) {
                $family[$last] = preg_quote($last, '/');
            }
        }
        $this->fullnames = self::patterns(self::longest_first($full), 'iu');
        $this->familynames = self::patterns(self::longest_first($family), 'u');
    }

    /**
     * Whether the scrubber is switched on.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return (bool)config::get('scrubber', 1);
    }

    /**
     * The scrubber for a request, or null when it is switched off.
     *
     * @param int $userid Asker, 0 for automatic work.
     * @param \context|null $context Where the request happens.
     * @return self|null
     */
    public static function for_request(int $userid, ?\context $context): ?self {
        if (!self::is_enabled()) {
            return null;
        }
        $people = config::get('scrubbernames', 1) ? self::people($userid, $context) : [];
        return new self(self::id_examples(), $people);
    }

    /**
     * The scrubber for texts that become search vectors, or null when they may be sent as they are: the filter is off, or
     * the search model runs in the network of the site, where names help to find passages.
     *
     * @param backend_interface $backend Backend that makes the vectors.
     * @param int $userid Asker, 0 for automatic work.
     * @param \context|null $context Where the text belongs.
     * @return self|null
     */
    public static function for_vectors(backend_interface $backend, int $userid, ?\context $context): ?self {
        return self::is_enabled() && !$backend->is_local() ? self::for_request($userid, $context) : null;
    }

    /**
     * Id formats the administrator gave as examples, one per line.
     *
     * @return string[]
     */
    public static function id_examples(): array {
        $lines = preg_split('/\R/', (string)config::get('scrubberids', '')) ?: [];
        return array_values(array_filter(array_map('trim', $lines), fn(string $line): bool => $line !== ''));
    }

    /**
     * Turn an example id into a regular expression: a digit stands for any digit, a capital letter for any capital
     * letter, a small letter for any small letter; everything else must be there as written.
     *
     * @param string $example Example such as S1234567 or AB-12-345.
     * @return string|null Pattern, or null when the example has no digit or is shorter than 4 or longer than 40 characters,
     *                     because such a pattern would match ordinary words.
     */
    public static function id_pattern(string $example): ?string {
        $example = trim($example);
        $length = \core_text::strlen($example);
        if ($length < 4 || $length > 40 || !preg_match('/\d/', $example)) {
            return null;
        }
        $parts = [];
        foreach (preg_split('//u', $example, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            $class = match (true) {
                (bool)preg_match('/^\d$/u', $char) => '\d',
                (bool)preg_match('/^\p{Lu}$/u', $char) => '\p{Lu}',
                (bool)preg_match('/^\p{Ll}$/u', $char) => '\p{Ll}',
                default => preg_quote($char, '/'),
            };
            $last = count($parts) - 1;
            if ($last >= 0 && $parts[$last][0] === $class) {
                $parts[$last][1]++;
            } else {
                $parts[] = [$class, 1];
            }
        }
        $pattern = implode('', array_map(fn(array $p): string => $p[0] . ($p[1] > 1 ? '{' . $p[1] . '}' : ''), $parts));
        return '/(?<![' . self::EDGE . '])' . $pattern . '(?![' . self::EDGE . '])/u';
    }

    /**
     * Replace the personal details in a text.
     *
     * @param string $text Text.
     * @return string
     */
    public function scrub(string $text): string {
        if ($text === '') {
            return $text;
        }
        $text = $this->replace('/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)*\.\p{L}{2,}/u', 'email', $text);
        foreach ($this->idpatterns as $pattern) {
            $text = $this->replace($pattern, 'id', $text);
        }
        $text = $this->replace(
            '/(?<![' . self::EDGE . '+])\+?\(?\d[\d \t().\/-]{5,}\d(?![' . self::EDGE . '])/u',
            'phone',
            $text,
            [self::class, 'is_phone']
        );
        foreach (array_merge($this->fullnames, $this->familynames) as $pattern) {
            $text = $this->replace($pattern, 'person', $text);
        }
        return $text;
    }

    /**
     * Replace the personal details in a text for good, by placeholders without a number such as [PERSON].
     *
     * @param string $text Text.
     * @return string
     */
    public function mask(string $text): string {
        $this->masking = true;
        try {
            return $this->scrub($text);
        } finally {
            $this->masking = false;
        }
    }

    /**
     * Replace the personal details in chat messages: their text and the arguments of tool calls.
     *
     * @param array $messages Messages, see backend\backend_interface.
     * @return array
     */
    public function scrub_messages(array $messages): array {
        foreach ($messages as $i => $message) {
            if (isset($message['content']) && is_string($message['content'])) {
                $messages[$i]['content'] = $this->scrub($message['content']);
            }
            if (!empty($message['tool_calls']) && is_array($message['tool_calls'])) {
                $messages[$i]['tool_calls'] = $this->map_strings($message['tool_calls'], [$this, 'scrub']);
            }
        }
        if ($this->replaced) {
            array_unshift($messages, ['role' => 'system', 'content' => $this->note()]);
        }
        return $messages;
    }

    /**
     * Replace the personal details in the definition of tools or in the schema of an answer: descriptions and given values. Names
     * of tools and fields stay as they are, because programs look for them.
     *
     * @param array $definition Definition.
     * @return array
     */
    public function scrub_definition(array $definition): array {
        foreach ($definition as $name => $value) {
            if (in_array($name, ['description', 'title', 'enum', 'const', 'default', 'examples'], true)) {
                $definition[$name] = is_string($value) ? $this->scrub($value)
                    : (is_array($value) ? $this->map_strings($value, [$this, 'scrub']) : $value);
            } else if (is_array($value)) {
                $definition[$name] = $this->scrub_definition($value);
            }
        }
        return $definition;
    }

    /**
     * Note for the model. It names only placeholders that are there, because small models repeat every example they see.
     *
     * @return string
     */
    private function note(): string {
        return 'Some personal details in this conversation were replaced by placeholders: '
            . implode(', ', array_slice(array_keys($this->originals), 0, self::LISTED))
            . '. Write a placeholder exactly as it is when you refer to it, and do not guess what it stands for.';
    }

    /**
     * Put the original details back.
     *
     * @param string $text Text with placeholders.
     * @return string
     */
    public function restore(string $text): string {
        if (!$this->originals || !str_contains($text, '[')) {
            return $text;
        }
        return preg_replace_callback(self::PLACEHOLDER, function (array $m): string {
            if (!isset($this->originals[$m[0]])) {
                return $m[0];
            }
            $this->restored++;
            return $this->originals[$m[0]];
        }, $text) ?? $text;
    }

    /**
     * Put the original details back in every string of a structure, such as the arguments of a tool call.
     *
     * @param mixed $value Value.
     * @return mixed
     */
    public function restore_value(mixed $value): mixed {
        return is_string($value) ? $this->restore($value) : (is_array($value) ? $this->map_strings($value, [$this, 'restore'])
            : $value);
    }

    /**
     * Restore a streamed piece of the answer. A piece that may end inside a placeholder is held back until the rest
     * arrives; call flush() when the stream ends.
     *
     * @param string $piece Piece of the answer.
     * @param callable $emit Receives the restored text.
     */
    public function stream(string $piece, callable $emit): void {
        $text = $this->pending . $piece;
        $this->pending = '';
        $open = strrpos($text, '[');
        if ($open !== false && !str_contains(substr($text, $open), ']') && strlen($text) - $open < 16) {
            $this->pending = substr($text, $open);
            $text = substr($text, 0, $open);
        }
        if ($text !== '') {
            $emit($this->restore($text));
        }
    }

    /**
     * Send what stream() held back.
     *
     * @param callable $emit Receives the restored text.
     */
    public function flush(callable $emit): void {
        if ($this->pending !== '') {
            $text = $this->pending;
            $this->pending = '';
            $emit($this->restore($text));
        }
    }

    /**
     * Details replaced so far, counting every occurrence.
     *
     * @return int
     */
    public function replaced(): int {
        return $this->replaced;
    }

    /**
     * Placeholders put back so far.
     *
     * @return int
     */
    public function restored(): int {
        return $this->restored;
    }

    /**
     * Whether a candidate is a phone number: 7 to 15 digits, written with a leading + or in groups, and not a date.
     *
     * @param string $candidate Text.
     * @return bool
     */
    public static function is_phone(string $candidate): bool {
        $digits = strlen(preg_replace('/\D/', '', $candidate) ?? '');
        if ($digits < 7 || $digits > 15) {
            return false;
        }
        if (preg_match('/^\d{1,4}[.\/-]\d{1,2}[.\/-]\d{1,4}$/', $candidate)) {
            return false;
        }
        return str_starts_with($candidate, '+') || (bool)preg_match('/\d[ \t()\/-]+\d|\d\.\d+\.\d/', $candidate);
    }

    /**
     * First and family names of the asker and of the people who share a course with them.
     *
     * @param int $userid Asker, 0 for automatic work.
     * @param \context|null $context Where the request happens.
     * @return array List of [first name, family name].
     */
    public static function people(int $userid, ?\context $context): array {
        global $DB;
        $courseid = (int)($context?->get_course_context(false)?->instanceid ?? 0);
        $courseids = $courseid && $courseid !== (int)SITEID ? [$courseid] : [];
        if (!$courseids && $userid) {
            $courseids = array_slice(array_keys(enrol_get_all_users_courses($userid, true, 'id')), 0, self::MAX_COURSES);
        }
        $people = [];
        if ($userid) {
            $user = $DB->get_record('user', ['id' => $userid], 'id, firstname, lastname');
            if ($user) {
                $people[] = [(string)$user->firstname, (string)$user->lastname];
            }
        }
        $cache = \cache::make('local_privateai', 'scrubbernames');
        foreach ($courseids as $id) {
            $names = $cache->get($id);
            if ($names === false) {
                $names = self::course_people((int)$id);
                $cache->set($id, $names);
            }
            $people = array_merge($people, $names);
            if (count($people) >= self::MAX_NAMES) {
                break;
            }
        }
        return array_slice($people, 0, self::MAX_NAMES);
    }

    /**
     * People enrolled in a course.
     *
     * @param int $courseid Course.
     * @return array List of [first name, family name].
     */
    private static function course_people(int $courseid): array {
        global $DB;
        $rs = $DB->get_recordset_sql(
            'SELECT DISTINCT u.id, u.firstname, u.lastname
               FROM {user} u
               JOIN {user_enrolments} ue ON ue.userid = u.id
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE e.courseid = :courseid AND u.deleted = 0
           ORDER BY u.id',
            ['courseid' => $courseid],
            0,
            self::MAX_NAMES
        );
        $people = [];
        foreach ($rs as $user) {
            $people[] = [(string)$user->firstname, (string)$user->lastname];
        }
        $rs->close();
        return $people;
    }

    /**
     * Replace the matches of a pattern by placeholders.
     *
     * @param string $pattern Regular expression.
     * @param string $kind Kind of detail.
     * @param string $text Text.
     * @param callable|null $accept Receives a match and says whether to replace it.
     * @return string
     */
    private function replace(string $pattern, string $kind, string $text, ?callable $accept = null): string {
        return preg_replace_callback($pattern, function (array $m) use ($kind, $accept): string {
            if ($accept && !$accept($m[0])) {
                return $m[0];
            }
            $this->replaced++;
            return $this->placeholder($kind, $m[0]);
        }, $text) ?? $text;
    }

    /**
     * The placeholder of a detail, the same one each time it appears.
     *
     * @param string $kind Kind of detail.
     * @param string $original Detail as written.
     * @return string
     */
    private function placeholder(string $kind, string $original): string {
        if ($this->masking) {
            return '[' . strtoupper($kind) . ']';
        }
        $key = $kind . '|' . \core_text::strtolower(preg_replace('/\s+/u', ' ', $original) ?? $original);
        if (!isset($this->placeholders[$key])) {
            $this->numbers[$kind] = ($this->numbers[$kind] ?? 0) + 1;
            $placeholder = '[' . strtoupper($kind) . '_' . $this->numbers[$kind] . ']';
            $this->placeholders[$key] = $placeholder;
            $this->originals[$placeholder] = $original;
        }
        return $this->placeholders[$key];
    }

    /**
     * Apply a function to every string in a nested array.
     *
     * @param array $values Values.
     * @param callable $map Receives and returns a string.
     * @return array
     */
    private function map_strings(array $values, callable $map): array {
        foreach ($values as $key => $value) {
            if (is_string($value)) {
                $values[$key] = $map($value);
            } else if (is_array($value)) {
                $values[$key] = $this->map_strings($value, $map);
            }
        }
        return $values;
    }

    /**
     * Patterns sorted so that longer names win over shorter names that they contain.
     *
     * @param string[] $patterns Patterns by name.
     * @return string[]
     */
    private static function longest_first(array $patterns): array {
        uksort($patterns, fn($a, $b): int => \core_text::strlen((string)$b) <=> \core_text::strlen((string)$a));
        return array_values($patterns);
    }

    /**
     * Combine name patterns into a few regular expressions.
     *
     * @param string[] $alternatives Escaped names.
     * @param string $flags Modifiers.
     * @return string[]
     */
    private static function patterns(array $alternatives, string $flags): array {
        $patterns = [];
        foreach (array_chunk($alternatives, self::NAMES_PER_PATTERN) as $chunk) {
            $patterns[] = '/(?<![' . self::EDGE . '])(?:' . implode('|', $chunk) . ')(?![' . self::EDGE . '])/' . $flags;
        }
        return $patterns;
    }
}
