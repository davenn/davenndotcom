# Cribbage

Three things on one page, switched by three icon tabs in the top nav (each
with a `title` and `aria-label`, since there is no text):

- **Score** (tally marks): a scoreboard for a real game. Two players, buttons
  for the common point values, and an undo that actually works.
- **Computer** (a screen): a game to 121 against the computer or against
  two of them, dealt, pegged and counted for you.
- **Multiplayer** (two people): an online game against a friend, or two
  friends (see [Online](#online)).

The last two share one play view. `tab` is `score` or `play`
(`localStorage['cribbage_tab']`) and `mode` is `cpu` or `online`
(`localStorage['cribbage_mode']`); `setTab('cpu' | 'online')` sets both.
Each game is kept while you look at the other, so you can switch back and
forth: the computer's game pauses, and the online one stops polling.

All three use the same peg board around the edge of the screen. The tabs sit
on the right of the nav, just before the theme toggle, at every size. Below 440px wide the install button shortens to
its icon. Whether the logo reads "davenndotcom" or just "davenn" is
measured, not set at a width: `fitLogo()` shows the full name, and drops
"dotcom" only if that leaves less than 16px before the tabs. It runs on load,
once fonts are ready, on resize, after full screen, and when the install
button appears or goes. The room depends on more than the screen: a phone's
display-size setting narrows the page (a Pixel 10 Pro set one step larger is
about 345px wide), and so does the install button. Everything fits down to
300px.

**File:** [`cribbage.html`](../../cribbage.html)
**Tables:** `cr_games` `cr_log`, for online games only
**Auth:** none for the scorekeeper and the computer game, which never touch
the network; online games use a per-seat token in `X-CR-Token`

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

Players are just numbers, shown in each card's top-left corner in their peg
colour; there are no names to set. Tapping a card makes that player active,
which its border and its peg's halo show.

### Two or three players

The **2P / 3P** switch in the footer sets how many play; switching starts a
new game (`setPlayers`, with a confirm if anyone has scored), and New game
keeps the count (`freshState`). Only two or three, never more: the saved state
is thrown away if it holds any other number. The third player is gold
(`--p2`).

Three cards share the one row, so the tab is no taller than with two; the
numbers are smaller in portrait (about 20 to 30px at three digits) and keep
their size in landscape, where the cards stack. A win names each other player
behind a skunk line (`openWinModal`), since with three both can be skunked.
The computer game has its own 2P / 3P switch (see [Two computers](#two-computers)),
and so does the online lobby (see [Three online](#three-online)).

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

A three-player score gives the board three lanes in the same band
(`LANES`: offsets -7, 0, 7 instead of ±5.5) and pegs of radius 5 instead of 6,
so the band is no wider. `show` redraws the board whenever the number of
scores it is given changes, as it does moving between a three-player Score tab
and a game. The TV page (`cribbage-cast.html`) does the same.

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
- Pegging turns are a small state machine, for two players or three.
  `pegNeeds` says what must happen next (play, say go, pass silently, score
  the go and reset the count, or end), and `pegPlay`, `pegGo`,
  `pegResetAward` / `pegClear` and `pegEndAward` do it. Turns pass to
  `(p + 1) % players`. With three, whoever cannot play says go and the others
  play on while any of them can; the count resets only when nobody can, the go
  point goes to whoever played last, and the player after them starts the
  next count. With two this is exactly the old rule, which matters because
  api.php's two-player copy must agree with it (the test checks).

`node tools/test-cribbage.mjs` reads that block out of `cribbage.html` and
tests it: known hands (including the 29 hand), pegging points, go and 31
handling, 2,000 random play-outs for two players and for three, the computer
beating random play, and two computers pegging cleanly. Run it after touching
the engine.

### The computer

- **Discarding** (`cpuDiscard`): tries all 15 ways to keep four of its six
  (or, with three players, all 5 ways to keep four of five), averages each
  over every possible starter, and adds or subtracts a rough value of what it
  would put in the crib (`cribGuess`, or `cribGuess1` for one card),
  depending on whose crib it is.
- **Pegging** (`cpuPeg(P, known, me)`): takes the points available now, minus
  the average the reply could score, over the cards it has not seen, weighted
  by how many the next player still holds. So it avoids leading a five or leaving the count at 21. Ties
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
`localStorage['cribbage_record']`, and against two computers apart from those,
in `cribbage_record3`.

### Two computers

`play.n` is 2 or 3; the **2P / 3P** switch on the right of the footer
(`setCpuPlayers`) starts a fresh game of that size, with a confirm mid-game,
and New game keeps it. Saved games from before have no `n` and load as two.

With three, the computers are Left (seat 1, blue) and Right (seat 2, gold),
and play passes to the left: 0, 1, 2. Each player is dealt five, one card
from the deck starts the crib, and each player puts in one. The player left
of the dealer leads, the deal passes to the left, and `countStep` counts the
hands from the dealer's left round to the dealer, then the crib (`count.crib`
says which). `play.orig` keeps each hand as dealt, which a computer remembers
when it pegs. A win names both other scores and everyone behind a skunk line.

The two computers' hands share the one row above the table (`M.opps`, drawn
as two fanned groups, each with its player's dot), so the screen is no taller
than with one; the score strip holds three chips (`.strip.three`).

### Drawing

Both games draw through one function, `paint(M)`, from a plain description of
the screen built by `cpuModel()` or `onlineModel()`: names, scores, whose turn,
the opponent's cards (`null` for face down), the table or count panel, the
message, your hand, the action button and the footer. Index 0 is always you.
`setHTML` only writes an element when its markup changed, so polling does not
redraw (or steal focus from) anything that is the same.

### Layout

The play tab is exactly one screen tall (`.container.is-play`). That height
is `--app-h`, which `syncAppHeight` sets from `documentElement.clientHeight`
on load and on every resize, falling back to `100dvh`. `100dvh` alone is not
safe: Chrome on Android, in the installed app, counts the status bar in it,
so the page came out about 60px taller than the screen and the footer and
action button slid under the board's bottom edge. clientHeight is the box the
fixed board is drawn in, so the two always agree. Landscape uses it too. In portrait it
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

## Online

Two or three players, each on their own device. The Multiplayer tab opens the lobby: an optional name, **Start a game** (with a 2P / 3P switch in the footer), or a code to join. Starting
shows the game's four-digit code and a **Send the link** button (the share
sheet where there is one, otherwise the clipboard). The link is
`davenn.com/join?CODE`, the site's [join page](../../join/index.html), which
finds the game and goes on to `cribbage.html?join=CODE`, opening the lobby
with the code filled in. Codes are unique across Cribbage, Sheepshead and
Buddy Brawl (`siteCode` in api.php); games made before keep their old
six-character codes.

### The server runs the game

`api.php` holds the game, not the phones (the `CRIBBAGE (online, two or
three players)` section). It shuffles with `random_int`, deals, keeps every
hand and the starter, checks every move and scores it. `crView` trims the
game to what one seat may see: your own cards, how many each other player
holds (`held`), and their hands only once pegging is over and they are
counted (`shown`). The starter stays secret until everyone has discarded. So there is nothing in the page, its storage or its
network traffic that shows the other hand.

The rules are a PHP port of the page's `ENGINE` block, function for function
(`crScoreHand`, `crPegScore`, `crPegNeeds` and so on), between `CR-ENGINE:START`
and `CR-ENGINE:END`. `tools/test-cribbage.mjs` runs 3,000 random hands, 3,000
pegging plays and 2,000 whole pegging play-outs, half of them three-handed,
through both copies (when
`php` is installed) and fails on any difference. **Change a rule in both
places**, then run it.

### A game on the server

One `cr_games` row per game. `state` is the whole game as JSON, changed only
under `SELECT … FOR UPDATE`, so two players acting at once (both discarding)
cannot overwrite each other. `version` counts changes. The phases are
`waiting` (seats still empty) → `discard` → `peg` → `count` → `discard` … → `over`.

- Pegging runs on by itself through everything nobody chooses (`crAdvance`):
  silent passes, the go point, clearing the count, the last card. It stops at
  a play or a go, which wait for that player. After a go or 31 the cleared pile
  is kept as `pile`, so the page shows it dimmed until the next card.
- When pegging ends the server counts every hand at once (`crCount`), from
  the dealer's left round to the dealer, then the crib, stopping the moment someone reaches 121. It keeps the
  scores from before the count in `base`, and the page steps through the
  counts one at a time, moving the scores up as it goes, as the computer game
  does.
- The next hand needs everyone to press **Next hand** (`ready`). The same
  goes for **Rematch** once a game is over; the winner's left (with two, the
  loser) deals first, and `wins` keeps the running tally shown in the footer.
- `events` lists what the last move did (a card played and its points, a go,
  the cut, his heels…), and the page puts it into words from your side
  (`eventsText`).
- **Leave** tells the other players, who then see "left the game"; the
  game takes no more moves. Games untouched for 60 days are deleted.

Seats have no accounts. `cr_new` and `cr_join` each hand out a random token,
which the page keeps in `localStorage['cribbage_online']` with the game's code
and last state, and sends as `X-CR-Token`. The server stores only its SHA-256.
So a game survives closing the app, but not a move to another device. Making
games is capped at 20 and joining at 30 per IP per hour (`cr_log`), so codes
cannot be guessed at speed; codes avoid 0/O and 1/I/L.

### Three online

`cr_new` with `players: 3` makes a game for three (`$S['n']`), fixed for its
life. It waits until two others have joined from the same code, then deals.
Seats 0 and 1 keep their token hashes and names in the table's columns; the
third seat's are in the game JSON (`tok2`, `name2`), which `crSeat` checks and
`crView` never sends, so the live table needed no `ALTER`. The rules are the
computer game's three-handed ones: five cards each, one card off the deck to
start the crib, one discard each, play passes 0 → 1 → 2, and the engine's
three-player pegging. A move by one seat can notify both others
(`crNotify` loops over them).

On the page, `oOrder()` lists the seats from yours: you, then the seat that
plays after you (on your left), then the one after that (on your right). The
score strip, the board and the two face-down hands (`M.opps`) follow that
order, so every phone sees itself first. Players with no name show as Left
and Right.

### Polling

While the page is open it asks rather than waits to be told (turn
notifications, below, are for when it is closed). `cr_state` takes the
version the page has and answers `{same: true}` if nothing changed. The page
polls every 2 seconds while the move is someone else's, every 8 while it
is yours (the other player can still leave), slower after 5 and 30 minutes of
nothing happening, and backs off on errors. It stops while the page is hidden,
on the Score tab, in the computer game, and once another player has left.
Idle polls set `$an_skip`, so they are not counted in Stats' API table.

Online play needs a connection; the computer game and the scorekeeper still
work offline.

### Turn notifications

The bell in the online footer turns on a notification for when the game
needs you while the app is closed or the screen is off: it's your play, your
discard, a new hand, the counts to agree to, or the other player joined,
won, asked for a rematch or left. It is standard Web Push, with no
third-party library or account.

- **Subscribing.** The page fetches the site's public key (`cr_push_key`),
  asks the browser to subscribe (`userVisibleOnly`) and sends the
  subscription to `cr_push` with the seat's token. One subscription per seat
  per game, in `cr_push`; tapping the bell again sends `off` and deletes it.
  `localStorage['cribbage_push']` remembers the choice, so starting or
  joining the next game subscribes again without asking.
- **The key.** The VAPID key pair is made on first use and kept in
  `cr_vapid` (the private key as PEM). Nothing to configure. Replacing that
  row breaks every existing subscription until each player taps the bell
  again; the page notices a changed key and resubscribes when it does.
- **Sending.** After `cr_join` and `cr_move` have answered, `crNotify` asks
  `crTurnMessage` what the move means for the other seat. It returns `null`
  when nothing is new for them (so one push per turn, not per card of an
  opponent's run of plays), otherwise one line such as "Ann played 7♣:
  fifteen for 2. Your turn." `crPushSeat` encrypts it (RFC 8291 `aes128gcm`,
  done with `openssl` and `hash_hkdf`), signs a VAPID JWT (ES256) and POSTs
  it. `fastcgi_finish_request` (or LiteSpeed's equivalent) runs first where the server has it, so a slow
  push service never holds up the mover. A 404 or 410 from the service
  deletes the subscription.
- **Where it may go.** `crPushHostOk` only allows HTTPS endpoints on the
  known push services (Google FCM, Mozilla, Apple, Microsoft), so a made-up
  subscription cannot make the server POST somewhere else.
- **Showing it.** `sw.js` has the `push` and `notificationclick` handlers.
  Nothing is shown if a Cribbage window is visible, since the player can
  already see the move. Each game uses one tag, so a newer notification
  replaces the older one. Tapping it focuses the app (or opens it) at
  `cribbage.html?go=online`.
- Leaving a game deletes your subscription, and games' rows go when the game
  is deleted after 60 days.

On iPhone, Web Push only works in the installed app (Add to Home Screen), so
the bell does not appear in Safari itself. `tools/test-cribbage.mjs` checks
the encryption and the JWT by decrypting and verifying PHP's output in Node;
the real push services cannot be reached from a test, so the last step is
tapping the bell on a phone.

### Testing it locally

`api.php` needs MySQL. With MariaDB installed, a `.env` pointing at a local
database, and `php -S` serving a copy of the site, two Playwright browser
contexts can play each other through the real page and API.

## On the TV

The Cast button in the footer, beside full screen, puts the board on a TV
through Chromecast, from any tab: the two scores and the peg board for the
scorekeeper, plus the crib, the cut, the pegging pile and count, the message,
and each hand as it is counted for a game. Never the cards in anyone's hand:
the TV is for the whole room to see, so a hand stays on its own phone.

- **Whose Cast app.** Chrome on Android only casts registered Cast apps, so
  this borrows Sheepshead's (`CAST_APP` `6FFA7BCC`, receiver
  `sheepshead-cast.html`), as Ski Patrol does. Messages carry `{ cr }`, and
  the receiver shows `cribbage-cast.html` in a frame over its table
  (`crShow`), passing each picture on once the frame says `cr-ready`. See
  [Sheepshead](sheepshead.md) for the receiver itself.
- **What goes.** `paint()` (play tab) and `render()` (score tab) call
  `castUpdate()` with a plain picture: names, scores, whose turn, the message
  as text, and the table (`tableOf`) or the hand being counted (`countOf`),
  which keep the plain description beside the HTML they draw. It is sent only
  when it differs from the last one. The TV page draws it with its own copy of
  the peg board, sized from the screen, and checks every field, so the page
  draws only cards and numbers whatever arrives.
- **Joining from the TV.** While an online game waits for players, the
  phone sends its code as `join` (from `onlineModel`'s `M.table.tv`), and the
  TV hides the all-nought scores and shows a QR code for
  `davenn.com/join?CODE` beside the code, with its own copy of
  Sheepshead's QR encoder. Only the code travels: the TV builds the link from
  its own origin and draws nothing unless the code is four to six letters
  and numbers, so a message cannot put another address in the QR. Once everyone
  has joined the game starts and the QR gives way to the table.
- **Google's script** (`cast_sender.js`) loads on the first tap of the
  button, so nobody who never casts talks to Google, and at page load once
  this phone has cast before (`localStorage['cribbage_cast']`). Chrome opens
  its list of TVs only straight from a tap, which the first tap can use up
  while the script loads; the page then says to tap again.
- A session resumed after a reload is taken over only when the button is
  tapped, since it may be somebody's Sheepshead table. Tapping the button
  while casting ends the session.
- Only Chrome can cast from a page, so the button is hidden elsewhere and on
  iPhone (use Screen Mirroring there). Online games send updates only while
  the page is open, as the page itself polls only then.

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

The full-screen button sits in each view's footer, beside New game (or Leave
and Cancel online, and on its own in the online lobby). The play footer is
drawn by `paint`, so the button's markup comes from `fsBtnHTML()`, which also
fills the Score footer's `.fs-slot`; `setFsMode` redraws both so the title
reads "Exit full screen" while it applies. The button (`toggleFullscreen`)
puts an `fs` class on
`<html>`. That hides the site nav and sets `--nav-h` to 0, so the board and
the page move up into its space, and `board.rebuild` redraws the board for
the new size. With the nav gone, `setFsMode` moves the tabs into the top of the
page, right-aligned, and back into the nav after. Where the browser has the Fullscreen API it also asks
for real full screen, which hides the browser's own bars. iPhone Safari has no
such API, so there it only hides the nav. Leaving real full screen with the
system's own gesture (Esc, back) leaves the mode too.

## Front-end notes

- Theme under `localStorage['cribbage_theme']`.
- Card faces are drawn in CSS with suit characters (forced to text style with
  `U+FE0E` so they never turn into emoji), so there are no images to load.
- Has an install button (`triggerInstall`).
- The scorekeeper and the computer game make no network calls at all, so they
  work offline permanently, not just when the service worker has cached them.
  Only online games talk to `api.php` (`crCall`), at the relative `/api.php`.
