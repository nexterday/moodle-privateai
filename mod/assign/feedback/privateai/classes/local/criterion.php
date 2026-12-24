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

/**
 * Something a submission is judged by: a criterion of a rubric or marking guide, or the work as a whole.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class criterion {
    /** @var string Criterion of a rubric. */
    public const RUBRIC = 'rubric';

    /** @var string Criterion of a marking guide. */
    public const GUIDE = 'guide';

    /** @var string The work as a whole. */
    public const OVERALL = 'overall';

    /**
     * Constructor.
     *
     * @param string $method One of the constants.
     * @param int $id Criterion id, 0 for the work as a whole.
     * @param string $title Name for people.
     * @param string $description What is expected.
     * @param array[] $levels Levels of a rubric by id, from the lowest: score and text.
     * @param float $maxscore Most points in a marking guide.
     * @param string $open What is expected, without the texts for markers. Learners may read it.
     */
    public function __construct(
        /** @var string One of the constants. */
        public readonly string $method,
        /** @var int Criterion id. */
        public readonly int $id,
        /** @var string Name for people. */
        public readonly string $title,
        /** @var string What is expected. */
        public readonly string $description = '',
        /** @var array[] Levels by id. */
        public readonly array $levels = [],
        /** @var float Most points. */
        public readonly float $maxscore = 0.0,
        /** @var string What learners may read about it. */
        public readonly string $open = '',
    ) {
    }

    /**
     * What to judge an assignment by. The work as a whole comes last.
     *
     * @param \assign $assign Assignment.
     * @return self[] By id.
     */
    public static function all(\assign $assign): array {
        global $CFG;
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        $manager = get_grading_manager($assign->get_context(), 'mod_assign', 'submissions');
        $controller = $manager->get_active_controller();
        $criteria = [];
        if ($controller && $controller->is_form_available()) {
            $definition = $controller->get_definition();
            $criteria = match ($manager->get_active_method()) {
                self::RUBRIC => array_map([self::class, 'from_rubric'], $definition->rubric_criteria),
                self::GUIDE => array_map([self::class, 'from_guide'], $definition->guide_criteria),
                default => [],
            };
        }
        return $criteria + [0 => new self(self::OVERALL, 0, get_string('overall', gate::COMPONENT))];
    }

    /**
     * Criterion of a rubric.
     *
     * @param array $data Criterion as the rubric stores it.
     * @return self
     */
    private static function from_rubric(array $data): self {
        $levels = array_map(static fn(array $level): array => ['score' => (float)$level['score'],
            'text' => self::plain($level['definition'])], $data['levels']);
        uasort($levels, static fn(array $a, array $b): int => $a['score'] <=> $b['score']);
        $text = self::plain($data['description']);
        return new self(self::RUBRIC, (int)$data['id'], shorten_text($text, 120), $text, $levels, 0.0, $text);
    }

    /**
     * Criterion of a marking guide.
     *
     * @param array $data Criterion as the marking guide stores it.
     * @return self
     */
    private static function from_guide(array $data): self {
        $description = trim(self::plain($data['description']) . "\n" . self::plain($data['descriptionmarkers']));
        return new self(
            self::GUIDE,
            (int)$data['id'],
            self::plain($data['shortname']),
            $description,
            [],
            (float)$data['maxscore'],
            self::plain($data['description'])
        );
    }

    /**
     * Text without markup.
     *
     * @param string|null $text Text.
     * @return string
     */
    private static function plain(?string $text): string {
        return trim(html_to_text((string)$text, 0, false));
    }
}
