# Cribbage

Two things on one page, switched by the Score | Play tabs in the top nav:

- **Score**: a scoreboard for a real game. Two players, buttons for the common
  point values, and an undo that actually works.
- **Play**: a game to 121 against the computer, dealt, pegged and counted
  for you.

Both use the same peg board around the edge of the screen. The open tab is
remembered in `localStorage['cribbage_tab']`. The tabs sit in the middle of
the nav at every size. Below 440px wide the logo shortens to "davenn" and the
install button to its icon, so they fit down to 320px.

**File:** [`cribbage.html`](../../cribbage.html)
**Tables:** none
**Auth:** none — entirely client-side

## Score tab

### Scoring

Buttons for 1 through 8 cover almost every hand; `Add` handles the rest.
Points accumulate as a pending amount (`updatePending`) before being committed
to the active player, so a miscount is corrected before it lands rather than
after.

`setActive` picks whose score the points go to.

### Undo

The reason the app is pleasant to use. `snapshot` captures state and
`pushHistory` stacks it on every scoring action, so `undo` steps back through
real previous states rather than trying to subtract points.

This matters because the common cribbage error is not "wrong number" but
"right number, wrong player", and subtraction cannot fix that.

### Persistence

`loadState` and `saveState` keep the game in `localStorage`, so closing the
tab mid-game does not lose it. `newGame` clears it, and a win triggers
`openWinModal` at 121.

Players are just 1 and 2, shown in each card's top-left corner in their peg
colour; there are no names to set. Tapping a card makes that player active,
which its border and its peg's halo show.

## Peg board

`board` draws two peg lanes around the edge of the viewport as an SVG behind
the page: the outer lane is player 1 and the inner lane is player 2. They run
clockwise from the bottom centre. Holes come in groups of five, ticks mark 61
and 91 (the skunk lines), and the finish hole (121) sits just short of the
start. Both lanes are laid off one centre line, so their holes pair up across
the band. The board serves both tabs: `board.show(scores, active)` moves each
peg to the score it is given (the scoreboard's or the game's): a
move of up to 30 holes hops one hole at a time, while anything longer (an undo
or a new game) slides there. With reduced motion turned on, pegs jump straight
to their hole. The active player's peg gets a halo. The board rebuilds on
resize, and `.container` has extra padding so content clears the band.

## Play tab

You have the red pegs (outer lane) and the computer the blue (inner lane);
in the code you are player 0 and the computer 1. The first dealer is random,
and the deal alternates after that.

### The engine

Everything about the rules lives in one block of plain functions between
`ENGINE:START` and `ENGINE:END`, with no DOM, so it can be tested on its own.
A card is a number 0–51 (rank `c % 13 + 1`, suit `floor(c / 13)`).

- `scoreHand(hand, starter, isCrib)` counts a hand: fifteens, pairs, runs
  (with doubles and triples), flush (in the crib, only a five-card flush
  counts) and nobs. It returns labelled items for the count panel.
- `pegScore(seq)` scores the card just played: 15, 31, pairs and runs, even
  played out of order.
- Pegging turns are a small state machine. `pegNeeds` says what must happen
  next (play, say go, pass silently, score the go and reset the count, or end),
  and `pegPlay`, `pegGo`, `pegResetAward` / `pegClear` and `pegEndAward` do it.
  After a go or 31, the player who did not play last starts the next count.

`node tools/test-cribbage.mjs` reads that block out of `cribbage.html` and
tests it: known hands (including the 29 hand), pegging points, go and 31
handling, 2,000 random play-outs, and the computer beating random play. Run
it after touching the engine.

### The computer

- **Discarding** (`cpuDiscard`): tries all 15 ways to keep four of its six,
  averages each over all 46 possible starters, and adds or subtracts a rough
  value of the two cards it would put in the crib (`cribGuess`), depending on
  whose crib it is.
- **Pegging** (`cpuPeg`): takes the points available now, minus the average
  the reply could score, over the cards it has not seen, weighted by how many
  you still hold. So it avoids leading a five or leaving the count at 21. Ties
  go to the higher card, keeping low ones for a go.

### Running a hand

`play` holds the whole game and is saved to `localStorage['cribbage_play']`
after every step (`commit`). The phases are `idle`, `discard`, `peg`,
`pegged`, `count` and `over`. The computer discards at the deal. You pick two
cards, then the starter is cut (a jack is two for the dealer, "his heels").
`drive` runs pegging one step at a time, pausing between the computer's
moves, until it needs a tap from you or the cards run out. It works only from
the saved state, so a game reopened mid-hand carries on. `countStep` counts
the pone's hand, then the dealer's, then the crib, scoring each as it is shown
so a win can come mid-count, as it should. Wins and losses are kept in
`localStorage['cribbage_record']`.

### Layout

The play tab is exactly one screen tall (`.container.is-play`). In portrait it
is one column: scores, the computer's cards, the table (crib, cut and the
pegging pile with its count), the message line, your hand and the action
button. The table takes the spare height, which keeps your hand near your
thumb. In landscape the table is on the left and your hand on the right. Card
sizes are CSS variables (`--hw`, `--bw`, `--tw`) capped by the screen height,
so short screens shrink the cards rather than scroll. While hands are counted,
both hand rows hide and the count panel takes their place.

The two score chips put the name on a small line above the number, so the
number gets the chip's whole width. It is sized by the screen height (`svh`)
and the chip's width (`cqi`), dropping a step for both chips once either
score reaches 100 (`data-digits` on the strip), so three digits always fit.

## Layout (Score tab)

In portrait the cards sit side by side above the keypad, and each score is
sized to its card (`cqi` units). Once either score reaches 100, both drop a
step so three digits fit.

On a phone held sideways (landscape, at most 600px tall) the cards stack on the
left and the keypad sits to their right. The container is then exactly one
screen tall (`100dvh`), and every part takes a share of that height: each
card's score is sized from the card's own height (`cqh`), and the keys split
the keypad's height. So nothing can push the page into a scroll, however short
the browser leaves the screen. `manifest-cribbage.json` sets
`"orientation": "any"`, since an installed copy locked to portrait would never
see this layout. The page links the manifest with a version (`?v=3`): the host
sends no cache headers, so without a new URL a browser can keep using an old
copy. Bump the number whenever the manifest changes.

## Full screen

The button beside the tabs (`toggleFullscreen`) puts an `fs` class on
`<html>`. That hides the site nav and sets `--nav-h` to 0, so the board and
the page move up into its space, and `board.rebuild` redraws the board for
the new size. With the nav gone, `setFsMode` moves the tabs (and the button,
to leave full screen) into the top of the page, and back into the nav after. Where the browser has the Fullscreen API it also asks
for real full screen, which hides the browser's own bars. iPhone Safari has no
such API, so there it only hides the nav. Leaving real full screen with the
system's own gesture (Esc, back) leaves the mode too.

## Front-end notes

- Theme under `localStorage['cribbage_theme']`.
- Card faces are drawn in CSS with suit characters (forced to text style with
  `U+FE0E` so they never turn into emoji), so there are no images to load.
- Has an install button (`triggerInstall`).
- No network calls at all — this app works offline permanently, not just when
  the service worker has cached it.
