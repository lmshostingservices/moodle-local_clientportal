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

/**
 * Client Portal - library callbacks.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Keep client staff inside the portal. Called by require_login() on every page that uses it
 * (Moodle 4.5 to 5.1 still use this lib.php callback; there is no hook for it).
 *
 * @param stdClass|int|null $courseorid
 * @param bool $autologinguest
 * @param cm_info|stdClass|null $cm
 * @param bool $setwantsurltome
 * @param bool $preventredirect
 */
function local_clientportal_after_require_login(
    $courseorid = null,
    $autologinguest = null,
    $cm = null,
    $setwantsurltome = null,
    $preventredirect = null
): void {
    if ($preventredirect) {
        return;
    }
    \local_clientportal\guard::enforce($courseorid);
}

/**
 * Serve procedure files and licence or ticket proof.
 *
 * Procedure files: staff of the client and learners asked to read it. Ticket proof: the learner, the client's staff
 * (not trainers unless they verify) and site staff. Proof is never public.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool false when the file is not found
 */
function local_clientportal_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    require_login(null, false);
    if ($context->contextlevel !== CONTEXT_SYSTEM) {
        return false;
    }
    $itemid = (int)array_shift($args);
    if ($filearea === \local_clientportal\procedures\library::FILEAREA) {
        if (!\local_clientportal\procedures\library::can_download($itemid)) {
            return false;
        }
    } else if ($filearea === \local_clientportal\tickets\tickets::FILEAREA) {
        if (!\local_clientportal\tickets\tickets::can_view($itemid)) {
            return false;
        }
        $options['cacheability'] = 'private';
    } else {
        return false;
    }
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'local_clientportal', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}
