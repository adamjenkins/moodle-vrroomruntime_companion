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
use vrroomruntime_companion\local\token_service;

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

echo $OUTPUT->header();
echo $OUTPUT->heading(s(get_string('testconnection', $component)));
echo html_writer::tag('p', s(get_string('testintro', $component)));
$settingsurl = new moodle_url('/admin/settings.php', ['section' => 'vrroomruntimesettingcompanion']);
echo html_writer::tag('p', html_writer::link($settingsurl, s(get_string('testbacktosettings', $component)))
    . ' · ' . html_writer::link(config::INSTALL_URL, s(get_string('testinstallguide', $component))));

// The addresses in use (never the secrets).
$none = get_string('none');
$companionurl = config::base_url();
$livekiturl = config::livekit_url();
// No gutters (g-0): this list is not in a container, and a .row's negative margins made a phone screen scroll sideways.
echo html_writer::start_tag('dl', ['class' => 'row g-0']);
echo html_writer::tag('dt', s(get_string('url', $component)), ['class' => 'col-sm-3']);
echo html_writer::tag('dd', s($companionurl !== '' ? $companionurl : $none), ['class' => 'col-sm-9']);
echo html_writer::tag('dt', s(get_string('livekiturl', $component)), ['class' => 'col-sm-3']);
echo html_writer::tag('dd', s($livekiturl !== '' ? $livekiturl : $none), ['class' => 'col-sm-9']);
echo html_writer::end_tag('dl');

// A secret saved encrypted that this site's key no longer opens counts as not set: say so, here and on the settings page.
foreach (config::unreadable_secrets() as $name) {
    echo $OUTPUT->notification(
        get_string($name, $component) . ': ' . get_string('errorsecretunreadable', $component),
        \core\output\notification::NOTIFY_WARNING,
        false
    );
}

// The server-side test.
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $PAGE->url->out(false), 'class' => 'mb-3']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::tag(
    'button',
    s(get_string('testrun', $component)),
    ['type' => 'submit', 'name' => 'runtest', 'value' => '1', 'class' => 'btn btn-primary']
);
echo html_writer::end_tag('form');

if ($results !== null) {
    // One line first: everything passed, or the first problem.
    $verdict = connection_tester::verdict($results);
    echo html_writer::div(
        html_writer::tag('strong', s($verdict['text'])),
        'alert ' . ($verdict['ok'] ? 'alert-success' : 'alert-danger'),
        ['role' => 'status']
    );

    $statuses = [
        connection_tester::STATUS_OK => ['testok', 'badge bg-success'],
        connection_tester::STATUS_FAIL => ['testfail', 'badge bg-danger'],
        // Dark text: white on Boost's light grey is below the contrast WCAG AA asks for.
        connection_tester::STATUS_SKIP => ['testskipped', 'badge bg-secondary text-dark'],
    ];
    $table = new html_table();
    // On a phone the four columns are too narrow: styles.css stacks each row, with the column names
    // (data-label) above the cells.
    $table->attributes['class'] = 'generaltable vrroomruntime-companion-results';
    $labels = [
        get_string('check'),
        get_string('status'),
        get_string('testcolwhat', $component),
        get_string('testcolfix', $component),
    ];
    $table->head = array_map('s', $labels);
    foreach ($results as $result) {
        [$statuskey, $badgeclass] = $statuses[$result['status']];
        $what = s($result['detail']);
        if ($result['raw'] !== '') {
            $what .= html_writer::div(s(get_string('testtechnical', $component, $result['raw'])), 'small text-muted mt-1');
        }
        $fix = '';
        if ($result['fix']) {
            $fix = html_writer::alist(array_map('s', $result['fix']), ['class' => 'mb-0 ps-3'], 'ol');
        }
        $cells = [
            s(get_string('testcheck_' . $result['check'], $component)),
            html_writer::span(s(get_string($statuskey, $component)), $badgeclass),
            $what,
            $fix,
        ];
        $row = new html_table_row();
        foreach ($cells as $i => $content) {
            $cell = new html_table_cell($content);
            $cell->attributes['data-label'] = $labels[$i];
            if ($content === '') {
                $cell->attributes['class'] = 'vrroomruntime-companion-empty';
            }
            $row->cells[] = $cell;
        }
        $table->data[] = $row;
    }
    // Scrolls in its column rather than widening the page under the block drawer.
    echo html_writer::div(html_writer::table($table), 'table-responsive');

    // Whether a teacher's mute is enforced in the voice room (the companion needs LiveKit admin credentials for it).
    if (array_key_exists('livekitadmin', $service) && config::voice_configured()) {
        echo html_writer::tag('p', s(get_string(
            $service['livekitadmin'] ? 'testlivekitadmin_yes' : 'testlivekitadmin_no',
            $component
        )), ['class' => 'mb-3', 'data-region' => 'vrroom-companion-livekitadmin']);
    }

    // Refused connections in the last hour (vrroom-sync 0.2.2), once the companion has answered the challenge.
    if (array_key_exists('features', $service)) {
        $refused = connection_tester::refused_summary($service['refused'] ?? null);
        echo html_writer::start_div('mb-3', ['data-region' => 'vrroom-companion-refused']);
        echo html_writer::tag('h3', s(get_string('refused_heading', $component)), ['class' => 'h5']);
        echo html_writer::tag('p', s($refused['text']), ['class' => 'mb-1']);
        if ($service['refused'] !== null) {
            echo html_writer::tag('p', s(get_string('refused_scope', $component)), ['class' => 'small text-muted mb-1']);
        }
        if ($refused['fix']) {
            echo html_writer::alist(array_map('s', $refused['fix']), ['class' => 'mb-0 ps-3'], 'ol');
        }
        echo html_writer::end_div();
    }
}

// The browser checks (only with an address to connect to).
$syncurl = config::sync_url();
if ($syncurl !== '') {
    // The addresses and the voice token go in data attributes, not in the js_call_amd() arguments: core warns when
    // those pass 1024 characters, and the addresses are as long as an administrator makes them.
    echo html_writer::start_div('mt-4', ['id' => 'vrroom-companion-browsertest', 'data-syncurl' => $syncurl]);
    echo html_writer::tag(
        'button',
        s(get_string('testbrowser', $component)),
        ['type' => 'button', 'class' => 'btn btn-secondary', 'data-action' => 'vrroom-companion-browsertest']
    );
    echo html_writer::tag('p', '', ['role' => 'status', 'class' => 'mt-2', 'data-region' => 'vrroom-companion-browserstatus']);
    echo html_writer::end_div();

    // The voice check needs a short-lived token for a throwaway room of one.
    $voiceid = '';
    if (config::voice_configured()) {
        $voiceid = 'vrroom-companion-voicetest';
        echo html_writer::start_div('mt-3', [
            'id' => $voiceid,
            'data-livekiturl' => config::livekit_url(),
            'data-livekittoken' => token_service::livekit_test_token()['token'],
        ]);
        echo html_writer::tag(
            'button',
            s(get_string('testvoice', $component)),
            ['type' => 'button', 'class' => 'btn btn-secondary', 'data-action' => 'vrroom-companion-voicetest']
        );
        echo html_writer::tag('p', '', ['role' => 'status', 'class' => 'mt-2', 'data-region' => 'vrroom-companion-voicestatus']);
        echo html_writer::end_div();
    }
    $PAGE->requires->js_call_amd(
        'vrroomruntime_companion/testconnection',
        'init',
        ['vrroom-companion-browsertest', $voiceid]
    );
}

echo $OUTPUT->footer();
