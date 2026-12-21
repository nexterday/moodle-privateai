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

use local_privateai\form\context_settings_form;
use local_privateai\form\setup_form;
use local_privateai\local\context_settings;
use local_privateai\local\index_build;
use local_privateai\local\policy;
use local_privateai\local\presets;
use local_privateai\local\setup_steps;

#[\PHPUnit\Framework\Attributes\CoversClass(form\setup_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(form\context_settings_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(local\presets::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(local\setup_steps::class)]
/**
 * Setup wizard and the explained switches it shares with the course settings.
 *
 * @covers     \local_privateai\form\setup_form
 * @covers     \local_privateai\form\context_settings_form
 * @covers     \local_privateai\form\explained_switch
 * @covers     \local_privateai\local\presets
 * @covers     \local_privateai\local\setup_steps
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class setup_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Send a step the way the page does.
     *
     * @param string $step Step.
     * @param array $data Fields.
     * @return array Response of the form, or an empty array when it was not accepted.
     */
    private function submit(string $step, array $data): array {
        $data = setup_form::mock_ajax_submit(['step' => $step] + $data);
        $response = $this->ws('core_form_dynamic_form', ['formdata' => http_build_query($data, '', '&'),
            'form' => setup_form::class]);
        $this->assertFalse($response['error'], json_encode($response));
        return $response['data']['submitted'] ? json_decode($response['data']['data'], true) : [];
    }

    /**
     * Every step shows its form.
     */
    public function test_steps_render(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (setup_steps::STEPS as $step) {
            $html = setup_form::for_step($step)->render();
            $this->assertStringContainsString('value="' . $step . '"', $html);
            $this->assertStringNotContainsString('[[', $html, $step);
        }
        $this->assertSame('', setup_steps::next('finish'));
        $this->assertSame('server', setup_steps::next('profile'));
    }

    /**
     * From the first step to the index.
     */
    public function test_wizard(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
        $sink = $this->redirectEvents();

        $this->assertSame('server', $this->submit('profile', ['profile' => 'tiny', 'preset' => 'school'])['next']);
        $this->assertSame('qwen2.5:1.5b', config::chat_model());
        $this->assertSame(30, config::rate_limit());
        $this->assertSame('school', config::get('preset'));

        $this->assertSame([], $this->submit('server', ['endpoint' => 'http://8.8.8.8:11434']));
        $this->assertTrue($this->submit('server', ['endpoint' => 'http://10.0.0.5:11434/'])['ok']);
        $this->assertSame('http://10.0.0.5:11434', config::endpoint());
        set_config('curlsecurityblockedhosts', '10.0.0.0/8');
        $this->assertFalse($this->submit('server', ['endpoint' => 'http://10.0.0.5:11434'])['ok']);

        $models = ['chatmodel' => 'llama3.2', 'embedmodel' => 'nomic-embed-text', 'visionmodel' => '', 'embeddingdims' => 768];
        $this->submit('models', $models);
        $this->assertSame(0, config::generation());
        // Nothing is indexed yet, so another search model is used at once.
        $this->submit('models', ['embedmodel' => 'bge-m3'] + $models);
        $this->assertSame(['bge-m3', 1024, 1], [config::embed_model(), config::embedding_dims(), config::generation()]);
        $this->assertNull(index_build::get());

        $this->submit('knowledge', ['source_courses' => 1, 'source_files' => 0, 'backend' => 'moodle']);
        $this->assertTrue(config::source_enabled('courses'));
        $this->assertFalse(config::source_enabled('files'));

        $features = [];
        foreach (context_settings::FEATURES as $feature) {
            $features['feature_' . $feature] = (int)in_array($feature, ['chat', 'socratic'], true);
        }
        $this->submit('people', $features + ['coursepolicy' => 'optin', 'ratelimit' => -5, 'storehistory' => 0]);
        $this->assertSame('chat,socratic', config::get('sitefeatures'));
        $this->assertSame('0', config::get('ratelimit'));

        $this->assertSame('', $this->submit('finish', ['enabled' => 1, 'indexnow' => 1])['next']);
        $this->assertTrue(config::is_enabled());
        $this->assertTrue($DB->record_exists('task_adhoc', ['component' => 'local_privateai']));
        $steps = array_filter($sink->get_events(), fn($e): bool => $e instanceof event\setup_completed);
        $this->assertCount(8, $steps);
    }

    /**
     * Only administrators may use the wizard.
     */
    public function test_wizard_access(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $data = setup_form::mock_ajax_submit(['step' => 'finish', 'enabled' => 1]);
        $response = $this->ws('core_form_dynamic_form', ['formdata' => http_build_query($data, '', '&'),
            'form' => setup_form::class]);
        $this->assertTrue($response['error']);
        $this->assertFalse(config::is_enabled());
    }

    /**
     * Going through the wizard again keeps models that were chosen by hand.
     */
    public function test_same_profile_keeps_models(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->submit('profile', ['profile' => 'small', 'preset' => '']);
        set_config('chatmodel', 'my-model', 'local_privateai');
        $this->submit('profile', ['profile' => 'small', 'preset' => '']);
        $this->assertSame('my-model', config::chat_model());
        $this->pai()->create_chunk(['courseid' => 2, 'chunktext' => 'The median.']);
        $this->submit('profile', ['profile' => 'gpu', 'preset' => '']);
        $this->assertSame('qwen2.5:14b', config::chat_model());
        // The index in use needs its model until the new index is ready, and saving the next step does not stop that.
        $this->assertSame('nomic-embed-text', config::embed_model());
        $this->assertSame('bge-m3', index_build::pending()['model']);
        $this->assertStringContainsString('value="bge-m3"', setup_form::for_step('models')->render());
    }

    /**
     * The preview says what applying a preset does.
     */
    public function test_presets(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach (array_keys(presets::PRESETS) as $preset) {
            $before = presets::preview($preset);
            presets::apply($preset);
            $after = presets::preview($preset);
            $this->assertSame(array_column($before, 'after'), array_column($after, 'before'), $preset);
            $this->assertNotContains(true, array_column($after, 'changed'), $preset);
        }
        // The last one, for exams, switched the safety control on, and a milder preset leaves it on.
        $this->assertTrue(policy::is_grounded_only());
        presets::apply('university');
        $this->assertTrue(policy::is_grounded_only());
        $this->assertSame('tutor', context_settings::site_default('defaultmode'));
    }

    /**
     * A preset does not touch safety controls for people who may not use them.
     */
    public function test_preset_without_breakers(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        presets::apply('exam');
        $this->assertFalse(policy::is_grounded_only());
        $this->expectException(\invalid_parameter_exception::class);
        presets::apply('unknown');
    }

    /**
     * Course switches explain themselves, keep "Inherit" and stay locked when the administrator says so.
     */
    public function test_course_switches(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        $this->setAdminUser();
        $PAGE->set_url('/local/privateai/course_settings.php');
        set_config('teacheroverride', 'persona', 'local_privateai');
        $context = \context_course::instance($course->id);
        $custom = ['context' => $context, 'parent' => context_settings::resolve(\context_system::instance())];
        $form = new context_settings_form(null, $custom);
        $form->set_data(context_settings_form::to_form(['enabled' => 0]));
        $html = $form->render();
        $this->assertStringContainsString(s(get_string('cfg_enabled_why', 'local_privateai')), $html);
        $this->assertStringContainsString(s(get_string('feature_chat_impact', 'local_privateai')), $html);
        $this->assertMatchesRegularExpression('/<select[^>]*name="s_enabled".*?<option value="0"\s+selected/s', $html);
        $this->assertStringNotContainsString('<select name="s_feature_chat"', $html);
        $this->assertDoesNotMatchRegularExpression('/<select[^>]*name="s_feature_chat"/', $html);

        context_settings_form::mock_submit(['contextid' => $context->id, 's_enabled' => '0', 's_tone' => 'formal']);
        $data = (new context_settings_form(null, $custom))->get_data();
        $values = context_settings_form::to_overrides($data, $context);
        $this->assertSame(['0', 'formal'], [$values['enabled'], $values['tone']]);
        $this->assertArrayNotHasKey('feature_chat', $values);
    }
}
