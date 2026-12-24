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

namespace qbank_privateai\event;

use qbank_privateai\local\jobs;

/**
 * Base class for the events of the plugin.
 *
 * Work in the background carries userid 0 and other['automatic'] = true, and names who asked for it as related user.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends \core\event\base {
    /** @var bool Whether it happens in the background. */
    protected const AUTOMATIC = true;

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = jobs::TABLE;
    }

    /**
     * Create the event for a job.
     *
     * @param \stdClass $job Job.
     * @param array $other Further details, never texts.
     * @return static
     */
    public static function create_from_job(\stdClass $job, array $other): static {
        return static::create([
            'contextid' => $job->contextid,
            'objectid' => $job->id,
            'userid' => static::AUTOMATIC ? 0 : $job->userid,
            'relateduserid' => $job->userid,
            'other' => $other + (static::AUTOMATIC ? ['automatic' => true] : []),
        ]);
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/question/bank/privateai/review.php', ['id' => $this->objectid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => jobs::TABLE, 'restore' => \core\event\base::NOT_MAPPED];
    }

    #[\Override]
    public static function get_other_mapping() {
        return false;
    }
}
