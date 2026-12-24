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

namespace local_privateai\form;

use local_privateai\engine\client;
use local_privateai\local\connections;
use local_privateai\local\engine;
use local_privateai\local\mapper;
use local_privateai\local\media;
use local_privateai\media\comfyui;
use local_privateai\media\openai_audio;
use local_privateai\media\video_worker;
use local_privateai\server_exception;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Add or edit an AI backend, a knowledge source (with field mapping and filters), a text recognition service, a media worker
 * or an engine.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection_form extends \moodleform {
    /** @var int Filter rows shown. */
    public const FILTER_ROWS = 4;

    /** @var string[] Drivers that are reached at the address in the field "url". */
    private const URL_DRIVERS = ['rest', 'tesseract_http', 'openai_audio', 'video_worker', 'comfyui'];

    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $kind = $this->_customdata['kind'];
        $c = 'local_privateai';
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'kind', $kind);
        $mform->setType('kind', PARAM_ALPHA);

        $mform->addElement('header', 'general', get_string('conn:general', $c));
        $mform->addElement('text', 'name', get_string('conn:name', $c), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $drivers = [];
        // Research libraries have a page of their own.
        foreach (array_diff(connections::DRIVERS[$kind], [connections::LIBRARY]) as $driver) {
            $drivers[$driver] = get_string('driver_' . $driver, $c);
        }
        $mform->addElement('select', 'driver', get_string('conn:driver', $c), $drivers);
        $mform->addHelpButton('driver', 'conn:driver', $c);
        $mform->addElement('advcheckbox', 'enabled', get_string('enable'));
        $mform->setDefault('enabled', 1);
        if ($kind === engine::KIND) {
            $this->engine_fields();
            $this->add_action_buttons();
            return;
        }
        $mform->addElement('advcheckbox', 'allowremote', get_string('conn:allowremote', $c), get_string(
            'conn:allowremote_label',
            $c
        ));
        $mform->addHelpButton('allowremote', 'conn:allowremote', $c);

        if ($kind === 'ocr') {
            $this->ocr_fields();
        } else if ($kind === 'media') {
            $this->media_fields();
        } else if ($kind === 'backend') {
            $mform->addElement('text', 'endpoint', get_string('conn:endpoint', $c), ['size' => 50]);
            $mform->setType('endpoint', PARAM_URL);
            $mform->addRule('endpoint', null, 'required', null, 'client');
            $mform->addHelpButton('endpoint', 'conn:endpoint', $c);
            $mform->addElement('passwordunmask', 'apikey', get_string('conn:apikey', $c));
            $mform->setType('apikey', PARAM_RAW_TRIMMED);
            $mform->addHelpButton('apikey', 'conn:apikey', $c);
            foreach (['chatmodel', 'embedmodel', 'visionmodel'] as $name) {
                $mform->addElement('text', $name, get_string($name, $c));
                $mform->setType($name, PARAM_RAW_TRIMMED);
            }
            $mform->addElement('header', 'routing', get_string('conn:routing', $c));
            foreach (\local_privateai\backend\factory::PURPOSES as $purpose) {
                $mform->addElement('advcheckbox', 'route_' . $purpose, get_string('conn:route_' . $purpose, $c));
            }
            $mform->addHelpButton('route_embed', 'conn:route_embed', $c);
        } else {
            $mform->addElement('header', 'access', get_string('conn:access', $c));
            $mform->addElement('text', 'url', get_string('conn:url', $c), ['size' => 60]);
            $mform->setType('url', PARAM_URL);
            $mform->addHelpButton('url', 'conn:url', $c);
            $mform->hideIf('url', 'driver', 'neq', 'rest');
            $mform->addElement('select', 'method', get_string('conn:method', $c), ['GET' => 'GET', 'POST' => 'POST']);
            $mform->hideIf('method', 'driver', 'neq', 'rest');
            $mform->addElement('textarea', 'body', get_string('conn:body', $c), ['rows' => 3, 'cols' => 60]);
            $mform->setType('body', PARAM_RAW);
            $mform->hideIf('body', 'method', 'neq', 'POST');
            $mform->hideIf('body', 'driver', 'neq', 'rest');
            $mform->addElement('textarea', 'headers', get_string('conn:headers', $c), ['rows' => 2, 'cols' => 60]);
            $mform->setType('headers', PARAM_RAW);
            $mform->addHelpButton('headers', 'conn:headers', $c);
            $mform->hideIf('headers', 'driver', 'neq', 'rest');
            $mform->addElement('passwordunmask', 'apikey', get_string('conn:apikey', $c));
            $mform->setType('apikey', PARAM_RAW_TRIMMED);
            $mform->hideIf('apikey', 'driver', 'neq', 'rest');
            $mform->addElement('select', 'paging', get_string('conn:paging', $c), [
                'none' => get_string('conn:paging_none', $c), 'page' => get_string('conn:paging_page', $c),
                'offset' => get_string('conn:paging_offset', $c), 'next' => get_string('conn:paging_next', $c)]);
            $mform->addHelpButton('paging', 'conn:paging', $c);
            $mform->hideIf('paging', 'driver', 'neq', 'rest');
            foreach (
                ['pageparam' => 'page', 'sizeparam' => '', 'pagesize' => 100, 'firstpage' => 1, 'maxpages' => 50,
                    'nextpath' => 'next'] as $name => $default
            ) {
                $mform->addElement('text', $name, get_string('conn:' . $name, $c), ['size' => 20]);
                $mform->setType($name, is_int($default) ? PARAM_INT : PARAM_RAW_TRIMMED);
                $mform->setDefault($name, $default);
                $mform->hideIf($name, 'driver', 'neq', 'rest');
                $mform->hideIf($name, 'paging', 'eq', 'none');
            }
            $mform->hideIf('nextpath', 'paging', 'neq', 'next');
            $mform->hideIf('pageparam', 'paging', 'eq', 'next');
            $mform->hideIf('sizeparam', 'paging', 'eq', 'next');
            $mform->hideIf('firstpage', 'paging', 'neq', 'page');

            $mform->addElement('select', 'dbtype', get_string('conn:dbtype', $c), ['pgsql' => 'PostgreSQL', 'mysqli' => 'MySQL',
                'mariadb' => 'MariaDB', 'sqlsrv' => 'SQL Server']);
            $mform->hideIf('dbtype', 'driver', 'neq', 'sql');
            foreach (
                ['host' => PARAM_HOST, 'port' => PARAM_INT, 'dbname' => PARAM_RAW_TRIMMED,
                'user' => PARAM_RAW_TRIMMED] as $name => $type
            ) {
                $mform->addElement('text', $name, get_string('conn:' . $name, $c));
                $mform->setType($name, $type);
                $mform->hideIf($name, 'driver', 'neq', 'sql');
            }
            $mform->addElement('passwordunmask', 'password', get_string('conn:password', $c));
            $mform->setType('password', PARAM_RAW);
            $mform->hideIf('password', 'driver', 'neq', 'sql');
            $mform->addElement('textarea', 'query', get_string('conn:query', $c), ['rows' => 5, 'cols' => 70,
                'class' => 'local-privateai-mono']);
            $mform->setType('query', PARAM_RAW);
            $mform->addHelpButton('query', 'conn:query', $c);
            $mform->hideIf('query', 'driver', 'neq', 'sql');

            $mform->addElement('header', 'mappinghdr', get_string('conn:mapping', $c));
            $mform->setExpanded('mappinghdr');
            $mform->addElement('html', \html_writer::div(get_string('conn:mapping_intro', $c), 'alert alert-info'));
            foreach (
                ['records' => '', 'id' => 'id', 'title' => 'title', 'text' => 'text', 'url' => '',
                'updated' => ''] as $name => $default
            ) {
                $mform->addElement('text', 'map_' . $name, get_string('conn:map_' . $name, $c), ['size' => 50]);
                $mform->setType('map_' . $name, PARAM_RAW_TRIMMED);
                $mform->setDefault('map_' . $name, $default);
                $mform->addHelpButton('map_' . $name, 'conn:map_' . $name, $c);
            }
            $mform->hideIf('map_records', 'driver', 'neq', 'rest');
            $mform->addElement('select', 'coursemode', get_string('conn:coursemode', $c), [
                'site' => get_string('conn:coursemode_site', $c), 'fixed' => get_string('conn:coursemode_fixed', $c),
                'field' => get_string('conn:coursemode_field', $c)]);
            $mform->addHelpButton('coursemode', 'conn:coursemode', $c);
            $courses = [];
            foreach (get_courses('all', 'c.fullname ASC', 'c.id, c.fullname') as $course) {
                if ((int)$course->id !== (int)SITEID) {
                    $courses[$course->id] = format_string($course->fullname);
                }
            }
            $mform->addElement('autocomplete', 'courseids', get_string('conn:courseids', $c), $courses, ['multiple' => true]);
            $mform->hideIf('courseids', 'coursemode', 'neq', 'fixed');
            $mform->addElement('text', 'coursefield', get_string('conn:coursefield', $c));
            $mform->setType('coursefield', PARAM_RAW_TRIMMED);
            $mform->hideIf('coursefield', 'coursemode', 'neq', 'field');
            $mform->addElement('select', 'coursematch', get_string('conn:coursematch', $c), [
                'idnumber' => get_string('idnumbercourse'), 'shortname' => get_string('shortnamecourse'),
                'id' => 'ID', 'category' => get_string('conn:coursematch_category', $c)]);
            $mform->hideIf('coursematch', 'coursemode', 'neq', 'field');
            $mform->addElement('textarea', 'valuemap', get_string('conn:valuemap', $c), ['rows' => 3, 'cols' => 50]);
            $mform->setType('valuemap', PARAM_RAW);
            $mform->addHelpButton('valuemap', 'conn:valuemap', $c);
            $mform->hideIf('valuemap', 'coursemode', 'neq', 'field');

            $ops = [];
            foreach (mapper::OPERATORS as $op) {
                $ops[$op] = get_string('op_' . $op, $c);
            }
            for ($i = 0; $i < self::FILTER_ROWS; $i++) {
                $mform->addGroup([
                    $mform->createElement('text', 'path', '', ['size' => 20, 'placeholder' => get_string('conn:filterpath', $c)]),
                    $mform->createElement('select', 'op', '', $ops),
                    $mform->createElement('text', 'value', '', ['size' => 20, 'placeholder' => get_string('conn:filtervalue', $c)]),
                ], 'filter' . $i, $i === 0 ? get_string('conn:filters', $c) : '', ' ', true);
                $mform->setType('filter' . $i . '[path]', PARAM_RAW_TRIMMED);
                $mform->setType('filter' . $i . '[value]', PARAM_RAW_TRIMMED);
            }
            $mform->addHelpButton('filter0', 'conn:filters', $c);
            $mform->addElement('text', 'interval', get_string('conn:interval', $c), ['size' => 4]);
            $mform->setType('interval', PARAM_INT);
            $mform->setDefault('interval', 24);
            if (!empty($this->_customdata['id'])) {
                $mform->addElement('html', '<div class="local-privateai mb-3"><button type="button" class="btn btn-secondary" '
                    . 'data-action="lpai-preview" data-connectionid="' . (int)$this->_customdata['id'] . '">'
                    . get_string('conn:preview', $c) . '</button> <span class="small">' . get_string('conn:preview_help', $c)
                    . '</span><div class="local-privateai-result" data-region="lpai-result" role="status" aria-live="polite">'
                    . '</div></div>');
            }
        }
        $this->add_action_buttons();
    }

    /**
     * Fields of a text recognition service.
     */
    private function ocr_fields(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $mform->hideIf('allowremote', 'driver', 'eq', 'vision');
        $mform->addElement('header', 'ocrhdr', get_string('conn:ocr', $c));
        $mform->setExpanded('ocrhdr');
        $mform->addElement('html', \html_writer::div(get_string('conn:ocr_intro', $c), 'alert alert-info'));
        $mform->addElement('text', 'url', get_string('conn:ocr_url', $c), ['size' => 60]);
        $mform->setType('url', PARAM_URL);
        $mform->addHelpButton('url', 'conn:ocr_url', $c);
        $mform->hideIf('url', 'driver', 'neq', 'tesseract_http');
        $mform->addElement('passwordunmask', 'apikey', get_string('conn:apikey', $c));
        $mform->setType('apikey', PARAM_RAW_TRIMMED);
        $mform->hideIf('apikey', 'driver', 'neq', 'tesseract_http');
        $mform->addElement('text', 'languages', get_string('conn:ocr_languages', $c), ['size' => 20]);
        $mform->setType('languages', PARAM_RAW_TRIMMED);
        $mform->setDefault('languages', 'eng');
        $mform->addHelpButton('languages', 'conn:ocr_languages', $c);
        $mform->hideIf('languages', 'driver', 'neq', 'tesseract_http');
        $mform->addElement('text', 'maxpages', get_string('conn:ocr_maxpages', $c), ['size' => 5]);
        $mform->setType('maxpages', PARAM_INT);
        $mform->setDefault('maxpages', 50);
        $mform->addHelpButton('maxpages', 'conn:ocr_maxpages', $c);
        $mform->hideIf('maxpages', 'driver', 'neq', 'vision');
        $vision = \local_privateai\backend\factory::for_purpose('vision')->get_model('vision');
        $renderer = \local_privateai\local\pdf_pages::renderer();
        $status = ($vision !== '' ? get_string('conn:ocr_visionmodel', $c, s($vision)) : get_string('conn:ocr_novision', $c))
            . ' ' . get_string($renderer !== '' ? 'conn:ocr_pdfpages' : 'conn:ocr_nopdfpages', $c);
        $mform->addElement('static', 'visionstatus', get_string('conn:ocr_vision', $c), $status);
        $mform->hideIf('visionstatus', 'driver', 'neq', 'vision');
    }

    /**
     * Fields of an engine, and how to start one.
     */
    private function engine_fields(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $isnew = empty($this->_customdata['id']);
        if ($isnew) {
            $mform->setDefault('name', get_string('driver_engine', $c));
            $mform->addElement('header', 'enginehelp', get_string('conn:engine_help', $c));
            $mform->setExpanded('enginehelp');
            $mform->addElement('html', \html_writer::div(get_string('conn:engine_intro', $c), 'alert alert-info')
                . \html_writer::tag('ol', \html_writer::tag('li', get_string('conn:engine_step1', $c))
                    . \html_writer::tag('li', get_string('conn:engine_step2', $c) . self::commands())
                    . \html_writer::tag('li', get_string('conn:engine_step3', $c))));
        }
        $mform->addElement('header', 'enginehdr', get_string('conn:engine', $c));
        $mform->setExpanded('enginehdr');
        $mform->addElement('text', 'url', get_string('conn:engine_url', $c), ['size' => 50]);
        $mform->setType('url', PARAM_URL);
        $mform->addRule('url', null, 'required', null, 'client');
        $mform->addHelpButton('url', 'conn:engine_url', $c);
        $mform->addElement('passwordunmask', 'apikey', get_string('conn:engine_key', $c));
        $mform->setType('apikey', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('apikey', 'conn:engine_key', $c);
        $mform->addElement('advcheckbox', 'allowremote', get_string('conn:engine_outside', $c), get_string(
            'conn:engine_outside_label',
            $c
        ));
        $mform->addHelpButton('allowremote', 'conn:engine_outside', $c);
    }

    /**
     * Commands that start an engine, with a fresh key that is not stored anywhere.
     *
     * @return string HTML.
     */
    private static function commands(): string {
        $key = bin2hex(random_bytes(24));
        $commands = "docker build -t privateai-engine --build-arg VIDEO=no .\n"
            . "docker run -d --name privateai-engine --restart unless-stopped \\\n"
            . "    -p 127.0.0.1:8090:8090 -e ENGINE_KEY=$key privateai-engine";
        return \html_writer::tag('pre', s($commands), ['class' => 'border rounded p-2 bg-body-secondary text-body']);
    }

    /**
     * Check the address and the key of an engine. One outside the network has to be confirmed with every change.
     *
     * @param array $data Submitted data.
     * @return string[] Messages by field.
     */
    private static function engine_errors(array $data): array {
        $c = 'local_privateai';
        $errors = [];
        $url = trim((string)($data['url'] ?? ''));
        $key = trim((string)($data['apikey'] ?? ''));
        if (($key === '' && empty($data['id'])) || ($key !== '' && strlen($key) < engine::MIN_KEY)) {
            $errors['apikey'] = get_string('error:enginekeylength', $c, engine::MIN_KEY);
        }
        if ($url === '') {
            return $errors + ['url' => get_string('required')];
        }
        try {
            if (client::is_outside($url)) {
                if (!client::is_encrypted($url)) {
                    $errors['url'] = get_string('error:enginehttps', $c);
                } else if (empty($data['allowremote'])) {
                    $errors['allowremote'] = get_string('error:engineoutside', $c, s(\local_privateai\backend\base::host_of($url)));
                }
            }
        } catch (\moodle_exception $e) {
            $errors['url'] = server_exception::detail_of($e);
        }
        return $errors;
    }

    /**
     * Fields of a media worker.
     */
    private function media_fields(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $mform->addElement('header', 'mediahdr', get_string('conn:media', $c));
        $mform->setExpanded('mediahdr');
        $mform->addElement('html', \html_writer::div(get_string('conn:media_intro', $c), 'alert alert-info'));
        $mform->addElement('text', 'url', get_string('conn:media_url', $c), ['size' => 60]);
        $mform->setType('url', PARAM_URL);
        $mform->addRule('url', null, 'required', null, 'client');
        $mform->addHelpButton('url', 'conn:media_url', $c);
        $mform->addElement('passwordunmask', 'apikey', get_string('conn:apikey', $c));
        $mform->setType('apikey', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('apikey', 'conn:apikey', $c);
        $mform->addElement('text', 'model', get_string('conn:media_model', $c), ['size' => 40]);
        $mform->setType('model', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('model', 'conn:media_model', $c);
        $mform->addElement('text', 'language', get_string('conn:media_language', $c), ['size' => 5]);
        $mform->setType('language', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('language', 'conn:media_language', $c);
        $mform->addElement('text', 'speechmodel', get_string('conn:media_speechmodel', $c), ['size' => 40]);
        $mform->setType('speechmodel', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('speechmodel', 'conn:media_speechmodel', $c);
        $mform->addElement('textarea', 'voices', get_string('conn:media_voices', $c), ['rows' => 3, 'cols' => 60]);
        $mform->setType('voices', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('voices', 'conn:media_voices', $c);
        $presets = [];
        foreach (array_keys(comfyui::PRESETS) as $preset) {
            $presets[$preset] = get_string('conn:media_clipmodel_' . $preset, $c);
        }
        $mform->addElement('select', 'clipmodel', get_string('conn:media_clipmodel', $c), $presets);
        $mform->addHelpButton('clipmodel', 'conn:media_clipmodel', $c);
        $mform->hideIf('clipmodel', 'driver', 'neq', 'comfyui');
        $mform->addElement('text', 'minutes', get_string('conn:media_minutes', $c), ['size' => 5]);
        $mform->setType('minutes', PARAM_INT);
        $mform->setDefault('minutes', media::DEFAULT_MINUTES);
        $mform->addHelpButton('minutes', 'conn:media_minutes', $c);
        foreach (['model', 'language', 'speechmodel', 'voices'] as $name) {
            $mform->hideIf($name, 'driver', 'neq', 'openai_audio');
        }
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if ($data['kind'] === engine::KIND) {
            return $errors + self::engine_errors($data);
        }
        $remote = !empty($data['allowremote']);
        $url = match (true) {
            $data['kind'] === 'backend' => $data['endpoint'] ?? '',
            in_array($data['driver'] ?? '', self::URL_DRIVERS, true) => $data['url'] ?? '',
            default => '',
        };
        if ($url !== '') {
            try {
                $remote ? \local_privateai\backend\base::host_of($url)
                    : \local_privateai\backend\base::validate_local_endpoint($url);
                // These servers get questions, recordings and course material.
                $serves = in_array($data['kind'], ['backend', 'media'], true);
                if ($serves && !client::is_encrypted($url) && client::is_outside($url)) {
                    $field = $data['kind'] === 'backend' ? 'endpoint' : 'url';
                    $errors[$field] = get_string('error:serverhttps', 'local_privateai');
                }
            } catch (\moodle_exception $e) {
                $errors[$data['kind'] === 'backend' ? 'endpoint' : 'url'] = server_exception::detail_of($e);
            }
        } else if (in_array($data['driver'] ?? '', self::URL_DRIVERS, true)) {
            $errors['url'] = get_string('required');
        }
        if (($data['driver'] ?? '') === 'sql') {
            if (!\local_privateai\source\connection_source::is_read_only((string)($data['query'] ?? ''))) {
                $errors['query'] = get_string('error:sqlreadonly', 'local_privateai');
            }
            if (!$remote && !empty($data['host'])) {
                try {
                    \local_privateai\backend\base::validate_local_endpoint('http://' . $data['host']);
                } catch (\moodle_exception $e) {
                    $errors['host'] = server_exception::detail_of($e);
                }
            }
        }
        if ($data['kind'] === 'media' && ($data['driver'] ?? '') === 'openai_audio') {
            $errors += self::media_errors($data);
        }
        if (
            $data['kind'] === 'source' && ($data['coursemode'] ?? '') === 'field'
            && trim((string)($data['coursefield'] ?? '')) === ''
        ) {
            $errors['coursefield'] = get_string('required');
        }
        return $errors;
    }

    /**
     * Check the fields of a media worker that listens or speaks.
     *
     * @param array $data Submitted data.
     * @return string[] Messages by field.
     */
    private static function media_errors(array $data): array {
        $c = 'local_privateai';
        $field = static fn(string $name): string => trim((string)($data[$name] ?? ''));
        $errors = [];
        if ($field('language') !== '' && openai_audio::language_code($field('language')) === '') {
            $errors['language'] = get_string('error:medialanguage', $c);
        }
        if ($field('model') === '' && $field('speechmodel') === '') {
            $errors['model'] = get_string('error:medianomodel', $c);
        }
        if ($field('speechmodel') !== '' && !isset(openai_audio::parse_voices($field('voices'))[''])) {
            // A wrong language code counts as no language, so the line would become the usual voice.
            $errors['voices'] = get_string('error:medianovoice', $c);
        }
        preg_match_all('/^([^=\r\n]*)=/m', $field('voices'), $languages);
        foreach ($languages[1] as $language) {
            if (openai_audio::language_code($language) === '') {
                $errors['voices'] = get_string('error:mediavoicelanguage', $c, s(trim($language)));
            }
        }
        return $errors;
    }

    /**
     * What differs between the kinds of media workers.
     *
     * @param \stdClass $data Form data.
     * @return array
     */
    private static function media_config(\stdClass $data): array {
        return match ($data->driver) {
            'video_worker' => ['renderer' => video_worker::RENDERER],
            'comfyui' => ['clipmodel' => isset(comfyui::PRESETS[$data->clipmodel ?? '']) ? $data->clipmodel
                : comfyui::DEFAULT_PRESET],
            default => ['model' => $data->model ?? '', 'speechmodel' => $data->speechmodel ?? '', 'voices' => $data->voices ?? '',
                'language' => openai_audio::language_code((string)($data->language ?? ''))],
        };
    }

    /**
     * Convert submitted data to the connection structure.
     *
     * @param \stdClass $data Form data.
     * @return \stdClass
     */
    public static function to_connection(\stdClass $data): \stdClass {
        $connection = (object)['id' => (int)($data->id ?? 0), 'name' => $data->name, 'kind' => $data->kind,
            'driver' => $data->driver, 'enabled' => (int)$data->enabled, 'allowremote' => (int)$data->allowremote];
        if ($data->kind === 'backend') {
            $connection->config = ['endpoint' => $data->endpoint, 'apikey' => $data->apikey ?? '',
                'chatmodel' => $data->chatmodel, 'embedmodel' => $data->embedmodel, 'visionmodel' => $data->visionmodel];
            return $connection;
        }
        if ($data->kind === engine::KIND) {
            $connection->config = ['url' => trim($data->url), 'apikey' => $data->apikey ?? ''];
            // Kept only when it is needed: should the name of a local engine ever point outside, it is refused.
            $connection->allowremote = (int)($connection->allowremote && client::is_outside($data->url));
            return $connection;
        }
        if ($data->kind === 'ocr') {
            $connection->config = ['url' => $data->url ?? '', 'apikey' => $data->apikey ?? '',
                'languages' => $data->languages ?? 'eng', 'maxpages' => max(1, (int)($data->maxpages ?? 50))];
            if ($data->driver === 'vision') {
                $connection->allowremote = 0;
            }
            return $connection;
        }
        if ($data->kind === 'media') {
            $connection->config = ['url' => $data->url, 'apikey' => $data->apikey ?? '',
                'minutes' => max(1, (int)($data->minutes ?? media::DEFAULT_MINUTES))] + self::media_config($data);
            return $connection;
        }
        $connection->config = [];
        foreach (
            ['url', 'method', 'body', 'headers', 'apikey', 'paging', 'pageparam', 'sizeparam', 'pagesize', 'firstpage',
                'maxpages', 'nextpath', 'dbtype', 'host', 'port', 'dbname', 'user', 'password', 'query'] as $key
        ) {
            $connection->config[$key] = $data->$key ?? '';
        }
        $filters = [];
        for ($i = 0; $i < self::FILTER_ROWS; $i++) {
            $row = (array)($data->{'filter' . $i} ?? []);
            if (trim((string)($row['path'] ?? '')) !== '') {
                $filters[] = ['path' => $row['path'], 'op' => $row['op'] ?? 'eq', 'value' => $row['value'] ?? ''];
            }
        }
        $connection->mapping = [
            'records' => $data->map_records ?? '', 'id' => $data->map_id, 'title' => $data->map_title, 'text' => $data->map_text,
            'url' => $data->map_url, 'updated' => $data->map_updated, 'coursemode' => $data->coursemode,
            'courseids' => array_map('intval', (array)($data->courseids ?? [])), 'coursefield' => $data->coursefield,
            'coursematch' => $data->coursematch, 'valuemap' => $data->valuemap, 'filters' => $filters,
            'interval' => max(1, (int)$data->interval),
        ];
        return $connection;
    }

    /**
     * Form defaults from a stored connection.
     *
     * @param \stdClass $connection Decoded connection.
     * @return array
     */
    public static function to_form(\stdClass $connection): array {
        $data = ['id' => $connection->id, 'name' => $connection->name, 'kind' => $connection->kind, 'driver' => $connection->driver,
            'enabled' => $connection->enabled, 'allowremote' => $connection->allowremote];
        foreach ($connection->config as $key => $value) {
            // Secrets are never sent back to the browser.
            $data[$key] = in_array($key, connections::SECRETS, true) ? '' : $value;
        }
        foreach ($connection->mapping as $key => $value) {
            if (in_array($key, ['records', 'id', 'title', 'text', 'url', 'updated'], true)) {
                $data['map_' . $key] = $value;
            } else if ($key === 'filters') {
                foreach (array_values((array)$value) as $i => $filter) {
                    $data['filter' . $i] = $filter;
                }
            } else {
                $data[$key] = $value;
            }
        }
        if ($connection->kind === engine::KIND) {
            // The confirmation is for one address, so it is asked for again.
            $data['allowremote'] = 0;
        }
        if ($connection->kind === 'backend') {
            foreach (\local_privateai\backend\factory::PURPOSES as $purpose) {
                $data['route_' . $purpose] = (int)((int)\local_privateai\config::get('route_' . $purpose, 0) === $connection->id);
            }
            // While a new index is being prepared, show what it is for: saving the old values would cancel it.
            $build = \local_privateai\local\index_build::pending();
            if ($build) {
                $data['route_embed'] = (int)($build['connectionid'] === $connection->id);
                $data['embedmodel'] = $data['route_embed'] ? $build['model'] : ($data['embedmodel'] ?? '');
            }
        }
        return $data;
    }
}
