# Cribbage

A cribbage scoreboard. Two players, buttons for the common point values, and
an undo that actually works.

**File:** [`cribbage.html`](../../cribbage.html)
**Tables:** none
**Auth:** none — entirely client-side

## Scoring

Buttons for 1 through 8 cover almost every hand; `Add` handles the rest.
Points accumulate as a pending amount (`updatePending`) before being committed
to the active player, so a miscount is corrected before it lands rather than
after.

`setActive` picks whose score the points go to.

## Undo

The reason the app is pleasant to use. `snapshot` captures state and
`pushHistory` stacks it on every scoring action, so `undo` steps back through
real previous states rather than trying to subtract points.

This matters because the common cribbage error is not "wrong number" but
"right number, wrong player", and subtraction cannot fix that.

## Peg board

`board` draws two peg lanes around the edge of the viewport as an SVG behind
the page: the outer lane is player 1 and the inner lane is player 2. They run
clockwise from the bottom centre. Holes come in groups of five, ticks mark 61
and 91 (the skunk lines), and the finish hole (121) sits just short of the
start. Both lanes are laid off one centre line, so their holes pair up across
the band. `render` calls `board.update`, which moves each peg to its score: a
move of up to 30 holes hops one hole at a time, while anything longer (an undo
or a new game) slides there. With reduced motion turned on, pegs jump straight
to their hole. The active player's peg gets a halo. The board rebuilds on
resize, and `.container` has extra padding so content clears the band.

## Persistence

`loadState` and `saveState` keep the game in `localStorage`, so closing the
tab mid-game does not lose it. `newGame` clears it, and a win triggers
`openWinModal` at 121.

Players are just 1 and 2, shown in each card's top-left corner in their peg
colour; there are no names to set. Tapping a card makes that player active,
which its border and its peg's halo show.

## Layout

In portrait the cards sit side by side above the keypad, and each score is
sized to its card (`cqi` units). Once either score reaches 100, both drop a
step so three digits fit. On a phone held sideways (landscape, at most 600px
tall) the cards stack on the left and the keypad sits to their right. There
the scores size to the screen height, and the keys stretch to match the cards,
so the game fits without scrolling. `manifest-cribbage.json` sets
`"orientation": "any"` for this reason: an installed copy locked to portrait
never rotates, so it would never see the landscape layout.

## Front-end notes

- Theme under `localStorage['cribbage_theme']`.
- Has an install button (`triggerInstall`).
- No network calls at all — this app works offline permanently, not just when
  the service worker has cached it.
