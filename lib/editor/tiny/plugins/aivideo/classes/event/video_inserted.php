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

namespace tiny_aivideo\event;

/**
 * A video was copied to a text in the editor.
 *
 * @package    tiny_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class video_inserted extends \core\event\base {
    #[\Override]
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'local_aivideo_jobs';
    }

    #[\Override]
    public static function get_name(): string {
        return get_string('eventvideoinserted', 'tiny_aivideo');
    }

    #[\Override]
    public function get_description(): string {
        return "The user with id '$this->userid' inserted the video with id '$this->objectid' into a text.";
    }

    /**
     * Videos are not part of a backup.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'local_aivideo_jobs', 'restore' => \core\event\base::NOT_MAPPED];
    }
}
