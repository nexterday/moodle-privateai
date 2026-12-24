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

namespace local_aivideo\reportbuilder\local\systemreports;

use core_reportbuilder\local\entities\user;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\report\action;
use core_reportbuilder\system_report;
use lang_string;
use local_aivideo\local\files;
use local_aivideo\local\jobs as store;
use local_aivideo\local\pipelines;
use local_aivideo\reportbuilder\local\entities\job;

/**
 * The audio and video jobs of one course.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class jobs extends system_report {
    /**
     * Main table, entities, columns, filters and actions.
     */
    protected function initialise(): void {
        $entity = new job();
        $alias = $entity->get_table_alias(store::TABLE);
        $this->set_main_table(store::TABLE, $alias);
        $this->add_entity($entity);
        $this->add_base_fields("{$alias}.id, {$alias}.status, {$alias}.jobkind, {$alias}.userid, {$alias}.contextid");

        $courseparam = database::generate_param_name();
        $this->add_base_condition_sql("{$alias}.courseid = :{$courseparam}", [$courseparam => $this->get_context()->instanceid]);

        $userentity = new user();
        $useralias = $userentity->get_table_alias('user');
        $this->add_entity($userentity->add_join("LEFT JOIN {user} {$useralias} ON {$useralias}.id = {$alias}.userid"));

        $this->add_columns_from_entities(['job:title', 'job:jobkind', 'job:status', 'user:fullname', 'job:timecreated']);
        $this->get_column('user:fullname')->set_title(new lang_string('jobs:startedby', 'local_aivideo'));
        $this->set_initial_sort_column('job:timecreated', SORT_DESC);
        $this->add_filters_from_entities(['job:title', 'job:jobkind', 'job:status', 'job:timecreated']);
        $this->set_default_no_results_notice(new lang_string('jobs:none', 'local_aivideo'));
        $this->add_action((new action(
            new \moodle_url('/local/aivideo/transcript.php', ['id' => ':id']),
            new \pix_icon('t/preview', ''),
            [],
            false,
            new lang_string('captions:transcript', 'local_aivideo')
        ))->add_callback(static fn(\stdClass $row): bool =>
            $row->status === store::READY && $row->jobkind === 'transcribe'));
        $this->add_video_action('video:open', 't/preview', [store::READY]);
        $this->add_video_action('storyboard:open', 't/edit', [store::REVIEW, store::FAILED, store::CANCELLED]);
        $this->add_control('cancel', 't/block', static fn(\stdClass $row): bool => in_array($row->status, store::ACTIVE, true));
        $this->add_control('restart', 't/reload', static fn(\stdClass $row): bool =>
            in_array($row->status, [store::FAILED, store::CANCELLED], true) && pipelines::get($row->jobkind) !== null);
    }

    /**
     * Add a button that leads to the page of a video, for people who may control it.
     *
     * @param string $name String of the button.
     * @param string $icon Icon.
     * @param string[] $statuses Statuses in which there is something to see.
     */
    private function add_video_action(string $name, string $icon, array $statuses): void {
        $this->add_action((new action(
            new \moodle_url('/local/aivideo/storyboard.php', ['id' => ':id']),
            new \pix_icon($icon, ''),
            [],
            false,
            new lang_string($name, 'local_aivideo')
        ))->add_callback(static function (\stdClass $row) use ($statuses): bool {
            global $USER;
            return $row->jobkind === 'create' && in_array($row->status, $statuses, true)
                && store::can_control($row, (int)$USER->id);
        }));
    }

    /**
     * Add a button for people who may control the job.
     *
     * @param string $name Action name: cancel or restart.
     * @param string $icon Icon.
     * @param callable $fits Receives the row and tells whether the action makes sense for it.
     */
    private function add_control(string $name, string $icon, callable $fits): void {
        $url = new \moodle_url('/local/aivideo/index.php', ['courseid' => $this->get_context()->instanceid,
            'action' => $name, 'jobid' => ':id', 'sesskey' => sesskey()]);
        $this->add_action((new action(
            $url,
            new \pix_icon($icon, ''),
            [],
            false,
            new lang_string('jobs:' . $name, 'local_aivideo')
        ))->add_callback(static function (\stdClass $row) use ($fits): bool {
            global $USER;
            return $fits($row) && store::can_control($row, (int)$USER->id);
        }));
    }

    /**
     * People who may start jobs see those of the course.
     *
     * @return bool
     */
    protected function can_view(): bool {
        $context = $this->get_context();
        return $context instanceof \context_course && files::can_see_jobs($context);
    }

    /**
     * Report name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('jobs:title', 'local_aivideo');
    }
}
