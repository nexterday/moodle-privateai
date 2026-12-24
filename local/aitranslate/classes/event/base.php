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

namespace local_aitranslate\event;

/**
 * Base class for the events of the course translation.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'local_aitranslate_item';
    }

    /**
     * Create the event for a translation.
     *
     * @param \stdClass $item Translation.
     * @param \context $context Activity.
     * @return static
     */
    public static function create_from_item(\stdClass $item, \context $context): static {
        return static::create(['context' => $context, 'objectid' => $item->id, 'other' => ['lang' => $item->lang]]);
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/local/aitranslate/edit.php', ['id' => $this->objectid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'local_aitranslate_item', 'restore' => 'aitranslate_item'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return false;
    }
}
