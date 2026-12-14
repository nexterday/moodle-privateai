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

namespace local_privateai\source;

/**
 * A piece of course content to index, produced by a source provider.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class document {
    /**
     * Constructor.
     *
     * @param string $sourcetype Source type, unique per provider (at most 40 characters).
     * @param int $sourceid Id of the item within the source type.
     * @param int $courseid Course id.
     * @param int $cmid Course module id, 0 for course level content.
     * @param string $label Title shown to users when the content is cited.
     * @param string $text Plain text to index.
     * @param string $url Link to the content, relative to wwwroot or absolute.
     * @param int $userid Owner of private content or author of user content, 0 otherwise.
     * @param int $groupid Group the content belongs to, 0 for all groups.
     * @param bool $isprivate Whether only the owner, or users with local/privateai:readprivate, may retrieve it.
     */
    public function __construct(
        /** @var string Source type. */
        public readonly string $sourcetype,
        /** @var int Source id. */
        public readonly int $sourceid,
        /** @var int Course id. */
        public readonly int $courseid,
        /** @var int Course module id. */
        public readonly int $cmid,
        /** @var string Label. */
        public readonly string $label,
        /** @var string Text. */
        public readonly string $text,
        /** @var string URL. */
        public readonly string $url = '',
        /** @var int Owner or author. */
        public readonly int $userid = 0,
        /** @var int Group id. */
        public readonly int $groupid = 0,
        /** @var bool Private flag. */
        public readonly bool $isprivate = false,
    ) {
    }
}
