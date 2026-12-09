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
 * Client Portal - the client's own procedure and ticket settings (client managers). Anything left on "Site default"
 * follows Client portal > Settings.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_clientportal\clientsettings;
use local_clientportal\compliance\view;
use local_clientportal\form\csettings_form;
use local_clientportal\manager;
use local_clientportal\scope;
use local_clientportal\ui;

require(__DIR__ . '/../../config.php');

require_login(null, false);
// Access comes from client membership, checked by scope::require_portal(), so no require_capability() here.

$scope = scope::require_portal(new moodle_url('/local/clientportal/compliancesettings.php'), true);
$url = $scope->url('/local/clientportal/compliancesettings.php');

$describe = function (string $name): string {
    $value = clientsettings::site($name);
    if ($name === 'ackwording') {
        return $value === '' ? get_string('proc_ackdefault', 'local_clientportal') : $value;
    }
    if (
        in_array(
            $name,
            ['enableprocedures', 'enabletickets', 'repscanverify', 'repscanaddtickets', 'learnerscanaddtickets'],
            true
        )
    ) {
        return get_string($value ? 'yes' : 'no');
    }
    $map = ['ticketverification' => 'set_verify_', 'procedurecontent' => 'set_content_'];
    return get_string($map[$name] . $value, 'local_clientportal');
};
$site = [];
foreach (clientsettings::PERCLIENT as $name) {
    $site[$name] = $describe($name);
}
$form = new csettings_form($url->out(false), ['site' => $site]);
if ($data = $form->get_data()) {
    $values = [];
    foreach (clientsettings::PERCLIENT as $name) {
        $v = $data->$name ?? '';
        $values[$name] = (string)$v === '' ? null : $v;
    }
    clientsettings::save($scope->client, $values);
    manager::log($scope->id(), 'settings_updated');
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$own = clientsettings::overrides($scope->client);
$defaults = ['client' => $scope->support ? $scope->id() : 0];
foreach (clientsettings::PERCLIENT as $name) {
    $defaults[$name] = array_key_exists($name, $own) ? (string)$own[$name] : '';
}
$form->set_data($defaults);
echo ui::header($scope, 'compliance', get_string('nav_compliance', 'local_clientportal'));
echo view::tabs($scope, 'settings');
echo html_writer::tag('p', get_string('set_intro', 'local_clientportal'), ['class' => 'cport-subtitle']);
echo ui::card('', html_writer::div($form->render(), 'cport-pad'));
echo ui::footer();
