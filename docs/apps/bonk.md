# Bonk Arena

A real-time battle for up to eight phones in the same room, made for a
family waiting on something to start. Everyone picks one of six silly
creatures ("goobers"), one phone opens a room, the rest type its four-letter
code, and a round is ninety seconds of bonking. Being bonked out of hearts
gives the bonker a point and sends you flying with a halo; you pop back two
and a half seconds later, so nobody sits out. Most points wins, and the
results hand out joke awards (Professional Floor Inspector, Banana
Enthusiast, Certified Pacifist).

The look is an original handheld style: 160×144 pixels in four shades of
green, drawn with `imageSmoothingEnabled = false` onto a canvas sized to a
whole multiple of the screen's pixels. Every sprite is a string grid in the
file (`SPR_ROWS`, `ITEM_ROWS`), so there are no image files. Sounds are
square waves made on the spot with Web Audio (`SFX`). The creatures, names
and art are original and must stay that way: no characters, names or screens
from any existing game.

**File:** [`bonk.html`](../../bonk.html)
**Tables:** `bk_rooms` `bk_players` `bk_msgs` `bk_log`
**Auth:** a random per-phone token in `X-BK-Token`, handed out by `bk_new` and
`bk_join`. No accounts; making and joining rooms is capped per address in
`bk_log`.

## Where the game runs

The host's phone runs the whole game (`step()`, 30 times a second) and is
the only source of truth. The other phones send nothing but their controls
and draw what the host sends back. `api.php` never sees a move.

- **Snapshots** (`buildView()`): everything a phone needs to draw one frame:
  each goober's position, facing, hearts, state, size and score, the items
  and effects on the ground, and the last 1.5 seconds of events. The host
  draws from the same object, so there is one renderer. Sent 20 times a
  second in a round and about 7 in the lobby.
- **Events** (`ev()`): a numbered list of sounds, floating words ("BONK!")
  and ticker lines. They repeat in every snapshot for 1.5 seconds, so a
  dropped packet loses nothing; each phone plays each event once, by number.
  `sid` changes when the host's game restarts, which resets the numbering.
- **Controls** (`curInput()`): the d-pad as a vector, whether A and B are
  held, and a running count of presses of each. A press made between packets
  still counts, because the count went up. Holding A keeps bonking.
- **Smoothing** (`viewAt()`): a joining phone draws 90 ms in the past (380 ms
  when relayed) and blends the two snapshots either side.

## Connecting phones

Phones connect to the host with WebRTC data channels, unordered and with no
retransmits (`ordered: false, maxRetransmits: 0`), since every snapshot
replaces the last. **There are no STUN or TURN servers** (`RTC_CFG`): a
direct connection only forms between phones that can reach each other on
their own network, and no third party learns anyone's address. That suits
the use: on one Wi-Fi network, or with everyone on one phone's hotspot,
phones find each other directly. Across the internet they cannot, and fall
back to the relay.

The handshake goes through the server once per phone:

1. The joining phone makes an offer, waits until it has gathered all its
   candidates (`iceDone`), and leaves it for pid 0 with `bk_send`.
2. The host's heartbeat, `bk_host` every second, picks it up, answers, and
   leaves the answer with `bk_send`.
3. The joining phone polls `bk_poll` for the answer. Each offer carries a
   random `oid` so a late answer to an old offer is ignored.

**Relay.** From the moment it joins, a phone is relayed until its data
channel opens: `bk_relay` four times a second stores its controls and
returns the host's latest snapshot. When `bk_host` reports any relayed
phone, the host beats four times a second and writes a snapshot each time.
Relayed play works but lags about half a second. A phone that fails to
connect directly tries again after 8 seconds, twice, then every 30. If a
direct phone hears nothing for 4 seconds it drops to the relay and
reconnects.

**Leaving and reloading.** `bk_leave` removes a phone; from the host it
deletes the room, and the others are sent home when their next call answers
401. The room is in `sessionStorage`, so a reload offers "Rejoin room": a
joiner keeps its seat, and a host starts a fresh game in the same room, which
the others reconnect to on their own. A phone that hears nothing from the
host for 90 seconds gives up. The page asks for a screen wake lock while in
a room, because a sleeping host phone stops the game for everyone.

## The game

- **Movement**: steering velocity plus a separate knockback velocity that
  decays (`kx`, `ky`), so bonks shove you further than you walk. Walls and
  rocks bounce knockback back.
- **A, bonk**: 15 px in front, one heart, 0.4 s cooldown. Three hearts.
- **B, specials** (`special()`): Toastle throws toast; Grumbean's sigh shoves
  everyone near; Sockgob dashes and bonks what it hits; Wobblon jiggles and
  bonks bounce off onto the attacker; Honkosaur honks a stunning cone;
  Potatoad belly-flops over rocks onto everyone below.
- **Items** (`spawnItem()`, at most three): banana peels (slide, no control),
  rubber chickens (three huge bonks), suspicious sandwiches (heal, giant or
  tiny for seven seconds), whoopee cushions (stun everyone close).
- **CPU goobers** (`botThink()`): the host adds them from the lobby. They
  wander in the lobby and, in a round, chase the nearest goober, preferring
  people, with some dither so they are beatable.
- **Lobby**: everyone can waddle and bonk while waiting, with no score.
  Items and KO messages work there too. Goobers can be switched in the lobby
  and between rounds (`GOOBER` button); the host applies it from the
  controls message.
- **Practice**: "Practice alone" runs the same game with three CPUs and no
  server at all.

## Controls

Touch: the d-pad zone takes one finger and reads a direction from its
centre; A and B use pointer capture so a slide off the button still lets go.
Keyboard: arrows or WASD, Z / J / Space for A, X / K for B. Phones vibrate
when you are bonked.

## Things to know

- The game state lives only on the host's phone; the database holds the
  roster, the handshake and, for relayed phones, one snapshot per room.
- `bk_poll`, `bk_host` beats with no messages, and every `bk_relay` are left
  out of the `an_api` counts (`$an_skip`), which polling would swamp.
- A family on one hotspot shares one public address, so the per-address
  caps are generous: 30 rooms and 60 joins an hour.
