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
 * Admin page: test the connection to the companion service and the LiveKit server.
 *
 * The server-side checks run only on a POST with the session key. Addresses are shown; secrets
 * and tokens never are.
 *
 * @package    vrroomruntime_companion
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use vrroomruntime_companion\local\config;
use vrroomruntime_companion\local\connection_tester;
use vrroomruntime_companion\output\testconnection_page;

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('vrroomruntimecompaniontest');

$component = config::COMPONENT;
$results = null;
$service = [];
if (data_submitted()) {
    require_sesskey();
    $tester = new connection_tester();
    $results = $tester->run();
    $service = $tester->service_info();
}

$page = new testconnection_page($results, $service);
$renderer = $PAGE->get_renderer('core');

echo $OUTPUT->header();
echo $OUTPUT->heading(s(get_string('testconnection', $component)));
echo $OUTPUT->render_from_template($page->get_template_name($renderer), $page->export_for_template($renderer));

if (config::sync_url() !== '') {
    // The addresses and the voice token are data attributes of the page, not arguments here: core warns when those
    // pass 1024 characters, and the addresses are as long as an administrator makes them.
    $PAGE->requires->js_call_amd('vrroomruntime_companion/testconnection', 'init', [
        testconnection_page::BROWSER_ID,
        config::voice_configured() ? testconnection_page::VOICE_ID : '',
    ]);
}

echo $OUTPUT->footer();
