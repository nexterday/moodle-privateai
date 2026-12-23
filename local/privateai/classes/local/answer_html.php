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

namespace local_privateai\local;

/**
 * Turns the Markdown of a model into HTML that loads nothing from other websites.
 *
 * A model reads texts that learners wrote, and such a text can ask it to add a picture whose address carries what it knows
 * about the reader. The browser would open that address without a click. So pictures from other sites become their
 * description, and players and frames are left out. Links stay, because they need a click.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_html {
    /** @var string[] Elements that load something by themselves and have no use in an answer. */
    private const REMOVED = ['video', 'audio', 'source', 'track', 'iframe', 'embed', 'object'];

    /** @var string Elements and attributes worth a closer look. */
    private const SUSPECT = '/<(?:img|video|audio|source|track|iframe|embed|object)\b|\s(?:style|background)\s*=/i';

    /**
     * Render an answer.
     *
     * @param string $markdown Answer of the model.
     * @param \context $context Where it is shown.
     * @param array $options More options for format_text().
     * @return string Cleaned HTML.
     */
    public static function render(string $markdown, \context $context, array $options = []): string {
        // Filters run first, because the media filter turns links into players.
        return self::without_remote_content(format_text($markdown, FORMAT_MARKDOWN, ['context' => $context] + $options));
    }

    /**
     * Remove what a browser would load from another website without a click.
     *
     * @param string $html Cleaned HTML.
     * @return string
     */
    public static function without_remote_content(string $html): string {
        if (!preg_match(self::SUSPECT, $html)) {
            return $html;
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $body = $loaded ? $document->getElementsByTagName('body')->item(0) : null;
        if (!$body) {
            return s(html_to_text($html, 0, false));
        }
        foreach (self::REMOVED as $name) {
            foreach (iterator_to_array($document->getElementsByTagName($name)) as $node) {
                $link = $node->getElementsByTagName('a')->item(0);
                $link ? $node->parentNode?->replaceChild($link, $node) : $node->parentNode?->removeChild($node);
            }
        }
        foreach (iterator_to_array($document->getElementsByTagName('img')) as $image) {
            if (!self::is_on_this_site($image->getAttribute('src')) || $image->hasAttribute('srcset')) {
                $image->parentNode->replaceChild($document->createTextNode($image->getAttribute('alt')), $image);
            }
        }
        foreach (iterator_to_array($document->getElementsByTagName('*')) as $node) {
            $node->removeAttribute('background');
            // A style can load a picture too, and a backslash can hide the word.
            if (preg_match('/url|image|\\\\/i', $node->getAttribute('style'))) {
                $node->removeAttribute('style');
            }
        }
        return implode('', array_map(
            static fn(\DOMNode $node): string => (string)$document->saveHTML($node),
            iterator_to_array($body->childNodes)
        ));
    }

    /**
     * Whether an address is a full address on this site. Others are refused, because browsers read some short forms as
     * another website.
     *
     * @param string $url Address.
     * @return bool
     */
    private static function is_on_this_site(string $url): bool {
        global $CFG;
        return str_starts_with($url, $CFG->wwwroot . '/');
    }
}
