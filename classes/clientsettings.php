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

namespace local_clientportal;

use stdClass;

/**
 * Procedure and ticket settings: a site default (Client portal > Settings) that each client can override.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clientsettings {
    /** @var array site defaults when nothing is configured */
    public const DEFAULTS = [
        'enableprocedures' => 1,
        'enabletickets' => 1,
        'ticketverification' => 'required',
        'repscanverify' => 0,
        'repscanaddtickets' => 1,
        'learnerscanaddtickets' => 1,
        'procedurecontent' => 'both',
        'ackwording' => '',
        'startertickets' => 'ready',
        'ticketproofmaxsize' => 10,
    ];

    /** @var string[] settings a client may override */
    public const PERCLIENT = [
        'enableprocedures', 'enabletickets', 'ticketverification', 'repscanverify', 'repscanaddtickets',
        'learnerscanaddtickets', 'procedurecontent', 'ackwording',
    ];

    /** @var array allowed values of choice settings */
    public const CHOICES = [
        'ticketverification' => ['required', 'selfdeclared'],
        'procedurecontent' => ['both', 'file', 'editor'],
        'startertickets' => ['off', 'ready', 'on'],
    ];

    /**
     * The site default of a setting.
     *
     * @param string $name
     * @return mixed
     */
    public static function site(string $name) {
        $value = get_config('local_clientportal', $name);
        if ($value === false || $value === null) {
            return self::DEFAULTS[$name];
        }
        return self::clean($name, $value);
    }

    /**
     * A setting for a client: its own value when it has one, otherwise the site default.
     *
     * @param stdClass $client
     * @param string $name
     * @return mixed
     */
    public static function get(stdClass $client, string $name) {
        $own = self::overrides($client);
        if (in_array($name, self::PERCLIENT, true) && array_key_exists($name, $own)) {
            return self::clean($name, $own[$name]);
        }
        return self::site($name);
    }

    /**
     * The client's own values.
     *
     * @param stdClass $client
     * @return array
     */
    public static function overrides(stdClass $client): array {
        $json = $client->settings ?? '';
        $data = $json ? json_decode((string)$json, true) : [];
        return is_array($data) ? $data : [];
    }

    /**
     * Save a client's own values. A null value goes back to the site default.
     *
     * @param stdClass $client updated in place
     * @param array $values name => value|null
     */
    public static function save(stdClass $client, array $values): void {
        global $DB;
        $own = self::overrides($client);
        foreach ($values as $name => $value) {
            if (in_array($name, self::PERCLIENT, true)) {
                if ($value === null) {
                    unset($own[$name]);
                } else {
                    $own[$name] = self::clean($name, $value);
                }
            } else if (strpos($name, '_') === 0) {
                // Internal markers, for example _starters (starter types already offered).
                $own[$name] = $value;
            }
        }
        $client->settings = $own ? json_encode($own) : null;
        $DB->set_field('local_clientportal_client', 'settings', $client->settings, ['id' => $client->id]);
    }

    /**
     * Keep a value within what the setting allows.
     *
     * @param string $name
     * @param mixed $value
     * @return mixed
     */
    public static function clean(string $name, $value) {
        if (isset(self::CHOICES[$name])) {
            return in_array((string)$value, self::CHOICES[$name], true) ? (string)$value : self::DEFAULTS[$name];
        }
        if (is_int(self::DEFAULTS[$name])) {
            return max(0, (int)$value);
        }
        return trim((string)$value);
    }

    /**
     * Are procedures switched on for a client?
     *
     * @param stdClass $client
     * @return bool
     */
    public static function procedures(stdClass $client): bool {
        return (bool)self::get($client, 'enableprocedures');
    }

    /**
     * Are licences and tickets switched on for a client?
     *
     * @param stdClass $client
     * @return bool
     */
    public static function tickets(stdClass $client): bool {
        return (bool)self::get($client, 'enabletickets');
    }

    /**
     * The acknowledgement wording for a procedure: its own, the client's, the site's, or the standard words.
     *
     * @param stdClass $client
     * @param stdClass|null $procedure
     * @return string
     */
    public static function ackwording(stdClass $client, ?stdClass $procedure = null): string {
        foreach ([trim((string)($procedure->ackwording ?? '')), (string)self::get($client, 'ackwording')] as $text) {
            if ($text !== '') {
                return $text;
            }
        }
        return get_string('proc_ackdefault', 'local_clientportal');
    }
}
