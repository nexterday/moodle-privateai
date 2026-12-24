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

namespace tool_privateai_tune\local;

use local_privateai\local\engine;
use local_privateai\local\schedule_guard;

/**
 * What the pages of the studio show.
 *
 * @package    tool_privateai_tune
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page {
    /**
     * Context of the template tool_privateai_tune/runs.
     *
     * @return array
     */
    public static function runs(): array {
        $tuning = engine::tuning();
        $counts = pairs::counts();
        $courses = [];
        foreach ($counts as $id => $count) {
            $courses[] = ['name' => self::course($id), 'count' => $count, 'url' => pairs::url($id)->out(false)];
        }
        $total = array_sum($counts);
        return [
            'available' => $tuning['available'],
            'hasbases' => (bool)$tuning['bases'],
            'engineurl' => (new \moodle_url('/local/privateai/connections.php', [], 'lpai-engine'))->out(false),
            'courses' => $courses,
            'hascourses' => (bool)$courses,
            'total' => $total,
            'least' => $tuning['least'],
            'enough' => $total >= $tuning['least'],
            'canorder' => $tuning['bases'] && $total >= $tuning['least'],
            'orderurl' => (new \moodle_url('/admin/tool/privateai_tune/order.php'))->out(false),
            'runs' => array_values(array_map(static fn(\stdClass $run): array => self::run($run), runs::get_all())),
            'actionurl' => runs::url()->out(false),
            'sesskey' => sesskey(),
        ];
    }

    /**
     * One training.
     *
     * @param \stdClass $run Training.
     * @return array
     */
    private static function run(\stdClass $run): array {
        $c = pairs::COMPONENT;
        $report = (array)json_decode((string)$run->report, true) + ['learned' => 0, 'held' => 0, 'better' => false];
        $isfinished = in_array($run->status, ['done', 'ready'], true);
        $ids = array_map('intval', (array)json_decode($run->courses, true));
        $courses = array_map(static fn(int $id): string => self::course($id), $ids);
        $isnight = $run->status === 'waiting' && !schedule_guard::is_open();
        return [
            'id' => (int)$run->id,
            'name' => $run->name,
            'base' => $run->base,
            'courses' => implode(', ', $courses),
            'time' => userdate((int)$run->timecreated),
            'state' => get_string('status:' . $run->status, $c),
            'night' => $isnight ? schedule_guard::describe() : '',
            'isworking' => $run->status === 'working',
            'progress' => (int)$run->progress,
            'error' => $run->status === 'failed' ? (string)$run->error : '',
            'skipped' => (int)$run->skipped,
            'isfinished' => $isfinished,
            'isready' => $run->status === 'ready',
            'learned' => (int)$report['learned'],
            'held' => (int)$report['held'],
            'better' => (bool)$report['better'],
            // The folder comes from another server. The commands are only shown, and the texts in them cannot break out.
            'ollama' => 'cd ' . escapeshellarg((string)$run->folder) . ' && ollama create ' . escapeshellarg($run->name)
                . ' -f Modelfile',
            'vllm' => 'vllm serve ' . escapeshellarg((string)$run->folder) . ' --served-model-name ' . escapeshellarg($run->name),
            'compareurl' => (new \moodle_url('/local/privateai/evaluation.php'))->out(false),
            'changeurl' => (new \moodle_url('/local/privateai/modelchange.php'))->out(false),
        ];
    }

    /**
     * Context of the template tool_privateai_tune/pairs.
     *
     * @param \context_course $context Course.
     * @return array
     */
    public static function pairs(\context_course $context): array {
        $courseid = (int)$context->instanceid;
        $show = static fn(\stdClass $pair): array => ['id' => (int)$pair->id, 'question' => $pair->question,
            'answer' => $pair->answer, 'editurl' => pairs::url($courseid, ['edit' => $pair->id])->out(false)];
        $list = array_values(array_map($show, pairs::of_course($courseid)));
        $suggestions = array_values(array_map($show, pairs::suggestions($context)));
        return [
            'pairs' => $list,
            'haspairs' => (bool)$list,
            'count' => count($list),
            'least' => engine::tuning()['least'],
            'suggestions' => $suggestions,
            'hassuggestions' => (bool)$suggestions,
            'addurl' => pairs::url($courseid, ['edit' => 0])->out(false),
            'actionurl' => pairs::url($courseid)->out(false),
            'sesskey' => sesskey(),
        ];
    }

    /**
     * Name of a course, or that it is gone.
     *
     * @param int $id Course.
     * @return string
     */
    public static function course(int $id): string {
        $context = \context_course::instance($id, IGNORE_MISSING);
        return $context ? format_string(get_course($id)->fullname, true, ['context' => $context, 'escape' => false])
            : get_string('deletedcourse', pairs::COMPONENT);
    }
}
