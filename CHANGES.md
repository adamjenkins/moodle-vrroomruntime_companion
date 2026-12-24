# Changes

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
