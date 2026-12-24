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

namespace local_aitranslate\local\source;

use local_aitranslate\local\material;

/**
 * A kind of activity whose texts can be translated. A new kind is a class with this interface and an entry in materials::SOURCES.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface source {
    /**
     * Texts of an activity in their order.
     *
     * @param \cm_info $cm Activity.
     * @return material[]
     */
    public function materials(\cm_info $cm): array;

    /**
     * Whether the current user may read a text of an activity they can enter.
     *
     * @param material $material Text.
     * @return bool
     */
    public function can_read(material $material): bool;
}
