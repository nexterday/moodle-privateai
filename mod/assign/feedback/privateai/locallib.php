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

use assignfeedback_privateai\local\ai_log;
use assignfeedback_privateai\local\drafter;
use assignfeedback_privateai\local\drafts;
use assignfeedback_privateai\local\gate;
use assignfeedback_privateai\local\hints;
use assignfeedback_privateai\local\requests;
use assignfeedback_privateai\output\panel;

/**
 * Feedback drafted with Private AI, in the grading panel of assignments.
 *
 * The plugin shows drafts to graders. What learners read is stored by the rubric, the marking guide and the feedback comments,
 * once a grader has taken a draft over and saved the form.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_feedback_privateai extends assign_feedback_plugin {
    #[\Override]
    public function get_name() {
        return get_string('pluginname', 'assignfeedback_privateai');
    }

    #[\Override]
    public function get_settings(MoodleQuickForm $mform) {
        $c = 'assignfeedback_privateai';
        $isnew = !$this->assignment->has_instance();
        $mform->addElement('textarea', $c . '_guidance', get_string('guidance', $c), ['rows' => 4, 'cols' => 60]);
        $mform->setType($c . '_guidance', PARAM_TEXT);
        $mform->addHelpButton($c . '_guidance', 'guidance', $c);
        $mform->setDefault($c . '_guidance', $isnew ? '' : (string)$this->get_config('guidance'));
        $mform->hideIf($c . '_guidance', $c . '_enabled', 'notchecked');
        $mform->addElement('selectyesno', $c . '_transparency', get_string('transparency', $c));
        $mform->addHelpButton($c . '_transparency', 'transparency', $c);
        $mform->setDefault($c . '_transparency', $isnew ? 0 : (int)$this->get_config('transparency'));
        $mform->hideIf($c . '_transparency', $c . '_enabled', 'notchecked');
        if (hints::is_allowed()) {
            $this->hint_settings($mform, $isnew);
        }
    }

    /**
     * Settings of the hints for learners.
     *
     * @param MoodleQuickForm $mform Form.
     * @param bool $isnew Whether the assignment is being created.
     */
    private function hint_settings(MoodleQuickForm $mform, bool $isnew): void {
        $c = 'assignfeedback_privateai';
        $days = [];
        foreach (hints::DAYS as $number) {
            $days[$number] = get_string($number ? 'hints:daysbefore' : 'hints:toend', $c, $number);
        }
        $mform->addElement('selectyesno', $c . '_hints', get_string('hints:setting', $c));
        $mform->addElement(
            'select',
            $c . '_hintstries',
            get_string('hints:tries', $c),
            array_combine(range(1, hints::MOST_TRIES), range(1, hints::MOST_TRIES))
        );
        $mform->addElement('select', $c . '_hintsdays', get_string('hints:days', $c), $days);
        $mform->addElement('selectyesno', $c . '_hintsshared', get_string('hints:sharedsetting', $c));
        foreach (['hints' => 0, 'hintstries' => hints::TRIES, 'hintsdays' => 0, 'hintsshared' => 0] as $name => $default) {
            $stored = $isnew ? false : $this->get_config($name);
            $mform->setDefault($c . '_' . $name, $stored === false ? $default : (int)$stored);
            $mform->hideIf($c . '_' . $name, $c . '_enabled', 'notchecked');
            if ($name !== 'hints') {
                $mform->hideIf($c . '_' . $name, $c . '_hints', 'eq', 0);
            }
        }
        $mform->addHelpButton($c . '_hints', 'hints:setting', $c);
        $mform->addHelpButton($c . '_hintsdays', 'hints:days', $c);
        $mform->addHelpButton($c . '_hintsshared', 'hints:sharedsetting', $c);
    }

    #[\Override]
    public function save_settings(stdClass $formdata) {
        $this->set_config('guidance', trim($formdata->assignfeedback_privateai_guidance ?? ''));
        $this->set_config('transparency', empty($formdata->assignfeedback_privateai_transparency) ? 0 : 1);
        if (hints::is_allowed()) {
            $c = 'assignfeedback_privateai_';
            $value = static fn(string $name, int $default): int => (int)($formdata->{$c . $name} ?? $default);
            $this->set_config('hints', $value('hints', 0) ? 1 : 0);
            $this->set_config('hintstries', min(hints::MOST_TRIES, max(1, $value('hintstries', hints::TRIES))));
            $this->set_config('hintsdays', in_array($value('hintsdays', 0), hints::DAYS, true) ? $value('hintsdays', 0) : 0);
            $this->set_config('hintsshared', $value('hintsshared', 0) ? 1 : 0);
        }
        return true;
    }

    /**
     * Settings for web services. Learners can call them, and the notes for AI may hold the solution.
     *
     * @return array
     */
    #[\Override]
    public function get_config_for_external() {
        return [];
    }

    #[\Override]
    public function get_form_elements_for_user($grade, MoodleQuickForm $mform, stdClass $data, $userid) {
        global $PAGE;
        if (!gate::is_learner($this->assignment, (int)$userid)) {
            // Moodle opens this form also for learners of other groups.
            return false;
        }
        $renderer = $PAGE->get_renderer('core');
        $panel = new panel($this->assignment, (int)$userid, (int)($grade->attemptnumber ?? -1));
        $context = $panel->export_for_template($renderer);
        $mform->addElement(
            'static',
            'assignfeedbackprivateai',
            $this->get_name(),
            $renderer->render_from_template('assignfeedback_privateai/panel', $context)
        );
        $mform->addElement('hidden', 'assignfeedbackprivateai_used', '');
        $mform->setType('assignfeedbackprivateai_used', PARAM_SEQUENCE);
        $PAGE->requires->js_call_amd('assignfeedback_privateai/grading', 'init');
        return true;
    }

    /**
     * Drafts the grader took into the form.
     *
     * @param stdClass $data Data of the form.
     * @return int[]
     */
    private function used(stdClass $data): array {
        return array_filter(array_map('intval', explode(',', (string)($data->assignfeedbackprivateai_used ?? ''))));
    }

    #[\Override]
    public function is_feedback_modified(stdClass $grade, stdClass $data) {
        return (bool)$this->used($data);
    }

    #[\Override]
    public function save(stdClass $grade, stdClass $data) {
        global $USER;
        $submission = gate::submission($this->assignment, (int)$grade->userid, (int)$grade->attemptnumber);
        if ($submission && gate::is_learner($this->assignment, (int)$grade->userid)) {
            drafts::approve($this->assignment, $submission, $this->used($data), (int)$USER->id);
        }
        return true;
    }

    /**
     * Always empty for the assignment, so learners never see a trace of drafts.
     *
     * @param stdClass $grade Grade.
     * @return bool
     */
    #[\Override]
    public function is_empty(stdClass $grade) {
        return true;
    }

    #[\Override]
    public function has_user_summary() {
        return false;
    }

    #[\Override]
    public function view_header() {
        return $this->hints_header() . $this->log_header();
    }

    /**
     * Offer hints to a learner, and tell teachers when hints cannot work yet.
     *
     * @return string
     */
    private function hints_header(): string {
        global $OUTPUT, $USER;
        if (!isloggedin() || !hints::is_on($this->assignment)) {
            return '';
        }
        $ready = (bool)hints::criteria($this->assignment);
        $learner = !$this->assignment->can_grade();
        $offer = $learner && $ready && (hints::state($this->assignment, (int)$USER->id)['reason'] !== get_string(
            'hints:closed',
            'assignfeedback_privateai'
        ) || hints::of_learner($this->assignment, (int)$USER->id));
        if (!$offer && ($learner || $ready)) {
            return '';
        }
        $data = ['learner' => $learner, 'url' => hints::url($this->assignment)->out(false)];
        return $OUTPUT->render_from_template('assignfeedback_privateai/hints_link', $data);
    }

    /**
     * Ask a learner how they used AI.
     *
     * @return string
     */
    private function log_header(): string {
        global $OUTPUT, $USER;
        $userid = (int)$USER->id;
        if ($this->assignment->can_grade() || !ai_log::is_on($this->assignment) || !isloggedin()) {
            return '';
        }
        $entries = ai_log::entries((int)$this->assignment->get_instance()->id, [$userid]);
        if (!$entries && !ai_log::is_open($this->assignment, $userid)) {
            return '';
        }
        $url = new moodle_url('/mod/assign/feedback/privateai/log.php', ['id' => $this->assignment->get_course_module()->id]);
        return $OUTPUT->render_from_template(
            'assignfeedback_privateai/log_link',
            ['count' => count($entries), 'url' => $url->out(false)]
        );
    }

    #[\Override]
    public function get_grading_actions() {
        global $USER;
        return gate::can_draft($this->assignment, (int)$USER->id)
            ? ['overview' => get_string('overview', 'assignfeedback_privateai')] : [];
    }

    #[\Override]
    public function view_page($action) {
        redirect($this->overview_url());
    }

    #[\Override]
    public function get_grading_batch_operation_details() {
        global $USER;
        if (
            !gate::can_draft($this->assignment, (int)$USER->id)
                || gate::obstacle($this->assignment->get_context(), (int)$USER->id, drafter::TASK)['message'] !== ''
        ) {
            return [];
        }
        return [(object)[
            'key' => 'draft',
            'label' => get_string('batch:label', 'assignfeedback_privateai'),
            'icon' => 'i/edit',
            'confirmationtitle' => get_string('batch:title', 'assignfeedback_privateai'),
            'confirmationquestion' => get_string('batch:question', 'assignfeedback_privateai'),
            'confirmationyes' => get_string('batch:start', 'assignfeedback_privateai'),
        ]];
    }

    #[\Override]
    public function grading_batch_operation($action, $users) {
        global $USER;
        require_sesskey();
        gate::require_draft($this->assignment);
        $mine = array_intersect(array_map('intval', $users), gate::learners($this->assignment));
        $count = $action === 'draft' ? requests::add($this->assignment, $mine, (int)$USER->id) : 0;
        redirect($this->overview_url(), $count ? get_string('overview:added', 'assignfeedback_privateai', $count)
            : get_string('overview:nothing', 'assignfeedback_privateai'));
    }

    /**
     * Page with the state of all drafts.
     *
     * @return moodle_url
     */
    private function overview_url(): moodle_url {
        return new moodle_url(
            '/mod/assign/feedback/privateai/overview.php',
            ['id' => $this->assignment->get_course_module()->id]
        );
    }

    #[\Override]
    public function delete_instance() {
        global $DB;
        foreach ([drafts::TABLE, requests::TABLE, ai_log::TABLE, hints::TABLE] as $table) {
            $DB->delete_records($table, ['assignment' => $this->assignment->get_instance()->id]);
        }
        return true;
    }
}
