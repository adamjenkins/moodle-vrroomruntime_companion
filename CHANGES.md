# Changes

## 0.2.7 (2026-12-26) — BETA

**Update the vrroom-companion stack too.** Its version 0.2.5 is a security update; most of the fixes are there, not in this
plugin.

**What to do**

1. Update this plugin and the stack in either order: old and new versions work together, voice included. Take the stack first
   if you cannot do both at once. This plugin still needs the stack 0.2.2 or later.
2. Follow "What to do on a running installation" in the stack's CHANGES.md. **With compose you must set
   `LIVEKIT_TAG=v1.14.1` in the stack's `.env` yourself**, or the old voice server goes on running.
3. Open *Test the companion connection* and run the test. After a restart of the stack the voice server can be reported as
   not working for up to two minutes.
4. If Moodle sites with different administrators share your stack, give each a stack of its own with new secrets.

No setting changes in Moodle.

**What changes**

- **The live room check warns teachers only about this site's own set-up.** Connections the companion refused no longer make
  a warning. Administrators still see how many there were, and the connection test page says what to do about them.
- **Too many connection tests in a minute** has a message of its own, and is no longer reported as a companion that does not work.
- **Texts.** The README says which sites may share a stack.

## 0.2.6 (2026-12-24) — BETA

Needs Moodle 5.3, VR room 0.2.6 (2026120502) or later with its vrroomruntime_builtin 2026120500, and the
vrroom-companion stack 0.2.2 or later. Presence and house rules' let-throughs need VR room 0.2.8 and the stack 0.2.3.
Building molecules together in VR Makerspace over the companion needs the stack 0.2.4.

Known gap: voice between people is untested. With a real LiveKit server only the connection test was run, on an early
version; since then voice was tried without real audio. Not tried in a headset or in Firefox.

- **Connection test page.** The page is now rendered from a template, and is shorter: titles, results and buttons,
  without the introduction. The checks and their results are the same.
- **People's details only in a live room.** The web service that gives a room's browsers the others' looks and person
  menu now answers only while the activity has companion live rooms, as joining does.
- **A presence receipt is taken once**, however its signature is written.
- **Texts.** The README says which version of the vrroom-companion stack each feature needs, and what the stack receives:
  no Moodle ids, but the name shown in the room, the role and the IP address.
