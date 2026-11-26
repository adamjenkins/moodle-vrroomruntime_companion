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

## 0.1.2 (2026-11-15) — ALPHA

- The run mode is now listed on Packagist as `adamjenkins/moodle-vrroomruntime_companion`. Composer cannot install it yet: Moodle's Composer installer does not know the `vrroomruntime` sub-plugin type, so install it by hand in `mod/vrroom/runtime/companion` (under `public/` on Moodle 5.1 and later) as before. No change to the plugin itself.
