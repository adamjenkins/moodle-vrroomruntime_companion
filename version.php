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
 * Version information for the VR room companion service run mode.
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'vrroomruntime_companion';
$plugin->version = 2026120501;
$plugin->release = '0.2.2';
$plugin->maturity = MATURITY_BETA;
// Moodle 5.3.0 (the v5.3.0 tag's public/version.php: 2026100500.00). Moodle 5.3 only (owner, 2026-12-05).
$plugin->requires = 2026100500;
$plugin->supported = [503, 503];
// Needs mod_vrroom 2026120502 (the person menu: base::user_of_peer(), mod/vrroom:moderate, vrroom.teachermute and
// vrroom.privatetalk) and vrroomruntime_builtin 2026120500 (room_manager::messaging()), on top of 0.2.1's live room
// check, room of one, presenter's floor and -lazy module names.
$plugin->dependencies = ['mod_vrroom' => 2026120502, 'vrroomruntime_builtin' => 2026120500];
