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

namespace local_privateai;

use local_privateai\local\mapper;

#[\PHPUnit\Framework\Attributes\CoversClass(mapper::class)]
/**
 * Mapping of external records.
 *
 * @covers     \local_privateai\local\mapper
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mapper_test extends \advanced_testcase {
    /** @var array Sample record from an institutional AI centre. */
    private const RECORD = [
        'id' => 'M-17',
        'meta' => ['title' => 'Regression', 'subject' => ['code' => 'STAT-101']],
        'body' => 'Linear regression fits a line.',
        'authors' => [['name' => 'Lena Müller'], ['name' => 'James Carter']],
        'tags' => ['statistics', 'models'],
        'status' => 'published',
        'level' => 2,
    ];

    /**
     * Paths, wildcards and templates.
     */
    public function test_paths_and_templates(): void {
        $this->assertSame('Regression', mapper::get(self::RECORD, 'meta.title'));
        $this->assertSame('James Carter', mapper::get(self::RECORD, 'authors[1].name'));
        $this->assertSame(['Lena Müller', 'James Carter'], mapper::get(self::RECORD, 'authors[*].name'));
        $this->assertNull(mapper::get(self::RECORD, 'meta.missing'));
        $this->assertSame('statistics, models', mapper::text(self::RECORD, 'tags'));
        $this->assertSame('STAT-101: Regression', mapper::render(self::RECORD, '{{meta.subject.code}}: {{meta.title}}'));
    }

    /**
     * Filter operators.
     */
    public function test_filters(): void {
        $this->assertTrue(mapper::matches(self::RECORD, [['path' => 'status', 'op' => 'eq', 'value' => 'published']]));
        $this->assertFalse(mapper::matches(self::RECORD, [['path' => 'status', 'op' => 'neq', 'value' => 'published']]));
        $this->assertTrue(mapper::matches(self::RECORD, [['path' => 'level', 'op' => 'in', 'value' => '1,2']]));
        $this->assertTrue(mapper::matches(self::RECORD, [['path' => 'level', 'op' => 'gt', 'value' => '1']]));
        $this->assertTrue(mapper::matches(self::RECORD, [['path' => 'body', 'op' => 'contains', 'value' => 'line']]));
        $this->assertTrue(mapper::matches(self::RECORD, [['path' => 'meta.missing', 'op' => 'empty', 'value' => '']]));
        $this->assertTrue(mapper::matches(self::RECORD, [['path' => 'id', 'op' => 'regex', 'value' => '^M-\d+$']]));
    }

    /**
     * Course matching by field and value translation.
     */
    public function test_courses(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['shortname' => 'STAT1', 'idnumber' => 'STAT-101']);
        mapper::reset_cache();
        $this->assertSame([(int)SITEID], mapper::courses(self::RECORD, ['coursemode' => 'site']));
        $this->assertSame([(int)$course->id], mapper::courses(self::RECORD, ['coursemode' => 'field',
            'coursefield' => 'meta.subject.code', 'coursematch' => 'idnumber']));
        mapper::reset_cache();
        $this->assertSame([(int)$course->id], mapper::courses(['code' => 'X9'], ['coursemode' => 'field',
            'coursefield' => 'code', 'coursematch' => 'idnumber', 'valuemap' => "X9 = STAT1"]));
        $this->assertSame([], mapper::courses(['code' => 'none'], ['coursemode' => 'field', 'coursefield' => 'code']));
    }
}
