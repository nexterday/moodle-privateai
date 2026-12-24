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

use local_privateai\library\licences;
use local_privateai\library\preview;
use local_privateai\server_exception;
use local_privateai\source\connection_source;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Second step of a research library: which papers.
 *
 * Expects the decoded connection as custom data "connection".
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class library_form extends \moodleform {
    /** @var string[] Fields kept in the config of the connection. */
    private const CONFIG = ['set', 'format', 'from', 'contact'];

    /** @var string[] Fields kept in its mapping. */
    private const MAPPING = ['topics', 'yearfrom', 'yearto', 'languages', 'licences', 'licensedonly', 'papertext', 'interval'];

    /** @var array|null First page of the list, read while the form was checked. */
    private ?array $preview = null;

    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $c = 'local_privateai';
        $config = $this->_customdata['connection']->config;
        $mform->addElement('text', 'name', get_string('conn:name', $c), ['size' => 40]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addElement('advcheckbox', 'enabled', get_string('library:active', $c), get_string('library:enabled', $c));

        $mform->addElement('header', 'selection', get_string('library:selection', $c));
        $mform->setExpanded('selection');
        $mform->addElement('autocomplete', 'set', get_string('library:set', $c), ['' => get_string('library:set_all', $c)]
            + $config['sets']);
        $mform->addHelpButton('set', 'library:set', $c);
        $mform->addElement('date_selector', 'from', get_string('library:from', $c), ['optional' => true]);
        $mform->addHelpButton('from', 'library:from', $c);
        $mform->addElement('textarea', 'topics', get_string('library:topics', $c), ['rows' => 2, 'cols' => 60]);
        $mform->setType('topics', PARAM_TEXT);
        $mform->addHelpButton('topics', 'library:topics', $c);
        foreach (['yearfrom', 'yearto'] as $name) {
            $mform->addElement('text', $name, get_string('library:' . $name, $c), ['size' => 4]);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('text', 'languages', get_string('library:languages', $c), ['size' => 20]);
        $mform->setType('languages', PARAM_TEXT);
        $mform->addHelpButton('languages', 'library:languages', $c);

        $mform->addElement('header', 'rights', get_string('library:rights', $c));
        $mform->setExpanded('rights');
        $mform->addElement('autocomplete', 'licences', get_string('library:licences', $c), licences::options(), [
            'multiple' => true]);
        $mform->addHelpButton('licences', 'library:licences', $c);
        $mform->addElement('advcheckbox', 'licensedonly', get_string('library:licensedonly', $c), get_string(
            'library:licensedonly_label',
            $c
        ));
        $mform->addHelpButton('licensedonly', 'library:licensedonly', $c);
        $mform->addElement('advcheckbox', 'papertext', get_string('library:papertext', $c), get_string(
            'library:papertext_label',
            $c
        ));
        $mform->addHelpButton('papertext', 'library:papertext', $c);

        $mform->addElement('header', 'access', get_string('conn:access', $c));
        $mform->addElement('static', 'address', get_string('library:url', $c), s($config['url']));
        $formats = array_combine($config['formats'], $config['formats']);
        $mform->addElement('select', 'format', get_string('library:format', $c), $formats);
        $mform->addHelpButton('format', 'library:format', $c);
        $mform->addElement('select', 'interval', get_string('library:interval', $c), [24 => get_string('library:daily', $c),
            168 => get_string('library:weekly', $c), 720 => get_string('library:monthly', $c)]);
        $mform->addElement('advcheckbox', 'allowremote', get_string('conn:allowremote', $c), get_string('library:allowremote', $c));
        library_address_form::contact($mform);

        $mform->closeHeaderBefore('buttons');
        $mform->addGroup([
            $mform->createElement('submit', 'previewbutton', get_string('library:preview', $c), null, null, [
                'customclassoverride' => 'btn-secondary']),
            $mform->createElement('submit', 'submitbutton', get_string('library:save', $c)),
            $mform->createElement('cancel'),
        ], 'buttons', '', ' ', false);
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files) + library_address_form::contact_errors($data) + self::rule_errors($data);
        if ($errors || (empty($data['previewbutton']) && empty($data['enabled']))) {
            return $errors;
        }
        try {
            $this->preview = preview::read($this->to_connection((object)$data));
        } catch (\moodle_exception $e) {
            return ['set' => server_exception::detail_of($e)];
        }
        if ($this->preview['toolarge'] && empty($data['previewbutton'])) {
            $errors['set'] = get_string('error:librarysize', 'local_privateai', [
                'total' => $this->preview['total'], 'max' => connection_source::MAX_RECORDS]);
        }
        return $errors;
    }

    /**
     * Check the rules that do not need the library.
     *
     * @param array $data Submitted data.
     * @return string[] Messages by field.
     */
    private static function rule_errors(array $data): array {
        $errors = [];
        if ($data['yearfrom'] && $data['yearto'] && $data['yearfrom'] > $data['yearto']) {
            $errors['yearto'] = get_string('error:libraryyears', 'local_privateai');
        }
        if ($data['licensedonly'] && !$data['licences']) {
            $errors['licences'] = get_string('error:librarylicences', 'local_privateai');
        }
        return $errors;
    }

    /**
     * First page of the list, when the form was sent for a preview.
     *
     * @return array|null See preview::read().
     */
    public function get_preview(): ?array {
        return $this->preview;
    }

    /**
     * The connection with the submitted choices.
     *
     * @param \stdClass $data Submitted data.
     * @return \stdClass
     */
    public function to_connection(\stdClass $data): \stdClass {
        $connection = clone $this->_customdata['connection'];
        foreach (['name', 'enabled', 'allowremote'] as $key) {
            $connection->$key = $data->$key;
        }
        $data->licences = array_values((array)$data->licences);
        $connection->config = array_intersect_key((array)$data, array_flip(self::CONFIG)) + $connection->config;
        $connection->mapping = array_intersect_key((array)$data, array_flip(self::MAPPING)) + $connection->mapping;
        return $connection;
    }

    /**
     * Values of a stored connection for the form.
     *
     * @param \stdClass $connection Decoded connection.
     * @return array
     */
    public static function to_form(\stdClass $connection): array {
        $data = $connection->mapping + $connection->config + ['name' => $connection->name, 'enabled' => $connection->enabled,
            'allowremote' => $connection->allowremote];
        foreach (['yearfrom', 'yearto'] as $year) {
            $data[$year] = $data[$year] ?: '';
        }
        return $data;
    }
}
