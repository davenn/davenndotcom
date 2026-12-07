# Crumple

Flick a crumpled paper ball into a wastebasket. Three distances, a new wind on
every throw, and a streak that resets on a miss.

**File:** [`crumple.html`](../../crumple.html)
**Tables:** none
**Auth:** none — entirely client-side

## How it works

The scene is a small 3D world in metres (`x` sideways, `y` up, `z` away from
the thrower), drawn on one canvas with a plain pinhole projection in `proj()`.
There is no camera pitch, so the horizon is a fixed line and nothing needs a
matrix.

1. **The flick.** `pointerdown` anywhere on the stage starts a drag. On release
   the throw is measured from the *lowest* point of the drag to the release
   point, so a downward wind-up does not cost power. Under 24px is ignored.
2. **`throwBall(power, angle)`.** The launch elevation is fixed (`LAUNCH`,
   about 49°). Swipe length as a fraction of the stage height sets the speed
   (`V_MIN + V_SPAN × power`); swipe angle off vertical sets the heading,
   damped by `AIM_GAIN` so small wobbles stay small.
3. **`step(dt)`** runs at 240 Hz: gravity, a sideways wind push
   (`WIND_ACC` per mph), then collisions — the rim as a thin ring (nearest
   point on the circle), the tapered wall from inside and out, and the floor.
4. **`resolve(made)`.** A make is the ball's centre dropping inside the wall
   below the rim. No rim or wall contact on the way in is a "Swish". A miss is
   called Short / Long / Wide / Rimmed out from where it first landed, and a
   faint × is left there until the next throw lands, so the player can adjust.

## Tuning

The constants at the top of the script are the whole difficulty curve. As
tuned, a 708px-tall phone stage allows roughly:

| Distance | Max wind | Power window | Aim window |
|---|---|---|---|
| 3m | 3 mph | ~39px of swipe | ±8° |
| 5m | 5 mph | ~27px | ±4.6° |
| 8m | 7 mph | ~23px | ±2.7° |

Full wind is always beatable at each distance. If you change `RIM_R`,
`V_SPAN`, `AIM_GAIN` or `WIND_ACC`, re-check that by sweeping `throwBall()`
from the console with `step(1/240)` in a loop — the functions are globals for
that reason.

## Storage

`localStorage` only: `crumple_theme`, `crumple_spot` (last distance) and
`crumple_best` (best streak per distance, a three-number array). Nothing is
sent anywhere except the page-view beacon every page carries.
