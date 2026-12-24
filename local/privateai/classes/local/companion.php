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

use local_privateai\config;

/**
 * Companion files: the script, handout or transcript of an activity whose own content cannot be read, such as a SCORM
 * package or an external tool.
 *
 * Teachers add them in the settings of the activity. Learners cannot open the files, but answers are based on them.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class companion {
    /** @var string[] Activity types that take companion files. */
    public const MODULES = ['scorm', 'lti'];

    /** @var string Component of the files. */
    public const COMPONENT = 'local_privateai';

    /** @var string File area in the context of the activity. */
    public const AREA = 'companion';

    /** @var string Field in the settings of an activity. */
    public const FIELD = 'local_privateai_companion';

    /** @var int Files per activity. */
    private const MAX_FILES = 10;

    /**
     * Options of the file field.
     *
     * @return array
     */
    public static function options(): array {
        global $CFG;
        $limit = max(1, (int)config::get('maxfilesize', 20)) * 1024 * 1024;
        return [
            'subdirs' => 0,
            'maxfiles' => self::MAX_FILES,
            'maxbytes' => empty($CFG->maxbytes) ? $limit : min($limit, (int)$CFG->maxbytes),
            'accepted_types' => array_map(static fn(string $extension): string => '.' . $extension, extractor::EXTENSIONS),
        ];
    }

    /**
     * Files of an activity.
     *
     * @param \context_module $context Activity.
     * @return \stored_file[]
     */
    public static function files(\context_module $context): array {
        return get_file_storage()->get_area_files($context->id, self::COMPONENT, self::AREA, 0, 'filename', false);
    }

    /**
     * Draft area for the settings form, filled with the files there are.
     *
     * @param \context_module|null $context Activity, null for a new one.
     * @return int Draft item id.
     */
    public static function prepare(?\context_module $context): int {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $draftid = file_get_submitted_draft_itemid(self::FIELD);
        file_prepare_draft_area($draftid, $context?->id, self::COMPONENT, self::AREA, 0, self::options());
        return (int)$draftid;
    }

    /**
     * Store the files of the settings form.
     *
     * @param \context_module $context Activity.
     * @param int $draftid Draft item id.
     * @return bool Whether the files changed.
     */
    public static function save(\context_module $context, int $draftid): bool {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $before = self::fingerprint($context);
        file_save_draft_area_files($draftid, $context->id, self::COMPONENT, self::AREA, 0, self::options());
        return self::fingerprint($context) !== $before;
    }

    /**
     * Names and contents of the files of an activity.
     *
     * @param \context_module $context Activity.
     * @return string[]
     */
    private static function fingerprint(\context_module $context): array {
        return array_values(array_map(
            static fn(\stored_file $file): string => $file->get_filename() . '/' . $file->get_contenthash(),
            self::files($context)
        ));
    }
}
