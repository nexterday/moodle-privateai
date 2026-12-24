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

namespace local_privateai\local;

/**
 * Settings create_module() needs for new activities, with sensible defaults for each activity type.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity_settings {
    /**
     * Settings every activity type has.
     *
     * @param \stdClass $course Course.
     * @param string $modname Activity type.
     * @param int $section Section number.
     * @param string $name Name.
     * @param string $intro Description as HTML.
     * @return array
     */
    public static function common(\stdClass $course, string $modname, int $section, string $name, string $intro): array {
        return [
            'modulename' => $modname,
            'course' => $course->id,
            'section' => $section,
            'visible' => 1,
            'visibleoncoursepage' => 1,
            'cmidnumber' => '',
            'groupmode' => NOGROUPS,
            'groupingid' => 0,
            'name' => $name,
            'introeditor' => ['text' => $intro, 'format' => FORMAT_HTML, 'itemid' => 0],
        ];
    }

    /**
     * A page.
     *
     * @param string $content Content as HTML.
     * @return array
     */
    public static function page(string $content): array {
        global $CFG;
        require_once($CFG->libdir . '/resourcelib.php');
        return ['content' => $content, 'contentformat' => FORMAT_HTML, 'display' => RESOURCELIB_DISPLAY_OPEN,
            'printintro' => 0, 'printlastmodified' => 0];
    }

    /**
     * A forum for general use, without grades and forced subscription.
     *
     * @return array
     */
    public static function forum(): array {
        return ['type' => 'general', 'forcesubscribe' => 0, 'assessed' => 0, 'scale' => 0, 'grade_forum' => 0];
    }

    /**
     * A practice quiz with every review option on after the attempt.
     *
     * @return array
     */
    public static function quiz(): array {
        $settings = ['timeopen' => 0, 'timeclose' => 0, 'preferredbehaviour' => 'deferredfeedback', 'attempts' => 0,
            'attemptonlast' => 0, 'grademethod' => 1, 'decimalpoints' => 2, 'questiondecimalpoints' => -1,
            'questionsperpage' => 1, 'shuffleanswers' => 1, 'sumgrades' => 0, 'grade' => 10, 'timelimit' => 0,
            'overduehandling' => 'autosubmit', 'graceperiod' => 0, 'quizpassword' => '', 'subnet' => '', 'browsersecurity' => '-',
            'delay1' => 0, 'delay2' => 0, 'showuserpicture' => 0, 'showblocks' => 0, 'navmethod' => 'free'];
        $options = ['attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback', 'generalfeedback', 'rightanswer',
            'overallfeedback'];
        foreach ($options as $option) {
            foreach (['immediately', 'open', 'closed'] as $time) {
                $settings[$option . $time] = 1;
            }
        }
        return $settings;
    }

    /**
     * An assignment for a text or files, without dates.
     *
     * @return array
     */
    public static function assign(): array {
        return ['alwaysshowdescription' => 1, 'submissiondrafts' => 0, 'requiresubmissionstatement' => 0,
            'sendnotifications' => 0, 'sendstudentnotifications' => 1, 'sendlatenotifications' => 0, 'duedate' => 0,
            'allowsubmissionsfromdate' => 0, 'grade' => 100, 'cutoffdate' => 0, 'gradingduedate' => 0, 'teamsubmission' => 0,
            'requireallteammemberssubmit' => 0, 'teamsubmissiongroupingid' => 0, 'blindmarking' => 0,
            'attemptreopenmethod' => 'untilpass', 'maxattempts' => 1, 'markingworkflow' => 0, 'markingallocation' => 0,
            'markinganonymous' => 0, 'markercount' => 0, 'optionalmarkercount' => 0, 'multimarkmethod' => null,
            'multimarkrounding' => null, 'activityformat' => 0, 'timelimit' => 0, 'submissionattachments' => 0,
            'assignsubmission_onlinetext_enabled' => 1, 'assignsubmission_file_enabled' => 1,
            'assignsubmission_file_maxfiles' => 3, 'assignsubmission_file_maxsizebytes' => 0,
            'assignsubmission_file_filetypes' => '', 'assignfeedback_comments_enabled' => 1];
    }

    /**
     * A practice lesson: no grade, and learners may repeat it.
     *
     * @return array
     */
    public static function lesson(): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $site = get_config('mod_lesson');
        return ['progressbar' => 1, 'ongoing' => 0, 'displayleft' => $site->displayleftmenu ?? 0, 'displayleftif' => 0,
            'slideshow' => 0, 'maxanswers' => $site->maxanswers ?? 5, 'feedback' => $site->defaultfeedback ?? 0,
            'activitylink' => 0, 'available' => 0, 'deadline' => 0, 'usepassword' => 0, 'password' => '', 'dependency' => 0,
            'timespent' => 0, 'completed' => 0, 'gradebetterthan' => 0, 'modattempts' => 1, 'review' => 0, 'maxattempts' => 0,
            'nextpagedefault' => 0, 'maxpages' => 0, 'practice' => 1, 'custom' => 0, 'retake' => 1, 'usemaxgrade' => 0,
            'minquestions' => 0, 'grade' => 0, 'timelimit' => 0, 'mediafile' => file_get_unused_draft_itemid()];
    }

    /**
     * An H5P activity.
     *
     * @param int $draftid Draft area that holds the package.
     * @return array
     */
    public static function h5pactivity(int $draftid): array {
        $core = (new \core_h5p\factory())->get_core();
        return ['packagefile' => $draftid, 'grade' => 0, 'enabletracking' => 1,
            'grademethod' => \mod_h5pactivity\local\manager::GRADEHIGHESTATTEMPT,
            'reviewmode' => \mod_h5pactivity\local\manager::REVIEWCOMPLETION,
            'displayoptions' => \core_h5p\helper::get_display_options($core, \core_h5p\helper::decode_display_options($core))];
    }
}
