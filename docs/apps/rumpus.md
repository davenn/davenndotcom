# Rumpus

A two-player fighting game for the living room. The fight is on the TV, and
each phone is a controller. The fighters are Gus (the dog), Mandi, Davenn and
Cory. Best of three rounds, sixty seconds each.

**File:** [`rumpus.html`](../../rumpus.html)
**Tables:** none of its own; it borrows Bonk Arena's rooms (`bk_*`)
**Auth:** the per-phone `X-BK-Token`, as in [Bonk Arena](bonk.md)

It is on the home grid but `noindex`, because its fighters are real people, by
first name only. The game, its moves, art and tunes are original and must stay
that way: nothing from any existing fighting game.

## One page, two lives

- **`rumpus.html?tv` is the big screen.** It runs the whole game
  (`stepGame`, 60 fixed steps a second), opens a room and shows its code and
  QR code. It can be cast, or just opened on a computer plugged into a TV.
- **`rumpus.html` is a phone**: fighter picker, then controller. It never sees
  the fight. It sends the controls held, a running count of presses of each
  button, the fighter and look, and the match it is ready for (`myMsg`). Counts
  repeat in every message, so a lost packet never loses a press.
- The TV answers with `view()`: health, meters, the waiting line and a count
  of hits taken, which is what makes a phone buzz.

## Connecting

The TV is pid 0, the host, of an ordinary Bonk Arena room, so there is no PHP
of its own. Offers and snapshots carry `g: 'rumpus'`, so a phone that types a
code for the wrong game is told so. The direct link is WebRTC with no STUN or
TURN server. Until it opens, or if it cannot, controls go through `bk_relay`
about four times a second: fine for picking, too slow for fighting, and the
controller says "Slow link".

A phone quiet for four seconds steps aside and the computer finishes its fight;
it takes over again as soon as it is heard. If the TV page closes, the room is
deleted and the phones go back to the first screen.

**Casting** uses Sheepshead's Cast app, the only one registered.
`sheepshead-cast.html` shows `rumpus.html?tv` in a frame when a message says
`{ rumpus }`, and passes the room code back as `{ rumpusBack }`, so the casting
phone joins by itself. Only Chrome can start a cast; iPhones join by the code.

## Who plays

The first two phones in `order` fight; the rest wait. After a match the loser
goes to the back if anyone is waiting. One phone alone fights the computer
(`think`). On a computer the keyboard can play too: arrows or WASD, J punch,
K kick, L special, I super, Shift block, Enter for ready.

## The fight

- `MV` holds the shared moves, `SP` each fighter's three specials (alone, with
  toward, with down) and `SU` the supers, which need a full yellow bar.
- A punch that lands can run into a kick, and either into a special. Each hit
  in a combo does less.
- Block stops everything in front, but wears down a guard that leaves the
  blocker dizzy when it breaks. Specials do a little damage through a block.
- Poses are lists of numbers in `HP` (people) and `DP` (Gus); `ease` slides
  the drawn pose toward the wanted one. There are no image files.

## The look

A 1990s arcade cabinet, in original art: laid out as 384 by 216, drawn at twice
that, and enlarged with hard edges under a scanline overlay (`#crt`).

- Fighters are small sculptures, not drawings. `buildHuman` and `buildGus` press
  rounded solids (`tube`, `orb`) into a depth map where neighbours melt
  together, `stain` paints eyes and seams on, and `develop` lights the result:
  a key light, cast shadows, soft creases and a rim of the stage's own light.
  There are no image files. Builds and clothes are in `KIT`.
- `putFighter` keeps each figure and remakes it 20 times a second, or at once
  when the pose changes, because lighting one costs a few milliseconds.
- `STAGES` are drawn in code once, reduced to fewer colours with an ordered
  dither (`dither`), and kept: a slow `far` layer and a `near` one. Fire, rain
  and lightning are drawn live. The stage is 600 wide and the camera scrolls.
- If the TV draws under 42 frames a second, `rough` halves the figures' detail
  and remakes them half as often. The game speed does not change.

## Changing the words or looks

Names, move names and winning lines are in `CH`. A person's look is six digits,
one per row of `LOOK`; the starting ones are in `DEF`. Each phone can change
the looks from the picker, and keeps its own choice in `localStorage`.
