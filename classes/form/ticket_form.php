<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_clientportal\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use local_clientportal\tickets\tickets;
use local_clientportal\tickets\types;

/**
 * Add a licence, ticket or card: the details the type asks for and photos of the front and back (or a PDF).
 *
 * Custom data: type (record), learners (id => name, when staff add for someone; empty for the learner themselves),
 * selfdeclared (bool).
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ticket_form extends \moodleform {
    /**
     * Form fields.
     */
    protected function definition() {
        $mform = $this->_form;
        $type = $this->_customdata['type'];
        $learners = $this->_customdata['learners'] ?? [];
        $fields = types::fields($type);
        $str = fn(string $k, $a = null) => get_string($k, 'local_clientportal', $a);
        foreach (['client' => 0, 'type' => (int)$type->id] as $name => $default) {
            $mform->addElement('hidden', $name, $default);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('hidden', 'action', 'add');
        $mform->setType('action', PARAM_ALPHA);
        $mform->addElement('static', 'typename', $str('tt_name'), s(format_string($type->name)));
        if ($learners) {
            $mform->addElement('autocomplete', 'user', $str('learner'), [0 => ''] + $learners);
            $mform->setType('user', PARAM_INT);
            $mform->addRule('user', null, 'required', null, 'client');
        } else {
            $mform->addElement('hidden', 'user', 0);
            $mform->setType('user', PARAM_INT);
        }
        if (in_array('number', $fields, true)) {
            $mform->addElement('text', 'number', $str('tfield_number'), ['size' => 30]);
            $mform->setType('number', PARAM_TEXT);
            $mform->addRule('number', null, 'required', null, 'client');
            $mform->addRule('number', null, 'maxlength', 100, 'client');
        }
        if (in_array('issuer', $fields, true)) {
            $mform->addElement('text', 'issuer', $str('tfield_issuer'), ['size' => 40]);
            $mform->setType('issuer', PARAM_TEXT);
            $mform->setDefault('issuer', (string)$type->issuer);
        }
        $classes = types::classes($type);
        if (in_array('classes', $fields, true) && $classes) {
            $group = [];
            foreach ($classes as $i => $c) {
                $group[] = $mform->createElement('advcheckbox', 'c' . $i, '', s($c));
            }
            $mform->addGroup($group, 'classesgroup', $str('tfield_classes'), '<br>', true);
        }
        if (in_array('state', $fields, true)) {
            $mform->addElement('select', 'state', $str('tfield_state'), ['' => ''] + array_combine(types::STATES, types::STATES));
        }
        if (in_array('issuedate', $fields, true)) {
            $mform->addElement('date_selector', 'issuedate', $str('tfield_issuedate'), ['optional' => true]);
        }
        if ($type->expires && in_array('expirydate', $fields, true)) {
            $mform->addElement('date_selector', 'expirydate', $str('tfield_expirydate'), ['optional' => true,
                'startyear' => (int)date('Y') - 5, 'stopyear' => (int)date('Y') + 15]);
            $mform->addHelpButton('expirydate', 'tfield_expirydate', 'local_clientportal');
        }
        $options = tickets::file_options();
        $mform->addElement('filemanager', 'front', $str('tkt_front'), null, $options);
        $mform->addHelpButton('front', 'tkt_front', 'local_clientportal');
        $mform->addRule('front', null, 'required', null, 'client');
        $mform->addElement(
            'filemanager',
            'back',
            $str($type->requireback ? 'tkt_back' : 'tkt_backoptional'),
            null,
            $options
        );
        if ($type->requireback) {
            $mform->addRule('back', null, 'required', null, 'client');
        }
        $mform->addElement('textarea', 'note', $str('tkt_note'), ['rows' => 2, 'cols' => 50]);
        $mform->setType('note', PARAM_TEXT);
        if (!empty($this->_customdata['selfdeclared'])) {
            $mform->addElement('static', 'selfnote', '', $str('tkt_selfdeclarednote'));
        } else {
            $mform->addElement('static', 'checknote', '', $str('tkt_checknote'));
        }
        $this->add_action_buttons(true, $str('tkt_save'));
    }

    /**
     * Checks.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        global $USER;
        $errors = parent::validation($data, $files);
        $type = $this->_customdata['type'];
        $fields = types::fields($type);
        $fs = get_file_storage();
        $ctx = \context_user::instance($USER->id)->id;
        foreach ($type->requireback ? ['front', 'back'] : ['front'] as $side) {
            if (empty($data[$side]) || !$fs->get_area_files($ctx, 'user', 'draft', (int)$data[$side], 'id', false)) {
                $errors[$side] = get_string('tkt_err_photo', 'local_clientportal');
            }
        }
        if ($type->expires && in_array('expirydate', $fields, true) && empty($data['expirydate']) && !$type->defaultmonths) {
            $errors['expirydate'] = get_string('tkt_err_expiry', 'local_clientportal');
        }
        if (!empty($data['expirydate']) && !empty($data['issuedate']) && $data['expirydate'] <= $data['issuedate']) {
            $errors['expirydate'] = get_string('tkt_err_dates', 'local_clientportal');
        }
        if (!empty($data['issuedate']) && $data['issuedate'] > time() + DAYSECS) {
            $errors['issuedate'] = get_string('tkt_err_future', 'local_clientportal');
        }
        return $errors;
    }

    /**
     * Ticket data for tickets::add(): classes as text.
     *
     * @return \stdClass|null
     */
    public function get_ticket_data(): ?\stdClass {
        $data = $this->get_data();
        if (!$data) {
            return null;
        }
        $classes = types::classes($this->_customdata['type']);
        $held = [];
        foreach ((array)($data->classesgroup ?? []) as $key => $on) {
            $i = (int)substr($key, 1);
            if ($on && isset($classes[$i])) {
                $held[] = $classes[$i];
            }
        }
        $data->classes = implode("\n", $held);
        return $data;
    }
}
