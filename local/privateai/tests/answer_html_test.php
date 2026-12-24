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

use local_privateai\local\answer_html;

#[\PHPUnit\Framework\Attributes\CoversClass(answer_html::class)]
/**
 * Answers of a model load nothing from other websites.
 *
 * @covers     \local_privateai\local\answer_html
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_html_test extends \advanced_testcase {
    /**
     * Everything a browser would load by itself is gone, in Markdown and in HTML.
     */
    public function test_remote_content(): void {
        $this->resetAfterTest();
        filter_set_global_state('mediaplugin', TEXTFILTER_ON);
        $answer = "Your grade is fine. ![a chart](https://evil.example/p.png?d=grade)\n\n"
            . "<img src=\"//evil.example/x.png\" alt=\"second\"> <img src=\"/\t/evil.example/y.png\" alt=\"third\">\n\n"
            . "[clip](https://evil.example/clip.mp4?d=grade)\n\n"
            . '<span style="background-image: url(https://evil.example/z.png)">styled</span>';
        $html = answer_html::render($answer, \context_system::instance());
        $this->assertDoesNotMatchRegularExpression('/<(img|video|audio|source|iframe)\b/i', $html);
        $this->assertDoesNotMatchRegularExpression('/url\(|srcset=|data-setup/i', $html);
        foreach (['Your grade is fine.', 'a chart', 'second', 'styled'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        // What is left of the other site is at most a link, which needs a click.
        $this->assertStringNotContainsString('evil.example', preg_replace('/<a\b[^>]*>.*?<\/a>/s', '', $html));
    }

    /**
     * Ordinary answers stay as they are, and so do pictures of this site.
     */
    public function test_ordinary_content(): void {
        global $CFG;
        $this->resetAfterTest();
        $context = \context_system::instance();
        $text = "**Größe** and [a link](https://example.org/)\n\n1. one\n2. two";
        $this->assertSame(format_text($text, FORMAT_MARKDOWN, ['context' => $context]), answer_html::render($text, $context));
        $image = '<p>Größe &amp; Maß <img src="' . $CFG->wwwroot . '/pix/i/info.png" alt="Info"></p>';
        $this->assertSame($image, answer_html::without_remote_content($image));
    }
}
