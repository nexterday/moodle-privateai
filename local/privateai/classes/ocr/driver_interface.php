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

namespace local_privateai\ocr;

/**
 * A way to read the text of scanned files: a text recognition worker or the vision model.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface driver_interface {
    /**
     * Whether the driver can read a type of file here.
     *
     * @param string $mimetype Mime type.
     * @return bool
     */
    public function supports(string $mimetype): bool;

    /**
     * Read the text of a file.
     *
     * @param \stored_file $file File.
     * @return array Keys text (string) and pages (int).
     * @throws \moodle_exception When the file cannot be read; the message says what to do.
     */
    public function recognise(\stored_file $file): array;
}
