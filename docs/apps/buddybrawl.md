# Buddy Brawl

It was first called Rumpus. `rumpus.html` redirects here, and the name lives on
inside the code: `g: 'rumpus'`, the `{ rumpus }` Cast message and the
`rumpus_` storage keys, kept so pages from before and after still agree.

A fighting game for the living room. The fight is on the TV, and each phone is
a controller. The fighters are Gus (the dog), Mandi, Davenn, Cory, Cali,
Levi, Sarah, Austin, Reed and Dave. There are two games, chosen on the main screen or the fighter picker:

- **1v1**: best of three rounds, sixty seconds each. The winner stays on.
- **Party Brawl**: up to eight at once in one arena, for 60, 90 or 120 seconds.
  It grew out of Bonk Arena, a separate game whose page, `bonk.html`, now
  redirects here with `?party`. It can also be played with no TV.

**File:** [`buddybrawl.html`](../../buddybrawl.html)
**Tables:** `bk_rooms` `bk_players` `bk_msgs` `bk_log`
**Auth:** a random per-phone token in `X-BK-Token`, handed out by `bk_new` and
`bk_join`. No accounts; making and joining rooms is capped per address in
`bk_log`.

It is on the home grid but `noindex`, because its fighters are real people, by
first name only. The game, its moves, art and tunes are original and must stay
that way: nothing from any existing fighting game.

## One page, two lives

- **`buddybrawl.html?tv` is the big screen.** It runs the whole game
  (`stepGame`, 60 fixed steps a second), opens a room and shows its
  four-digit code and a QR code for `davenn.com/join?CODE`, which goes on to
  `buddybrawl.html?join=CODE`. It can be cast, or just opened on a computer plugged into a TV.
- **`buddybrawl.html` is a phone**: fighter picker, then controller. It never sees
  the fight. It sends the controls held, a running count of presses of each
  button, the fighter and look, and the match it is ready for (`myMsg`). Counts
  repeat in every message, so a lost packet never loses a press.
- The TV answers with `view()`: health, meters, the waiting line and a count
  of hits taken, which is what makes a phone buzz.

## Connecting

The TV is pid 0, the host, of a room with up to eight phones. A phone makes a
WebRTC offer, waits for its candidates (`iceDone`) and leaves it for pid 0 with
`bk_send`; the TV's heartbeat, `bk_host` every second, picks it up and leaves
the answer, which the phone polls for with `bk_poll`. The channel is unordered
with no retransmits, since each message replaces the last. There is no STUN or
TURN server, so a direct link forms only on one network. Until it opens, or if it cannot, controls go through `bk_relay`
about four times a second: fine for picking, too slow for fighting, and the
controller says "Slow link".
On that route a press is posted the moment it happens (`post`, at most three on their way),
and the TV's `bk_host` call is held open on the server for up to 0.4 s and answered as soon as
someone's controls change (`bkSig`). Messages start with their number, `n`, so that a late one
cannot undo a newer one: keep it first.

Browsers hide a phone's address on the Wi-Fi behind an mDNS name (`….local`), which some TVs cannot look up,
and then no direct link opens although both are on one network. They give the real address to a page
that may use the microphone, so every phone asks for the microphone when it joins (`faster`), while it already tries
without, then connects again if it must and lets the microphone go. "Faster controls" on the picker asks again,
and the picker always says whether the link is direct (`paintFast`). Only one side needs
a real address. The sound is never read or sent; `privacy.html` promises that.

A phone quiet for four seconds steps aside and the computer finishes its fight;
it takes over again as soon as it is heard. If the TV page closes, the room is
deleted and the phones go back to the first screen.

**Casting** uses Sheepshead's Cast app, the only one registered.
`sheepshead-cast.html` shows `buddybrawl.html?tv` in a frame when a message says
`{ rumpus }`, and passes the room code back as `{ rumpusBack }`, so the casting
phone joins by itself. Only Chrome can start a cast; iPhones join by the code.

## Who plays

In 1v1, the first two phones in `order` fight; the rest wait. After a match the loser
goes to the back if anyone is waiting. One phone alone fights the computer
(`think`). On a computer the keyboard can play too: arrows or WASD, J punch,
K kick, L special, I super, Shift block, Enter for ready, and M to
swap between 1v1 and Party Brawl.

## Party Brawl

The rules are `stepParty` and what follows it, in the same 60 steps a second.
Everyone has three hearts; knocking someone out scores a point, and they are
back in under three seconds. Only punch, special and the stick are used, and
holding punch keeps punching. Each fighter has one special (`PSP`).

- **Items** (`dropItem`, at most four): banana peels (slide), rubber chickens
  (three huge bonks), suspicious sandwiches (heal, giant or tiny), whoopee
  cushions (stun everyone close).
- **Starting**: when everyone is ready, or 20 seconds after the first is.
  Computer fighters (`botMind`) fill up to four unless a phone sets a number.
  Someone who joins mid-round waits for the next; if a player goes quiet the
  computer plays for them until they are back.
- **Two of the same fighter** are fine: every player has a number and a colour,
  and the second one's clothes change. The results hand out joke awards.
- **Drawing** (`drawParty`) works only from a view (`pview`), never the rules'
  own state, so the same code draws on the TV and on a phone. Sprites are the
  same figures made smaller (`PS`), made ahead by `warmParty`; a new pose must
  be added to `PSET`. The ten signature specials were evened out by playing the
  computer against itself.

**With no TV** (`hostHere`), the phone that opens the room runs
`?tv&phones` in a frame nobody sees: rules and room, no picture or sound (`HL`).
That phone talks to the frame by `postMessage` and everyone else over the usual
links, and all of them, the host included, draw the views it sends about 25
times a second, a moment in the past and blended (`picAtNow`). Events (`pev`)
repeat for 1.5 seconds and are used once, by number, so a lost packet loses
nothing. If the host's phone sleeps, the game stops for everyone, so it asks for
a wake lock. 1v1 needs the TV.

A phone changes the game, the number of computer fighters or the round length
with an order (`ask`), a numbered message the host obeys once, and only while
fighters are being picked.

## The 1v1 fight

- `MV` holds the shared moves, `SP` each fighter's three specials (alone, with
  toward, with down) and `SU` the supers, which need a full yellow bar.
- A punch that lands can run into a kick, and either into a special. Each hit
  in a combo does less.
- Block stops everything in front, but wears down a guard that leaves the
  blocker dizzy when it breaks. Specials do a little damage through a block.
- Gus is an Aussiedoodle: small, fluffy and black, with a white belly, a black and
  brown face, brown paws and a bobbed tail. Cali's moves are volleyball, crochet
  and saxophone; Levi's are soccer, basketball, a wall built on the spot and a
  closing storm (from battle royale games in general: use no names or art from a
  real one). Mandi's are softball, yoga and a volleyball net block. The net block
  and the wall send thrown things back.
- Sarah's super, Invisi-Line, hides everything but a smile (`f.gone` in 1v1, `f.van`
  and flag 32 in a party, where only Sarah's own phone draws a faint outline).
  Deadlift has `grab`, the one kind of hit that goes through a block. Austin's
  moves are baseball, and the bat sends thrown things back. Sarah
  throws a dumbbell. Reed plays football, in a helmet (a `Style` in his look, so it
  comes off) and shorts (`KIT.calf`); his super, Touchdown, draws the calves bigger.
- Dave throws small wooden swear words (`woodWord`), at the owner's request, and
  `I Know a Guy` sends Gus across the floor as a projectile.
- Poses are lists of numbers in `HP` (people) and `DP` (Gus); `ease` slides
  the drawn pose toward the wanted one. There are no image files.

## The look

A 1990s arcade cabinet, in original art: 384 by 216 real pixels, the size those
boards drew at, enlarged with hard edges under a scanline overlay (`#crt`).

- Fighters are 2D sprites made in code; there are no image files. `buildHuman`
  and `buildGus` pose rounded solids (`tube`, `orb`) in a depth map, which keeps
  the proportions right in every move, `stain` paints eyes and seams on, and
  `develop` finishes it like pixel art: five flat tones, a dark line round every
  shape, and colours snapped to 4,096. Builds, clothes and eye colour are in `KIT`,
  and `props` adds what a move holds or wears (sax, skis, basketball).
- **Nothing is drawn from scratch during a fight.** One figure costs a
  Chromecast 30 to 60 ms, so every frame of animation in `SETS` is made on the
  picker and versus screens (`warm`), and the versus screen waits for the rest.
  `frameOf` names the frame a fighter needs. A new pose must be added to `SETS`,
  or its first use stutters (`spriteMiss` counts those).
- **A helper makes the sprites** (`hire`), so the picker and versus screens keep moving
  while they load. It is a Web Worker that runs this page's own script from the top
  down to the mark after `carve()`: nothing above that mark may touch the page.
  `warmStep` hands it two at a time, and `ready` returns nothing for a sprite that is
  not made yet, so the last pose stays up. Without a worker they are made on the
  spot. `warmEarly` makes backgrounds and common words before the first phone
  joins, and `cpuFor` settles the computer's fighter early so it loads too.
- **Fights are drawn by the graphics chip** (`makeGpu`, WebGL, canvas `gv`). It
  stands in for the few canvas calls the fight uses, so the drawing code is the
  same either way: every picture goes once onto one 2048 square sheet, and a
  frame is a single draw call. It has no gradients, clips or text: make those
  into a picture first (`disc`, `ball`, `lettering`, `flamePic`) and add it to
  `warmWords`, or its first use stutters (`gpu.late` counts those). Filled shapes
  must be visible whole from their middle.
- Without a real graphics chip, or if it fails mid-fight, `gpu` is null and the
  same code draws on the plain canvases `cv` and `hv`. `?tv&2d` forces that, `?tv&gl` forces the other.
- Sounds and tunes are recorded once at the start (`record`) and then played;
  building them live kept a slow TV busy.
- The clock rounds to the nearest step and lets the remainder fade, so each
  picture moves the fight by the same amount on a 60 or a 30 Hz TV.
- `STAGES` are drawn in code once, reduced to fewer colours with an ordered
  dither (`dither`), and kept: a slow `far` layer and a `near` one. Fire, rain
  and lightning are drawn live. The stage is 600 wide and the camera scrolls.
- `pace` watches how many turns to draw the TV offers a second (`fps`). Under 47,
  the scanlines go (and the layered backdrop, without the graphics chip). If it is
  still between 36 and 46 three times running, every other turn is skipped for an even picture. **A TV
  that only offers 30 must use them all**: skipping there once meant 15 pictures a
  second while the screen said 29. The game speed does not change. The TV's
  picker corner and the phone's (`#stat`) show pictures drawn (`drawn`), turns
  offered and the time each takes; the phone adds how long a press takes to
  arrive, which tells drawing lag from network lag.
- **Controls must survive bad Wi-Fi.** The data channel may lose or reorder
  messages, so each carries a growing number (`n`) and the TV ignores an older one,
  and every press is counted (`c` for buttons, `t` for directions), so a tap is felt even
  if its release arrives first. `heldBy` keeps a tap shorter than one picture.
  A phone with no direct link that is also the one casting sends its controls over
  the Cast session (`{ rumpus: { in } }`) instead of waiting on the server. The TV's
  picker corner shows `SLOW LINK` for a phone on the server route, and `BUTTON GAP`,
  the longest any phone went unheard in the last match.
- On the TV the sound asks for a tenth of a second in hand (`latencyHint`); the
  browser's usual hundredth is too little for a busy Chromecast.
- **A cast session outlives the page.** Chrome hands a running one back when the
  page opens, even if the TV is showing a dead page, so the phone offers "Stop
  casting", and `onCast` ends a session that does not answer in 20 seconds.
- **Chromecasts run old browsers**, often around Chrome 90. A canvas method newer
  than that (`roundRect`, Chrome 99) once threw on every frame and left the TV
  black. Check anything new against that age. `frame` now shows the join code
  before drawing, and a drawing error is written in the TV's corner (`oops`).

## Changing the words or looks

Names, move names and winning lines are in `CH`. A person's look is six digits,
one per row of `LOOK`; the starting ones are in `DEF`. Each phone can change
the looks from the picker, and keeps its own choice in `localStorage`.
