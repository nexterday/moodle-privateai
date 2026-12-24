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

namespace local_privateai\form;

use core_form\dynamic_form;
use local_privateai\config;
use local_privateai\local\context_settings;
use local_privateai\local\diagnostics;
use local_privateai\local\http_security;
use local_privateai\local\index_build;
use local_privateai\local\model_catalogue;
use local_privateai\local\presets;
use local_privateai\local\setup_steps;
use local_privateai\server_exception;

/**
 * One step of the setup wizard. The page loads and saves the steps without a reload, see local_privateai/stepper.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup_form extends dynamic_form {
    use explained_switch;

    /**
     * Form for a step.
     *
     * @param string $step Step.
     * @return self
     */
    public static function for_step(string $step): self {
        $form = new self(null, null, 'post', '', [], true, ['step' => $step]);
        $form->set_data_for_dynamic_submission();
        return $form;
    }

    #[\Override]
    protected function get_context_for_dynamic_submission(): \context {
        return \context_system::instance();
    }

    #[\Override]
    protected function check_access_for_dynamic_submission(): void {
        require_capability('moodle/site:config', \context_system::instance());
    }

    #[\Override]
    protected function get_page_url_for_dynamic_submission(): \moodle_url {
        return new \moodle_url('/local/privateai/setup.php', ['step' => $this->step()]);
    }

    #[\Override]
    public function set_data_for_dynamic_submission(): void {
        // Every element carries its current value as default.
    }

    #[\Override]
    public function process_dynamic_submission(): array {
        $step = $this->step();
        $data = $this->get_data();
        if ($step === 'profile') {
            $data->profile = $this->choice('profile');
            $data->preset = $this->choice('preset');
        }
        setup_steps::save($step, $data);
        $next = setup_steps::next($step);
        if ($next === '') {
            \core\notification::success(get_string($data->enabled ? 'setup:done' : 'setup:doneoff', 'local_privateai'));
        }
        $blocked = $step === 'server' && http_security::is_blocked(config::endpoint() . '/api/version');
        return [
            'next' => $next,
            'ok' => !$blocked,
            'message' => get_string($blocked ? 'setup:savedblocked' : 'setup:saved', 'local_privateai'),
            'url' => (new \moodle_url('/local/privateai/missioncontrol.php'))->out(false),
        ];
    }

    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $step = $this->step();
        $mform->addElement('hidden', 'step', $step);
        $mform->setType('step', PARAM_ALPHA);
        $this->html(\html_writer::tag('p', get_string('setup:' . $step . '_intro', 'local_privateai'), ['class' => 'lead']));
        match ($step) {
            'profile' => $this->define_profile(),
            'server' => $this->define_server(),
            'models' => $this->define_models(),
            'knowledge' => $this->define_knowledge(),
            'people' => $this->define_people(),
            'finish' => $this->define_finish(),
        };
        $this->html($this->template('setup_buttons', [
            'first' => $step === setup_steps::STEPS[0],
            'submit' => get_string($step === 'finish' ? 'setup:finishbutton' : 'setup:savecontinue', 'local_privateai'),
            'laterurl' => (new \moodle_url('/local/privateai/missioncontrol.php'))->out(false),
        ]));
    }

    /**
     * Hardware and kind of institution.
     */
    private function define_profile(): void {
        $c = 'local_privateai';
        $profiles = [];
        foreach (diagnostics::PROFILES as $profile => $values) {
            $profiles[] = ['value' => $profile, 'label' => get_string('profile:' . $profile, $c),
                'about' => get_string('profile:' . $profile . '_desc', $c), 'detail' => $this->model_label($values['chatmodel']),
                'checked' => $profile === $this->choice('profile')];
        }
        $used = (string)config::get('preset', '');
        $presets = [['value' => '', 'label' => get_string('preset:none', $c), 'about' => get_string('preset:none_desc', $c),
            'checked' => $this->choice('preset') === '']];
        foreach (array_keys(presets::PRESETS) as $preset) {
            $presets[] = ['value' => $preset, 'label' => get_string('preset:' . $preset, $c),
                'about' => get_string('preset:' . $preset . '_desc', $c), 'checked' => $this->choice('preset') === $preset,
                'used' => $preset === $used, 'preview' => ['rows' => presets::preview($preset)]];
        }
        $this->html($this->template('setup_profile', ['profiles' => $profiles, 'presets' => $presets,
            'autoselect' => !config::get('setupcomplete') && !config::get('setupprofile')]));
    }

    /**
     * Name of a model, with a note when its licence does not allow commercial use.
     *
     * @param string $model Model.
     * @return string
     */
    private function model_label(string $model): string {
        $tags = model_catalogue::get($model)['tags'] ?? [];
        return in_array('noncommercial', $tags, true)
            ? $model . ' (' . get_string('modeltag:noncommercial', 'local_privateai') . ')' : $model;
    }

    /**
     * Address of the AI server.
     */
    private function define_server(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $mform->addElement('text', 'endpoint', get_string('endpoint', $c), ['size' => 50]);
        $mform->setType('endpoint', PARAM_URL);
        $mform->setDefault('endpoint', config::endpoint());
        $mform->addHelpButton('endpoint', 'endpoint', $c);
        $mform->addRule('endpoint', null, 'required', null, 'client');
        $this->html($this->template('setup_server', [
            'blocked' => http_security::is_blocked(config::endpoint() . '/api/version'),
            'canundo' => http_security::can_undo(),
        ]));
    }

    /**
     * Models for chat, search and images.
     */
    private function define_models(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        // While a new index is being prepared, show the model it is for: saving the old one would cancel it.
        $build = index_build::pending();
        $build = $build && !$build['connectionid'] ? $build : null;
        $models = ['chatmodel' => config::chat_model(), 'embedmodel' => $build['model'] ?? config::embed_model(),
            'visionmodel' => config::vision_model()];
        foreach ($models as $name => $model) {
            $mform->addElement('text', $name, get_string($name, $c), ['size' => 30, 'list' => 'lpai-models']);
            $mform->setType($name, PARAM_RAW_TRIMMED);
            $mform->setDefault($name, $model);
            $mform->addHelpButton($name, $name, $c);
        }
        $mform->addRule('chatmodel', null, 'required', null, 'client');
        $mform->addRule('embedmodel', null, 'required', null, 'client');
        $mform->addElement('text', 'embeddingdims', get_string('embeddingdims', $c), ['size' => 6]);
        $mform->setType('embeddingdims', PARAM_INT);
        $mform->setDefault('embeddingdims', ($build['dims'] ?? 0) ?: config::embedding_dims());
        $mform->addHelpButton('embeddingdims', 'embeddingdims', $c);
        $this->html($this->template('setup_models', [
            'modelsurl' => (new \moodle_url('/local/privateai/models.php'))->out(false),
        ]));
    }

    /**
     * Sources and storage.
     */
    private function define_knowledge(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        foreach (array_merge(config::PUBLIC_SOURCES, config::PRIVATE_SOURCES) as $source) {
            $this->add_switch('source_' . $source, 'source_' . $source, (int)config::source_enabled($source));
        }
        $mform->addElement('select', 'backend', get_string('backend', $c), [
            'moodle' => get_string('backend_moodle', $c), 'external' => get_string('backend_external', $c)]);
        $mform->setDefault('backend', config::backend());
        $mform->addHelpButton('backend', 'backend', $c);
        $fields = ['ext_host' => [PARAM_HOST, '127.0.0.1'], 'ext_port' => [PARAM_INT, 5432],
            'ext_dbname' => [PARAM_ALPHANUMEXT, 'moodle_vectors'], 'ext_user' => [PARAM_RAW_TRIMMED, 'moodle_vecuser']];
        foreach ($fields as $name => [$type, $default]) {
            $mform->addElement('text', $name, get_string($name, $c));
            $mform->setType($name, $type);
            $mform->setDefault($name, (string)config::get($name, $default));
            $mform->hideIf($name, 'backend', 'neq', 'external');
        }
        $mform->addElement('passwordunmask', 'ext_pass', get_string('ext_pass', $c));
        $mform->setType('ext_pass', PARAM_RAW);
        $mform->hideIf('ext_pass', 'backend', 'neq', 'external');
    }

    /**
     * Courses, features and limits.
     */
    private function define_people(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $mform->addElement('select', 'coursepolicy', get_string('coursepolicy', $c), [
            'optout' => get_string('coursepolicy_optout', $c), 'optin' => get_string('coursepolicy_optin', $c)]);
        $mform->setDefault('coursepolicy', (string)config::get('coursepolicy', 'optout'));
        $mform->addHelpButton('coursepolicy', 'coursepolicy', $c);
        $mform->addElement('text', 'ratelimit', get_string('ratelimit', $c), ['size' => 5]);
        $mform->setType('ratelimit', PARAM_INT);
        $mform->setDefault('ratelimit', config::rate_limit());
        $mform->addHelpButton('ratelimit', 'ratelimit', $c);
        $this->add_switch('storehistory', 'storehistory', (int)config::get('storehistory', 1));
        $mform->addElement('header', 'featureshdr', get_string('sitefeatures', $c));
        $mform->setExpanded('featureshdr', false);
        foreach (context_settings::FEATURES as $feature) {
            $this->add_switch('feature_' . $feature, 'feature_' . $feature, (int)context_settings::site_feature($feature));
        }
        $mform->closeHeaderBefore('endfeatures');
        $mform->addElement('static', 'endfeatures', '', '');
    }

    /**
     * Streaming test, switch on and first index.
     */
    private function define_finish(): void {
        $this->html($this->template('setup_streaming', []));
        $this->add_switch('enabled', 'enabled', 1);
        $this->add_switch('indexnow', 'setup:indexnow', 1);
    }

    /**
     * Add an on/off setting.
     *
     * @param string $name Field.
     * @param string $key Base of its language strings.
     * @param int $default Current value.
     */
    private function add_switch(string $name, string $key, int $default): void {
        $this->add_explained(
            $this->_form->createElement('advcheckbox', $name, '', get_string('on', 'local_privateai')),
            get_string($key, 'local_privateai'),
            $key
        );
        $this->_form->setDefault($name, $default);
    }

    /**
     * The step this form shows.
     *
     * @return string
     */
    private function step(): string {
        $step = clean_param((string)($this->_ajaxformdata['step'] ?? ''), PARAM_ALPHA);
        return in_array($step, setup_steps::STEPS, true) ? $step : setup_steps::STEPS[0];
    }

    /**
     * Chosen card. The cards are plain radio buttons, so the form does not know their value.
     *
     * @param string $name profile or preset.
     * @return string A known value; for presets also the empty string.
     */
    private function choice(string $name): string {
        $value = clean_param((string)($this->_ajaxformdata[$name] ?? ''), PARAM_ALPHA);
        if ($name === 'preset') {
            return isset(presets::PRESETS[$value]) ? $value : '';
        }
        return isset(diagnostics::PROFILES[$value]) ? $value : (string)config::get('profile', 'standard');
    }

    /**
     * Add HTML.
     *
     * @param string $html HTML.
     */
    private function html(string $html): void {
        $this->_form->addElement('html', $html);
    }

    /**
     * Render a template of the wizard.
     *
     * @param string $template Template name without the component.
     * @param array $context Context.
     * @return string
     */
    private function template(string $template, array $context): string {
        global $OUTPUT;
        return $OUTPUT->render_from_template('local_privateai/' . $template, $context);
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if ($this->step() === 'server') {
            try {
                \local_privateai\backend\base::validate_local_endpoint((string)$data['endpoint']);
            } catch (\moodle_exception $e) {
                $errors['endpoint'] = server_exception::detail_of($e);
            }
        }
        if ($this->step() === 'models' && ((int)$data['embeddingdims'] < 8 || (int)$data['embeddingdims'] > 4096)) {
            $errors['embeddingdims'] = get_string('error:dimsrange', 'local_privateai');
        }
        return $errors;
    }
}
