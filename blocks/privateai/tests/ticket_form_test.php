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

namespace block_privateai;

use block_privateai\form\ticket_form;
use block_privateai\local\tickets;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(ticket_form::class)]
/**
 * The form for an exit ticket, filled in by a teacher at the end of a lesson.
 *
 * @covers     \block_privateai\form\ticket_form
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ticket_form_test extends \advanced_testcase {
    /**
     * A form.
     *
     * @param string[] $groups Groups to choose from.
     * @return ticket_form
     */
    private function form(array $groups = [0 => 'Everybody']): ticket_form {
        return new ticket_form(null, ['courseid' => 1, 'groups' => $groups, 'activities' => [5 => 'Averages'],
            'obstacle' => ['message' => '']]);
    }

    /**
     * What a teacher typed, with empty fields for the rest.
     *
     * @param array $questions Lists of text, options and the number of the right option.
     * @return array
     */
    private static function typed(array $questions): array {
        $data = ['title' => 'Exit ticket', 'groupid' => 0, 'seconds' => 3600, 'text' => [], 'option' => [], 'right' => []];
        for ($i = 0; $i < tickets::QUESTIONS; $i++) {
            [$text, $options, $right] = $questions[$i] ?? ['', [], 0];
            $data['text'][$i] = $text;
            $data['option'][$i] = array_pad($options, tickets::OPTIONS, '');
            $data['right'][$i] = $right;
        }
        return $data;
    }

    /**
     * What can go wrong in a hurry, and where the message appears.
     *
     * @return array[]
     */
    public static function mistake_provider(): array {
        return [
            'nothing at all' => [[], ['text[0]']],
            'one question is enough' => [[['Median?', ['3', '4'], 1]], []],
            'zero is an option' => [[['Mean of 0 and 0?', ['0', '1'], 0]], []],
            'one option' => [[['Median?', ['3'], 0]], ['option[0][0]']],
            'the same option twice' => [[['Median?', ['3', ' 3 '], 0]], ['option[0][0]']],
            'the right option is empty' => [[['Median?', ['3', '', '4'], 1]], ['right[0]']],
            'options without a question' => [[['Median?', ['3', '4'], 1], ['', ['5', '6'], 0]], ['text[1]']],
            'only spaces' => [[['  ', [], 0]], ['text[0]']],
            'much too long' => [[[str_repeat('a', 2001), ['3', '4'], 1]], ['text[0]']],
        ];
    }

    /**
     * Mistakes are named at their field.
     *
     * @dataProvider mistake_provider
     * @param array $questions What was typed.
     * @param string[] $fields Fields with a message.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('mistake_provider')]
    public function test_mistakes(array $questions, array $fields): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertSame($fields, array_keys($this->form()->validation(self::typed($questions), [])));
    }

    /**
     * Empty fields between two options do not move the mark for the right one, and signs stay as they were typed.
     */
    public function test_questions(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        ticket_form::mock_submit(self::typed([
            ['When is p<0.05 & n>30?', ['', 'a<b', '', 'a>b'], 3],
            ['', [], 0],
            ['Second?', ['x', 'y'], 0],
        ]));
        $form = $this->form([1 => 'Monday & Tuesday', 2 => 'Friday']);
        $questions = $form->get_questions($form->get_data());
        $this->assertSame([
            ['text' => 'When is p<0.05 & n>30?', 'options' => ['a<b', 'a>b'], 'right' => 1],
            ['text' => 'Second?', 'options' => ['x', 'y'], 'right' => 0],
        ], $questions);
    }
}
