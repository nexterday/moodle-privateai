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
 * Contract for content extractors.
 *
 * Third-party plugins implement this interface and register an instance through the
 * \local_privateai\hook\register_extensions hook. Providers only produce text; access checks happen at query time.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface provider_interface {
    /**
     * Unique source type, at most 40 characters. Prefix it with your component for third-party providers.
     *
     * @return string
     */
    public function get_sourcetype(): string;

    /**
     * Whether the provider should run. Return false when an admin switched the source off.
     *
     * @return bool
     */
    public function is_enabled(): bool;

    /**
     * Module names whose course modules this provider indexes; an empty list for course level providers.
     *
     * @return string[]
     */
    public function get_modnames(): array;

    /**
     * Documents for course level content (not tied to a course module).
     *
     * @param \stdClass $course Course record.
     * @return iterable<document>
     */
    public function get_course_documents(\stdClass $course): iterable;

    /**
     * Documents for one course module of a module type listed in get_modnames().
     *
     * @param \cm_info $cm Course module, loaded without a user (all modules visible).
     * @param bool $isprivate Whether the module is hidden from students; pass it on to the documents.
     * @return iterable<document>
     */
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable;
}
