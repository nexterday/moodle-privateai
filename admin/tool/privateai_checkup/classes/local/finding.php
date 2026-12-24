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

namespace tool_privateai_checkup\local;

/**
 * Something that looks wrong in a course.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class finding {
    /** @var string Hint of a model, which can be wrong. */
    public const CONTRADICTION = 'contradiction';

    /** @var string[] Kinds that are found at once, in the order of the page. */
    public const QUICK = ['courseends', 'closesfirst', 'beforestart', 'afterend', 'lostlink', 'othercourse', 'missingfile',
        'nofile', 'emptysection', 'noalt', 'headingjump', 'vaguelink', 'noheader'];

    /** @var string[] Kinds that need other servers. */
    public const LINKS = ['deadlink'];

    /**
     * Constructor.
     *
     * @param string $type Kind.
     * @param string $fix Page of this site where it can be fixed, from the root of the site.
     * @param array $detail Dates, addresses or quotations, as simple values.
     * @param int $cmid Activity, 0 for the course or a section.
     * @param int $sectionid Section.
     */
    public function __construct(
        /** @var string Kind. */
        public readonly string $type,
        /** @var string Page where it can be fixed. */
        public readonly string $fix,
        /** @var array Details. */
        public readonly array $detail = [],
        /** @var int Activity. */
        public readonly int $cmid = 0,
        /** @var int Section. */
        public readonly int $sectionid = 0
    ) {
    }

    /**
     * A finding in a text of the course.
     *
     * @param string $type Kind.
     * @param array $text Text, see course_scan::texts().
     * @param array $detail Details.
     * @return self
     */
    public static function in_text(string $type, array $text, array $detail): self {
        return new self($type, $text['fix'], array_filter(['part' => $text['part']]) + $detail, $text['cmid'], $text['sectionid']);
    }

    /**
     * What tells this finding from others. It stays the same until something about it changes.
     *
     * @return string
     */
    public function fingerprint(): string {
        return sha1(json_encode([$this->type, $this->cmid, $this->sectionid, $this->detail]));
    }
}
