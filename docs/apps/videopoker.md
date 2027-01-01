# Video Poker

A bartop video poker machine with nine games. Play money only. On the home
grid, but `noindex`.

**File:** [`videopoker.html`](../../videopoker.html)
**Tables:** none
**Auth:** none, entirely client-side

## What it copies, and what it does not

The flow follows the multi-game machines found in bars: a menu of games, coin
sizes, bills in, a ticket out, SEE PAYS and SPEED. The cards, sounds and layout
are drawn or synthesised in the page. No manufacturer's name, logo, art or
audio is used; keep it that way. The look follows a photo the owner gave of a
casino machine: a lit sign, a black-framed blue screen with its own row of
touch keys (lit yellow when they work, blank grey when they do not), and a
bronze cabinet with square HOLD buttons. The nine games are our own pick, not a
documented factory menu. There is no light theme, because it is a machine's
screen.

## How it works

1. **The shuffle.** `shuffled()` is a Fisher-Yates shuffle fed by
   `crypto.getRandomValues`, with rejection so no card is favoured. The first
   five cards are the deal and the next five are the replacements, by position.
   Nothing looks at the bet, the balance or past hands.
2. **The rules.** `evaluate(game, hand)` returns the pay-table key a hand
   earns. The block between `RULES-START` and `RULES-END` has no DOM in it, so
   `tools/videopoker-check.mjs` can run the page's own code over every possible
   hand and every hold. It fails if a game's exact return is not the `ret` the
   page shows. Run it after touching either; nothing in CI does.
3. **Money.** `S.bal` is in cents, so changing the coin size never rounds. A
   result is settled and saved before it is animated, and a hand waiting for a
   draw is saved in `S.live`, so a reload can neither undo a loss nor redeal.
4. **Controls.** Every button carries `data-act`, and `DO` maps that to what it
   does, because the same action is on the screen and on the cabinet, as on a
   real machine. A phone on its side hides the cabinet, so the game menu then
   shows its own INSERT BILL, CASH OUT and SOUND.
5. **Phases.** `bet`, `busy`, `hold`, `count`. The game, coin and bet can only
   change in `bet`. DEAL during `count` ends the count-up early.

## Pay tables

| Game | Return with perfect play |
|---|---|
| Jacks or Better 9/6 | 99.54% |
| Bonus Poker 8/5 | 99.17% |
| Bonus Poker Deluxe 9/6 | 99.64% |
| Double Bonus 9/7/5 | 99.11% |
| Double Double Bonus 9/6 | 98.98% |
| Triple Double Bonus 9/7 | 99.58% |
| Deuces Wild ("not so ugly") | 99.73% |
| Deuces Wild Bonus 9/4/4 | 99.45% |
| Joker Poker, kings or better | 100.65% |

All at five coins. With fewer, the royal pays 250 a coin instead of 800.

## The dedication

`TRIBUTE`, at the top of the script, is a line shown on the game menu and on a
royal flush. It is empty until the owner chooses the words, and the repo is public.

## Storage

`localStorage` only, under `videopoker_state`. Nothing is sent anywhere except
the page-view beacon every page carries.
