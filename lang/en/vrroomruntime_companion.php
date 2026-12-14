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
 * English strings for the VR room companion service run mode.
 *
 * @package    vrroomruntime_companion
 * @category   string
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['displaynamenotconfigured'] = '{$a} (not set up on this site)';
$string['errorinvalidlivekiturl'] = 'Enter the LiveKit address starting with wss:// (or ws:// for testing), with no path, query or fragment.';
$string['errorinvalidsecret'] = 'The secret must be at least 32 characters long and contain no spaces.';
$string['errorinvalidurl'] = 'Enter the address starting with https:// (or http:// for testing), with no query or fragment.';
$string['errorlivedisabled'] = 'The live room is not available in this activity.';
$string['errorpresenceattempt'] = 'Presence can only be recorded in your own attempt in progress in this activity.';
$string['errorpresencepeer'] = 'This presence receipt belongs to someone else, or to another activity.';
$string['errorpresencereceipt'] = 'The presence receipt is not valid: it was not signed by this site\'s companion service, is not meant for it, or has expired.';
$string['errorpresenceroom'] = 'This presence receipt is for a live room you may not join now.';
$string['errorsecretunreadable'] = 'This secret is stored encrypted with this site\'s key, and that key is now missing or different (the file secret/key in the site\'s data directory). Until you enter the secret again and save, it counts as not set.';
$string['livefailblocked'] = 'Your network can\'t reach the live room service, although the service is working. A school or home firewall may be blocking it. You can carry on in the room on your own; please tell your teacher, or try another network.';
$string['livefailnetwork'] = 'The live room service can\'t be reached at the moment, so you can\'t see or hear the others. You can carry on in the room on your own; try joining again in a few minutes.';
$string['livefailprobe'] = 'This device can\'t reach the live room service. Either the service is down, or your network blocks it (for example a school or home firewall). You can carry on in the room on your own. If your classmates can join and you can\'t, please tell your teacher.';
$string['livefailsocket'] = 'The live room service answers, but your network doesn\'t let the live connection through, so you can\'t see or hear the others. You can carry on in the room on your own. Please tell your teacher: the network may need to allow WebSocket connections.';
$string['livefullsolo'] = 'This live room is full, so you can\'t join the others right now. You can carry on in the room on your own; try joining again when someone leaves.';
$string['livekitheading'] = 'Voice (LiveKit)';
$string['livekitheading_desc'] = 'Voice in live rooms goes through the LiveKit server of the companion stack. Leave these three settings empty for live rooms without voice.';
$string['livekitkey'] = 'LiveKit API key';
$string['livekitkey_desc'] = 'The LIVEKIT_API_KEY value from the companion stack\'s .env file.';
$string['livekitsecret'] = 'LiveKit API secret';
$string['livekitsecret_desc'] = 'The LIVEKIT_API_SECRET value from the companion stack\'s .env file. It stays on this server: browsers only receive short-lived room tokens made with it.';
$string['livekiturl'] = 'LiveKit address';
$string['livekiturl_desc'] = 'The address browsers use for voice, for example wss://livekit.example.org.';
$string['livelostnetwork'] = 'The connection to the live room could not be restored. You can carry on in the room on your own and join again later.';
$string['livemismatch'] = 'The live room can\'t be used at the moment: its companion service and this site are not up to date with each other. You can carry on in the room on your own. Please tell your teacher, who can ask the site administrator to update the companion service.';
$string['livenotice'] = 'When you join the live room, your browser connects to this site\'s companion service and voice server. They pass your name, where you are in the room and, while your microphone is on, your voice to the other people in the room. These servers see your IP address; the other people do not. Nothing is recorded.';
$string['livenoticeshort'] = 'In the live room, others see your name and where you are, and hear you while your microphone is on. Nothing is recorded.';
$string['livereconnectingalone'] = 'The connection to the live room was lost. Reconnecting… You can carry on in the room meanwhile.';
$string['liverefused'] = 'The live room service did not accept this site\'s pass. This is a set-up problem, not something you did. You can carry on in the room on your own; please tell your teacher.';
$string['liveremoved'] = 'A teacher removed you from this live room. You can still use the room on your own.';
$string['liveservererror'] = 'The live room service ran into a problem. You can carry on in the room on your own; try joining again in a few minutes.';
$string['livesessionexpired'] = 'Your Moodle session has ended. Reload the page (you may need to log in again) to join the live room.';
$string['livesolobrief'] = 'On your own: no live room';
$string['livesolofailed'] = 'The live room can\'t be reached, so you won\'t see or hear your classmates for now. You can still do everything in the room on your own, and your work counts as usual.';
$string['livesolonotconfigured'] = 'This activity has a live room, but it isn\'t set up on this site yet, so you won\'t see or hear your classmates. You can still do everything in the room on your own, and your work counts as usual.';
$string['maxusers'] = 'Maximum people per room';
$string['maxusers_desc'] = 'The largest live room teachers can choose for an activity that uses the companion service.';
$string['pluginname'] = 'Companion service';
$string['preflight_clock'] = 'the clocks of this site and the companion service are more than two minutes apart.';
$string['preflight_error'] = 'the companion service answered with an error.';
$string['preflight_fail'] = 'Live rooms will not work, because {$a}';
$string['preflight_fixbuiltin'] = 'Or, for small groups, choose "Built-in viewer" as the run mode: it needs no server.';
$string['preflight_fixlimit'] = 'Raise VRROOM_SYNC_MAX_ROOM_PEERS in the companion stack\'s .env file and restart it, or lower this activity\'s room size.';
$string['preflight_fixteacher'] = 'Tell your site administrator what this box says.';
$string['preflight_invalid'] = 'the companion address answers, but not as a companion service.';
$string['preflight_limit'] = 'the companion service lets only {$a->server} people into a room, fewer than the {$a->activity} set for this activity.';
$string['preflight_limitdetail'] = 'When a room is full, the next students get a room of their own. Set "Maximum participants" to {$a} or fewer.';
$string['preflight_mixedcontent'] = 'this site is secure (https) but the companion address isn\'t, so browsers will refuse it.';
$string['preflight_notconfigured'] = 'the companion service isn\'t set up on this site yet.';
$string['preflight_novoice'] = 'people won\'t hear each other, because the voice server isn\'t working.';
$string['preflight_novoicedetail'] = 'Up to {$a} people can meet in each room and see each other.';
$string['preflight_ok'] = 'Live rooms will work.';
$string['preflight_oknovoice'] = 'Up to {$a} people can meet in each room. Voice isn\'t set up on this site, so they can see each other but not talk.';
$string['preflight_okvoice'] = 'Up to {$a} people can meet in each room and talk to each other.';
$string['preflight_origin'] = 'the companion service doesn\'t accept visitors from this site\'s address.';
$string['preflight_outdated'] = 'the companion service and this site are not up to date with each other.';
$string['preflight_refused'] = 'the companion service turned people away in the last hour, for reasons that point to a setting.';
$string['preflight_refuseddetail'] = '{$a->line} {$a->scope}';
$string['preflight_secret'] = 'the companion service doesn\'t accept this site\'s shared secret.';
$string['preflight_solo'] = 'Until this is fixed, students can still do the activity, each in a room of their own, and their attempts and grades count as usual.';
$string['preflight_testlink'] = 'Open the connection test';
$string['preflight_unreachable'] = 'this site can\'t reach the companion service.';
$string['preflight_warn'] = 'Live rooms will work, but {$a}';
$string['privacy:metadata:companion'] = 'The VR room companion service passes positions and states between the people in a live room. It keeps them in memory only while you are in the room and stores nothing.';
$string['privacy:metadata:companion:actions'] = 'What you do that the others in the room see, which the service passes on: the seat you sit on, a raised hand, a dance move and where you are walking to; a message you send to one person in the room (passed to that person only); with whom you are talking one to one or in a group talk (never what you say); and, for a teacher, bringing everyone to them or muting or removing a person.';
$string['privacy:metadata:companion:fullname'] = 'Your full name, shown to the other people in the live room.';
$string['privacy:metadata:companion:ipaddress'] = 'Your IP address, which the companion service sees while your browser is connected to it.';
$string['privacy:metadata:companion:peerid'] = 'An identifier made from your account and the activity. It does not contain your user ID and cannot be turned back into it without this site\'s secret.';
$string['privacy:metadata:companion:pose'] = 'Your position and direction in the room, and whether you are in the 3D room, VR, AR, mixed reality or the list view.';
$string['privacy:metadata:companion:role'] = 'Whether you are taking part (an attempt) or previewing the room as a teacher, whether you may present on its screens, and whether you may moderate the room, which the service passes on to the others in the room.';
$string['privacy:metadata:livekit'] = 'The LiveKit voice server of the companion stack passes the voices of the people in a live room to each other while they are in it. It does not record them.';
$string['privacy:metadata:livekit:fullname'] = 'Your full name.';
$string['privacy:metadata:livekit:ipaddress'] = 'Your IP address, which the voice server sees while your browser is connected to it.';
$string['privacy:metadata:livekit:peerid'] = 'The same identifier as for the companion service.';
$string['privacy:metadata:livekit:voice'] = 'Your voice, while your microphone is on.';
$string['privacy:metadata:livepeers'] = 'The other people in the same live room.';
$string['privacy:metadata:livepeers:actions'] = 'What you do that the others see: the seat you sit on, a raised hand, a dance move and where you are walking to; a message you send to one person (only they see it); with whom you are talking one to one or in a group talk (never what you say); and, for a teacher, bringing everyone to them or muting or removing a person.';
$string['privacy:metadata:livepeers:fullname'] = 'Your full name.';
$string['privacy:metadata:livepeers:look'] = 'How your avatar looks (what you chose in your VR avatar, and your profile picture when you show it), which Moodle gives to the others\' browsers; the companion service never receives it.';
$string['privacy:metadata:livepeers:pose'] = 'Your position and direction in the room.';
$string['privacy:metadata:livepeers:role'] = 'Whether you are taking part or previewing the room as a teacher, whether you may present on its screens, and whether you may moderate the room.';
$string['privacy:metadata:livepeers:voice'] = 'Your voice, while your microphone is on.';
$string['refused_heading'] = 'Refused connections';
$string['refused_line'] = 'Refused in the last hour: {$a->total} ({$a->reasons}).';
$string['refused_lineminutes'] = 'Refused in the last {$a->minutes} minutes: {$a->total} ({$a->reasons}).';
$string['refused_none'] = 'Refused in the last hour: none.';
$string['refused_notreported'] = 'Refused in the last hour: not reported by this companion. Update the vrroom-companion stack to 0.2.2 or later to see it.';
$string['refused_scope'] = 'The companion counts every site that uses it, so these may include people from another site.';
$string['refusedfix_busy'] = 'Server busy: the companion reached its connection limit. Raise VRROOM_SYNC_MAX_CONNECTIONS (or VRROOM_SYNC_MAX_ROOMS) in the stack\'s .env file and restart it.';
$string['refusedfix_clock'] = 'Token expired or clocks differ: set this Moodle server and the companion host to keep time automatically (NTP).';
$string['refusedfix_codec'] = 'Message format or protocol differs: the browsers and the companion speak different versions. Update the vrroom-companion stack and this plugin to versions released together.';
$string['refusedfix_foreign'] = 'Not a token, wrong kind of token, incomplete token or outdated browser client: usually an old browser tab or a client that is not VR room. Nothing to do unless the number keeps growing.';
$string['refusedfix_full'] = 'Room full: people were turned away from a full room. Raise VRROOM_SYNC_MAX_ROOM_PEERS in the stack\'s .env file, or lower the activities\' room size.';
$string['refusedfix_issuer'] = 'Site not allowed: add this site\'s address ({$a}) to VRROOM_SYNC_ISSUERS in the stack\'s .env file and restart it.';
$string['refusedfix_origin'] = 'Page address not allowed: add this site\'s address ({$a}) to VRROOM_SYNC_ORIGINS in the stack\'s .env file (or leave it empty to follow VRROOM_SYNC_ISSUERS) and restart it.';
$string['refusedfix_signature'] = 'Wrong secret: the shared secret here differs from VRROOM_SYNC_SECRET in the stack\'s .env file. Copy it again into the Shared secret setting.';
$string['refusedreason_busy'] = 'server busy';
$string['refusedreason_claims'] = 'token incomplete';
$string['refusedreason_expired'] = 'token expired';
$string['refusedreason_full'] = 'room full';
$string['refusedreason_issuer'] = 'site not allowed';
$string['refusedreason_malformed'] = 'message format differs';
$string['refusedreason_origin'] = 'page address not allowed';
$string['refusedreason_other'] = 'other';
$string['refusedreason_protocol'] = 'protocol differs';
$string['refusedreason_purpose'] = 'wrong kind of token';
$string['refusedreason_removed'] = 'removed by a teacher';
$string['refusedreason_shape'] = 'not a token';
$string['refusedreason_signature'] = 'wrong secret';
$string['refusedreason_subprotocol'] = 'outdated browser client';
$string['refusedreason_times'] = 'clocks differ';
$string['secret'] = 'Shared secret';
$string['secret_desc'] = 'The VRROOM_SYNC_SECRET value from the companion stack\'s .env file. This site signs room tokens with it and the companion service checks them. At least 32 characters.';
$string['serverurl'] = 'Address used by this server (optional)';
$string['serverurl_desc'] = 'The address this Moodle server uses to reach the companion service for the connection test and the teachers\' live room check, if it differs from the address browsers use. Leave empty to use the address above. These requests skip Moodle\'s list of blocked hosts, because the companion often runs on the same host or network, and never follow redirects.';
$string['settingsheading'] = 'Set up the companion service';
$string['settingsheading_desc'] = 'With the companion service, up to 50 people can meet in a live room, and voice goes through a voice server instead of directly between browsers. First install the vrroom-companion stack on a server (see <a href="{$a}">its installation guide</a>), then enter its addresses and secrets here.';
$string['testbacktosettings'] = 'Back to the companion settings';
$string['testbrowser'] = 'Check from this browser';
$string['testbrowserfailed'] = 'This browser could not connect to {$a}. If the server-side checks above passed, the web server in front of the companion probably does not pass WebSocket connections on (it needs the Upgrade and Connection headers for /sync), or this browser does not trust the companion\'s certificate: open the address with https:// instead of wss:// in a new tab to see.';
$string['testbrowsermixed'] = 'This browser may not connect to {$a}: this site uses https, and browsers block unencrypted (ws://) connections from secure pages. Use a wss:// address with a certificate.';
$string['testbrowserok'] = 'This browser connected to {$a}.';
$string['testbrowserprotocol'] = 'This browser connected to {$a}, but the server there does not speak the VR room protocol. Check that the address points to vrroom-sync, not another service.';
$string['testbrowserrunning'] = 'Connecting…';
$string['testbrowsertimeout'] = 'This browser got no answer from {$a} within 8 seconds. A firewall may block it, or the address may be wrong.';
$string['testcheck_challenge'] = 'The companion service proved that it knows the shared secret';
$string['testcheck_health'] = 'The companion service answers';
$string['testcheck_livekit'] = 'The LiveKit server answers';
$string['testcheck_livekitauth'] = 'The LiveKit server accepts the API key and secret';
$string['testcheck_settings'] = 'The settings are complete';
$string['testcolfix'] = 'What to do';
$string['testcolwhat'] = 'What is wrong';
$string['testconnection'] = 'Test the companion connection';
$string['testconnection_desc'] = 'After saving these settings, <a href="{$a}">test the connection</a>.';
$string['testdetail_badmac'] = 'The answer was not signed with this site\'s shared secret: another server may be answering at this address.';
$string['testdetail_clock'] = 'The companion server\'s clock is more than two minutes away from this server\'s.';
$string['testdetail_dns'] = 'This server cannot find the companion\'s host name.';
$string['testdetail_features'] = 'Extra features: {$a}.';
$string['testdetail_forbidden'] = 'The companion service does not accept passes from this site.';
$string['testdetail_http'] = 'Unexpected answer (HTTP status {$a}).';
$string['testdetail_invalid'] = 'The answer could not be read: this may not be the companion service.';
$string['testdetail_livekitincomplete'] = 'Only some of the three voice settings are filled in.';
$string['testdetail_livekitunauthorised'] = 'The voice server refused this site\'s API key and secret.';
$string['testdetail_mixedcontent'] = '{$a} is not encrypted, but this site uses https, so browsers will refuse to connect to it.';
$string['testdetail_network'] = 'This server could not connect to the companion.';
$string['testdetail_nofeatures'] = 'This companion version relays positions and voice only. Pointing and grabbing hands need a newer vrroom-companion.';
$string['testdetail_notconfigured'] = 'The companion address or the shared secret is missing.';
$string['testdetail_notfound'] = 'Nothing answers at this path (HTTP 404).';
$string['testdetail_novoice'] = 'Voice is not set up.';
$string['testdetail_originrefused'] = 'The companion service does not accept browsers from this site\'s address ({$a}).';
$string['testdetail_protocol'] = 'The companion service speaks protocol version {$a}; this plugin needs version 1.';
$string['testdetail_proxydown'] = 'The web server answered, but the companion service behind it did not (HTTP {$a}).';
$string['testdetail_redirect'] = 'The address answers with a redirect (HTTP {$a}).';
$string['testdetail_refused'] = 'Nothing accepts connections at this address.';
$string['testdetail_skipped'] = 'Not run because the check above failed.';
$string['testdetail_timeout'] = 'The companion did not answer within 5 seconds.';
$string['testdetail_tls'] = 'This server does not trust the companion\'s certificate.';
$string['testdetail_unauthorised'] = 'The companion service refused this site\'s pass: the two sides use different shared secrets.';
$string['testfail'] = 'Failed';
$string['testfix_badmac1'] = 'Check that the companion address points to your own companion service.';
$string['testfix_clock1'] = 'Set both servers to keep their clocks right with network time (NTP).';
$string['testfix_dns1'] = 'Check the companion address for typing errors.';
$string['testfix_dns2'] = 'Check that the host name is in DNS, or in this server\'s hosts file.';
$string['testfix_forbidden1'] = 'Add {$a} to VRROOM_SYNC_ISSUERS in the companion stack\'s .env file.';
$string['testfix_forbidden2'] = 'Restart the companion stack, then run the connection test again.';
$string['testfix_http1'] = 'Check that the companion address points to the companion service.';
$string['testfix_invalid1'] = 'Check that the companion address points to the companion service, not another website.';
$string['testfix_livekitincomplete1'] = 'Fill in all three voice settings (address, API key, API secret), or leave all three empty for live rooms without voice.';
$string['testfix_livekitunauthorised1'] = 'Copy LIVEKIT_API_KEY and LIVEKIT_API_SECRET from the companion stack\'s .env file into the voice settings again.';
$string['testfix_livekitunauthorised2'] = 'Save, then run the connection test again.';
$string['testfix_mixedcontent1'] = 'Give the companion a certificate behind your web server (for example from Let\'s Encrypt).';
$string['testfix_mixedcontent2'] = 'Change the address to start with https:// (wss:// for the voice server) and save.';
$string['testfix_network1'] = 'Check the companion address, and that the companion stack is running.';
$string['testfix_notconfigured1'] = 'Open the companion settings.';
$string['testfix_notconfigured2'] = 'Enter the companion address and the shared secret (the VRROOM_SYNC_SECRET value from the companion stack\'s .env file), then save.';
$string['testfix_notconfigured3'] = 'Run the connection test again.';
$string['testfix_notfound1'] = 'Check that the companion address points to the companion service.';
$string['testfix_notfound2'] = 'Check that your web server passes /healthz, /v1/ and /sync on to it ("Reverse proxy" in the installation guide).';
$string['testfix_originrefused1'] = 'Add {$a} to VRROOM_SYNC_ORIGINS in the companion stack\'s .env file.';
$string['testfix_originrefused2'] = 'Restart the companion stack, then run the connection test again.';
$string['testfix_protocol1'] = 'Update the companion stack or this plugin so that both use the same version.';
$string['testfix_proxydown1'] = 'Check that the companion containers are running (for example with podman ps).';
$string['testfix_proxydown2'] = 'Check that your web server forwards to the companion\'s port.';
$string['testfix_redirect1'] = 'Open the address in a browser and note where it ends up.';
$string['testfix_redirect2'] = 'Enter that final address (usually starting with https://) in the settings.';
$string['testfix_refused1'] = 'Check that the companion containers are running.';
$string['testfix_refused2'] = 'Check the port in the companion address.';
$string['testfix_timeout1'] = 'Check that no firewall blocks this server from reaching the companion.';
$string['testfix_timeout2'] = 'Check the companion address.';
$string['testfix_tls1'] = 'Use a certificate from a public authority, for example Let\'s Encrypt.';
$string['testfix_tls2'] = 'Or add your own certificate authority to this server\'s trusted certificates.';
$string['testfix_tls3'] = 'Check that the certificate\'s name matches the companion address.';
$string['testfix_unauthorised1'] = 'Copy VRROOM_SYNC_SECRET from the companion stack\'s .env file into "Shared secret" again.';
$string['testfix_unauthorised2'] = 'Save, then run the connection test again.';
$string['testfix_voicedown1'] = 'Check that the LiveKit container is running and that the companion\'s LIVEKIT_API_KEY and LIVEKIT_API_SECRET match it.';
$string['testfix_voicedown2'] = 'Run the connection test for the full diagnosis.';
$string['testinstallguide'] = 'Installation guide for the companion stack';
$string['testintro'] = 'This test contacts the companion service from this Moodle server. It checks that the service answers, that it knows the same shared secret (the secret itself is never sent) and that the LiveKit server accepts the API key. The browser checks below then connect from your own browser, as a student\'s would: to the companion service, and to the voice server.';
$string['testlivekitadmin_no'] = 'A teacher\'s mute in a live room is not enforced by the voice server: the companion does not hold the LiveKit admin settings (LIVEKIT_API_URL, LIVEKIT_API_KEY and LIVEKIT_API_SECRET in the stack\'s .env file), so the mute relies on the muted person\'s browser.';
$string['testlivekitadmin_yes'] = 'A teacher\'s mute in a live room is enforced by the voice server: the companion holds the LiveKit admin settings.';
$string['testok'] = 'Passed';
$string['testrun'] = 'Run the test';
$string['testskipped'] = 'Not run';
$string['testtechnical'] = 'Technical detail: {$a}';
$string['testverdict_many'] = '{$a->count} problems. The first: {$a->first}';
$string['testverdict_ok'] = 'All checks passed.';
$string['testverdict_one'] = '1 problem: {$a}';
$string['testvoice'] = 'Check voice from this browser';
$string['testvoicefailed'] = 'This browser could not join a test voice room at {$a}. If the server-side checks passed, the voice server\'s media ports are probably blocked by a firewall: open the UDP and TCP ports from the installation guide, or set up its TURN server.';
$string['testvoicemixed'] = 'This browser may not connect to {$a}: this site uses https, and browsers block unencrypted (ws://) connections from secure pages. Use a wss:// address with a certificate.';
$string['testvoiceok'] = 'This browser joined a test voice room at {$a}, so students on this network can use voice.';
$string['testvoicetimeout'] = 'This browser got no answer from the voice server at {$a} within 15 seconds. A firewall may block its media ports.';
$string['url'] = 'Companion address';
$string['url_desc'] = 'The address of the companion service behind your web server, for example https://companion.example.org. Browsers connect to its /sync path with a secure WebSocket.';
$string['voicecheckfailed'] = 'Voice will not reach you here: this browser could not connect to the voice server, probably because this network blocks it. You can still use the room, but nobody will hear you, and you will not hear the others. Try another network, or tell your teacher.';
$string['voicecheckfailedshort'] = 'Voice will not reach you here';
$string['voiceunreachable'] = 'Voice is not working at the moment: the others can\'t hear you and you can\'t hear them. You can still see each other. Trying again every 30 seconds.';
$string['voiceunreachableshort'] = 'Voice is not working. The others can\'t hear you.';
