# Changes

## Unreleased (prototype, not released)

- Students are told plainly what went wrong when the live room can't be joined: the service can't be reached, the Moodle session has ended, the service refused this site's pass, the service and the site are out of step, or a service error. Each message says the room still works on their own. Before, most of these said "You can join the live room only while you have an attempt in progress".
- When the voice server can't be reached, the room now says so: the others can't hear you and you can't hear them. Before, the microphone stayed on and reached nobody, with no sign.
- When the companion service keeps closing the connection for malformed messages, the room stops reconnecting after three tries and says why, instead of reconnecting for ever.
- The room learns which extras the companion service offers (for example pointing and grabbing hands), and the connection test shows them.
- The connection test says what is wrong and what to do: not set up yet, an unencrypted address on a secure site, a redirect, a wrong path, a proxy whose service is down, an untrusted certificate, an unknown host name, a refused connection or a timeout. Checks that were not run say why.
- The browser check on the test page tells apart a blocked insecure address, no answer, a failed connection and a server that is not the companion; a new check tests voice from the administrator's own browser.
- The settings page links to the companion stack's installation guide, and the test page links back to the settings.
- The plugin has an icon on the plugins page.
- The connection test starts with a one-line verdict ("1 problem: …"). Each row then says what is wrong in one sentence and what to do as numbered steps; the technical error text comes last, in small print.
- The live room gets a one-line version of its privacy notice, for a panel that shows the full text behind "More", and a short voice warning for the 3D view itself (fullscreen and headsets).
- Two people joining at the very same moment on a new site no longer get different pseudonym salts.
- Teachers see, on the activity settings page and on the room's page, whether live rooms will work: "Live rooms will work", "Live rooms will work, but …" (no voice, or the server allows fewer people per room than the activity), or "Live rooms will not work, because …", with what to do. Administrators get the setup steps and a link to the connection test. (Needs mod_vrroom's matching prototype build.)
- An activity set to the companion service now opens even when the companion isn't set up on the site. Students get a room of their own with a short notice ("On your own: live room not available"), and their attempts and grades count as usual. Before, the activity couldn't be opened at all. The run mode is listed as "Companion service (not set up on this site)" in the settings until it is.
- The connection test reports when the companion service doesn't accept browsers from this site's address.
- On a phone, the connection test's results show one block per check instead of a table squeezed to four narrow columns.
- A student who can't join because the live room is full is told so plainly and carries on in the room on their own.
- When a student's browser can't connect to the live room, it checks whether it can reach the companion service at all, and the message says which it is: the student's own network blocks the service (when the site itself reached it recently), the service answers but the network blocks the live connection, or the service is down or blocked.

## 0.1.2 (2026-11-15) — ALPHA

- The run mode is now listed on Packagist as `adamjenkins/moodle-vrroomruntime_companion`. Composer cannot install it yet: Moodle's Composer installer does not know the `vrroomruntime` sub-plugin type, so install it by hand in `mod/vrroom/runtime/companion` (under `public/` on Moodle 5.1 and later) as before. No change to the plugin itself.
