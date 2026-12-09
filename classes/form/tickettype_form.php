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

use local_clientportal\tickets\types;

/**
 * A kind of licence, ticket or card: what to ask for, how it is checked, reminders and what happens when it expires.
 *
 * Custom data: courses (id => name), competencies (id => name).
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tickettype_form extends \moodleform {
    /**
     * Form fields.
     */
    protected function definition() {
        $mform = $this->_form;
        $courses = $this->_customdata['courses'] ?? [];
        $competencies = $this->_customdata['competencies'] ?? [];
        $str = fn(string $k, $a = null) => get_string($k, 'local_clientportal', $a);
        foreach (['id' => 0, 'client' => 0] as $name => $default) {
            $mform->addElement('hidden', $name, $default);
            $mform->setType($name, PARAM_INT);
        }
        foreach (['action' => 'type', 'view' => 'types'] as $name => $default) {
            $mform->addElement('hidden', $name, $default);
            $mform->setType($name, PARAM_ALPHA);
        }
        $mform->addElement('text', 'name', $str('tt_name'), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', null, 'maxlength', 255, 'client');
        $mform->addElement('text', 'code', $str('tt_code'), ['size' => 15]);
        $mform->setType('code', PARAM_TEXT);
        $mform->addRule('code', null, 'maxlength', 50, 'client');
        $cats = [];
        foreach (types::CATEGORIES as $c) {
            $cats[$c] = $str('ttcat_' . $c);
        }
        $mform->addElement('select', 'category', $str('tt_category'), $cats);
        $mform->addElement('text', 'issuer', $str('tt_issuer'), ['size' => 50]);
        $mform->setType('issuer', PARAM_TEXT);
        $mform->addHelpButton('issuer', 'tt_issuer', 'local_clientportal');

        $mform->addElement('header', 'askhdr', $str('tt_askhdr'));
        $mform->setExpanded('askhdr');
        $group = [];
        foreach (types::FIELDS as $f) {
            $group[] = $mform->createElement('advcheckbox', 'field_' . $f, '', $str('tfield_' . $f));
        }
        $mform->addGroup($group, 'fieldsgroup', $str('tt_fields'), ' ', false);
        $mform->addHelpButton('fieldsgroup', 'tt_fields', 'local_clientportal');
        $mform->addElement('textarea', 'classes', $str('tt_classes'), ['rows' => 6, 'cols' => 50]);
        $mform->setType('classes', PARAM_TEXT);
        $mform->addHelpButton('classes', 'tt_classes', 'local_clientportal');
        $mform->addElement('advcheckbox', 'requireback', $str('tt_requireback'));
        $mform->addElement('select', 'verification', $str('tt_verification'), [
            'default' => $str('tt_verification_default'),
            'required' => $str('set_verify_required'),
            'selfdeclared' => $str('set_verify_selfdeclared'),
        ]);
        $mform->addHelpButton('verification', 'tt_verification', 'local_clientportal');

        $mform->addElement('header', 'expiryhdr', $str('tt_expiryhdr'));
        $mform->setExpanded('expiryhdr');
        $mform->addElement('advcheckbox', 'expires', $str('tt_expires'));
        $mform->setDefault('expires', 1);
        $mform->addElement('text', 'defaultmonths', $str('tt_defaultmonths'), ['size' => 5]);
        $mform->setType('defaultmonths', PARAM_INT);
        $mform->addHelpButton('defaultmonths', 'tt_defaultmonths', 'local_clientportal');
        $mform->hideIf('defaultmonths', 'expires', 'notchecked');
        $mform->addElement('text', 'reminders', $str('tt_reminders'), ['size' => 20]);
        $mform->setType('reminders', PARAM_TEXT);
        $mform->setDefault('reminders', '90, 60, 30, 7, 0');
        $mform->addHelpButton('reminders', 'tt_reminders', 'local_clientportal');
        $mform->hideIf('reminders', 'expires', 'notchecked');
        $every = [0 => $str('rule_overdue_never')];
        foreach ([1, 3, 7, 14, 30] as $d) {
            $every[$d] = $str($d === 1 ? 'rule_overdue_every1' : 'rule_overdue_every', $d);
        }
        $mform->addElement('select', 'overdueevery', $str('tt_overdueevery'), $every);
        $mform->setDefault('overdueevery', 7);
        $mform->hideIf('overdueevery', 'expires', 'notchecked');
        if ($courses) {
            $mform->addElement('autocomplete', 'courses_refresher', $str('tt_refresher'), $courses, ['multiple' => true]);
            $mform->addHelpButton('courses_refresher', 'tt_refresher', 'local_clientportal');
        }
        $mform->addElement('select', 'expiredaction', $str('tt_expiredaction'), [
            'warn' => $str('set_expired_warn'),
            'block' => $str('set_expired_block'),
        ]);
        $mform->addHelpButton('expiredaction', 'tt_expiredaction', 'local_clientportal');
        $mform->hideIf('expiredaction', 'expires', 'notchecked');
        if ($courses) {
            $mform->addElement('autocomplete', 'courses_block', $str('tt_block'), $courses, ['multiple' => true]);
            $mform->addHelpButton('courses_block', 'tt_block', 'local_clientportal');
            $mform->hideIf('courses_block', 'expiredaction', 'neq', 'block');
        }
        if ($competencies) {
            $mform->addElement('select', 'competencyid', $str('tt_competency'), [0 => get_string('none')] + $competencies);
            $mform->addHelpButton('competencyid', 'tt_competency', 'local_clientportal');
        }
        $mform->addElement('advcheckbox', 'enabled', $str('tt_enabled'));
        $mform->setDefault('enabled', 1);
        $this->add_action_buttons(true, $str('tt_save'));
    }

    /**
     * Checks.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (
            trim((string)($data['reminders'] ?? '')) !== ''
                && \local_clientportal\compliance\rules::clean_reminders((string)$data['reminders']) === ''
        ) {
            $errors['reminders'] = get_string('rule_err_reminders', 'local_clientportal');
        }
        $block = array_map('intval', (array)($data['courses_block'] ?? []));
        $refresher = array_map('intval', (array)($data['courses_refresher'] ?? []));
        if (($data['expiredaction'] ?? 'warn') === 'block' && !array_diff($block, $refresher)) {
            $errors['courses_block'] = get_string('tt_err_block', 'local_clientportal');
        }
        return $errors;
    }
}
