# Sign Buddy

Look up an everyday ASL sign, or learn a few at a time. For adults learning to
sign with a child who may not speak. A utility, not a game: no streaks, points
or reminders, on purpose.

**Files:** [`signbuddy.html`](../../signbuddy.html), [`signbuddy/`](../../signbuddy/)
**Tables:** none
**Auth:** none. Learning history, pack order and home-made packs stay in
`localStorage['signbuddy-v1']`

## Parts

The page holds four scripts:

1. The signs, packs and sentence lessons, and `CLIPS`, which maps each clip to
   its ASL Signbank entry. Add a sign here and its clip in `signbuddy/clips/`
2. The player, for clips and sentences. Sketches a sign with no clip (`feet`)
3. The camera coach, for *eat*, *drink* and *all done*. Every threshold is in
   `T`. Tested on simulated hands only, so expect to tune it
4. The app itself

`signbuddy/vendor/` is MediaPipe, about 21 MB, fetched only when the coach is
turned on.

## The clips' license

They are CC BY-NC-SA 4.0. Keep the Credits section and each sign's link to its
entry, never charge or run ads, and share the lessons under the same license.
Signbank says not to use drafts: clips not filmed on the teal background.

## Camera

Frames are read on the device and never stored or sent.

## Still to do

A Deaf ASL teacher has not reviewed the lessons, instructions or clip choices.
