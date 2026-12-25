# VR room companion service run mode (`vrroomruntime_companion`)

A run mode for the VR room activity (`mod_vrroom`) that keeps the built-in 3D
viewer but sends live rooms through the **vrroom-companion** container stack. With it, up to 50
people can meet in a live room, see each other as avatars and talk, and their browsers connect to
the companion service and its voice server instead of directly to each other, so participants no
longer see each other's IP addresses.

Everything else is the built-in viewer's: the 3D room, the list view, VR, AR and mixed reality,
the live room panel, avatars, push to talk and per-person mute. Every person still makes their own
attempt and gets their own grade; statements still go from the browser to Moodle. The companion
service stores nothing and grades nothing.

## Requirements

- Moodle 5.3 (`$plugin->requires` 5.3.0, `$plugin->supported = [503, 503]`). Moodle 5.2 is not supported since 0.2.3.
- `mod_vrroom` version 2026120502 or later, with its built-in run mode `vrroomruntime_builtin` 2026120500 or later.
- The **vrroom-companion** stack (separate repository): the `vrroom-sync` room service and, for voice, a LiveKit
  server. Its README explains the installation with rootless Podman (Quadlet units or `podman compose`) or Docker, and
  the reverse proxy for TLS.

  | Stack | Adds |
  |---|---|
  | 0.2.2 | The least this plugin asks for: the person menu and every live room check |
  | 0.2.3 | Presence, and house rules' let-throughs |
  | 0.2.4 | Building molecules together in VR Makerspace (`mod_vrmakerspace`) over the companion |
- HTTPS for the companion and LiveKit addresses in production (browsers allow the microphone only
  on secure pages, and a page served over HTTPS can only open secure WebSockets).

## Installation

1. Copy this repository to `public/mod/vrroom/runtime/companion` in your Moodle code.
2. Visit *Site administration > Notifications* to install it.
3. Install and start the vrroom-companion stack, and add this site's address to its
   `VRROOM_SYNC_ISSUERS` setting.
4. Enter the settings below, then open *Test the companion connection*.

## Settings

*Site administration > Plugins > Activity modules > VR room > Companion service*:

| Setting | Name | Notes |
|---|---|---|
| Companion address | `vrroomruntime_companion/url` | The address browsers use, for example `https://companion.example.org`. Browsers open a WebSocket to its `/sync` path. `http://` is accepted for testing only. A path prefix is allowed. |
| Address used by this server | `vrroomruntime_companion/serverurl` | Optional. The address Moodle uses for the connection test and the live room check, if it differs (for example `http://127.0.0.1:8090` when the stack runs on the same host). |
| Shared secret | `vrroomruntime_companion/secret` | The stack's `VRROOM_SYNC_SECRET`; at least 32 characters, no spaces. Moodle signs room tokens with it; it is never sent anywhere. |
| Maximum people per room | `vrroomruntime_companion/maxusers` | 2 to 50 (default 50). Teachers choose the room size of each activity up to this value. |
| LiveKit address | `vrroomruntime_companion/livekiturl` | For voice, for example `wss://livekit.example.org` (no path). |
| LiveKit API key | `vrroomruntime_companion/livekitkey` | The stack's `LIVEKIT_API_KEY`. |
| LiveKit API secret | `vrroomruntime_companion/livekitsecret` | The stack's `LIVEKIT_API_SECRET`; at least 32 characters. It stays on the Moodle server: browsers receive only short-lived room tokens made with it. |

Only Moodle sites with the same administrators may share one companion stack: whoever knows its secrets can sign
tokens in the name of every site on it.

Leave the three LiveKit settings empty for live rooms without voice; set all three or none.

The two secrets are stored encrypted with the site's key (Moodle's `\core\encryption`, the file `secret/key` in the
site's data directory), so a copy of the database alone does not give them away. Moving the site without that file,
or replacing it, makes them unreadable: the settings page and the test page then say so, and live rooms count as not
set up until the secrets are entered again. Secrets saved before 0.2.4 are encrypted by the upgrade. A secret set in
`config.php` (`$CFG->forced_plugin_settings`) is used as written.

The run mode is ready as soon as the companion address and the shared secret are set. Readiness
does not contact the companion service (it is checked on every page view and launch); use the
test page to check the connection.

## Test the connection

*Site administration > Plugins > Activity modules > VR room > Test the companion connection*
(`/mod/vrroom/runtime/companion/testconnection.php`, needs `moodle/site:config`). **Run the test**
makes these checks from the Moodle server and shows each as passed, failed or not run:

1. The settings are complete.
2. The companion service answers (`GET /healthz`).
3. The companion service proves that it knows the shared secret: Moodle sends a signed test token
   with a random value, and the service must answer with an HMAC over that value, this site's
   address and its time. A different server at that address, or a stack with another secret,
   fails. The secret itself is never sent.
4. The LiveKit server answers.
5. The LiveKit server accepts the API key and secret (it lists its rooms for a signed admin token).

**Check from this browser** then opens a WebSocket to the companion service from your own
browser, which checks DNS, TLS and the reverse proxy as students will meet them.

The same server-side checks, with shorter timeouts, give teachers the **Live room check** on the
activity settings page and the room's page: "Live rooms will work", or "Live rooms will not work,
because …" with what to do. Its result is kept for a minute, so a busy page does not contact the
companion on every load. These requests go only to the addresses in the site settings. They bypass
Moodle's list of blocked hosts, because the companion often runs on the same host or network, and
they never follow redirects.

**Refused connections.** A companion of the vrroom-companion stack 0.2.2 or later also says how
many connections it turned away in the last hour and why ("Refused in the last hour: 12 (wrong
secret 10, site not allowed 2)"). The test page shows that with what to do for each reason; the
teachers' check warns when a reason points to a setting (wrong secret, site or page address not
allowed, clocks). The counts are the companion's, so they include other sites that use it. An
older companion does not report them, and the test page says so.

**Voice for students.** When a student joins a live room with voice, their browser checks once per
login that it can reach the LiveKit server, as **Check from this browser** does: Moodle hands it a
token for a throwaway room of one (no microphone, nothing received). If the check fails, the room
says that voice will not reach them there. Moodle gives a person at most 3 such tokens an hour.

**Person menu.** In a live room, clicking a person opens VR room's person menu. In companion rooms
Moodle answers each browser's questions about the others (may they moderate, did you block them,
can you message them) through `vrroomruntime_companion_peers`; the companion service gets no Moodle
ids. It is told who may moderate and who may present, but not who blocked whom or who can message whom. A teacher's mute is enforced by the voice server when the companion has its
LiveKit admin settings (the test page says which); a muted person who connects to voice again is stopped within about a
second (within ten with a stack of 0.2.4 or older); one-to-one and group talks are enforced by the voice
server's subscription permissions.

**Presence.** Every join token asks the companion for presence receipts (claim `receipts: true`). A companion whose
room service knows them lists `present1` in that browser's own welcome (not in its health answer or the connection
test) and gives each student's browser a presence receipt every 30 s, signed with the shared secret. The browser passes it to `vrroomruntime_companion_present`, which records
in the student's attempt (mod_vrroom's presence record) that they were in that live room at that time. Moodle takes a
receipt only when it is signed with this site's secret, meant for Moodle, at most 120 s long and current; names the
caller's own peer id in this activity and a room of it the caller may join now (the join service's checks: their
group's room); and comes with the caller's own attempt in progress there. Each receipt is taken once. Presence never
rests on the browser's say-so. An older companion sends no receipts and an older mod_vrroom records none.

## How it works

- A teacher chooses the run mode **Companion service** for an activity and turns on **Live mode**
  with up to 50 participants.
- When a student presses *Join the live room*, the browser asks Moodle
  (`vrroomruntime_companion_join`) for a room token. Moodle makes the same checks as the built-in
  live mode (an own attempt in progress, or a teacher preview with `mod/vrroom:manage`; group
  membership in group mode) and signs a token valid for five minutes. The browser renews it every
  four minutes through Moodle, which repeats every check, so someone who loses access (attempt
  finished, removed from the group, live mode turned off) leaves the room within five minutes.
  The voice channel follows the room when the stack is newer than 0.2.4 and has its LiveKit admin
  settings (the test page says which); with an older stack someone who joined can stay in the voice
  channel, unseen, after leaving the room or losing access.
- The token holds a peer id for the person and a room id, both HMACs over a random value kept in this
  site's configuration, and the person's full name, which the others see. The companion service and
  LiveKit get no user, activity or group ids of Moodle.
- With voice, Moodle also signs a LiveKit token that allows publishing the microphone only.

## Privacy

Moodle stores nothing new: this plugin has no tables. While someone is in a companion live room:

- the **companion service** receives their peer id, full name, IP address, role (taking part or previewing,
  whether they may present or moderate), position and view state, keeps them in memory only while they are
  in the room, and passes name, role, position and state to the others;
- the **LiveKit server** receives their peer id, full name, IP address and, while the microphone
  is on, their voice, which it relays without recording;
- the **other participants** receive their name, position and voice, but not their IP address.

The privacy metadata declares these three external locations. The site's reverse proxy logs IP
addresses as it does for any page.

## Licence

GNU GPL v3 or later. See [LICENSE](LICENSE).

The LiveKit token format follows LiveKit's `livekit-server-sdk` (Apache-2.0, © 2024 LiveKit,
Inc.); no LiveKit code is included in the PHP part. The browser part bundles `livekit-client`
(Apache-2.0) and its dependencies, declared in `thirdpartylibs.xml`.

© 2026 Adam Jenkins
