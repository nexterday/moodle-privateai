<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Text recognition for scans

Scanned PDFs and photos of worksheets have no text layer, so they cannot be searched. Add a text
recognition connection under **Connections > Text recognition (OCR)**. Each file is read once, also when
it is used in several courses, and indexed with the next run of its activity.

**Tesseract worker (recommended).** A small HTTP service next to the AI server. Moodle sends the file as
the request body with its mime type and the languages in the query string (`?lang=eng+deu`), with an
optional `Authorization: Bearer` key. The worker answers with JSON `{"text": "...", "pages": 3}` or plain
text. Any service that does this works; it must be on your own network unless you allow a remote host for
the connection. A minimal worker needs `tesseract-ocr`, the language packs and `poppler-utils` (to turn
PDF pages into pictures).

**Image model of Private AI.** Needs no extra server: every page goes to the vision model of the hub. It
is much slower and is limited to a number of pages per file. PDFs need `pdftoppm` (from
`poppler-utils`, found next to `pdftotext`), Ghostscript or the PHP Imagick extension. Many Linux
distributions forbid Imagick to read PDF files, so it is only used when it can and nothing else is there.

The gap radar lists PDFs without readable text and offers to have them read. The Connections page shows
how many files were read, are waiting or could not be read.
