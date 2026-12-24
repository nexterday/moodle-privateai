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

use local_privateai\local\grade_breakdown;
use local_privateai\local\gradebook_review;
use local_privateai\local\stated_facts;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\grade_breakdown::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\gradebook_review::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\tool\explain_grade::class)]
/**
 * How a course total comes about: the parts give Moodle's own total, or there is no explanation.
 *
 * @covers     \local_privateai\local\grade_breakdown
 * @covers     \local_privateai\local\gradebook_review
 * @covers     \local_privateai\tool\explain_grade
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grade_breakdown_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Learner. */
    private \stdClass $student;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('grade_report_user_showweight', 1);
        set_config('grade_report_user_showcontributiontocoursetotal', 1);
        $this->course = $this->getDataGenerator()->create_course(['fullname' => 'Harbour Ecology']);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * Set how the course or a category calculates its total.
     *
     * @param \grade_category $category Category.
     * @param array $settings Fields.
     */
    private function configure(\grade_category $category, array $settings): void {
        foreach ($settings as $name => $value) {
            $category->$name = $value;
        }
        $category->update();
    }

    /**
     * Add a task with a grade.
     *
     * @param string $name Name.
     * @param float|null $grade Grade, null for none.
     * @param array $settings Fields of the grade item.
     * @param \grade_category|null $category Category, the course by default.
     * @return \grade_item
     */
    private function add(string $name, ?float $grade, array $settings = [], ?\grade_category $category = null): \grade_item {
        $id = $this->getDataGenerator()->create_grade_item(['courseid' => $this->course->id, 'itemname' => $name,
            'itemtype' => 'manual', 'grademax' => $settings['grademax'] ?? 100])->id;
        $item = \grade_item::fetch(['id' => $id]);
        if ($category) {
            $item->set_parent($category->id);
        }
        foreach ($settings as $field => $value) {
            $item->$field = $value;
        }
        $item->update();
        if ($grade !== null) {
            $item->update_final_grade($this->student->id, $grade);
        }
        return $item;
    }

    /**
     * Total that Moodle calculated.
     *
     * @return float
     */
    private function total(): float {
        grade_regrade_final_grades($this->course->id);
        $item = \grade_item::fetch_course_item($this->course->id);
        return (float)\grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->student->id])->finalgrade;
    }

    /**
     * Points all parts add, as shown.
     *
     * @param grade_breakdown $breakdown Explanation.
     * @return float
     */
    private static function added(grade_breakdown $breakdown): float {
        preg_match_all('/adds (-?[\d.]+[\d])/', implode("\n", $breakdown->get_rows()), $found);
        return array_sum(array_map('floatval', $found[1]));
    }

    /**
     * Every usual way to calculate a total.
     *
     * @dataProvider aggregation_provider
     * @param array $settings Settings of the course total.
     * @param array $fields Fields of the two tasks.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('aggregation_provider')]
    public function test_parts_give_the_total(array $settings, array $fields): void {
        $this->configure(\grade_category::fetch_course_category($this->course->id), $settings);
        $this->add('Report', 78, $fields[0]);
        $this->add('Diary', 30, $fields[1] + ['grademax' => 50]);
        $this->add('Exam', null, $fields[0]);
        $total = $this->total();
        $breakdown = grade_breakdown::for_learner((int)$this->course->id, (int)$this->student->id);
        $this->assertNotNull($breakdown);
        $this->assertStringStartsWith(format_float($total, 2), $breakdown->get_total());
        $this->assertEqualsWithDelta($total, self::added($breakdown), 0.02);
        $this->assertCount(3, $breakdown->get_rows());
    }

    /**
     * Ways to calculate a total.
     *
     * @return array[]
     */
    public static function aggregation_provider(): array {
        $weighted = [['aggregationcoef' => 40], ['aggregationcoef' => 25]];
        return [
            'natural' => [['aggregation' => GRADE_AGGREGATE_SUM], [[], []]],
            'natural with empty grades' => [['aggregation' => GRADE_AGGREGATE_SUM, 'aggregateonlygraded' => 0], [[], []]],
            'natural with extra points' => [['aggregation' => GRADE_AGGREGATE_SUM, 'aggregateonlygraded' => 0],
                [[], ['aggregationcoef' => 1]]],
            'mean' => [['aggregation' => GRADE_AGGREGATE_MEAN], [[], []]],
            'weighted mean' => [['aggregation' => GRADE_AGGREGATE_WEIGHTED_MEAN], $weighted],
            'weighted mean with empty grades' => [['aggregation' => GRADE_AGGREGATE_WEIGHTED_MEAN, 'aggregateonlygraded' => 0],
                $weighted],
            'simple weighted mean' => [['aggregation' => GRADE_AGGREGATE_WEIGHTED_MEAN2], [[], []]],
            'lowest left out' => [['aggregation' => GRADE_AGGREGATE_MEAN, 'droplow' => 1], [[], []]],
        ];
    }

    /**
     * Parts of a category count with both weights.
     */
    public function test_categories(): void {
        $this->configure(\grade_category::fetch_course_category($this->course->id), [
            'aggregation' => GRADE_AGGREGATE_WEIGHTED_MEAN]);
        $category = new \grade_category(['courseid' => $this->course->id, 'fullname' => 'Homework'], false);
        $category->insert();
        $this->configure($category, ['aggregation' => GRADE_AGGREGATE_MEAN]);
        $total = $category->load_grade_item();
        $total->aggregationcoef = 60;
        $total->update();
        $this->add('Task 1', 80, [], $category);
        $this->add('Task 2', 60, [], $category);
        $this->add('Exam', 50, ['aggregationcoef' => 40]);
        $this->assertEqualsWithDelta(62.0, $this->total(), 0.001);
        $rows = grade_breakdown::for_learner((int)$this->course->id, (int)$this->student->id)->get_rows();
        ksort($rows);
        $this->assertSame([
            'Exam' => '50.00 / 100. Counts 40 %, adds 20.',
            'Homework › Task 1' => '80.00 / 100. Counts 30 %, adds 24.',
            'Homework › Task 2' => '60.00 / 100. Counts 30 %, adds 18.',
        ], $rows);
    }

    /**
     * A total that does not come from the parts is never explained.
     */
    public function test_no_second_total(): void {
        $this->add('Report', 78);
        $this->total();
        $item = \grade_item::fetch_course_item($this->course->id);
        $item->update_final_grade($this->student->id, 95);
        $this->assertNull(grade_breakdown::for_learner((int)$this->course->id, (int)$this->student->id));
        $this->assertNull(grade_breakdown::for_teacher((int)$this->course->id, (int)$this->student->id));
    }

    /**
     * Whatever is hidden, the learner reads the same refusal, without a figure.
     *
     * @dataProvider hidden_provider
     * @param string $what What is hidden.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('hidden_provider')]
    public function test_hidden(string $what): void {
        $this->add('Report', 78);
        $item = $this->add('Secret', 40);
        $this->total();
        $courseid = (int)$this->course->id;
        match ($what) {
            'item' => $item->set_hidden(1),
            'grade' => \grade_grade::fetch(['itemid' => $item->id, 'userid' => $this->student->id])->set_hidden(1),
            'until' => $item->set_hidden(time() + DAYSECS),
            'weights' => grade_set_setting($courseid, 'report_user_showweight', 0),
            'letters' => grade_set_setting($courseid, 'displaytype', GRADE_DISPLAY_TYPE_LETTER),
            'grades' => update_course((object)['id' => $courseid, 'showgrades' => 0]),
        };
        $this->assertNull(grade_breakdown::for_learner($courseid, (int)$this->student->id));
        $this->setUser($this->student);
        $card = (new tool\explain_grade())->card($courseid, (int)$this->student->id);
        $this->assertSame(get_string('why:cannot', 'local_privateai', 'Harbour Ecology'), $card->result);
        $this->assertSame([], $card->rows);
        $this->assertStringNotContainsString('Secret', json_encode([$card->for_user(), $card->for_model()]));
        $this->setAdminUser();
        $this->assertNotNull(grade_breakdown::for_teacher($courseid, (int)$this->student->id));
    }

    /**
     * What can be hidden.
     *
     * @return array[]
     */
    public static function hidden_provider(): array {
        return ['item' => ['item'], 'grade' => ['grade'], 'until a date' => ['until'], 'weights' => ['weights'],
            'only letters' => ['letters'], 'all grades' => ['grades']];
    }

    /**
     * The card holds the figures, the model gets none.
     */
    public function test_tool(): void {
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $this->add('Report', 78);
        $this->total();
        $this->setUser($this->student);
        $done = agent_tools::execute(
            agent_tools::get_available((int)$this->student->id, 0),
            'explain_grade',
            ['course' => 'harbour'],
            (int)$this->student->id,
            0,
            new stated_facts([], [])
        );
        $this->assertSame('Harbour Ecology: 78.00 / 100', $done['card']['result']);
        $this->assertStringNotContainsString('78', $done['content']);
        $this->assertTrue($done['issource']);
    }

    /**
     * Settings that are worth a look.
     */
    public function test_review(): void {
        $courseid = (int)$this->course->id;
        $this->assertSame([], gradebook_review::of($courseid));
        $this->configure(\grade_category::fetch_course_category($courseid), ['aggregation' => GRADE_AGGREGATE_WEIGHTED_MEAN]);
        $this->add('Report', 78, ['aggregationcoef' => 90]);
        $this->add('Bonus', 10, ['aggregationcoef' => 0])->set_hidden(1);
        $notes = implode("\n", gradebook_review::of($courseid));
        $this->assertStringContainsString('add up to 90, not 100', $notes);
        $this->assertStringContainsString('these do not count: Bonus', $notes);
        $this->assertStringContainsString('Hidden from learners: Bonus', $notes);
    }
}
