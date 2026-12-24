# Erik: Ski Patrol

A downhill skiing game on a make-believe handheld, the GameBud Color. Four
hills, each ending in a rescue. The total time goes on a public leaderboard.

**File:** [`skipatrol.html`](../../skipatrol.html)
**Tables:** `sk_scores`
**Auth:** none

It was made as a gift, so it is unlisted and `noindex`: open to anyone with the
link, but not on the home grid. The people in it are real, by first name only.

## The clock

- `step()` runs at a fixed 60 per second whatever the screen's refresh rate,
  and the time is a count of steps, so a faster phone gains nothing.
- It counts only while skiing or in a rescue. Dialogue, the "ready" card and
  the pause menu are free.
- Hills and rescues come from fixed seeds (`RUNS[n].seed`), so every time on
  the board is for the same course. **Changing a seed, a hill's length or a
  speed makes old times unfair**: empty `sk_scores` if you do.

## The hill

Clean skiing keeps building speed up to the hill's cap. Tucking (down) and
pistachio cake raise the cap. A crash drops Erik almost to a stop.
`buildRun` wanders a clear lane down each hill and never puts an obstacle in
it, so there is always a way through. Cameos are placed by hand in the
same function, and random obstacles are kept away from them.

## Changing the words or looks

Dialogue is all in `STORY`, at most four lines of 18 characters each. Small
figures are colours in `CAST`, portraits are in `LOOK`, and the closing credits
are in `ROLES`. All art is drawn in code; there are no image files.

SELECT switches to a green four-shade style screen.

## A domain of its own

The page calls `https://davenn.com/api.php` when it is not served from
davenn.com, so the file works on another domain and shares the same board.

## Endpoints

`sk_board` `sk_save` — full detail in [`../api.md`](../api.md). A name keeps
only its best time, and names are not protected: anyone can post as anyone.
