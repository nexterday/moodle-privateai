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

namespace local_aitranslate\local;

/**
 * Divides a text into passages that can be translated one by one, and puts it together again.
 *
 * Everything around the passages stays as it is: structure, pictures, videos, formulas, code and addresses.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class passages {
    /** @var string[] Elements whose content nobody translates. */
    private const SOLID = ['audio', 'canvas', 'code', 'embed', 'iframe', 'kbd', 'math', 'object', 'pre', 'samp', 'script', 'style',
        'svg', 'textarea', 'video'];

    /** @var string[] Elements that begin a passage of their own. */
    private const BLOCKS = ['address', 'article', 'aside', 'blockquote', 'caption', 'center', 'dd', 'details', 'div', 'dl', 'dt',
        'fieldset', 'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'li', 'main',
        'nav', 'ol', 'p', 'pre', 'section', 'summary', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'ul'];

    /** @var string What stays as it is inside of a sentence: formulas, addresses, and what looks like a mark. */
    private const PROTECTED = '~(\\\\\(.+?\\\\\)|\\\\\[.+?\\\\\]|\$\$.+?\$\$|\[tex\].+?\[/tex\]'
        . '|https?://[^\s<>"]+|</?\d{1,3}/?>)~su';

    /** @var \DOMDocument Document. */
    private \DOMDocument $dom;

    /** @var array[] Passages: text, nodes (what they were made of), marks (nodes by number) or attribute (an alt text). */
    private array $units = [];

    /**
     * Constructor.
     *
     * @param string $html Text.
     */
    public function __construct(string $html) {
        $this->dom = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        $this->dom->loadHTML('<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>'
            . '<body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $this->walk($this->body());
        foreach ((new \DOMXPath($this->dom))->query('//img[@alt]') as $image) {
            if (self::has_words($image->getAttribute('alt'))) {
                $this->units[] = ['text' => trim($image->getAttribute('alt')), 'image' => $image];
            }
        }
    }

    /**
     * Whether a text already holds several languages for a filter. Translating it would mix them.
     *
     * @param string $html Text.
     * @return bool
     */
    public static function is_multilang(string $html): bool {
        return (bool)preg_match('~\{mlang\b|class\s*=\s*["\'][^"\']*\bmultilang\b~i', $html);
    }

    /**
     * Name of a passage. A passage that changes gets another name.
     *
     * @param string $text Text with marks.
     * @return string
     */
    public static function hash(string $text): string {
        return sha1($text);
    }

    /**
     * The passages, each once.
     *
     * @return string[] Text with marks by hash, in the order of the text.
     */
    public function texts(): array {
        $texts = [];
        foreach ($this->units as $unit) {
            $texts[self::hash($unit['text'])] = $unit['text'];
        }
        return $texts;
    }

    /**
     * The text with other passages. Can be called once.
     *
     * @param string[] $translations Translations with marks by hash. The others stay in the original.
     * @return string HTML
     */
    public function render(array $translations): string {
        // Pictures first, because passages copy them.
        foreach ($this->units as $unit) {
            $text = $translations[self::hash($unit['text'])] ?? '';
            if ($text !== '' && isset($unit['image'])) {
                $unit['image']->setAttribute('alt', $text);
            }
        }
        foreach ($this->units as $unit) {
            if (isset($unit['image'])) {
                continue;
            }
            $text = $translations[self::hash($unit['text'])] ?? '';
            $first = $unit['nodes'][0];
            if ($text === '') {
                $this->leave($unit['nodes']);
                continue;
            }
            $new = marks::build($this->dom, $text, $unit['marks']);
            $first->parentNode->insertBefore($new, $first);
            foreach ($unit['nodes'] as $node) {
                $node->parentNode->removeChild($node);
            }
        }
        return $this->html();
    }

    /**
     * Mark a passage that is shown in the original.
     *
     * @param \DOMNode[] $nodes Passage.
     */
    private function leave(array $nodes): void {
        $wrapper = $this->dom->createElement('span');
        $wrapper->setAttribute('class', 'local-aitranslate-original');
        $nodes[0]->parentNode->insertBefore($wrapper, $nodes[0]);
        foreach ($nodes as $node) {
            $wrapper->appendChild($node);
        }
    }

    /**
     * The document as HTML.
     *
     * @return string
     */
    private function html(): string {
        $html = '';
        foreach ($this->body()->childNodes as $node) {
            $html .= $this->dom->saveHTML($node);
        }
        return $html;
    }

    /**
     * Body of the document.
     *
     * @return \DOMElement
     */
    private function body(): \DOMElement {
        return $this->dom->getElementsByTagName('body')->item(0);
    }

    /**
     * Look for passages below an element.
     *
     * @param \DOMNode $parent Element.
     */
    private function walk(\DOMNode $parent): void {
        $run = [];
        foreach (iterator_to_array($parent->childNodes) as $node) {
            $isbreak = $node->nodeName === 'br';
            if (!$isbreak && !self::has_blocks($node)) {
                $run[] = $node;
                continue;
            }
            $this->add($run);
            $run = [];
            if (!$isbreak && !in_array($node->nodeName, self::SOLID, true)) {
                $this->walk($node);
            }
        }
        $this->add($run);
    }

    /**
     * Whether an element is a block or holds one.
     *
     * @param \DOMNode $node Node.
     * @return bool
     */
    private static function has_blocks(\DOMNode $node): bool {
        if (!$node instanceof \DOMElement) {
            return false;
        }
        if (in_array($node->nodeName, self::BLOCKS, true)) {
            return true;
        }
        foreach (in_array($node->nodeName, self::SOLID, true) ? [] : $node->childNodes as $child) {
            if ($child->nodeName === 'br' || self::has_blocks($child)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether something stays as it is: a picture, a formula, code, or anything without words.
     *
     * @param \DOMNode $node Node.
     * @return bool
     */
    public static function is_solid(\DOMNode $node): bool {
        if (!$node instanceof \DOMElement) {
            return true;
        }
        return in_array($node->nodeName, self::SOLID, true) || $node->getAttribute('translate') === 'no'
            || !self::has_words($node->textContent);
    }

    /**
     * Whether there is anything to translate.
     *
     * @param string $text Text.
     * @return bool
     */
    private static function has_words(string $text): bool {
        return (bool)preg_match('~\p{L}~u', preg_replace(self::PROTECTED, '', $text));
    }

    /**
     * Make a passage of nodes that belong together.
     *
     * @param \DOMNode[] $nodes Nodes.
     */
    private function add(array $nodes): void {
        $blank = static fn(\DOMNode $node): bool => $node instanceof \DOMComment
            || ($node instanceof \DOMText && trim($node->data, " \t\n\r\0\x0B\u{a0}") === '');
        while ($nodes && $blank(reset($nodes))) {
            array_shift($nodes);
        }
        while ($nodes && $blank(end($nodes))) {
            array_pop($nodes);
        }
        if (!$nodes) {
            return;
        }
        if (count($nodes) === 1 && $nodes[0] instanceof \DOMElement) {
            // A line that is bold as a whole needs no mark.
            if (!self::is_solid($nodes[0])) {
                $this->walk($nodes[0]);
            }
            return;
        }
        $marks = [];
        $text = trim(preg_replace('~\s+~u', ' ', $this->mark($nodes, $marks)));
        if (self::has_words(preg_replace(marks::PATTERN, '', $text))) {
            $this->units[] = ['text' => $text, 'nodes' => $nodes, 'marks' => $marks];
        }
    }

    /**
     * Text with marks.
     *
     * @param iterable $nodes Nodes.
     * @param \DOMNode[] $marks Nodes by number, added to.
     * @return string
     */
    private function mark(iterable $nodes, array &$marks): string {
        $text = '';
        foreach ($nodes as $node) {
            if ($node instanceof \DOMText) {
                foreach (preg_split(self::PROTECTED, $node->data, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $piece) {
                    $text .= $i % 2 ? $this->solid($this->dom->createTextNode($piece), $marks) : $piece;
                }
            } else if ($node instanceof \DOMElement && !self::is_solid($node)) {
                $number = count($marks) + 1;
                $marks[$number] = $node;
                $text .= "<$number>" . $this->mark($node->childNodes, $marks) . "</$number>";
            } else if ($node instanceof \DOMElement) {
                $text .= $this->solid($node, $marks);
            }
        }
        return $text;
    }

    /**
     * Mark for something that stays as it is.
     *
     * @param \DOMNode $node Node.
     * @param \DOMNode[] $marks Nodes by number, added to.
     * @return string
     */
    private function solid(\DOMNode $node, array &$marks): string {
        $number = count($marks) + 1;
        $marks[$number] = $node;
        return "<$number/>";
    }
}
