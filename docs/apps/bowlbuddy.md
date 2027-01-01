# Bowl Buddy

Eight-bit football in the style of the old console games: Notre Dame against
Iowa, for the Cotton Bowl of January 1, 2027. Against the computer, or between
two phones on one Wi-Fi network.

**File:** [`bowlbuddy.html`](../../bowlbuddy.html)
**Tables:** `bw_games` (two phones only)
**Auth:** `X-BW-Token`, a random per-phone token; no accounts

It is on the home grid but `noindex`, since its players have real people's
surnames. There are no school logos, only colors, and no jersey numbers.

## The engine

The block between `ENGINE:START` and `ENGINE:END` is the whole game with no page
code in it. `step(G, inputs)` moves it on one sixtieth of a second, with an
input for each team or `null` for the computer. `view(G)` is everything needed
to draw one picture. The page draws only from that, so the phone running the
game and the phone watching it share all their drawing code.

- **Plays.** Eight, four runs and four passes, in `PLAYS`. The defense guesses
  one. An exact guess (`G.exact`) collapses the blocking and tightens the
  coverage; guessing run against a pass, or the reverse, leaves the linebackers
  late.
- **Tackles.** Contact starts a tug of war (`G.gr`). Tapping A breaks loose, or
  brings him down. A dive ends it at once, or misses and leaves the defender on
  the ground.
- **Your man.** With no direction held, a defender under your control plays on
  his own after a moment.
- **Sides.** Teams change direction every quarter, so positions are kept as
  real field positions and `dir(G, team)` says which way a team is going.
- **Overtime.** College rules from the 25, without the later-round changes.

After changing anything in it, run `node tools/test-bowlbuddy.mjs`. It plays
whole games, computer against computer, fails on anything impossible, and
prints averages for each play so the balance can be compared.

## Two phones

The phone that starts the game is the host and runs it. `bw_new` gives a
four-digit code (shared with the other games, see `siteCode()`), and
`davenn.com/join` or the QR code sends the other phone to the right page.

`bw_sync` passes one WebRTC offer and one answer between them, then the game
runs over a data channel with no server. The host sends about 30 views a second;
the other phone draws one behind and glides between them. It sends back what it
is holding and running counts of presses, so a lost message never loses one.

With no direct link, `bw_sync` carries the same messages through the server.
That works but lags, and the page says so. "Faster link" asks for the
microphone, because browsers only reveal a phone's real Wi-Fi address to a page
that has it. No STUN or TURN servers, as in Buddy Brawl.

Each phone picks its play on its own screen, and a view says only that a side
has chosen, never what. The second phone can reload and carry on; if the host
reloads, the game is over, since it lived there.
