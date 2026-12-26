# Work Approver

A joke app made for the owner's brother-in-law, who wanted an app that would
say his work was good. Take a photo of anything; it is always approved.

**File:** [`workapprover.html`](../../workapprover.html)
**Tables:** none
**Auth:** none — entirely client-side

## How it works

1. The camera opens on load. If it is blocked or missing, the shutter button
   opens a file input instead, so the app still works.
2. `inspect()` runs six random lines from `STEPS` over about six seconds. The
   labelled boxes come from `hotspots()`, which finds the busiest parts of the
   photo. That is the only thing that reads the picture, and it cannot affect
   the result: there is no failing path, on purpose.
3. The verdict is a green check, a thumbs up and a random line from `VERDICTS`.
   Share sends the photo with an approval strip under it, or downloads it where
   the browser cannot share files.

`draw()` deals from shuffled decks, so no line repeats until all have been
used. To add jokes, add to `STEPS`, `LABELS` or `VERDICTS`.

## Storage

`localStorage` only: `workapprover_theme`. The photo never leaves the phone
unless the user shares it.
