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

namespace local_clientportal\tickets;

use local_clientportal\manager;
use local_clientportal\pdfreport;
use local_clientportal\scope;

/**
 * Evidence packs: a ZIP of the proof for one person, or one ticket type, with a PDF summary. For audits and site access.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class evidence {
    /**
     * Build the pack.
     *
     * @param scope $scope
     * @param int $userid 0 = everyone
     * @param int $typeid 0 = every type
     * @return string path of the ZIP in the temp folder
     */
    public static function build(scope $scope, int $userid, int $typeid): string {
        global $CFG;
        if ($userid) {
            $scope->require_learner($userid);
        }
        if ($typeid) {
            types::get($scope, $typeid);
        }
        $list = tickets::list($scope, array_filter(['userid' => $userid, 'typeid' => $typeid]));
        $list = array_filter($list, fn($t) => !in_array($t->status, ['rejected', 'superseded'], true));
        $str = fn(string $k, $a = null) => get_string($k, 'local_clientportal', $a);
        $fmt = fn($t) => $t ? userdate((int)$t, '%Y-%m-%d') : '';
        $rows = [];
        $files = [];
        foreach ($list as $t) {
            $verifier = $t->verifiedby ? \core_user::get_user((int)$t->verifiedby) : null;
            $rows[] = [fullname($t), format_string($t->typename), (string)$t->number,
                implode(', ', types::lines((string)$t->classes)),
                $fmt($t->issuedate), $t->expirydate ? $fmt($t->expirydate) : $str('tkt_noexpiry'),
                $str('tstate_' . $t->tstate), $verifier ? fullname($verifier) . ' ' . $fmt($t->timeverified) : ''];
            $folder = clean_filename(fullname($t)) . '/' . clean_filename(format_string($t->typename)) . '/';
            foreach (tickets::files((int)$t->id) as $f) {
                $files[$folder . trim($f->get_filepath(), '/') . '-' . $f->get_filename()] = $f;
            }
        }
        $title = $str('ev_title', format_string($scope->client->name));
        $lines = [$str('ev_generated', userdate(time())), $str('ev_count', count($rows))];
        if ($userid) {
            $lines[] = $str('learner') . ': ' . fullname(\core_user::get_user($userid));
        }
        if ($typeid) {
            $lines[] = $str('tt_name') . ': ' . types::name($typeid);
        }
        $pdf = pdfreport::build($title, $lines, [$str('learner'), $str('tt_name'), $str('tfield_number'), $str('tfield_classes'),
            $str('tfield_issuedate'), $str('tfield_expirydate'), $str('status'), $str('tkt_checkedby')], $rows);
        $files['summary.pdf'] = [$pdf];
        $dir = make_request_directory();
        $path = $dir . '/evidence.zip';
        $packer = get_file_packer('application/zip');
        $packer->archive_to_pathname($files, $path);
        manager::log($scope->id(), 'evidence_downloaded', $userid ?: null, $typeid ? types::name($typeid) : '');
        return $path;
    }
}
