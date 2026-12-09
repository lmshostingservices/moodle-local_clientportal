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

/**
 * A procedure's details: title, code, owner, reading rules and review date.
 *
 * Custom data: owners (id => name), shared (bool: site staff may share with every client).
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class procedure_form extends \moodleform {
    /**
     * Form fields.
     */
    protected function definition() {
        $mform = $this->_form;
        foreach (['id' => 0, 'client' => 0] as $name => $default) {
            $mform->addElement('hidden', $name, $default);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('hidden', 'action', 'edit');
        $mform->setType('action', PARAM_ALPHA);

        $mform->addElement('text', 'title', get_string('proc_title', 'local_clientportal'), ['size' => 60]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'required', null, 'client');
        $mform->addRule('title', null, 'maxlength', 255, 'client');
        $mform->addElement('text', 'code', get_string('proc_code', 'local_clientportal'), ['size' => 20]);
        $mform->setType('code', PARAM_TEXT);
        $mform->addRule('code', null, 'maxlength', 50, 'client');
        $mform->addHelpButton('code', 'proc_code', 'local_clientportal');
        $mform->addElement('text', 'category', get_string('proc_category', 'local_clientportal'), ['size' => 30]);
        $mform->setType('category', PARAM_TEXT);
        $mform->addRule('category', null, 'maxlength', 100, 'client');
        $mform->addElement('select', 'ownerid', get_string('proc_owner', 'local_clientportal'), $this->_customdata['owners']);
        $mform->addHelpButton('ownerid', 'proc_owner', 'local_clientportal');
        $mform->addElement(
            'date_selector',
            'reviewdate',
            get_string('proc_reviewdate', 'local_clientportal'),
            ['optional' => true]
        );
        $mform->addHelpButton('reviewdate', 'proc_reviewdate', 'local_clientportal');

        $mform->addElement('header', 'readhdr', get_string('proc_readhdr', 'local_clientportal'));
        $mform->setExpanded('readhdr');
        $mintimes = [0 => get_string('proc_mintime_off', 'local_clientportal')];
        foreach ([15, 30, 60, 120, 300] as $seconds) {
            $mintimes[$seconds] = format_time($seconds);
        }
        $mform->addElement('select', 'mintime', get_string('proc_mintime', 'local_clientportal'), $mintimes);
        $mform->addHelpButton('mintime', 'proc_mintime', 'local_clientportal');
        $mform->addElement('advcheckbox', 'requirefileopen', get_string('proc_requirefile', 'local_clientportal'));
        $mform->addHelpButton('requirefileopen', 'proc_requirefile', 'local_clientportal');
        $mform->addElement(
            'textarea',
            'ackwording',
            get_string('proc_ackwording', 'local_clientportal'),
            ['rows' => 2, 'cols' => 60]
        );
        $mform->setType('ackwording', PARAM_TEXT);
        $mform->addHelpButton('ackwording', 'proc_ackwording', 'local_clientportal');
        if (!empty($this->_customdata['shared'])) {
            $mform->addElement('advcheckbox', 'shared', get_string('proc_shared', 'local_clientportal'));
            $mform->addHelpButton('shared', 'proc_shared', 'local_clientportal');
        }
        $this->add_action_buttons(true, get_string('proc_savedetails', 'local_clientportal'));
    }
}
