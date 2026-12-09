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

use local_clientportal\clientsettings;
use local_clientportal\manager;
use local_clientportal\scope;
use moodle_exception;
use stdClass;

/**
 * Kinds of licence, ticket or card a client tracks, including the shared starter list.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class types {
    /** @var string[] categories */
    public const CATEGORIES = ['hrwl', 'safety', 'industry', 'trade', 'other'];

    /** @var string[] details a type can ask for */
    public const FIELDS = ['number', 'issuer', 'issuedate', 'expirydate', 'classes', 'state'];

    /** @var string[] Australian states and territories */
    public const STATES = ['ACT', 'NSW', 'NT', 'QLD', 'SA', 'TAS', 'VIC', 'WA'];

    /**
     * The shared starter list (Australian). code => [name, category, issuer, expires, defaultmonths, fields, classes].
     *
     * @return array
     */
    public static function starters(): array {
        $hrwl = implode("\n", ['DG Dogging', 'RB Basic rigging', 'RI Intermediate rigging', 'RA Advanced rigging',
            'SB Basic scaffolding', 'SI Intermediate scaffolding', 'SA Advanced scaffolding', 'LF Forklift truck',
            'LO Order-picking forklift truck', 'WP Boom-type elevating work platform (boom 11 m or more)',
            'HM Materials hoist', 'HP Personnel and materials hoist', 'CT Tower crane', 'CS Self-erecting tower crane',
            'CD Derrick crane', 'CP Portal boom crane', 'CB Bridge and gantry crane', 'CV Vehicle loading crane',
            'CN Non-slewing mobile crane', 'C2 Slewing mobile crane up to 20 t', 'C6 Slewing mobile crane up to 60 t',
            'C1 Slewing mobile crane up to 100 t', 'C0 Slewing mobile crane open/over 100 t', 'PB Concrete placing boom',
            'RS Reach stacker', 'BO Boiler operation', 'TO Turbine operation', 'ES Steam engine operation']);
        $basic = 'number,issuer,issuedate,expirydate';
        return [
            'WAH' => ['Working at Heights', 'safety', '', 1, 24, $basic, ''],
            'CSE' => ['Confined Space Entry', 'safety', '', 1, 24, $basic, ''],
            'HRWL' => ['High Risk Work Licence', 'hrwl', '', 1, 60, 'number,issuer,issuedate,expirydate,classes,state', $hrwl],
            'WHITECARD' => ['White Card (construction induction)', 'industry', '', 0, 0, 'number,issuer,issuedate,state', ''],
            'FIRSTAID' => ['First Aid (HLTAID011)', 'safety', '', 1, 36, $basic, ''],
            'CPR' => ['CPR (HLTAID009)', 'safety', '', 1, 12, $basic, ''],
            'GASTEST' => ['Gas Test Atmospheres', 'safety', '', 1, 24, $basic, ''],
            'EWP' => ['EWP Yellow Card (under 11 m)', 'industry', 'Elevating Work Platform Association', 1, 60, $basic, ''],
            'FORKLIFT' => ['Forklift (LF/LO)', 'hrwl', '', 1, 60, 'number,issuer,issuedate,expirydate,state', ''],
            'DRIVER' => ["Driver's licence", 'other', '', 1, 0, 'number,issuedate,expirydate,classes,state',
                implode("\n", ['C Car', 'LR Light rigid', 'MR Medium rigid', 'HR Heavy rigid', 'HC Heavy combination',
                    'MC Multi combination', 'R Motorcycle'])],
        ];
    }

    /**
     * Install the shared starter types that are missing (install and upgrade).
     */
    public static function install_starters(): void {
        global $DB;
        $now = time();
        $order = 0;
        foreach (self::starters() as $code => [$name, $category, $issuer, $expires, $months, $fields, $classes]) {
            $order++;
            if ($DB->record_exists('local_clientportal_tickettype', ['clientid' => 0, 'code' => $code])) {
                continue;
            }
            $DB->insert_record('local_clientportal_tickettype', (object)[
                'clientid' => 0, 'sourceid' => 0, 'name' => $name, 'code' => $code, 'category' => $category,
                'issuer' => $issuer, 'expires' => $expires, 'defaultmonths' => $months, 'fields' => $fields,
                'classes' => $classes, 'requireback' => 0, 'competencyid' => 0, 'verification' => 'default',
                'expiredaction' => 'warn', 'reminders' => '90,60,30,7,0', 'overdueevery' => 7, 'enabled' => 1,
                'sortorder' => $order, 'timecreated' => $now, 'timemodified' => $now,
            ]);
        }
    }

    /**
     * The client's own types. When the site switches starters on for new clients, a client with none gets them once.
     *
     * @param scope $scope
     * @param bool $enabledonly
     * @return stdClass[]
     */
    public static function for_client(scope $scope, bool $enabledonly = false): array {
        global $DB;
        if (
            clientsettings::site('startertickets') === 'on' && empty(clientsettings::overrides($scope->client)['_starters'])
        ) {
            clientsettings::save($scope->client, ['_starters' => 1]);
            if (!$DB->record_exists('local_clientportal_tickettype', ['clientid' => $scope->id()])) {
                foreach (self::starters_available($scope) as $starter) {
                    self::use_starter($scope, (int)$starter->id);
                }
            }
        }
        $params = ['clientid' => $scope->id()];
        $where = 'clientid = :clientid' . ($enabledonly ? ' AND enabled = 1' : '');
        return $DB->get_records_select('local_clientportal_tickettype', $where, $params, 'sortorder, name');
    }

    /**
     * Shared starter types the client is not using yet.
     *
     * @param scope $scope
     * @return stdClass[]
     */
    public static function starters_available(scope $scope): array {
        global $DB;
        if (clientsettings::site('startertickets') === 'off') {
            return [];
        }
        return $DB->get_records_sql(
            "SELECT t.* FROM {local_clientportal_tickettype} t
              WHERE t.clientid = 0 AND t.enabled = 1
                AND NOT EXISTS (SELECT 1 FROM {local_clientportal_tickettype} o WHERE o.clientid = :cid AND o.sourceid = t.id)
           ORDER BY t.sortorder, t.name",
            ['cid' => $scope->id()]
        );
    }

    /**
     * Start using a starter type: the client gets its own copy to change.
     *
     * @param scope $scope
     * @param int $starterid
     * @return int the client's type id
     */
    public static function use_starter(scope $scope, int $starterid): int {
        global $DB;
        $starter = $DB->get_record('local_clientportal_tickettype', ['id' => $starterid, 'clientid' => 0], '*', MUST_EXIST);
        $existing = $DB->get_field('local_clientportal_tickettype', 'id', ['clientid' => $scope->id(), 'sourceid' => $starter->id]);
        if ($existing) {
            return (int)$existing;
        }
        $copy = clone $starter;
        unset($copy->id);
        $copy->clientid = $scope->id();
        $copy->sourceid = $starter->id;
        $copy->timecreated = $copy->timemodified = time();
        $id = (int)$DB->insert_record('local_clientportal_tickettype', $copy);
        manager::log($scope->id(), 'tickettype_added', null, $copy->name);
        return $id;
    }

    /**
     * One of the client's types.
     *
     * @param scope $scope
     * @param int $id
     * @return stdClass
     */
    public static function get(scope $scope, int $id): stdClass {
        global $DB;
        $type = $DB->get_record('local_clientportal_tickettype', ['id' => $id, 'clientid' => $scope->id()]);
        if (!$type) {
            throw new moodle_exception('error_notickettype', 'local_clientportal');
        }
        return $type;
    }

    /**
     * A type by id, whoever owns it.
     *
     * @param int $id
     * @return stdClass|null
     */
    public static function by_id(int $id): ?stdClass {
        global $DB;
        return $DB->get_record('local_clientportal_tickettype', ['id' => $id]) ?: null;
    }

    /**
     * Create or update a type.
     *
     * @param scope $scope
     * @param stdClass $data form data
     * @return int
     */
    public static function save(scope $scope, stdClass $data): int {
        global $DB;
        if (!$scope->is_manager()) {
            throw new moodle_exception('error_managersonly', 'local_clientportal');
        }
        $fields = [];
        foreach (self::FIELDS as $f) {
            if (!empty($data->{'field_' . $f})) {
                $fields[] = $f;
            }
        }
        $now = time();
        $record = (object)[
            'name' => trim((string)$data->name),
            'code' => trim((string)($data->code ?? '')),
            'category' => in_array($data->category ?? '', self::CATEGORIES, true) ? $data->category : 'other',
            'issuer' => trim((string)($data->issuer ?? '')),
            'expires' => empty($data->expires) ? 0 : 1,
            'defaultmonths' => max(0, min(240, (int)($data->defaultmonths ?? 0))),
            'fields' => implode(',', $fields),
            'classes' => self::clean_lines((string)($data->classes ?? '')),
            'requireback' => empty($data->requireback) ? 0 : 1,
            'competencyid' => (int)($data->competencyid ?? 0),
            'verification' => in_array($data->verification ?? '', ['default', 'required', 'selfdeclared'], true)
                ? $data->verification : 'default',
            'expiredaction' => ($data->expiredaction ?? 'warn') === 'block' ? 'block' : 'warn',
            'reminders' => \local_clientportal\compliance\rules::clean_reminders((string)($data->reminders ?? '')),
            'overdueevery' => max(0, min(365, (int)($data->overdueevery ?? 7))),
            'enabled' => empty($data->enabled) ? 0 : 1,
            'timemodified' => $now,
        ];
        if ($record->name === '') {
            throw new moodle_exception('error_notitle', 'local_clientportal');
        }
        if (!empty($data->id)) {
            $record->id = self::get($scope, (int)$data->id)->id;
            $DB->update_record('local_clientportal_tickettype', $record);
            $id = (int)$record->id;
            manager::log($scope->id(), 'tickettype_updated', null, $record->name);
        } else {
            $record->clientid = $scope->id();
            $record->sourceid = 0;
            $record->sortorder = (int)$DB->get_field(
                'local_clientportal_tickettype',
                'COALESCE(MAX(sortorder), 0)',
                ['clientid' => $scope->id()]
            ) + 1;
            $record->timecreated = $now;
            $id = (int)$DB->insert_record('local_clientportal_tickettype', $record);
            manager::log($scope->id(), 'tickettype_added', null, $record->name);
        }
        $options = \local_clientportal\compliance\rules::course_options($scope);
        foreach (['refresher', 'block'] as $role) {
            if (isset($data->{'courses_' . $role})) {
                $ids = array_filter(array_map('intval', (array)$data->{'courses_' . $role}), fn($c) => isset($options[$c]));
                self::set_courses($id, $role, $ids);
            }
        }
        return $id;
    }

    /**
     * Delete a type with no tickets; a type with tickets is switched off instead.
     *
     * @param scope $scope
     * @param int $id
     * @return bool deleted (false = switched off)
     */
    public static function delete(scope $scope, int $id): bool {
        global $DB;
        $type = self::get($scope, $id);
        if (
            $DB->record_exists('local_clientportal_ticket', ['typeid' => $type->id])
                || $DB->record_exists('local_clientportal_crule', ['itemtype' => 'ticket', 'itemid' => $type->id])
        ) {
            $DB->set_field('local_clientportal_tickettype', 'enabled', 0, ['id' => $type->id]);
            return false;
        }
        $DB->delete_records('local_clientportal_ttcourse', ['typeid' => $type->id]);
        $DB->delete_records('local_clientportal_tickettype', ['id' => $type->id]);
        manager::log($scope->id(), 'tickettype_deleted', null, $type->name);
        return true;
    }

    /**
     * Linked courses of a type.
     *
     * @param int $typeid
     * @param string $role refresher or block
     * @return int[]
     */
    public static function courses(int $typeid, string $role): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select(
            'local_clientportal_ttcourse',
            'courseid',
            'typeid = ? AND role = ?',
            [$typeid, $role]
        ));
    }

    /**
     * Set the linked courses of a type. Refresher courses are never blocked.
     *
     * @param int $typeid
     * @param string $role
     * @param int[] $courseids
     */
    public static function set_courses(int $typeid, string $role, array $courseids): void {
        global $DB;
        $DB->delete_records('local_clientportal_ttcourse', ['typeid' => $typeid, 'role' => $role]);
        foreach (array_unique($courseids) as $cid) {
            if ($cid > 0) {
                $DB->insert_record('local_clientportal_ttcourse', (object)['typeid' => $typeid, 'courseid' => $cid,
                    'role' => $role]);
            }
        }
    }

    /**
     * Is a ticket of this type checked by a verifier, or self-declared?
     *
     * @param stdClass $client
     * @param stdClass $type
     * @return string required or selfdeclared
     */
    public static function verification(stdClass $client, stdClass $type): string {
        if (in_array($type->verification, ['required', 'selfdeclared'], true)) {
            return $type->verification;
        }
        return (string)clientsettings::get($client, 'ticketverification');
    }

    /**
     * Fields a type asks for.
     *
     * @param stdClass $type
     * @return string[]
     */
    public static function fields(stdClass $type): array {
        return array_values(array_filter(array_map('trim', explode(',', (string)$type->fields))));
    }

    /**
     * Licence classes of a type.
     *
     * @param stdClass $type
     * @return string[]
     */
    public static function classes(stdClass $type): array {
        return self::lines((string)$type->classes);
    }

    /**
     * Non-empty lines.
     *
     * @param string $text
     * @return string[]
     */
    public static function lines(string $text): array {
        return array_values(array_filter(array_map('trim', preg_split('/\r?\n|,/', $text)), fn($l) => $l !== ''));
    }

    /**
     * Lines cleaned and de-duplicated.
     *
     * @param string $text
     * @return string
     */
    public static function clean_lines(string $text): string {
        return implode("\n", array_values(array_unique(array_filter(array_map('trim', preg_split('/\r?\n/', $text))))));
    }

    /**
     * Reminder days before expiry, highest first.
     *
     * @param stdClass $type
     * @return int[]
     */
    public static function reminder_days(stdClass $type): array {
        $text = \local_clientportal\compliance\rules::clean_reminders((string)$type->reminders);
        return $text === '' ? [] : array_map('intval', explode(',', $text));
    }

    /**
     * A type's name.
     *
     * @param int $typeid
     * @return string
     */
    public static function name(int $typeid): string {
        $type = self::by_id($typeid);
        return $type ? format_string($type->name) : (string)$typeid;
    }

    /**
     * Options for a select: the client's switched-on types.
     *
     * @param scope $scope
     * @return string[]
     */
    public static function options(scope $scope): array {
        return array_map(fn($t) => format_string($t->name), self::for_client($scope, true));
    }

    /**
     * Is the ticket feature on for this client? Throws when it is not.
     *
     * @param scope $scope
     */
    public static function require_enabled(scope $scope): void {
        if (!clientsettings::tickets($scope->client)) {
            throw new moodle_exception('error_ticketsoff', 'local_clientportal');
        }
    }
}
