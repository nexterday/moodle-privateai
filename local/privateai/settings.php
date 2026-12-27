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

/**
 * Administration settings for local_privateai.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$lpaicapabilities = ['local/privateai:manage', 'local/privateai:breakers', 'local/privateai:missioncontrol'];
if ($hassiteconfig || has_any_capability($lpaicapabilities, context_system::instance())) {
    $c = 'local_privateai';
    // In older versions of Moodle the category of the local plugins exists only for people who may configure the site.
    $lpaiparent = $ADMIN->locate('localplugins') ? 'localplugins' : 'modules';
    $ADMIN->add($lpaiparent, new admin_category('local_privateai', new lang_string('pluginname', $c)));

    $ADMIN->add('local_privateai', new admin_externalpage(
        'local_privateai_missioncontrol',
        new lang_string('mc:title', $c),
        new moodle_url('/local/privateai/missioncontrol.php'),
        'local/privateai:missioncontrol'
    ));
    $ADMIN->add('local_privateai', new admin_externalpage(
        'local_privateai_setup',
        new lang_string('setup:title', $c),
        new moodle_url('/local/privateai/setup.php'),
        'moodle/site:config'
    ));
    $ADMIN->add('local_privateai', new admin_externalpage(
        'local_privateai_studio',
        new lang_string('studio:title', $c),
        new moodle_url('/local/privateai/settings_studio.php'),
        'moodle/site:config'
    ));
    $ADMIN->add('local_privateai', new admin_externalpage(
        'local_privateai_breakers',
        new lang_string('breakers:title', $c),
        new moodle_url('/local/privateai/breakers.php'),
        'local/privateai:breakers'
    ));
    $ADMIN->add('local_privateai', new admin_externalpage(
        'local_privateai_xray',
        new lang_string('xray:title', $c),
        new moodle_url('/local/privateai/xray.php'),
        'local/privateai:missioncontrol'
    ));
    $ADMIN->add('local_privateai', new admin_externalpage(
        'local_privateai_models',
        new lang_string('models:title', $c),
        new moodle_url('/local/privateai/models.php'),
        'local/privateai:manage'
    ));
    $ADMIN->add('local_privateai', new admin_externalpage(
        'local_privateai_evaluation',
        new lang_string('eval:title', $c),
        new moodle_url('/local/privateai/evaluation.php'),
        'local/privateai:manage'
    ));
    $ADMIN->add('local_privateai', new admin_externalpage(
        'local_privateai_modelchange',
        new lang_string('change:title', $c),
        new moodle_url('/local/privateai/modelchange.php'),
        'local/privateai:manage'
    ));
    $ADMIN->add('local_privateai', new admin_externalpage(
        'local_privateai_connections',
        new lang_string('conn:title', $c),
        new moodle_url('/local/privateai/connections.php'),
        'moodle/site:config'
    ));
    $ADMIN->add('local_privateai', new admin_externalpage(
        'local_privateai_clients',
        new lang_string('clients:title', $c),
        new moodle_url('/local/privateai/clients.php'),
        'moodle/site:config'
    ));
    $ADMIN->add('local_privateai', new admin_externalpage(
        'local_privateai_usage',
        new lang_string('usage:title', $c),
        new moodle_url('/local/privateai/usage.php'),
        'local/privateai:manage'
    ));
    $ADMIN->add('local_privateai', new admin_externalpage(
        'local_privateai_jobs',
        new lang_string('jobs:title', $c),
        new moodle_url('/local/privateai/jobs.php'),
        'local/privateai:manage'
    ));

    $resetcallback = function () {
        \local_privateai\backend\factory::reset();
        \local_privateai\db_manager::reset();
    };
    $rebuildcallback = function () {
        set_config('needsrebuild', 1, 'local_privateai');
        set_config('ext_provisioned', '', 'local_privateai');
        \cache_helper::invalidate_by_event('local_privateai_modelchanged', [0]);
    };

    // General.
    $page = new admin_settingpage('local_privateai_general', new lang_string('settings:general', $c));
    if ($ADMIN->fulltree) {
        $page->add(new admin_setting_description(
            'local_privateai/setupintro',
            '',
            get_string('settings:setupintro', $c, (new moodle_url('/local/privateai/setup.php'))->out())
        ));
        $page->add(new \local_privateai\admin\setting_toggle('enabled', 0));
        $setting = new \local_privateai\admin\setting_endpoint(
            'local_privateai/endpoint',
            new lang_string('endpoint', $c),
            new lang_string('endpoint_desc', $c),
            'http://127.0.0.1:11434',
            PARAM_URL
        );
        $setting->set_updatedcallback($resetcallback);
        $page->add($setting);
        $page->add(new admin_setting_configtext(
            'local_privateai/chatmodel',
            new lang_string('chatmodel', $c),
            new lang_string('chatmodel_desc', $c),
            'qwen2.5:7b',
            PARAM_RAW_TRIMMED
        ));
        $page->add(new \local_privateai\admin\setting_searchmodel('embedmodel', 'nomic-embed-text', PARAM_RAW_TRIMMED));
        $page->add(new \local_privateai\admin\setting_searchmodel('embeddingdims', 768, PARAM_INT, 6));
        $page->add(new admin_setting_configtext(
            'local_privateai/visionmodel',
            new lang_string('visionmodel', $c),
            new lang_string('visionmodel_desc', $c),
            '',
            PARAM_RAW_TRIMMED
        ));
        $page->add(new admin_setting_configtext(
            'local_privateai/temperature',
            new lang_string('temperature', $c),
            new lang_string('temperature_desc', $c),
            '0.2',
            PARAM_FLOAT,
            5
        ));
        $page->add(new admin_setting_configduration(
            'local_privateai/timeout',
            new lang_string('timeout', $c),
            new lang_string('timeout_desc', $c),
            120,
            1
        ));
        $page->add(new \local_privateai\admin\setting_toggle('streaming', 1));
        $page->add(new admin_setting_configselect(
            'local_privateai/streamtransport',
            new lang_string('streamtransport', $c),
            new lang_string('streamtransport_desc', $c),
            \local_privateai\config::STREAM_LIVE,
            [
                \local_privateai\config::STREAM_LIVE => new lang_string('streamtransport_live', $c),
                \local_privateai\config::STREAM_POLL => new lang_string('streamtransport_poll', $c),
            ]
        ));
        $page->hide_if('local_privateai/streamtransport', 'local_privateai/streaming', 'notchecked');
        $page->add(new \local_privateai\admin\setting_toggle('showdrawer', 1));
        $page->add(new \local_privateai\admin\setting_toggle('drawerdashboard', 1));
        $page->add(new \local_privateai\admin\setting_toggle('desk', 1));
        $page->add(new admin_setting_configtext(
            'local_privateai/contextchunks',
            new lang_string('contextchunks', $c),
            new lang_string('contextchunks_desc', $c),
            6,
            PARAM_INT,
            4
        ));
        $page->add(new \local_privateai\admin\setting_toggle('storehistory', 1));
        $page->add(new admin_setting_configtext(
            'local_privateai/historyturns',
            new lang_string('historyturns', $c),
            new lang_string('historyturns_desc', $c),
            6,
            PARAM_INT,
            4
        ));
        $page->add(new admin_setting_configtext(
            'local_privateai/historyretention',
            new lang_string('historyretention', $c),
            new lang_string('historyretention_desc', $c),
            90,
            PARAM_INT,
            5
        ));
        $page->add(new admin_setting_configtext(
            'local_privateai/ratelimit',
            new lang_string('ratelimit', $c),
            new lang_string('ratelimit_desc', $c),
            60,
            PARAM_INT,
            5
        ));
        $page->add(new admin_setting_configtext(
            'local_privateai/maxquestionlength',
            new lang_string('maxquestionlength', $c),
            new lang_string('maxquestionlength_desc', $c),
            2000,
            PARAM_INT,
            6
        ));
        $page->add(new \local_privateai\admin\setting_toggle('insightsquestiontext', 1));
    }
    $ADMIN->add('local_privateai', $page);

    // Knowledge sources.
    $page = new admin_settingpage('local_privateai_sources', new lang_string('settings:sources', $c));
    if ($ADMIN->fulltree) {
        foreach (array_merge(\local_privateai\config::PUBLIC_SOURCES, \local_privateai\config::PRIVATE_SOURCES) as $source) {
            $page->add(new \local_privateai\admin\setting_toggle(
                'source_' . $source,
                in_array($source, \local_privateai\config::PUBLIC_SOURCES, true) ? 1 : 0
            ));
        }
        $page->add(new admin_setting_configtext(
            'local_privateai/course_ids',
            new lang_string('course_ids', $c),
            new lang_string('course_ids_desc', $c),
            '',
            PARAM_SEQUENCE
        ));
        $page->add(new \local_privateai\admin\setting_toggle('globalknowledge', 1));
        $page->add(new admin_setting_configtext(
            'local_privateai/maxfilesize',
            new lang_string('maxfilesize', $c),
            new lang_string('maxfilesize_desc', $c),
            20,
            PARAM_INT,
            4
        ));
        $page->add(new admin_setting_configexecutable(
            'local_privateai/pathtopdftotext',
            new lang_string('pathtopdftotext', $c),
            new lang_string('pathtopdftotext_desc', $c),
            '/usr/bin/pdftotext'
        ));
        $page->add(new admin_setting_configtext(
            'local_privateai/maxruntime',
            new lang_string('maxruntime', $c),
            new lang_string('maxruntime_desc', $c),
            20,
            PARAM_INT,
            4
        ));
    }
    $ADMIN->add('local_privateai', $page);

    // Privacy filter and Night-Shift.
    $page = new admin_settingpage('local_privateai_privacy', new lang_string('settings:privacy', $c));
    if ($ADMIN->fulltree) {
        $page->add(new admin_setting_heading(
            'local_privateai/scrubberheading',
            new lang_string('scrubberheading', $c),
            new lang_string('scrubberheading_desc', $c)
        ));
        $page->add(new \local_privateai\admin\setting_toggle('scrubber', 1));
        $page->add(new \local_privateai\admin\setting_toggle('scrubbernames', 1));
        $page->hide_if('local_privateai/scrubbernames', 'local_privateai/scrubber', 'notchecked');
        $page->add(new \local_privateai\admin\setting_idexamples());
        $page->hide_if('local_privateai/scrubberids', 'local_privateai/scrubber', 'notchecked');
        $page->add(new admin_setting_heading(
            'local_privateai/nightshiftheading',
            new lang_string('nightshiftheading', $c),
            new lang_string('nightshiftheading_desc', $c)
        ));
        $page->add(new \local_privateai\admin\setting_toggle('peoplefirst', 1));
        $page->add(new \local_privateai\admin\setting_toggle('nightshift', 0));
        $hours = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $hours[$hour] = sprintf('%02d:00', $hour);
        }
        $window = [
            'nightshiftstart' => \local_privateai\local\schedule_guard::DEFAULT_START,
            'nightshiftend' => \local_privateai\local\schedule_guard::DEFAULT_END,
        ];
        foreach ($window as $name => $default) {
            $page->add(new admin_setting_configselect(
                'local_privateai/' . $name,
                new lang_string($name, $c),
                new lang_string($name . '_desc', $c),
                $default,
                $hours
            ));
            $page->hide_if('local_privateai/' . $name, 'local_privateai/nightshift', 'notchecked');
        }
    }
    $ADMIN->add('local_privateai', $page);

    // Storage.
    $page = new admin_settingpage('local_privateai_storage', new lang_string('settings:storage', $c));
    if ($ADMIN->fulltree) {
        $setting = new admin_setting_configselect(
            'local_privateai/backend',
            new lang_string('backend', $c),
            new lang_string('backend_desc', $c),
            'moodle',
            ['moodle' => new lang_string('backend_moodle', $c),
            'external' => new lang_string(
                'backend_external',
                $c
            )]
        );
        $setting->set_updatedcallback($rebuildcallback);
        $page->add($setting);
        foreach (
            ['ext_host' => ['127.0.0.1', PARAM_HOST], 'ext_port' => [5432, PARAM_INT], 'ext_dbname' => ['moodle_vectors',
                PARAM_ALPHANUMEXT],
                'ext_user' => ['moodle_vecuser', PARAM_RAW_TRIMMED], 'ext_prefix' => ['mdl_',
                    PARAM_ALPHANUMEXT]] as $name => [$default, $type]
        ) {
            $setting = new admin_setting_configtext(
                'local_privateai/' . $name,
                new lang_string($name, $c),
                new lang_string($name . '_desc', $c),
                $default,
                $type
            );
            $setting->set_updatedcallback($rebuildcallback);
            $page->add($setting);
            $page->hide_if('local_privateai/' . $name, 'local_privateai/backend', 'neq', 'external');
        }
        $setting = new \local_privateai\admin\setting_password(
            'local_privateai/ext_pass',
            new lang_string('ext_pass', $c),
            new lang_string('ext_pass_desc', $c),
            ''
        );
        $setting->set_updatedcallback($resetcallback);
        $page->add($setting);
        $page->hide_if('local_privateai/ext_pass', 'local_privateai/backend', 'neq', 'external');
        $setting = new admin_setting_configselect(
            'local_privateai/tsconfig',
            new lang_string('tsconfig', $c),
            new lang_string('tsconfig_desc', $c),
            'simple',
            array_combine(
                ['simple', 'english', 'german', 'french', 'spanish', 'italian', 'portuguese', 'dutch', 'russian', 'arabic',
                    'turkish'],
                ['simple', 'english', 'german', 'french', 'spanish', 'italian', 'portuguese', 'dutch', 'russian', 'arabic',
                    'turkish']
            )
        );
        $setting->set_updatedcallback($rebuildcallback);
        $page->add($setting);
        $page->hide_if('local_privateai/tsconfig', 'local_privateai/backend', 'neq', 'external');
        $page->add(new admin_setting_configtext(
            'local_privateai/scanlimit',
            new lang_string('scanlimit', $c),
            new lang_string('scanlimit_desc', $c),
            5000,
            PARAM_INT,
            7
        ));
        $page->hide_if('local_privateai/scanlimit', 'local_privateai/backend', 'eq', 'external');
    }
    $ADMIN->add('local_privateai', $page);

    // Teachers and courses.
    $page = new admin_settingpage('local_privateai_teachers', new lang_string('settings:teachers', $c));
    if ($ADMIN->fulltree) {
        $page->add(new admin_setting_configselect(
            'local_privateai/coursepolicy',
            new lang_string('coursepolicy', $c),
            new lang_string('coursepolicy_desc', $c),
            'optout',
            ['optout' => new lang_string('coursepolicy_optout', $c),
            'optin' => new lang_string(
                'coursepolicy_optin',
                $c
            )]
        ));
        $features = [];
        foreach (\local_privateai\local\context_settings::FEATURES as $feature) {
            $features[$feature] = new lang_string('feature_' . $feature, $c);
        }
        $page->add(new admin_setting_configmulticheckbox(
            'local_privateai/sitefeatures',
            new lang_string('sitefeatures', $c),
            new lang_string('sitefeatures_desc', $c),
            array_fill_keys(array_keys($features), 1),
            $features
        ));
        $groups = [];
        foreach (['features', 'persona', 'guardrails', 'availability', 'knowledge'] as $group) {
            $groups[$group] = new lang_string('group_' . $group, $c);
        }
        $page->add(new admin_setting_configmulticheckbox(
            'local_privateai/teacheroverride',
            new lang_string('teacheroverride', $c),
            new lang_string('teacheroverride_desc', $c),
            array_fill_keys(array_keys($groups), 1),
            $groups
        ));
        $page->add(new admin_setting_heading(
            'local_privateai/defaultsheading',
            new lang_string('defaultsheading', $c),
            new lang_string('defaultsheading_desc', $c)
        ));
        foreach (\local_privateai\local\context_settings::definitions() as $key => $def) {
            if (
                in_array($key, ['enabled', 'availablefrom', 'availableuntil', 'includeinindex', 'assistantname', 'welcome',
                    'suggestions'], true) || str_starts_with($key, 'feature_')
            ) {
                continue;
            }
            $name = 'local_privateai/default_' . $key;
            if ($def[0] === 'choice') {
                $choices = [];
                foreach ($def[4] as $choice) {
                    $choices[$choice] = $key === 'language' ? ($choice === '' ? get_string('lang_auto', $c)
                        : (get_string_manager()->get_list_of_translations(true)[$choice] ?? $choice))
                        : new lang_string('opt_' . $key . '_' . $choice, $c);
                }
                $page->add(new admin_setting_configselect(
                    $name,
                    new lang_string('cfg_' . $key, $c),
                    new lang_string('cfg_' . $key . '_help', $c),
                    $def[1],
                    $choices
                ));
            } else if ($def[0] === 'textarea') {
                $page->add(new admin_setting_configtextarea(
                    $name,
                    new lang_string('cfg_' . $key, $c),
                    new lang_string('cfg_' . $key . '_help', $c),
                    '',
                    PARAM_TEXT
                ));
            } else if ($def[0] === 'bool') {
                $page->add(new admin_setting_configcheckbox(
                    $name,
                    new lang_string('cfg_' . $key, $c),
                    new lang_string('cfg_' . $key . '_help', $c),
                    $def[1]
                ));
            } else if ($def[0] === 'int') {
                $page->add(new admin_setting_configtext(
                    $name,
                    new lang_string('cfg_' . $key, $c),
                    new lang_string('cfg_' . $key . '_help', $c),
                    $def[1],
                    PARAM_INT,
                    5
                ));
            }
        }
    }
    $ADMIN->add('local_privateai', $page);

    // Live tools and cluster.
    $page = new admin_settingpage('local_privateai_tools', new lang_string('settings:tools', $c));
    if ($ADMIN->fulltree) {
        $page->add(new \local_privateai\admin\setting_toggle('toolsenabled', 1));
        $tools = ['deadlines', 'whatsnew', 'requirements', 'places', 'grades', 'explain', 'missing', 'penalty', 'needed', 'time',
            'calculate'];
        foreach ($tools as $tool) {
            $page->add(new \local_privateai\admin\setting_toggle('tool_' . $tool, 1));
            $page->hide_if('local_privateai/tool_' . $tool, 'local_privateai/toolsenabled', 'notchecked');
        }
        $page->add(new admin_setting_heading(
            'local_privateai/clusterheading',
            new lang_string('clusterheading', $c),
            new lang_string('clusterheading_desc', $c, s(\local_privateai\node_guard::hostname()))
        ));
        $page->add(new admin_setting_configtext(
            'local_privateai/allowed_worker_nodes',
            new lang_string('allowed_worker_nodes', $c),
            new lang_string('allowed_worker_nodes_desc', $c),
            '',
            PARAM_RAW_TRIMMED
        ));
        $page->add(new admin_setting_configtext(
            'local_privateai/usageretention',
            new lang_string('usageretention', $c),
            new lang_string('usageretention_desc', $c),
            365,
            PARAM_INT,
            5
        ));
    }
    $ADMIN->add('local_privateai', $page);
}
