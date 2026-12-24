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

use local_aivideo\local\captions;
use local_aivideo\local\chapters;
use local_aivideo\local\class_watcher;
use local_aivideo\local\course_copy;
use local_aivideo\local\jobs;
use local_aivideo\local\narrations;
use local_aivideo\local\practices;

/**
 * Backup of transcripts with captions, chapters and questions, of audio versions of texts, and of speaking exercises.
 *
 * Unfinished and failed jobs, notes about jobs, and results that do not fit their recording or text any more stay
 * behind. So do the dialogues of learners, which are personal.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backup of audio and video data.
 */
class backup_local_aivideo_plugin extends backup_local_plugin {
    /**
     * Speaking exercises, and the choice to transcribe new online classes. The choice starts to write down what
     * people say, so it only travels together with the people: a copy of a course for other learners begins without it.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);
        $list = new backup_nested_element('aivideopractices');
        $practice = new backup_nested_element('aivideopractice', ['id'], ['userid', 'title', 'language', 'level', 'role',
            'situation', 'goals', 'maxturns', 'visible', 'timecreated', 'timemodified']);
        $wrapper->add_child($list);
        $list->add_child($practice);
        $practice->set_source_table(practices::TABLE, ['courseid' => backup::VAR_COURSEID], 'id ASC');
        if ($this->get_setting_value('users')) {
            $practice->annotate_ids('user', 'userid');
            $choices = new backup_nested_element('aivideochoices', ['id'], ['autoclass']);
            $wrapper->add_child($choices);
            $choices->set_source_table(class_watcher::TABLE, ['courseid' => backup::VAR_COURSEID]);
        }
        return $plugin;
    }

    /**
     * Results for recordings in the description of a section.
     *
     * @return backup_plugin_element
     */
    protected function define_section_plugin_structure() {
        return $this->define_jobs(context_course::instance($this->task->get_courseid()), (int)$this->task->get_sectionid());
    }

    /**
     * Results for recordings and texts of an activity.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        return $this->define_jobs(context::instance_by_id((int)$this->task->get_contextid()), 0);
    }

    /**
     * Jobs with all that belongs to them.
     *
     * @param context $context Activity, or course for a section.
     * @param int $sectionid Section, 0 for an activity.
     * @return backup_plugin_element
     */
    private function define_jobs(context $context, int $sectionid): backup_plugin_element {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $list = new backup_nested_element('aivideojobs');
        $job = new backup_nested_element('aivideojob', ['id'], ['userid', 'title', 'jobkind', 'language', 'sourcehash',
            'bbbrecordingid', 'chapterid', 'timecreated', 'timemodified']);
        $segments = new backup_nested_element('aivideosegments');
        $segment = new backup_nested_element('aivideosegment', ['id'], ['jobid', 'itemid', 'starttime', 'endtime', 'chapter',
            'segmenttext']);
        $checkpoints = new backup_nested_element('aivideocheckpoints');
        $checkpoint = new backup_nested_element('aivideocheckpoint', ['id'], ['jobid', 'itemid', 'question', 'visible',
            'timemodified']);

        $plugin->add_child($wrapper);
        $wrapper->add_child($list);
        $list->add_child($job);
        $job->add_child($segments);
        $segments->add_child($segment);
        $job->add_child($checkpoints);
        $checkpoints->add_child($checkpoint);

        $withusers = (bool)$this->get_setting_value('userinfo');
        $job->set_source_array(course_copy::jobs($context, $sectionid, $withusers));
        $segment->set_source_table(jobs::SEGMENTS, ['jobid' => backup::VAR_PARENTID], 'itemid ASC');
        $checkpoint->set_source_table(chapters::TABLE, ['jobid' => backup::VAR_PARENTID], 'itemid ASC');

        if ($withusers) {
            $job->annotate_ids('user', 'userid');
        }
        $job->annotate_files('local_aivideo', captions::AREA, 'id');
        $job->annotate_files('local_aivideo', narrations::AREA, 'id');
        return $plugin;
    }
}
