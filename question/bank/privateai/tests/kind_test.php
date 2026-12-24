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

namespace qbank_privateai;

use qbank_privateai\local\kind\base as kind;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\kind\base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\kind\multichoice::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\kind\truefalse::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\kind\matching::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\kind\shortanswer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\kind\essay::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\text::class)]
/**
 * Only usable questions are kept.
 *
 * @covers     \qbank_privateai\local\kind\base
 * @covers     \qbank_privateai\local\kind\multichoice
 * @covers     \qbank_privateai\local\kind\truefalse
 * @covers     \qbank_privateai\local\kind\matching
 * @covers     \qbank_privateai\local\kind\shortanswer
 * @covers     \qbank_privateai\local\kind\essay
 * @covers     \qbank_privateai\local\text
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class kind_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Questions of the engine are taken over, turned into answers for the preview and into the form of Moodle.
     */
    public function test_answers_and_form(): void {
        $this->resetAfterTest();
        $read = static fn(string $type, array $changes = []): array => kind::get($type)->read(self::sample($type, $changes));

        $question = $read('multichoice');
        $this->assertSame([true, false, false, false], array_column(kind::get('multichoice')->answers($question), 'correct'));
        $question = $read('truefalse', ['correct' => false]);
        $this->assertSame([false, true], array_column(kind::get('truefalse')->answers($question), 'correct'));
        $this->assertSame(0, kind::get('truefalse')->form($question)['correctanswer']);
        $question = $read('match');
        $this->assertSame('Mock item1 → Mock match1', kind::get('match')->answers($question)[0]['text']);
        $question = $read('shortanswer', ['alternatives' => ['6', 7, '2*3']]);
        $this->assertSame(['Mock answer', '6', '2\*3'], kind::get('shortanswer')->form($question)['answer']);
        $question = $read('essay', ['points' => ['Names a < b', '']]);
        $this->assertSame('<ul><li>Names a &lt; b</li></ul>', kind::get('essay')->form($question)['graderinfo']['text']);
    }

    /**
     * What does not have the form that was agreed is left out.
     *
     * @dataProvider unusable
     * @param string $type Question type.
     * @param array $changes Other values.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unusable')]
    public function test_unusable(string $type, array $changes): void {
        $this->assertNull(kind::get($type)->read($changes + self::sample($type)));
        $this->assertNull(kind::get($type)->read([]));
    }

    /**
     * Unusable questions.
     *
     * @return array[]
     */
    public static function unusable(): array {
        return [
            'no question' => ['multichoice', ['question' => ['a']]],
            'no right answer' => ['multichoice', ['answer' => ' ']],
            'no wrong answers' => ['multichoice', ['wrong' => [['text' => ''], 'x']]],
            'neither true nor false' => ['truefalse', ['correct' => 'false']],
            'too few pairs' => ['match', ['pairs' => [['item' => 'a', 'match' => 'b'], ['item' => 'c', 'match' => 5]]]],
            'no answer' => ['shortanswer', ['answer' => null]],
            'nothing for graders' => ['essay', ['points' => 'all']],
        ];
    }
}
