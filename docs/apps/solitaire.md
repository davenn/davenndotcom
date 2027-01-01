# Solitaire

Three-card Klondike against the clock, made for playing offline.

**File:** [`solitaire.html`](../../solitaire.html)
**Tables:** `so_scores`
**Auth:** none

- **Score** is whole seconds plus moves; lowest wins. Turning cards over and
  recycling the deck each count as a move. The deck can be gone through any
  number of times.
- **One undo.** Only the last move can be taken back, never two in a row, and
  the move taken back still counts.
- **The clock** starts with the first move and stops whenever the cards are
  hidden: paused, menu open, or the app in the background.
- **Finish it** appears once every card is face up and the deck is empty. It
  stops the clock; each card it puts up is still a move.
- Deals are random, so some cannot be won. `stuck()` says so only when no card
  in the deck or on the table has anywhere to go.
- **Offline**, a posted score waits in `solitaire_queue` and is sent on the next
  load with a connection. The server keeps one best game per name, so a score
  sent twice does no harm.

`localStorage`: `solitaire_game`, `_stats`, `_name`, `_queue`, `_theme`.
