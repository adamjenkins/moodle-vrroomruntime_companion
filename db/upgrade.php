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
 * Upgrade steps of the companion service run mode.
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the run mode's settings.
 *
 * @param int $oldversion The version upgraded from.
 * @return bool
 */
function xmldb_vrroomruntime_companion_upgrade(int $oldversion): bool {
    if ($oldversion < 2026121100) {
        // The shared secret and the LiveKit API secret were stored as plain text: encrypt them with the site's key.
        // A value forced in config.php stays where it is.
        \vrroomruntime_companion\local\config::encrypt_stored_secrets();
        upgrade_plugin_savepoint(true, 2026121100, 'vrroomruntime', 'companion');
    }

    return true;
}
