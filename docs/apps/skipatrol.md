# Erik: Ski Patrol

A downhill skiing game on a make-believe handheld, the GameBud Color. Four
hills, each ending in a rescue. The total time goes on a public leaderboard.

**File:** [`merrychristmaserik.html`](../../merrychristmaserik.html) (`skipatrol.html` redirects to it)
**Tables:** `sk_scores`
**Auth:** none

It was made as a gift, so it is `noindex`: on the home grid and open to anyone,
but kept out of search results. The people in it are real, by first name only.

## The clock

- `step()` runs at a fixed 60 per second whatever the screen's refresh rate,
  and the time is a count of steps, so a faster phone gains nothing.
- It counts only while skiing or in a rescue. Dialogue, the "ready" card and
  the pause menu are free.
- Hills and rescues come from fixed seeds (`RUNS[n].seed`), so every time on
  the board is for the same course, apart from Gus (below). **Changing a seed, a hill's length or a
  speed makes old times unfair**: empty `sk_scores` if you do.

## The hill

Clean skiing keeps building speed up to the hill's cap. Tucking (down) and
pistachio cake raise the cap. A crash drops Erik almost to a stop.
`buildRun` wanders a clear lane down each hill and never puts an obstacle in
it, so there is always a way through. Cameos are placed by hand in the
same function, and random obstacles are kept away from them.

## Gus

A giant puppy charges across once on each hill and twice on the last
(`gusStep`). He is the **only random thing** on the course: the moment, side and
path differ every run, on purpose. Red paw prints show his path for a second
first, and the edge farther from where he crosses is always safe. He flattens
scenery on his way through, so he can also clear a path.

## Muffin

A purple fish escaping a tipped-over tank on the first hill (`TANK` and `FISH` in
`buildRun`). It starts flopping across when Erik gets near, the same way every
run, and can be hopped over.

## The end of a run

Signing the leaderboard comes first, then the board, then the credits. A name
left from the last run is kept, and the first key typed replaces it. After two
failed saves the credits run anyway and offer another try.

SHARE SCORE, on the board and the credits, shares plain text in the style of a
Wordle grid: a row per hill in six parts (`G.log`), snow for clean, a crash or
Gus where they happened, then that hill's rescue. Phones get their share sheet,
computers copy to the clipboard. Nothing is sent to the server.

## Changing the words or looks

Dialogue is all in `STORY`, at most four lines of 18 characters each. Small
figures are colours in `CAST`, portraits are in `LOOK`, and the closing credits
are in `ROLES`. All art is drawn in code; there are no image files.

SELECT switches to a green four-shade style screen.

## Installing

The small arrow left of the cast icon appears only when the game is not
installed: Chrome and Edge open their own install prompt, and iPhones, which
have none, get the Add to Home Screen steps on the Gamebud's screen. An iPhone
cannot tell a Safari tab that the game is already on the home screen.

## On the TV

The cast button on the shell uses Google's Cast SDK and **Sheepshead's
registered Cast app** (`CAST_APP`, see [Sheepshead](sheepshead.md)), so the TV
opens `sheepshead-cast.html`, which shows `merrychristmaserik.html?tv` in a frame when
messages carry `{ ski }`. No video is sent. The phone sends the buttons held at
each step, and the TV plays its own copy of the game a moment behind. A full
copy of the game's state (`snap`) goes along at every scene change and a light
one every five seconds, so any difference corrects itself.

Cast messages carry the first moments and a WebRTC handshake. Once that
connects, the buttons go **straight from phone to TV over the Wi-Fi** and Cast
is only the fallback (`goDirect`, `newRoad`). No STUN server, as in Buddy Brawl.
The words by the cast button show the TV's frame rate, and "DIRECT" when the
direct link is in use.

- Everything in `snap()` must stay plain data: no functions in `R`, `Q` or
  `talk`, and randomness through `rnd()`, whose state travels with it.
- Code that changes the game outside `step()` must set `dirty = true`.
- The phone is silent while casting; the sound comes from the TV.
- The Cast script loads when the game is switched on, not on the cast tap:
  Chrome opens its list of TVs only straight from a tap.
- Only Chrome can cast from a page. On an iPhone the button says to use Screen
  Mirroring, and the game's wide layout fills most of the TV.
- Casting works only from davenn.com, or a domain where both pages are served.

## A domain of its own

The page calls `https://davenn.com/api.php` when it is not served from
davenn.com, so the file works on another domain and shares the same board.

## Endpoints

`sk_board` `sk_save` — full detail in [`../api.md`](../api.md). A name keeps
only its best time, and names are not protected: anyone can post as anyone.
