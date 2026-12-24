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

namespace local_privateai\library;

/**
 * Reads the answers of an OAI-PMH repository.
 *
 * Elements are found by their name without the namespace, so Dublin Core and OpenAIRE records need the same few lines.
 * The XML parser never opens a network connection, and an answer with a document type is refused, so an answer cannot
 * bring entities of its own.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class parser {
    /** @var int Authors kept per paper. Physics papers can have thousands. */
    private const MAX_AUTHORS = 10;

    /** @var int Characters kept of a description. */
    private const MAX_DESCRIPTION = 10000;

    /** @var int Shortest text that counts as a description. */
    private const MIN_DESCRIPTION = 60;

    /**
     * Read an answer.
     *
     * @param string $xml XML.
     * @return \DOMElement Root element.
     * @throws \moodle_exception When it is not an OAI-PMH answer.
     */
    public static function load(string $xml): \DOMElement {
        // Repositories pass on control characters from their sources, which XML does not allow.
        $xml = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $xml) ?? '';
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $ok = $xml !== '' && stripos($xml, '<!DOCTYPE') === false
            && $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$ok || $dom->documentElement?->localName !== 'OAI-PMH') {
            throw new \moodle_exception('error:libraryxml', 'local_privateai');
        }
        return $dom->documentElement;
    }

    /**
     * Error the repository reports.
     *
     * @param \DOMElement $root Root element.
     * @return string[]|null Code and message.
     */
    public static function error(\DOMElement $root): ?array {
        foreach (self::children($root, 'error') as $error) {
            return [$error->getAttribute('code'), self::clean($error->textContent)];
        }
        return null;
    }

    /**
     * What the repository says about itself.
     *
     * @param \DOMElement $root Root element.
     * @return string[] Keys: name, granularity, deletions.
     */
    public static function identify(\DOMElement $root): array {
        $about = self::children($root, 'Identify')[0] ?? null;
        if (!$about) {
            throw new \moodle_exception('error:libraryxml', 'local_privateai');
        }
        $value = fn(string $name): string => self::clean((self::children($about, $name)[0] ?? null)?->textContent ?? '');
        return ['name' => \core_text::substr($value('repositoryName'), 0, 200), 'granularity' => $value('granularity'),
            'deletions' => $value('deletedRecord')];
    }

    /**
     * Formats of the records.
     *
     * @param \DOMElement $root Root element.
     * @return string[]
     */
    public static function formats(\DOMElement $root): array {
        return self::texts($root, 'metadataPrefix');
    }

    /**
     * Collections.
     *
     * @param \DOMElement $root Root element.
     * @return string[] Names by id.
     */
    public static function sets(\DOMElement $root): array {
        $sets = [];
        foreach ($root->getElementsByTagNameNS('*', 'set') as $set) {
            $id = self::clean((self::children($set, 'setSpec')[0] ?? null)?->textContent ?? '');
            if ($id !== '') {
                $sets[$id] = self::clean((self::children($set, 'setName')[0] ?? null)?->textContent ?? '') ?: $id;
            }
        }
        return $sets;
    }

    /**
     * One page of records.
     *
     * @param \DOMElement $root Root element.
     * @return array Keys: records, token (empty on the last page), total (null when not stated), date (of the answer).
     */
    public static function page(\DOMElement $root): array {
        $page = ['records' => [], 'token' => self::token($root), 'total' => null,
            'date' => self::clean((self::children($root, 'responseDate')[0] ?? null)?->textContent ?? '')];
        foreach ($root->getElementsByTagNameNS('*', 'record') as $record) {
            $page['records'][] = self::record($record);
        }
        foreach ($root->getElementsByTagNameNS('*', 'resumptionToken') as $token) {
            $size = $token->getAttribute('completeListSize');
            $page['total'] = ctype_digit($size) ? (int)$size : null;
        }
        if ($page['total'] === null && $page['token'] === '') {
            $page['total'] = count($page['records']);
        }
        return $page;
    }

    /**
     * Token of the next page.
     *
     * @param \DOMElement $root Root element.
     * @return string Empty when this is the last page.
     */
    public static function token(\DOMElement $root): string {
        foreach ($root->getElementsByTagNameNS('*', 'resumptionToken') as $token) {
            return trim($token->textContent);
        }
        return '';
    }

    /**
     * One record.
     *
     * @param \DOMElement $record Record element.
     * @return array Keys: identifier, deleted; and for papers title, authors, year, language, subjects, description, licence,
     *               url, fileurl.
     */
    private static function record(\DOMElement $record): array {
        $header = self::children($record, 'header')[0] ?? null;
        $paper = ['identifier' => self::clean((self::children($header, 'identifier')[0] ?? null)?->textContent ?? ''),
            'deleted' => $header?->getAttribute('status') === 'deleted'];
        $metadata = self::children($record, 'metadata')[0] ?? null;
        if ($paper['deleted'] || !$metadata) {
            return $paper + ['title' => ''];
        }
        return $paper + [
            'title' => \core_text::substr(self::texts($metadata, 'title')[0] ?? '', 0, 1000),
            'authors' => self::authors($metadata),
            'year' => self::year($metadata),
            'language' => self::language(self::texts($metadata, 'language')[0] ?? ''),
            'subjects' => self::subjects($metadata),
            'description' => self::description($metadata),
            'licence' => licences::code(self::rights($metadata)),
            'url' => self::link($metadata),
            'fileurl' => self::file($metadata),
        ];
    }

    /**
     * Authors, with "et al." for long lists.
     *
     * @param \DOMElement $metadata Metadata.
     * @return string
     */
    private static function authors(\DOMElement $metadata): string {
        $names = self::texts($metadata, 'creatorName') ?: self::texts($metadata, 'creator');
        // Some repositories add the ORCID number to the name.
        $names = array_map(fn(string $name): string => preg_replace('/;\s*id_orcid\b.*$/', '', $name), $names);
        $more = count($names) > self::MAX_AUTHORS ? ' et al.' : '';
        return \core_text::substr(implode('; ', array_slice($names, 0, self::MAX_AUTHORS)), 0, 1000) . $more;
    }

    /**
     * Year of publication.
     *
     * @param \DOMElement $metadata Metadata.
     * @return int 0 when unknown.
     */
    private static function year(\DOMElement $metadata): int {
        $dates = [];
        foreach ($metadata->getElementsByTagNameNS('*', 'date') as $date) {
            // The date of issue comes first. Other dates say when the file was uploaded.
            $issued = in_array($date->getAttribute('dateType'), ['', 'Issued'], true);
            $issued ? array_unshift($dates, $date->textContent) : $dates[] = $date->textContent;
        }
        return preg_match('/\b(1[5-9]\d{2}|20\d{2})\b/', $dates[0] ?? '', $m) ? (int)$m[1] : 0;
    }

    /**
     * Two-letter code of a language.
     *
     * @param string $value Language as the record states it, for example "eng", "en_US" or "German".
     * @return string Empty when unknown.
     */
    public static function language(string $value): string {
        $value = strtolower(trim($value));
        $long = ['eng' => 'en', 'fre' => 'fr', 'fra' => 'fr', 'ger' => 'de', 'deu' => 'de', 'ita' => 'it', 'spa' => 'es',
            'por' => 'pt', 'dut' => 'nl', 'nld' => 'nl', 'ara' => 'ar', 'rus' => 'ru', 'chi' => 'zh', 'zho' => 'zh',
            'english' => 'en', 'french' => 'fr', 'german' => 'de', 'italian' => 'it', 'spanish' => 'es'];
        return $long[$value] ?? (preg_match('/^([a-z]{2})(?:[-_].*)?$/', $value, $m) ? $m[1] : '');
    }

    /**
     * Subjects, without the codes that only machines read.
     *
     * @param \DOMElement $metadata Metadata.
     * @return string
     */
    private static function subjects(\DOMElement $metadata): string {
        $subjects = array_filter(self::texts($metadata, 'subject'), fn(string $s): bool => !str_starts_with($s, 'info:'));
        return \core_text::substr(implode('; ', array_unique($subjects)), 0, 2000);
    }

    /**
     * Description. Repositories also put ISSN numbers and notes of a few words into this field.
     *
     * @param \DOMElement $metadata Metadata.
     * @return string
     */
    private static function description(\DOMElement $metadata): string {
        $texts = array_filter(
            array_unique(self::texts($metadata, 'description')),
            fn(string $text): bool => \core_text::strlen($text) >= self::MIN_DESCRIPTION
        );
        return \core_text::substr(implode("\n", $texts), 0, self::MAX_DESCRIPTION);
    }

    /**
     * Everything the record says about rights.
     *
     * @param \DOMElement $metadata Metadata.
     * @return string[]
     */
    private static function rights(\DOMElement $metadata): array {
        $statements = [];
        foreach (['licenseCondition' => 'uri', 'rights' => 'rightsURI'] as $name => $attribute) {
            foreach ($metadata->getElementsByTagNameNS('*', $name) as $element) {
                array_push($statements, $element->getAttribute($attribute), self::clean($element->textContent));
            }
        }
        return $statements;
    }

    /**
     * Link for readers. The page in the repository comes before the DOI, which often leads to a publisher's paywall.
     *
     * @param \DOMElement $metadata Metadata.
     * @return string
     */
    private static function link(\DOMElement $metadata): string {
        $links = [];
        foreach (['identifier' => 'identifierType', 'alternateIdentifier' => 'alternateIdentifierType'] as $name => $attribute) {
            foreach ($metadata->getElementsByTagNameNS('*', $name) as $element) {
                $value = self::clean($element->textContent);
                $links[] = match (strtolower($element->getAttribute($attribute))) {
                    'handle' => preg_match('~^https?://~i', $value) ? $value : 'https://hdl.handle.net/' . $value,
                    'doi' => preg_match('~^https?://~i', $value) ? $value : 'https://doi.org/' . $value,
                    default => $value,
                };
            }
        }
        $links = array_filter(array_map([self::class, 'url'], $links));
        usort($links, fn(string $a, string $b): int => str_contains($a, '//doi.org/') <=> str_contains($b, '//doi.org/'));
        return $links[0] ?? '';
    }

    /**
     * Address of the paper itself, when the record names a PDF.
     *
     * @param \DOMElement $metadata Metadata.
     * @return string
     */
    private static function file(\DOMElement $metadata): string {
        foreach ($metadata->getElementsByTagNameNS('*', 'file') as $file) {
            if ($file->getAttribute('mimeType') === 'application/pdf' && $url = self::url(self::clean($file->textContent))) {
                return $url;
            }
        }
        return '';
    }

    /**
     * A web address, or an empty string for anything else.
     *
     * @param string $value Value.
     * @return string
     */
    private static function url(string $value): string {
        return preg_match('~^https?://~i', $value) ? (string)clean_param($value, PARAM_URL) : '';
    }

    /**
     * Texts of all elements with a name, at any depth, without empty ones.
     *
     * @param \DOMElement $parent Element.
     * @param string $name Name without namespace.
     * @return string[]
     */
    private static function texts(\DOMElement $parent, string $name): array {
        $texts = [];
        foreach ($parent->getElementsByTagNameNS('*', $name) as $element) {
            $texts[] = self::clean($element->textContent);
        }
        return array_values(array_filter($texts, fn(string $text): bool => $text !== ''));
    }

    /**
     * Direct children with a name.
     *
     * @param \DOMElement|null $parent Element.
     * @param string $name Name without namespace.
     * @return \DOMElement[]
     */
    private static function children(?\DOMElement $parent, string $name): array {
        $children = [];
        foreach ($parent?->childNodes ?? [] as $child) {
            if ($child instanceof \DOMElement && $child->localName === $name) {
                $children[] = $child;
            }
        }
        return $children;
    }

    /**
     * Plain text on one line. Some repositories keep HTML in titles and descriptions.
     *
     * @param string $text Text.
     * @return string
     */
    private static function clean(string $text): string {
        // Only real tags: a description may say that x < y.
        $text = preg_replace('~</?(?:p|br|i|b|em|strong|sub|sup|span|div|jats:\w+)\b[^<>]*>~i', ' ', $text) ?? $text;
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
