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

use local_privateai\config;
use local_privateai\helper;

/**
 * Text extraction from stored files without external services.
 *
 * Office formats are read with ZipArchive and DOMDocument. PDF uses pdftotext (poppler-utils) when available and
 * falls back to a small pure-PHP reader that handles most text-based PDFs (not scanned images).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class extractor {
    /** @var int Maximum characters kept per file. */
    public const MAX_CHARS = 400000;

    /** @var int Bytes unpacked from one file at most. */
    private const MAX_UNPACKED = 64 * 1024 * 1024;

    /** @var string[] Supported extensions. */
    private const EXTENSIONS = ['pdf', 'docx', 'pptx', 'odt', 'odp', 'txt', 'md', 'csv', 'html', 'htm'];

    /**
     * Whether a file type is supported.
     *
     * @param string $filename File name.
     * @param string|null $mimetype Mime type.
     * @return bool
     */
    public static function supports(string $filename, ?string $mimetype = null): bool {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return in_array($ext, self::EXTENSIONS, true) || ($mimetype !== null && str_starts_with($mimetype, 'text/'));
    }

    /**
     * Extract plain text from a stored file.
     *
     * @param \stored_file $file File.
     * @return string Text, or an empty string when nothing could be read.
     */
    public static function extract(\stored_file $file): string {
        $ext = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        try {
            $text = match ($ext) {
                'pdf' => self::pdf($file),
                'docx' => self::zip_xml($file, ['word/document.xml'], '/^$/'),
                'pptx' => self::zip_xml($file, [], '~^ppt/slides/slide\d+\.xml$~'),
                'odt', 'odp' => self::zip_xml($file, ['content.xml'], '/^$/'),
                'html', 'htm' => helper::plain_text($file->get_content()),
                default => (string)$file->get_content(),
            };
        } catch (\Throwable $e) {
            debugging(
                'local_privateai: extraction failed for ' . $file->get_filename() . ': ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
            return '';
        }
        $text = \core_text::convert($text, mb_detect_encoding($text, ['UTF-8', 'ISO-8859-1', 'Windows-1252'], true) ?: 'UTF-8');
        $text = preg_replace('/[^\P{C}\n\t]+/u', ' ', $text) ?? '';
        return \core_text::substr(trim($text), 0, self::MAX_CHARS);
    }

    /**
     * Read the text nodes of XML parts in a zip-based office file.
     *
     * @param \stored_file $file File.
     * @param string[] $parts Part names to read.
     * @param string $pattern Regular expression for additional part names (sorted naturally).
     * @return string
     */
    private static function zip_xml(\stored_file $file, array $parts, string $pattern): string {
        $path = $file->copy_content_to_temp('local_privateai');
        if (!$path) {
            return '';
        }
        $zip = new \ZipArchive();
        $out = [];
        try {
            if ($zip->open($path) !== true) {
                return '';
            }
            $extra = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string)$zip->getNameIndex($i);
                if (preg_match($pattern, $name)) {
                    $extra[] = $name;
                }
            }
            natsort($extra);
            $unpacked = 0;
            foreach (array_merge($parts, $extra) as $part) {
                // A small file can hold a part of many gigabytes.
                $unpacked += (int)($zip->statName($part)['size'] ?? 0);
                if ($unpacked > self::MAX_UNPACKED) {
                    break;
                }
                $xml = $zip->getFromName($part);
                if ($xml === false) {
                    continue;
                }
                $out[] = self::xml_text($xml);
            }
            $zip->close();
        } finally {
            @unlink($path);
        }
        return implode("\n\n", array_filter($out));
    }

    /**
     * Text of an office XML part, keeping paragraph breaks.
     *
     * @param string $xml XML.
     * @return string
     */
    private static function xml_text(string $xml): string {
        // Paragraph ends become line breaks before tags are dropped.
        $xml = preg_replace('~</(w:p|a:p|text:p|text:h)>~', "\n", $xml) ?? $xml;
        $xml = preg_replace('~<(w:tab|w:br|text:tab|text:line-break)\b[^>]*/>~', ' ', $xml) ?? $xml;
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // LIBXML_NONET blocks network access; entity substitution is off so external entities are not loaded.
        $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$ok) {
            return '';
        }
        return trim(preg_replace("/[ \t]+/", ' ', (string)$dom->textContent) ?? '');
    }

    /**
     * Extract text from a PDF.
     *
     * @param \stored_file $file File.
     * @return string
     */
    private static function pdf(\stored_file $file): string {
        $binary = trim((string)config::get('pathtopdftotext', '/usr/bin/pdftotext'));
        if ($binary !== '' && is_executable($binary)) {
            $path = $file->copy_content_to_temp('local_privateai');
            if ($path) {
                try {
                    $text = self::run([$binary, '-enc', 'UTF-8', '-nopgbrk', '-q', $path, '-']);
                } finally {
                    @unlink($path);
                }
                if (trim($text) !== '') {
                    return $text;
                }
            }
        }
        return self::pdf_php((string)$file->get_content());
    }

    /**
     * Run a command without a shell and return its output. It is stopped when it takes too long.
     *
     * @param string[] $command Command and arguments.
     * @param int $seconds Longest time.
     * @return string
     */
    public static function run(array $command, int $seconds = 120): string {
        $pipes = [];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            return '';
        }
        $output = '';
        $until = microtime(true) + $seconds;
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $open = [$pipes[1], $pipes[2]];
        while ($open && strlen($output) < self::MAX_CHARS * 4 && microtime(true) < $until) {
            $ready = $open;
            $write = $except = null;
            if (!stream_select($ready, $write, $except, 1)) {
                continue;
            }
            foreach ($ready as $pipe) {
                // Messages are read as well, or a program with many of them would wait for ever.
                $data = (string)fread($pipe, 8192);
                $output .= $pipe === $pipes[1] ? $data : '';
            }
            $open = array_filter($open, static fn($pipe): bool => !feof($pipe));
        }
        if ($open) {
            proc_terminate($process, 9);
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        return $output;
    }

    /**
     * Minimal pure-PHP PDF text reader: inflates content streams and reads Tj and TJ operators.
     *
     * @param string $data PDF bytes.
     * @return string
     */
    public static function pdf_php(string $data): string {
        $text = [];
        if (!preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $data, $streams)) {
            return '';
        }
        $left = self::MAX_UNPACKED;
        foreach ($streams[1] as $stream) {
            // A stream that is larger than what is left gives an error like one that is not packed.
            $content = @gzuncompress($stream, $left);
            if ($content === false) {
                $content = @gzinflate($stream, $left);
            }
            if ($content === false) {
                $content = $stream;
            }
            $left -= strlen($content);
            if ($left <= 0) {
                break;
            }
            if (!preg_match_all('/(\[(?:[^\]\\\\]|\\\\.)*\]\s*TJ|\((?:[^)\\\\]|\\\\.)*\)\s*Tj|T\*|ET)/s', $content, $ops)) {
                continue;
            }
            $line = '';
            foreach ($ops[1] as $op) {
                if ($op === 'ET' || $op === 'T*') {
                    $text[] = $line;
                    $line = '';
                    continue;
                }
                preg_match_all('/\(((?:[^)\\\\]|\\\\.)*)\)/s', $op, $strings);
                foreach ($strings[1] as $string) {
                    $line .= stripcslashes($string);
                }
            }
            $text[] = $line;
        }
        $joined = implode("\n", array_filter(array_map('trim', $text), fn($l) => $l !== ''));
        // Drop strings that are mostly binary (fonts using custom encodings).
        return preg_match('//u', $joined) ? $joined : \core_text::convert($joined, 'ISO-8859-1');
    }
}
