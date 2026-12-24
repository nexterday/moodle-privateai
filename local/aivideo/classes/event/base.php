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

namespace local_aivideo\event;

/**
 * Base class for the events about jobs.
 *
 * Events from background work carry userid 0 and other['automatic'] = true, so the log never names the administrator.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends \core\event\base {
    /** @var string[] Keys required in other. */
    protected const REQUIRED_OTHER = ['jobkind'];

    /** @var string One of c, r, u and d. */
    protected const CRUD = 'u';

    /**
     * Create the event for a job.
     *
     * @param \stdClass $job Job.
     * @param int $userid Who did it, 0 for background work.
     * @param array $other Further details.
     * @return static
     */
    public static function create_from_job(\stdClass $job, int $userid, array $other = []): static {
        $event = static::create([
            'objectid' => $job->id,
            'context' => \context::instance_by_id($job->contextid),
            'userid' => $userid,
            'relateduserid' => $job->userid ?: null,
            'other' => ['jobkind' => $job->jobkind] + $other + ($userid ? [] : ['automatic' => true]),
        ]);
        return $event;
    }

    #[\Override]
    protected function init() {
        $this->data['crud'] = static::CRUD;
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'local_aivideo_jobs';
    }

    /**
     * Who did it, for descriptions.
     *
     * @return string
     */
    protected function actor_text(): string {
        return empty($this->userid) ? 'An automatic process' : "The user with id '{$this->userid}'";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/local/aivideo/index.php', ['courseid' => $this->courseid]);
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        foreach (static::REQUIRED_OTHER as $key) {
            if (!isset($this->other[$key])) {
                throw new \coding_exception("The '$key' value must be set in other.");
            }
        }
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'local_aivideo_jobs', 'restore' => 'local_aivideo_job'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return false;
    }
}
