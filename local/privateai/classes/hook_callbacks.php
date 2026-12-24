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

namespace local_privateai;

use local_privateai\hook\register_extensions;
use local_privateai\local\context_settings;
use local_privateai\local\policy;
use local_privateai\local\teacher_questions;

/**
 * Hook listeners.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /** @var string[] Page types where the assistant never appears (assessments in progress and similar). */
    private const EXCLUDED_PAGETYPES = ['mod-quiz-attempt', 'mod-quiz-summary', 'mod-quiz-startattempt',
        'mod-assign-editsubmission', 'mod-aisimulator-attempt',
        'login-index', 'admin-', 'local-privateai-'];

    /** @var string[] Layouts without the assistant. */
    private const EXCLUDED_LAYOUTS = ['secure', 'embedded', 'popup', 'print', 'maintenance', 'redirect', 'frametop'];

    /**
     * Add the assistant drawer, the quiz review coach button and checkpoint support to course pages.
     *
     * @param \core\hook\output\before_footer_html_generation $hook Hook.
     */
    public static function before_footer_html_generation(\core\hook\output\before_footer_html_generation $hook): void {
        global $PAGE, $USER;
        if (
            during_initial_install() || !config::is_enabled() || !isloggedin() || isguestuser()
                || !config::get('showdrawer', 1)
        ) {
            return;
        }
        if (in_array($PAGE->pagelayout, self::EXCLUDED_LAYOUTS, true)) {
            return;
        }
        foreach (self::EXCLUDED_PAGETYPES as $excluded) {
            if (str_starts_with((string)$PAGE->pagetype, $excluded)) {
                return;
            }
        }
        try {
            $data = self::drawer_data($PAGE, (int)$USER->id);
        } catch (\Throwable $e) {
            debugging('local_privateai: drawer not added: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return;
        }
        if ($data === null) {
            return;
        }
        $output = $hook->renderer;
        $hook->add_html($output->render_from_template('local_privateai/drawer', $data));
        $PAGE->requires->js_call_amd('local_privateai/drawer', 'init');
    }

    /**
     * Lead from the long core page with every setting of the plugin to the Settings Studio.
     *
     * This has to happen before the page starts: Moodle 5.3 prints parts of it ahead of the HTTP headers. Other people
     * keep the core page, because it also lists the pages they may open. The single settings pages stay reachable, so
     * admin search works as usual.
     *
     * @param \core\hook\after_config $hook Hook.
     */
    public static function after_config(\core\hook\after_config $hook): void {
        global $SCRIPT;
        if (CLI_SCRIPT || AJAX_SCRIPT || !self::is_settings_category((string)$SCRIPT)) {
            return;
        }
        if (!data_submitted() && has_capability('moodle/site:config', \context_system::instance())) {
            redirect(new \moodle_url('/local/privateai/settings_studio.php'));
        }
    }

    /**
     * Whether the request is for the core page with every setting of this plugin.
     *
     * @param string $script Script that runs, relative to the site address.
     * @return bool
     */
    public static function is_settings_category(string $script): bool {
        // The first check is all that other pages pay for.
        return $script === '/admin/category.php' && optional_param('category', '', PARAM_SAFEDIR) === 'local_privateai';
    }

    /**
     * Tell staff on every page that a breaker is on, so nobody wonders why the assistant rests.
     *
     * @param \core\hook\output\after_http_headers $hook Hook.
     */
    public static function after_http_headers(\core\hook\output\after_http_headers $hook): void {
        global $PAGE;
        if (during_initial_install() || !config::is_enabled() || !isloggedin() || isguestuser()) {
            return;
        }
        if (in_array($PAGE->pagelayout, array_merge(self::EXCLUDED_LAYOUTS, ['login']), true)) {
            return;
        }
        $data = local\breaker_notice::export($PAGE->context);
        if ($data) {
            $hook->add_html($hook->renderer->render_from_template('local_privateai/breaker_notice', $data));
        }
    }

    /**
     * Template context for the drawer on the current page, or null when it should not show.
     *
     * @param \moodle_page $page Page.
     * @param int $userid User id.
     * @return array|null
     */
    public static function drawer_data(\moodle_page $page, int $userid): ?array {
        $course = $page->course;
        $courseid = (int)($course->id ?? 0);
        $context = $page->context;
        $cmid = $page->cm ? (int)$page->cm->id : 0;
        if ($courseid && $courseid !== (int)SITEID) {
            $coursecontext = \context_course::instance($courseid);
            if (!has_capability('local/privateai:use', $coursecontext)) {
                return null;
            }
            $settingscontext = $cmid ? \context_module::instance($cmid) : $coursecontext;
            if (!context_settings::is_available($settingscontext, 'chat')) {
                return null;
            }
        } else if (
            config::get('drawerdashboard', 1) && in_array($page->pagetype, ['my-index', 'site-index', 'course-index',
                'course-index-category', 'my-courses', 'calendar-view', 'grade-report-overview-index'], true)
        ) {
            if (!context_collector::get_accessible_course_ids($userid)) {
                return null;
            }
            $courseid = 0;
            $cmid = 0;
            $settingscontext = \context_system::instance();
        } else {
            return null;
        }
        $settings = context_settings::resolve($settingscontext);
        $hasdesk = !$courseid && local\desk::is_enabled();
        $attemptid = 0;
        if ($page->pagetype === 'mod-quiz-review' && !empty($settings['feature_quizcoach'])) {
            $attemptid = optional_param('attempt', 0, PARAM_INT);
        }
        $suggestions = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$settings['suggestions']) ?: [])));
        if (!$suggestions) {
            $suggestions = $cmid
                ? [get_string('suggest:explainpage', 'local_privateai'), get_string('suggest:keypoints', 'local_privateai')]
                : [get_string('suggest:deadlines', 'local_privateai'), get_string('suggest:startwhere', 'local_privateai')];
        }
        $name = trim((string)$settings['assistantname']) ?: get_string('assistantdefaultname', 'local_privateai');
        $studytools = $courseid && !empty($settings['feature_studytools']);
        return [
            'uniqid' => \html_writer::random_id('lpai'),
            'courseid' => $courseid,
            'cmid' => $cmid,
            'contextid' => (int)$page->context->id,
            'desk' => $hasdesk,
            'systemcontextid' => \context_system::instance()->id,
            'attemptid' => $attemptid,
            'assistantname' => format_string($name),
            'welcome' => trim((string)$settings['welcome']) !== '' ? format_text((string)$settings['welcome'], FORMAT_PLAIN)
                : get_string('drawer:welcome', 'local_privateai', format_string($name)),
            'suggestions' => array_map(fn($s) => ['text' => $s], array_slice($suggestions, 0, 4)),
            'socratic' => !empty($settings['feature_socratic']),
            'defaultsocratic' => $settings['defaultmode'] === 'socratic',
            'studytools' => $studytools,
            'maps' => $studytools && api::get_engine_state(local\concept_map::TASK)['ready'],
            'askteacher' => $courseid && !empty($settings['feature_askteacher'])
                && teacher_questions::can_ask(\context_course::instance($courseid), $userid),
            'reportable' => $courseid && local\insights::takes_reports($settings),
            'streammode' => config::stream_mode(),
            'fullpageurl' => (new \moodle_url('/local/privateai/index.php', $courseid ? ['courseid' => $courseid]
                : []))->out(false),
            'canconfigure' => $courseid && has_capability('local/privateai:configure', $context),
            'configureurl' => $courseid ? (new \moodle_url(
                '/local/privateai/course_settings.php',
                ['contextid' => $settingscontext->id]
            ))->out(false) : '',
            'resting' => policy::get_state($userid, $settingscontext)['message'],
            'local' => backend\factory::for_purpose('chat', 'local_privateai', $courseid)->is_local(),
        ];
    }

    /**
     * Register the built-in extensions.
     *
     * @param register_extensions $hook Hook.
     */
    public static function register_extensions(register_extensions $hook): void {
        $hook->add_source_provider(new source\book_provider());
    }
}
