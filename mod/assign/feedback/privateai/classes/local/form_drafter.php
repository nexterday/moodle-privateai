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

namespace assignfeedback_privateai\local;

use assignfeedback_privateai\event\grading_form_drafted;
use local_privateai\api;

/**
 * Drafts the rubric or marking guide of an assignment that has none yet.
 *
 * The Private AI Engine says what to ask the model and checks the answer. The result is stored as a draft of Moodle's own editor.
 * Nobody can be graded with it before the teacher has checked and released it there.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class form_drafter {
    /** @var string[] Grading methods that can be drafted. */
    public const METHODS = [criterion::RUBRIC, criterion::GUIDE];

    /** @var string Task of the engine. */
    public const TASK = 'draft_grading_form';

    /** @var int Most points for a criterion of a marking guide. */
    private const MAX_POINTS = 100;

    /**
     * Grading area of an assignment.
     *
     * @param \context $context Assignment.
     * @param string $method One of METHODS.
     * @return \gradingform_controller|null Null when there is a form already, or the method is not installed.
     */
    public static function free_controller(\context $context, string $method): ?\gradingform_controller {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        $manager = get_grading_manager($context, 'mod_assign', 'submissions');
        if (!in_array($method, self::METHODS, true) || !isset($manager->get_available_methods(false)[$method])) {
            return null;
        }
        $controller = $manager->get_controller($method);
        return $controller->is_form_defined() ? null : $controller;
    }

    /**
     * Whether somebody may have a form drafted.
     *
     * @param \context $context Assignment.
     * @param int $userid User.
     * @return bool
     */
    public static function is_allowed(\context $context, int $userid): bool {
        return has_all_capabilities(['moodle/grade:managegradingforms', 'assignfeedback/privateai:draft'], $context, $userid);
    }

    /**
     * Have the criteria written.
     *
     * @param \assign $assign Assignment.
     * @param string $method One of METHODS.
     * @param string $notes What matters to the teacher.
     * @param int $criteria Number of criteria.
     * @param int $levels Number of levels in a rubric.
     * @param int $userid Who asks.
     * @return array[] Criteria for store().
     */
    public static function write(
        \assign $assign,
        string $method,
        string $notes,
        int $criteria,
        int $levels,
        int $userid
    ): array {
        $instance = $assign->get_instance();
        $answer = api::run_task(self::TASK, [
            'form' => $method,
            'title' => $instance->name,
            'task' => html_to_text($instance->intro . "\n" . ($instance->activity ?? ''), 0, false),
            'notes' => $notes,
            'criteria' => $criteria,
            'levels' => $levels,
        ], ['component' => gate::COMPONENT, 'userid' => $userid, 'context' => $assign->get_context()]);
        $found = [];
        foreach (array_slice(is_array($answer['criteria'] ?? null) ? $answer['criteria'] : [], 0, $criteria) as $item) {
            $found[] = is_array($item) ? self::check($method, $item) : null;
        }
        $found = array_values(array_filter($found));
        if (!$found) {
            throw new \moodle_exception('error:noanswer', gate::COMPONENT);
        }
        return $found;
    }

    /**
     * Keep what is usable of a criterion.
     *
     * @param string $method One of METHODS.
     * @param array $item Criterion from the engine.
     * @return array|null Fields as the editor of the method stores them, null when the criterion cannot be used.
     */
    private static function check(string $method, array $item): ?array {
        $text = static fn(mixed $value): string => is_string($value) ? trim(clean_param($value, PARAM_TEXT)) : '';
        $name = $text($item['name'] ?? null);
        if ($method === criterion::GUIDE) {
            $points = is_numeric($item['points'] ?? null) ? (int)$item['points'] : 0;
            return $name === '' ? null : ['shortname' => shorten_text($name, 200),
                'description' => $text($item['learners'] ?? null), 'descriptionmarkers' => $text($item['markers'] ?? null),
                'maxscore' => min(self::MAX_POINTS, max(1, $points))];
        }
        $levels = array_values(array_filter(array_map($text, is_array($item['levels'] ?? null) ? $item['levels'] : [])));
        if ($name === '' || count($levels) < 2) {
            return null;
        }
        // Points are counted by the plugin. Models give the same points twice or start above zero.
        return ['description' => $name, 'levels' => array_map(
            static fn(int $score, string $definition): array => ['score' => $score, 'definition' => $definition],
            array_keys($levels),
            $levels
        )];
    }

    /**
     * Store criteria as a draft of Moodle's editor.
     *
     * @param \assign $assign Assignment.
     * @param string $method One of METHODS.
     * @param array[] $criteria Criteria from write().
     * @param int $userid Who asked.
     * @return \moodle_url The editor.
     */
    public static function store(\assign $assign, string $method, array $criteria, int $userid): \moodle_url {
        $context = $assign->get_context();
        // Writing took a while. Somebody else may have made a form meanwhile, and that one stays.
        $controller = self::free_controller($context, $method);
        if (!$controller) {
            throw new \moodle_exception('error:formexists', gate::COMPONENT);
        }
        $rows = [];
        foreach ($criteria as $i => $criterion) {
            $row = ['sortorder' => $i + 1] + $criterion;
            if (isset($row['levels'])) {
                $keys = array_map(static fn(int $n): string => 'NEWID' . ($n + 1), array_keys($row['levels']));
                $row['levels'] = array_combine($keys, $row['levels']);
            }
            $rows['NEWID' . ($i + 1)] = $row;
        }
        $name = format_string($assign->get_instance()->name, true, ['context' => $context, 'escape' => false]);
        $controller->update_definition((object)[
            'name' => shorten_text($name, 200),
            'description_editor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
            'status' => \gradingform_controller::DEFINITION_STATUS_DRAFT,
            $method => ['criteria' => $rows, 'options' => $controller::get_default_options()],
        ], $userid);
        get_grading_manager($context, 'mod_assign', 'submissions')->set_active_method($method);
        grading_form_drafted::create_from_definition($assign, (int)$controller->get_definition()->id, $method, $userid)->trigger();
        return $controller->get_editor_url();
    }
}
