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

use local_privateai\config;
use local_privateai\local\context_settings;
use local_privateai\local\diagnostics;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * One step of the guided setup.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup_form extends \moodleform {
    /** @var string[] Steps in order. */
    public const STEPS = ['profile', 'server', 'models', 'knowledge', 'people', 'finish'];

    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $step = $this->_customdata['step'];
        $c = 'local_privateai';
        $mform->addElement('hidden', 'step', $step);
        $mform->setType('step', PARAM_ALPHA);
        $mform->addElement('html', \html_writer::tag('p', get_string('setup:' . $step . '_intro', $c), ['class' => 'lead']));

        switch ($step) {
            case 'profile':
                $html = '<div class="local-privateai local-privateai-profiles" role="radiogroup">';
                $current = (string)config::get('profile', 'standard');
                foreach (array_keys(diagnostics::PROFILES) as $profile) {
                    $id = 'lpai-profile-' . $profile;
                    $html .= '<label class="local-privateai-profile" for="' . $id . '">'
                        . '<input type="radio" class="form-check-input me-2" name="profile" id="' . $id . '" value="' . $profile
                            . '"'
                        . ($profile === $current ? ' checked' : '') . '> '
                        . '<strong>' . get_string('profile:' . $profile, $c) . '</strong>'
                        . '<span class="d-block mt-2">' . get_string('profile:' . $profile . '_desc', $c) . '</span>'
                        . '<span class="d-block mt-2 small">' . s(diagnostics::PROFILES[$profile]['chatmodel']) . '</span>'
                        . '</label>';
                }
                $html .= '</div>';
                $mform->addElement('html', $html);
                break;

            case 'server':
                $mform->addElement('text', 'endpoint', get_string('endpoint', $c), ['size' => 50]);
                $mform->setType('endpoint', PARAM_URL);
                $mform->setDefault('endpoint', config::endpoint());
                $mform->addHelpButton('endpoint', 'endpoint', $c);
                $mform->addRule('endpoint', null, 'required', null, 'client');
                $mform->addElement('html', '<div class="local-privateai mb-3">'
                    . '<button type="button" class="btn btn-secondary me-2" data-action="lpai-find">' . get_string(
                        'setup:find',
                        $c
                    ) . '</button>'
                    . '<button type="button" class="btn btn-secondary" data-action="lpai-ping">' . get_string('setup:test', $c)
                        . '</button>'
                    . '<div class="local-privateai-result" data-region="lpai-result" role="status" aria-live="polite">'
                    . '</div></div>');
                if (diagnostics::is_blocked_by_moodle(config::endpoint() . '/api/version')) {
                    $mform->addElement('html', \html_writer::div(get_string('setup:blocked', $c), 'alert alert-warning'));
                    $mform->addElement('advcheckbox', 'allowendpoint', '', get_string('setup:allowendpoint', $c));
                    $mform->setDefault('allowendpoint', 1);
                }
                $mform->addElement('html', \html_writer::div(get_string('setup:installhelp', $c), 'alert alert-info'));
                break;

            case 'models':
                foreach (['chatmodel', 'embedmodel', 'visionmodel'] as $name) {
                    $mform->addElement('text', $name, get_string($name, $c), ['size' => 30, 'list' => 'lpai-models']);
                    $mform->setType($name, PARAM_RAW_TRIMMED);
                    $mform->setDefault($name, (string)config::get($name, ''));
                    $mform->addHelpButton($name, $name, $c);
                }
                $mform->addRule('chatmodel', null, 'required', null, 'client');
                $mform->addRule('embedmodel', null, 'required', null, 'client');
                $mform->addElement('text', 'embeddingdims', get_string('embeddingdims', $c), ['size' => 6]);
                $mform->setType('embeddingdims', PARAM_INT);
                $mform->setDefault('embeddingdims', config::embedding_dims());
                $mform->addHelpButton('embeddingdims', 'embeddingdims', $c);
                $mform->addElement('html', '<datalist id="lpai-models"></datalist><div class="local-privateai mb-3">'
                    . '<button type="button" class="btn btn-secondary me-2" data-action="lpai-models">'
                        . get_string('setup:listmodels', $c) . '</button>'
                    . '<button type="button" class="btn btn-secondary me-2" data-action="lpai-pull">' . get_string(
                        'setup:pull',
                        $c
                    ) . '</button>'
                    . '<button type="button" class="btn btn-secondary me-2" data-action="lpai-testchat">'
                        . get_string('setup:testchat', $c) . '</button>'
                    . '<button type="button" class="btn btn-secondary" data-action="lpai-testembed">'
                        . get_string('setup:testembed', $c) . '</button>'
                    . '<div class="local-privateai-result" data-region="lpai-result" role="status" aria-live="polite">'
                    . '</div></div>');
                break;

            case 'knowledge':
                foreach (array_merge(config::PUBLIC_SOURCES, config::PRIVATE_SOURCES) as $source) {
                    $mform->addElement(
                        'advcheckbox',
                        'source_' . $source,
                        get_string('source_' . $source, $c),
                        get_string('source_' . $source . '_what', $c)
                    );
                    $mform->setDefault('source_' . $source, (int)config::source_enabled($source));
                }
                $mform->addElement('select', 'backend', get_string('backend', $c), [
                    'moodle' => get_string('backend_moodle', $c), 'external' => get_string('backend_external', $c)]);
                $mform->setDefault('backend', config::backend());
                $mform->addHelpButton('backend', 'backend', $c);
                foreach (
                    ['ext_host' => PARAM_HOST, 'ext_port' => PARAM_INT, 'ext_dbname' => PARAM_ALPHANUMEXT,
                        'ext_user' => PARAM_RAW_TRIMMED] as $name => $type
                ) {
                    $mform->addElement('text', $name, get_string($name, $c));
                    $mform->setType($name, $type);
                    $mform->setDefault($name, (string)config::get($name, ['ext_host' => '127.0.0.1', 'ext_port' => 5432,
                        'ext_dbname' => 'moodle_vectors', 'ext_user' => 'moodle_vecuser'][$name]));
                    $mform->hideIf($name, 'backend', 'neq', 'external');
                }
                $mform->addElement('passwordunmask', 'ext_pass', get_string('ext_pass', $c));
                $mform->setType('ext_pass', PARAM_RAW);
                $mform->hideIf('ext_pass', 'backend', 'neq', 'external');
                break;

            case 'people':
                $mform->addElement('select', 'coursepolicy', get_string('coursepolicy', $c), [
                    'optout' => get_string('coursepolicy_optout', $c), 'optin' => get_string('coursepolicy_optin', $c)]);
                $mform->setDefault('coursepolicy', (string)config::get('coursepolicy', 'optout'));
                $mform->addHelpButton('coursepolicy', 'coursepolicy', $c);
                $features = explode(',', (string)config::get('sitefeatures', implode(',', context_settings::FEATURES)));
                $group = [];
                foreach (context_settings::FEATURES as $feature) {
                    $group[] = $mform->createElement('advcheckbox', $feature, '', get_string('feature_' . $feature, $c));
                }
                $mform->addGroup($group, 'features', get_string('sitefeatures', $c), '<br>');
                foreach (context_settings::FEATURES as $feature) {
                    $mform->setDefault('features[' . $feature . ']', (int)in_array($feature, $features, true));
                }
                $mform->addHelpButton('features', 'sitefeatures', $c);
                $mform->addElement('text', 'ratelimit', get_string('ratelimit', $c), ['size' => 5]);
                $mform->setType('ratelimit', PARAM_INT);
                $mform->setDefault('ratelimit', config::rate_limit());
                $mform->addHelpButton('ratelimit', 'ratelimit', $c);
                $mform->addElement(
                    'advcheckbox',
                    'storehistory',
                    get_string('storehistory', $c),
                    get_string('storehistory_what', $c)
                );
                $mform->setDefault('storehistory', (int)config::get('storehistory', 1));
                break;

            case 'finish':
                $mform->addElement('advcheckbox', 'enabled', get_string('enabled', $c), get_string('enabled_what', $c));
                $mform->setDefault('enabled', 1);
                $mform->addElement('advcheckbox', 'indexnow', get_string('setup:indexnow', $c), get_string(
                    'setup:indexnow_desc',
                    $c
                ));
                $mform->setDefault('indexnow', 1);
                break;
        }

        $buttons = [];
        if ($step !== self::STEPS[0]) {
            $buttons[] = $mform->createElement('submit', 'back', get_string('previous'));
        }
        $buttons[] = $mform->createElement('submit', 'next', $step === 'finish' ? get_string('setup:finishbutton', $c)
            : get_string('setup:savecontinue', $c));
        $buttons[] = $mform->createElement('cancel', 'cancel', get_string('setup:later', $c));
        $mform->addGroup($buttons, 'buttonar', '', ' ', false);
        $mform->closeHeaderBefore('buttonar');
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!empty($data['back'])) {
            return [];
        }
        if (($data['step'] ?? '') === 'server') {
            try {
                \local_privateai\backend\base::validate_local_endpoint((string)$data['endpoint']);
            } catch (\moodle_exception $e) {
                $errors['endpoint'] = $e->getMessage();
            }
        }
        if (($data['step'] ?? '') === 'models') {
            if ((int)$data['embeddingdims'] < 8 || (int)$data['embeddingdims'] > 4096) {
                $errors['embeddingdims'] = get_string('error:dims', 'local_privateai');
            }
        }
        return $errors;
    }
}
