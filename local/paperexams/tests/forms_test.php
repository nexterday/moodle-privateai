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

namespace local_paperexams;

use local_paperexams\form\answer_form;
use local_paperexams\form\ask_form;
use local_paperexams\form\check_form;
use local_paperexams\form\look_form;
use local_paperexams\form\mark_form;
use local_paperexams\form\settings_form;
use local_paperexams\form\upload_form;
use local_paperexams\local\exam;
use local_paperexams\local\suggestions;

#[\PHPUnit\Framework\Attributes\CoversClass(answer_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(ask_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(check_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(look_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(mark_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(settings_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(upload_form::class)]
/**
 * Forms of paper exams, filled in with one thing wrong at a time: no confirmation, impossible points, too many pages.
 *
 * @covers     \local_paperexams\form\answer_form
 * @covers     \local_paperexams\form\ask_form
 * @covers     \local_paperexams\form\check_form
 * @covers     \local_paperexams\form\look_form
 * @covers     \local_paperexams\form\mark_form
 * @covers     \local_paperexams\form\settings_form
 * @covers     \local_paperexams\form\upload_form
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class forms_test extends \advanced_testcase {
    /** @var string An answer as learners write it. */
    private const TEXT = 'As p<0.05 & n>30, the mean is <b>not</b> zero.';

    /**
     * Sign in, because file pickers need a user.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Send a form.
     *
     * @param string $class Form.
     * @param array $data What was filled in.
     * @param array $custom Custom data of the form.
     * @return \stdClass|null What the page gets, null when something is wrong.
     */
    private function send(string $class, array $data, array $custom = []): ?\stdClass {
        $class::mock_submit($data);
        return (new $class('/local/paperexams/index.php', $custom))->get_data();
    }

    /**
     * Fields with a message.
     *
     * @param string $class Form.
     * @param array $data What was filled in.
     * @param array $custom Custom data of the form.
     * @return string[]
     */
    private function wrong(string $class, array $data, array $custom = []): array {
        return array_keys((new $class('/local/paperexams/index.php', $custom))->validation($data, []));
    }

    /**
     * Length of an exam, and the text of the questions when suggestions are on.
     */
    public function test_settings(): void {
        foreach ([0, -1, exam::LONGEST + 1] as $length) {
            $this->assertSame(['length'], $this->wrong(settings_form::class, ['length' => $length]), "$length pages");
        }
        $this->assertSame([], $this->wrong(settings_form::class, ['length' => exam::LONGEST]));
        $shown = ['length' => 4, 'suggest' => suggestions::SHOWN];
        $this->assertSame(['questions'], $this->wrong(settings_form::class, $shown + ['questions' => " \n"]));
        $this->assertSame(['questions'], $this->wrong(settings_form::class, $shown + [
            'questions' => str_repeat('ä', suggestions::QUESTIONS + 1)]));
        $longest = str_repeat('ä', suggestions::QUESTIONS);
        $this->assertSame([], $this->wrong(settings_form::class, $shown + ['questions' => $longest]));
        // Without suggestions nobody has to type the questions.
        $this->assertSame([], $this->wrong(settings_form::class, ['length' => 4, 'suggest' => 0, 'questions' => '']));
    }

    /**
     * The machine text of an answer goes on only when a person says that they compared it, and may leave the site.
     */
    public function test_check(): void {
        $inside = ['text' => self::TEXT, 'outside' => false];
        $outside = ['text' => self::TEXT, 'outside' => true];
        $this->assertSame(['compared'], $this->wrong(check_form::class, ['answer' => self::TEXT], $inside));
        $this->assertSame(['compared', 'allowed'], $this->wrong(check_form::class, ['answer' => self::TEXT], $outside));
        $this->assertSame(['allowed'], $this->wrong(check_form::class, ['answer' => self::TEXT, 'compared' => 1], $outside));
        $this->assertSame(['answer'], $this->wrong(check_form::class, ['answer' => '  ', 'compared' => 1], $inside));
        $this->assertSame(['answer'], $this->wrong(check_form::class, [
            'answer' => str_repeat('a', suggestions::LONGEST + 1), 'compared' => 1], $inside));
        $data = $this->send(check_form::class, ['answer' => self::TEXT, 'compared' => 1, 'start' => 1], $inside);
        $this->assertSame(self::TEXT, $data->answer);
    }

    /**
     * Points of an exam.
     */
    public function test_mark(): void {
        // A scale begins without a choice, which is not the lowest value.
        $scale = $this->getDataGenerator()->create_scale(['scale' => 'Poor,Good,Excellent']);
        $custom = ['instance' => null, 'max' => -$scale->id, 'grade' => null];
        $html = (new mark_form('/local/paperexams/index.php', $custom))->render();
        $this->assertMatchesRegularExpression('/<option\s+value="-1"\s+selected/', $html);
        $this->assertStringContainsString('Excellent', $html);

        $custom = ['instance' => null, 'max' => 10.0, 'grade' => null];
        foreach ([-0.5, 10.01, 100] as $grade) {
            $this->assertSame(['grade'], $this->wrong(mark_form::class, ['grade' => $grade], $custom), "$grade points");
        }
        foreach ([0, 10, 7.25, null] as $grade) {
            $this->assertSame([], $this->wrong(mark_form::class, ['grade' => $grade], $custom));
        }
        $this->assertSame(7.25, (float)$this->send(mark_form::class, ['grade' => '7.25', 'save' => 1], $custom)->grade);
    }

    /**
     * Points in a request to look again.
     */
    public function test_look(): void {
        foreach ([[-1, 5], [6, 5], [0, 0], [1, 10000]] as [$points, $max]) {
            $data = ['points' => $points, 'maxpoints' => $max];
            $this->assertSame(['points'], $this->wrong(look_form::class, $data), "$points of $max");
        }
        $this->assertSame([], $this->wrong(look_form::class, ['points' => 0, 'maxpoints' => 0.5]));
        $this->assertNull($this->send(look_form::class, ['points' => '', 'maxpoints' => '5']));
        $this->assertNotNull($this->send(look_form::class, ['points' => '2.5', 'maxpoints' => '5']));
    }

    /**
     * What learner and teacher write to each other arrives as typed.
     */
    public function test_words(): void {
        $this->assertNull($this->send(ask_form::class, ['part' => 'Question 3', 'reason' => '']));
        $this->assertNull($this->send(ask_form::class, ['part' => '', 'reason' => self::TEXT]));
        $this->assertSame(self::TEXT, $this->send(ask_form::class, ['part' => 'Question 3', 'reason' => self::TEXT])->reason);
        $this->assertNull($this->send(answer_form::class, ['answer' => '']));
        $this->assertSame(self::TEXT, $this->send(answer_form::class, ['answer' => self::TEXT])->answer);
    }

    /**
     * Scans leave the site only after somebody allowed it.
     */
    public function test_upload(): void {
        $outside = ['reading' => true, 'outside' => true, 'types' => ['.pdf']];
        $this->assertSame(['allowed'], $this->wrong(upload_form::class, ['reading' => 1], $outside));
        $this->assertSame(['allowed'], $this->wrong(upload_form::class, ['reading' => 1, 'allowed' => 0], $outside));
        $this->assertSame([], $this->wrong(upload_form::class, ['reading' => 1, 'allowed' => 1], $outside));
        $this->assertSame([], $this->wrong(upload_form::class, ['reading' => 0], $outside));
        $this->assertSame([], $this->wrong(upload_form::class, ['reading' => 1], ['outside' => false] + $outside));
        // No server reads scans here, so there is nothing to tick.
        $html = (new upload_form('/local/paperexams/index.php', ['reading' => false] + $outside))->render();
        $this->assertStringNotContainsString('name="reading"', $html);
    }
}
