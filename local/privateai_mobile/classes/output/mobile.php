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

namespace local_privateai_mobile\output;

use local_privateai\api;
use local_privateai\local\answer_html;
use local_privateai\local\calculation;
use local_privateai\local\passages;
use local_privateai_mobile\local\scope;

/**
 * Pages of the assistant in the Moodle App.
 *
 * The app can call every public method of this class for the current user, so each one checks access itself.
 *
 * @package    local_privateai_mobile
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mobile {
    /** @var int Most messages of the earlier conversation. */
    private const HISTORY = 20;

    /**
     * Whether the app shows the assistant in its menu.
     *
     * @return array
     */
    public static function start_assistant(): array {
        return ['disabled' => !scope::courses()];
    }

    /**
     * Courses where the app shows the assistant.
     *
     * @return array
     */
    public static function start_course(): array {
        $courses = scope::courses();
        return ['disabled' => !$courses, 'restrict' => ['courses' => $courses]];
    }

    /**
     * Assistant for all courses.
     *
     * @return array
     */
    public static function assistant(): array {
        return self::view(0);
    }

    /**
     * Assistant and study tools of a course.
     *
     * @param array $args Arguments of the app, with courseid.
     * @return array
     */
    public static function course(array $args): array {
        $courseid = (int)($args['courseid'] ?? 0);
        if ($courseid <= 0 || $courseid === (int)SITEID) {
            throw new \moodle_exception('error:notavailablehere', 'local_privateai');
        }
        return self::view($courseid);
    }

    /**
     * The page with the conversation.
     *
     * @param int $courseid Course, 0 for all courses.
     * @return array
     */
    private static function view(int $courseid): array {
        global $OUTPUT, $USER;
        $context = scope::require($courseid);
        $userid = (int)$USER->id;
        $settings = api::get_settings($context);
        $name = trim((string)$settings['assistantname']) ?: get_string('assistantdefaultname', 'local_privateai');
        $isstudy = $courseid && api::is_enabled_for($context, 'studytools');
        $speaking = '\local_aivideo\local\practices';
        $resting = (string)api::get_policy_state($context, $userid)['message'];
        $data = [
            'resting' => $resting !== '',
            'socratic' => !empty($settings['feature_socratic']),
            'study' => $isstudy,
            'speakingurl' => $courseid && class_exists($speaking) && $speaking::is_offered($context, $userid)
                ? (new \moodle_url('/local/aivideo/practice.php', ['courseid' => $courseid]))->out(false) : '',
            'outside' => !\local_privateai\backend\factory::for_purpose('chat', 'local_privateai', $courseid)->is_local(),
        ];
        return [
            'templates' => [['id' => 'main', 'html' => $OUTPUT->render_from_template('local_privateai_mobile/assistant', $data)]],
            'javascript' => (string)file_get_contents(__DIR__ . '/../../mobile/assistant.js'),
            // The app runs the template as code. So texts people have written go here and never into the template.
            'otherdata' => [
                'name' => format_string($name, true, ['context' => $context, 'escape' => false]),
                'resting' => $resting,
                'courseid' => $courseid,
                'socratic' => $data['socratic'] && $settings['defaultmode'] === 'socratic' ? 1 : 0,
                'turns' => json_encode(self::history($courseid, $userid, $context)),
                'texts' => json_encode([
                    'failed' => get_string('error:generic', 'local_privateai'),
                    'offline' => get_string('offline', 'local_privateai_mobile'),
                    'confirm' => get_string('clear:confirm', 'local_privateai_mobile'),
                ]),
            ],
        ];
    }

    /**
     * Earlier messages of the current user.
     *
     * @param int $courseid Course, 0 for all courses.
     * @param int $userid User.
     * @param \context $context Context.
     * @return array[]
     */
    private static function history(int $courseid, int $userid, \context $context): array {
        global $DB;
        $rows = $DB->get_records(
            'local_privateai_messages',
            ['userid' => $userid, 'courseid' => $courseid],
            'timecreated DESC, id DESC',
            'id, role, content, sources, cards',
            0,
            self::HISTORY
        );
        $turns = [];
        foreach (array_reverse($rows) as $row) {
            $isuser = $row->role === 'user';
            $sources = $row->sources === null ? null : (json_decode($row->sources, true) ?: []);
            $cards = calculation::clean_cards($row->cards);
            $turns[] = [
                'mine' => $isuser,
                'text' => $isuser ? (string)$row->content : '',
                'html' => $isuser ? '' : answer_html::render($row->content, $context),
                'sources' => $isuser ? [] : passages::clean($sources ?? []),
                'nosource' => !$isuser && passages::names_none($row->content, $sources, $cards),
                'cards' => $cards,
                'items' => [],
                'state' => 'done',
            ];
        }
        return $turns;
    }
}
