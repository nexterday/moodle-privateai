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

namespace mod_aisimulator\local;

/**
 * A simulation activity with its settings.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class simulation {
    /** @var string Table. */
    public const TABLE = 'aisimulator';

    /** @var string Grade: the best attempt counts. */
    public const HIGHEST = 'highest';

    /** @var string Grade: the latest attempt counts. */
    public const LATEST = 'latest';

    /** @var int[] Choices for how often learners speak or write. */
    public const TURNS = [4, 6, 8, 12, 16, 20, 30, 40, 60];

    /** @var string[] Levels of the Common European Framework of Reference for Languages. */
    public const LEVELS = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'];

    /** @var int[] Characters of the texts of a teacher. */
    public const MAX = ['role' => 1000, 'situation' => 3000, 'briefing' => 4000, 'goals' => 1500];

    /** @var string[] Whole numbers of a record. */
    private const NUMBERS = ['id', 'course', 'usecourse', 'allowvoice', 'maxturns', 'maxattempts', 'autorelease', 'grade',
        'timeopen', 'timeclose', 'completionfinish', 'completionentries'];

    /**
     * Constructor.
     *
     * @param \stdClass $record Settings, with criteria as an array.
     * @param \cm_info $cm Course module.
     * @param \context_module $context Context.
     */
    private function __construct(
        /** @var \stdClass Settings. */
        public readonly \stdClass $record,
        /** @var \cm_info Course module. */
        public readonly \cm_info $cm,
        /** @var \context_module Context. */
        public readonly \context_module $context,
    ) {
    }

    /**
     * The simulation of a course module.
     *
     * @param \cm_info $cm Course module.
     * @return self
     */
    public static function from_cm(\cm_info $cm): self {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['id' => $cm->instance], '*', MUST_EXIST);
        foreach (self::NUMBERS as $name) {
            $record->$name = (int)$record->$name;
        }
        foreach (['language', 'level', ...template::TEXTS] as $name) {
            $record->$name = (string)$record->$name;
        }
        $record->criteria = criteria::clean((array)json_decode((string)$record->criteria, true));
        return new self($record, $cm, \context_module::instance($cm->id));
    }

    /**
     * A simulation by its id.
     *
     * @param int $id Id in the table aisimulator.
     * @return self
     */
    public static function from_instance(int $id): self {
        [, $cm] = get_course_and_cm_from_instance($id, 'aisimulator');
        return self::from_cm($cm);
    }

    /**
     * Whether learners keep a logbook instead of having a conversation.
     *
     * @return bool
     */
    public function is_logbook(): bool {
        return $this->record->template === template::LOGBOOK;
    }

    /**
     * Whether there is a grade.
     *
     * @return bool
     */
    public function is_graded(): bool {
        return $this->record->grade !== 0;
    }

    /**
     * Whether the learner can speak. Logbooks are written.
     *
     * @return bool
     */
    public function allows_voice(): bool {
        return $this->record->allowvoice && !$this->is_logbook();
    }

    /**
     * Characters of one turn or entry.
     *
     * @return int
     */
    public function max_text(): int {
        return $this->is_logbook() ? 6000 : 2000;
    }

    /**
     * Page of the activity.
     *
     * @return \moodle_url
     */
    public function url(): \moodle_url {
        return new \moodle_url('/mod/aisimulator/view.php', ['id' => $this->cm->id]);
    }

    /**
     * English name of the language of the simulation, for prompts.
     *
     * @return string Empty when the learner decides.
     */
    public function language_name(): string {
        return (string)(get_string_manager()->get_list_of_languages('en')[$this->record->language] ?? '');
    }

    /**
     * What a teacher wrote about the scene, for the engine.
     *
     * @return string[] Role, situation, briefing, goals and level.
     */
    public function scene(): array {
        return array_intersect_key((array)$this->record, array_flip([...template::TEXTS, 'level']));
    }

    /**
     * Settings ready to be stored. What is missing comes from the template.
     *
     * @param \stdClass $data Data of the settings form, or of another plugin that adds an activity.
     * @return \stdClass
     */
    public static function prepare(\stdClass $data): \stdClass {
        $data->template = template::clean($data->template ?? null);
        $defaults = template::get($data->template);
        foreach (template::TEXTS as $name) {
            $data->$name = text::clean($data->$name ?? $defaults[$name], self::MAX[$name]);
        }
        if (isset($data->critname)) {
            $criteria = criteria::from_fields($data->critname, $data->critabout ?? [], $data->critpoints ?? []);
        } else {
            $criteria = $data->criteria ?? $defaults['criteria'];
            $criteria = criteria::clean(is_string($criteria) ? (array)json_decode($criteria, true) : (array)$criteria);
        }
        $data->criteria = json_encode($criteria, JSON_UNESCAPED_UNICODE);
        $data->language = clean_param($data->language ?? '', PARAM_SAFEDIR);
        $data->level = in_array($data->level ?? '', self::LEVELS, true) ? $data->level : '';
        $data->maxturns = min(100, max(1, (int)($data->maxturns ?? $defaults['maxturns'])));
        $data->usecourse = (int)($data->usecourse ?? $defaults['usecourse']);
        $data->grademethod = ($data->grademethod ?? '') === self::LATEST ? self::LATEST : self::HIGHEST;
        // A logbook is one long attempt.
        $data->maxattempts = $data->template === template::LOGBOOK ? 1 : max(0, (int)($data->maxattempts ?? 0));
        $data->timemodified = \core\di::get(\core\clock::class)->time();
        return $data;
    }
}
