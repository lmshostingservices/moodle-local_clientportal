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
 * A client's own procedure and ticket settings. "Site default" keeps the site's setting.
 *
 * Custom data: site (name => site default display text).
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class csettings_form extends \moodleform {
    /**
     * Form fields.
     */
    protected function definition() {
        $mform = $this->_form;
        $site = $this->_customdata['site'];
        $str = fn(string $k, $a = null) => get_string($k, 'local_clientportal', $a);
        $mform->addElement('hidden', 'client', 0);
        $mform->setType('client', PARAM_INT);
        $def = fn(string $name) => ['' => $str('set_sitedefault', $site[$name])];
        $yesno = [1 => get_string('yes'), 0 => get_string('no')];

        $mform->addElement('header', 'prochdr', $str('ctab_procedures'));
        $mform->setExpanded('prochdr');
        $mform->addElement('select', 'enableprocedures', $str('set_enableprocedures'), $def('enableprocedures') + $yesno);
        $mform->addElement('select', 'procedurecontent', $str('set_procedurecontent'), $def('procedurecontent') + [
            'both' => $str('set_content_both'), 'file' => $str('set_content_file'), 'editor' => $str('set_content_editor')]);
        $mform->addElement('textarea', 'ackwording', $str('set_ackwording'), ['rows' => 2, 'cols' => 60]);
        $mform->setType('ackwording', PARAM_TEXT);
        $mform->addHelpButton('ackwording', 'set_ackwording', 'local_clientportal');

        $mform->addElement('header', 'tkthdr', $str('ctab_tickets'));
        $mform->setExpanded('tkthdr');
        $mform->addElement('select', 'enabletickets', $str('set_enabletickets'), $def('enabletickets') + $yesno);
        $mform->addElement('select', 'ticketverification', $str('set_ticketverification'), $def('ticketverification') + [
            'required' => $str('set_verify_required'), 'selfdeclared' => $str('set_verify_selfdeclared')]);
        $mform->addHelpButton('ticketverification', 'set_ticketverification', 'local_clientportal');
        $mform->addElement('select', 'repscanverify', $str('set_repscanverify'), $def('repscanverify') + $yesno);
        $mform->addElement('select', 'repscanaddtickets', $str('set_repscanaddtickets'), $def('repscanaddtickets') + $yesno);
        $mform->addElement(
            'select',
            'learnerscanaddtickets',
            $str('set_learnerscanaddtickets'),
            $def('learnerscanaddtickets') + $yesno
        );
        $this->add_action_buttons(false, get_string('savechanges'));
    }
}
