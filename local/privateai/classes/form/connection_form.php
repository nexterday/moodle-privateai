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

use local_privateai\local\mapper;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Add or edit an AI backend, a knowledge source (with field mapping and filters) or a text recognition service.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection_form extends \moodleform {
    /** @var int Filter rows shown. */
    public const FILTER_ROWS = 4;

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
        foreach (\local_privateai\local\connections::DRIVERS[$kind] as $driver) {
            $drivers[$driver] = get_string('driver_' . $driver, $c);
        }
        $mform->addElement('select', 'driver', get_string('conn:driver', $c), $drivers);
        $mform->addHelpButton('driver', 'conn:driver', $c);
        $mform->addElement('advcheckbox', 'enabled', get_string('enabled', $c));
        $mform->setDefault('enabled', 1);
        $mform->addElement('advcheckbox', 'allowremote', get_string('conn:allowremote', $c), get_string(
            'conn:allowremote_label',
            $c
        ));
        $mform->addHelpButton('allowremote', 'conn:allowremote', $c);

        if ($kind === 'ocr') {
            $this->ocr_fields();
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
        $renderer = \local_privateai\ocr\vision::renderer();
        $status = ($vision !== '' ? get_string('conn:ocr_visionmodel', $c, s($vision)) : get_string('conn:ocr_novision', $c))
            . ' ' . get_string($renderer !== '' ? 'conn:ocr_pdfpages' : 'conn:ocr_nopdfpages', $c);
        $mform->addElement('static', 'visionstatus', get_string('conn:ocr_vision', $c), $status);
        $mform->hideIf('visionstatus', 'driver', 'neq', 'vision');
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $remote = !empty($data['allowremote']);
        $url = match (true) {
            $data['kind'] === 'backend' => $data['endpoint'] ?? '',
            in_array($data['driver'] ?? '', ['rest', 'tesseract_http'], true) => $data['url'] ?? '',
            default => '',
        };
        if ($url !== '') {
            try {
                $remote ? \local_privateai\backend\base::host_of($url)
                    : \local_privateai\backend\base::validate_local_endpoint($url);
            } catch (\moodle_exception $e) {
                $errors[$data['kind'] === 'backend' ? 'endpoint' : 'url'] = $e->getMessage();
            }
        } else if (in_array($data['driver'] ?? '', ['rest', 'tesseract_http'], true)) {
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
                    $errors['host'] = $e->getMessage();
                }
            }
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
        if ($data->kind === 'ocr') {
            $connection->config = ['url' => $data->url ?? '', 'apikey' => $data->apikey ?? '',
                'languages' => $data->languages ?? 'eng', 'maxpages' => max(1, (int)($data->maxpages ?? 50))];
            if ($data->driver === 'vision') {
                $connection->allowremote = 0;
            }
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
            $data[$key] = in_array($key, \local_privateai\local\connections::SECRETS, true) ? '' : $value;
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
