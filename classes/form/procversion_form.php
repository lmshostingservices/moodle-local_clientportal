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
 * Publish a version of a procedure: the content (a file, the editor, or both), the version label and whether staff must
 * read it again.
 *
 * Custom data: content (both, file or editor), first (bool: no version yet), label (suggested label).
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class procversion_form extends \moodleform {
    /**
     * Form fields.
     */
    protected function definition() {
        $mform = $this->_form;
        $content = $this->_customdata['content'] ?? 'both';
        $first = !empty($this->_customdata['first']);
        foreach (['id' => 0, 'client' => 0] as $name => $default) {
            $mform->addElement('hidden', $name, $default);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('hidden', 'action', 'publish');
        $mform->setType('action', PARAM_ALPHA);

        if (!$first) {
            $mform->addElement('select', 'major', get_string('proc_change', 'local_clientportal'), [
                1 => get_string('proc_change_major', 'local_clientportal'),
                0 => get_string('proc_change_minor', 'local_clientportal'),
            ]);
            $mform->addHelpButton('major', 'proc_change', 'local_clientportal');
            $mform->addElement(
                'textarea',
                'changenote',
                get_string('proc_changenote', 'local_clientportal'),
                ['rows' => 3, 'cols' => 60]
            );
            $mform->setType('changenote', PARAM_TEXT);
            $mform->addHelpButton('changenote', 'proc_changenote', 'local_clientportal');
        } else {
            $mform->addElement('hidden', 'major', 1);
            $mform->setType('major', PARAM_INT);
        }
        $mform->addElement('text', 'version', get_string('proc_version', 'local_clientportal'), ['size' => 8]);
        $mform->setType('version', PARAM_TEXT);
        $mform->setDefault('version', $this->_customdata['label'] ?? '1.0');
        $mform->addRule('version', null, 'maxlength', 20, 'client');
        if ($content !== 'editor') {
            $mform->addElement(
                'filemanager',
                'files',
                get_string('proc_files', 'local_clientportal'),
                null,
                \local_clientportal\procedures\library::file_options()
            );
            $mform->addHelpButton('files', 'proc_files', 'local_clientportal');
        }
        if ($content !== 'file') {
            $mform->addElement(
                'editor',
                'content',
                get_string('proc_content', 'local_clientportal'),
                ['rows' => 15],
                ['maxfiles' => 0, 'noclean' => false]
            );
            $mform->setType('content', PARAM_CLEANHTML);
        }
        $this->add_action_buttons(true, get_string('proc_publish', 'local_clientportal'));
    }

    /**
     * There must be a file or some text.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        global $USER;
        $errors = parent::validation($data, $files);
        $text = trim(strip_tags((string)($data['content']['text'] ?? '')));
        $hasfile = false;
        if (!empty($data['files'])) {
            $fs = get_file_storage();
            $hasfile = (bool)$fs->get_area_files(
                \context_user::instance($USER->id)->id,
                'user',
                'draft',
                (int)$data['files'],
                'id',
                false
            );
        }
        if ($text === '' && !$hasfile) {
            $errors[isset($data['content']) ? 'content' : 'files'] = get_string('error_procempty', 'local_clientportal');
        }
        return $errors;
    }
}
