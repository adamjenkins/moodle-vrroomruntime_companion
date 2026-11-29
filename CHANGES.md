# Changes

## Unreleased

For teachers

- **Lighter pages across the site.** The voice library (about 0.76 MB of JavaScript) is now loaded only when
  a live room connects through the companion, or the connection test runs, instead of on every page of the site.
  The privacy page now lists what the others in a live room see of you (your seat, a raised hand, a dance move,
  where you are walking to) and that the companion service passes it on.
- **Raised hands and the floor work through the companion.** In a live room the person you let speak to the whole
  room ("Give the floor") and the "Questions open" switch now work when the room runs through the companion
  service, as they do in small rooms. Moodle signs into each join who may present (the "Present in live rooms"
  capability), and the companion passes it on. Shared slides and exhibits use the same mark, so a teacher's slide
  changes and exhibit steps are followed through the companion too. Needs vrroom-sync with the same change.

## 0.2.0 (2026-11-27) — ALPHA

Needs VR room (mod_vrroom) 0.2.0. Works best with the companion stack vrroom-companion 0.2.0 (see the end of this list).

For teachers

- The activity settings page and the room's page say whether live rooms will work: "Live rooms will work", "Live rooms will work, but …" (no voice, or the companion allows fewer people per room than the activity), or "Live rooms will not work, because …", with what to do. Administrators also get the setup steps and a link to the connection test.
- An activity set to the companion service now opens even when the companion isn't set up on the site. Students work in a room of their own, with a short notice, and their attempts and grades count as usual. Before, the activity couldn't be opened at all. Until the companion is set up, the run mode is listed as "Companion service (not set up on this site)".

For students

- When the live room can't be joined, the message says why and that they can carry on in the room on their own: the room is full, the service can't be reached, their own network blocks it (a school or home firewall), the Moodle session has ended, the service refused this site's pass, the service and the site are out of step, or a service error.
- When the voice server can't be reached, the room says so (the others can't hear you and you can't hear them), instead of leaving the microphone on with no sign.
- The live room has a one-line version of its privacy notice, and a short voice warning in fullscreen and in headsets.

For administrators

- The connection test starts with a one-line verdict. Each check then says what is wrong in one sentence and what to do as numbered steps, with the technical error last, in small print. It recognises an address that isn't set up, an unencrypted address on a secure site, redirects, a wrong path, a proxy whose service is down, an untrusted certificate, an unknown host name, a refused connection, a timeout, and a companion that doesn't accept browsers from this site's address. Checks that were not run say why.
- The browser check on the test page tells these cases apart too, and a new check tests voice from your own browser. On a phone, the results show one block per check.
- The settings page links to the companion stack's installation guide, and the test page links back to the settings. The plugin has an icon on the plugins page.
- When the companion keeps closing the connection for malformed messages, the room stops after three tries and says why, instead of reconnecting for ever.
- Two people joining at the same moment on a new site no longer get different pseudonym salts.

Companion server version

- The checks "the companion doesn't accept browsers from this site's address" and "the companion allows fewer people per room than the activity" need vrroom-companion 0.2.0 (vrroom-sync 0.2.0), which reports both. With an older companion, those two checks are left out and everything else works as described.
