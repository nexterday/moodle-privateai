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

namespace assignfeedback_privateai\local;

use local_privateai\api;

/**
 * What a learner handed in, as text.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class work {
    /** @var int Characters that are read. About 5,000 words. */
    public const MAX_CHARS = 30000;

    /**
     * Constructor.
     *
     * @param string $text Text.
     * @param bool $incomplete Whether something could not be read or was cut off.
     */
    private function __construct(
        /** @var string Text. */
        public readonly string $text,
        /** @var bool Whether something could not be read or was cut off. */
        public readonly bool $incomplete,
    ) {
    }

    /**
     * Read a submission: the texts and files of every submission plugin.
     *
     * Names of files are left out, because many learners write their own name there.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $submission Submission.
     * @param int $learnerid Learner, or one member of the group.
     * @return self
     * @throws scan_pending_exception While text recognition is working on a file.
     * @throws \moodle_exception When there is no text at all.
     */
    public static function read(\assign $assign, \stdClass $submission, int $learnerid): self {
        $parts = [];
        $unread = false;
        $learner = \core_user::get_user($learnerid, '*', MUST_EXIST);
        foreach ($assign->get_submission_plugins() as $plugin) {
            if (!$plugin->is_enabled() || !$plugin->is_visible() || !$plugin->allow_submissions()) {
                continue;
            }
            foreach (array_keys($plugin->get_editor_fields()) as $field) {
                $parts[] = trim(html_to_text($plugin->get_editor_text($field, $submission->id), 0, false));
            }
            foreach ($plugin->get_files($submission, $learner) as $file) {
                if ($file instanceof \stored_file && !$file->is_directory()) {
                    $parts[] = $text = self::read_file($file);
                    $unread = $unread || $text === '';
                }
            }
        }
        $parts = array_values(array_filter($parts, static fn(string $part): bool => $part !== ''));
        if (!$parts) {
            throw new \moodle_exception($unread ? 'error:unreadable' : 'error:empty', gate::COMPONENT);
        }
        $text = count($parts) === 1 ? $parts[0] : implode("\n\n", array_map(
            static fn(int $i, string $part): string => '[Part ' . ($i + 1) . "]\n" . $part,
            array_keys($parts),
            $parts
        ));
        $long = \core_text::strlen($text) > self::MAX_CHARS;
        return new self($long ? \core_text::substr($text, 0, self::MAX_CHARS) : $text, $unread || $long);
    }

    /**
     * Read a file.
     *
     * @param \stored_file $file File.
     * @return string
     */
    private static function read_file(\stored_file $file): string {
        $text = api::read_file($file);
        if ($text === null) {
            throw new scan_pending_exception();
        }
        return $text;
    }
}
