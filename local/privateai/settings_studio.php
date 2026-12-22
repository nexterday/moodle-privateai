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
 * Settings Studio: every setting of Private AI in sections, with a review before saving.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\local\admin_nav;
use local_privateai\local\settings_studio;

$section = optional_param('section', '', PARAM_ALPHA);

admin_externalpage_setup('local_privateai_studio');
require_capability('moodle/site:config', context_system::instance());
$PAGE->set_url(new moodle_url('/local/privateai/settings_studio.php', $section === '' ? [] : ['section' => $section]));

$data = settings_studio::export($section);
$data['classicurl'] = (new moodle_url('/admin/settings.php', ['section' => 'local_privateai_general']))->out(false);

$PAGE->requires->js_call_amd('local_privateai/settings_studio', 'init');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('studio:title', 'local_privateai'));
echo admin_nav::top('settings');
echo $OUTPUT->render_from_template('local_privateai/settings_studio', $data);
echo admin_nav::bottom('settings');
echo $OUTPUT->footer();
