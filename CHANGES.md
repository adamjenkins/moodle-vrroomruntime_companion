# Changes

## Unreleased

Works with the vrroom-companion stack 0.2.2 or later, as before. Update the stack too: its next release has the security fixes
for voice rooms, LiveKit and the relay itself.

- **Strangers can no longer make teachers' pages say that live rooms will not work.** Connections the companion refused
  in the last hour no longer cause a warning, since anybody can cause them; administrators still see the count, and what
  to do about it on the connection test page. A companion that has had too many tests in a minute is not reported as broken.
- **Texts.** The README says how the voice channel follows the room with which version of the stack, and that only sites with
  the same administrators may share a stack.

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
