# Sheepshead

The Wisconsin card game for 4, 5 or 6 phones, played to the owner's house
rules, with play money. One person starts a game and picks how many play;
the rest join with a four-digit code (at davenn.com/join, or in the app) or
by scanning the QR code on the TV. When the host presses Start, bots fill whatever seats are still empty.
Hands are dealt one after another until people quit or the host ends it.

**Files:** [`sheepshead.html`](../../sheepshead.html) (the phone),
[`sheepshead-cast.html`](../../sheepshead-cast.html) (the TV)
**Tables:** `sh_games` `sh_log` `sh_push`
**Auth:** a random per-seat token in `X-SH-Token`, handed out by `sh_new` and
`sh_join`. No accounts. Making and joining games is capped per address in
`sh_log`. The TV's `sh_watch` needs only the game code.

## House rules

The rules live in one place: the comment above the `SH-ENGINE` block in
`api.php`. In short:

| Players | Deal | Partner |
|---|---|---|
| 4 | 8 each, no blind, no picker | whoever plays the first two jacks; one player playing both is alone; 60–60 is a push |
| 5 | 6 each, 2 in the blind | the J♦, secret until played. A picker who holds it is alone, unless they were forced to pick: then they choose alone or call the next jack they lack (J♥, J♠, J♣) |
| 6 | joker added as top trump; 5 each, 3 in the blind | the picker takes 2 blind cards and the player on their left gets the third; they bury 2 and 1. The picker rolls a die: 1–5 count left from the picker, 6 counts as 1; the dealer can be the partner |

If everyone passes, the dealer must pick (no leasters, no doublers). The
picker's side needs 61. Buried cards count for the burier's side only if
that side takes a trick. A losing side under 30 pays double (schneider),
with no points triple (reinert).

**Money.** One payout is 25¢ (`SH_UNIT`). Each defender pays or receives
one; the partner's share is one and the picker takes the rest (alone, all of
them). In 4-handed each loser pays one to the other side, and a lone player
pays or gets one with each of the three. Everyone starts with $3
(`SH_STAKE`) and can buy back in for $3 at any time; bots buy back in by
themselves when they hit zero. Balances can go below zero, and the final
standings (on the TV and the phone's game-over screen) show net winnings
after buy-ins.

Defaults the owner did not specify, chosen while building, all easy to
change in the engine:

- 6-handed: the picker takes two of the three blind cards face down,
  without seeing them (`take` sends positions, `at`, not cards, and the
  view never carries the blind); bots choose at random too.
- 6-handed: the player who gets the third blind card buries one card, which
  counts for their own side under the same took-a-trick rule.
- 4-handed: 60–60 is a push (no money moves).
- 4-handed: the same schneider and reinert multipliers apply.

## Where the game runs

On the server, like online Cribbage: `api.php` shuffles, deals, holds every
hand, checks each move and keeps the money, and sends each phone only its
own cards (`shView`). The whole game is one JSON document in
`sh_games.state`, read and written under a row lock. Seat tokens are kept
in it only as SHA-256 hashes, and `shView` never sends them.

The phone never decides what is legal: `shView` sends the cards it may play
(`legal`), and the page dims the rest. The page keeps no rules of its own,
so there is nothing to keep in sync, unlike Cribbage's two copies.

### Bots without a background process

Shared hosting cannot run anything between requests, so bots move when
somebody looks. Every `sh_state` (a phone's poll) and `sh_watch` (the TV's
poll) first calls `shTick`, which lets the due bot make one move if it has
waited long enough (`shBotDelay`: about a second, longer after a trick is
taken so people can see who took it). The first check is a plain read, so
the usual poll takes no lock. Phones poll faster while a bot is due (the
view's `bot` flag), which is what paces the game.

The bots (`shBotMove`) see only their own cards and what has been played,
and know a partner only when a real player would (`shKnownFriend`). They
are simple: pick on enough trump, schmear points on a partner's trick, win
cheaply when they can. `tools/test-sheepshead.mjs` checks that bot pickers
win more than half their hands.

### Seats change hands

- Before the start, joining adds a seat. The host can change the player
  count (4–6), but not below the number already joined.
- Once started, joining takes over a seat a bot is playing, with its cards
  and its money. That is how someone joins late, and how someone who left
  comes back.
- Leaving hands your seat to a bot. If the host leaves, the next person
  becomes host; when the last person leaves, the game ends.
- The host can hand anyone's seat to a bot (the menu's "Bot for …"), for a
  player who has walked off mid-hand.

After each hand everyone taps **Next hand**. The host can **Deal now**
without waiting.

## The TV

`sheepshead-cast.html?g=CODE` (or, on a Chromecast, the code sent by the phone) is a read-only table, shaped like the phones' (square, pentagon or hexagon, blue felt, leather rail; `tableGeo`), with name tags for seats (the table is sized from `vw`/`vh`, not container units, which a Chromecast's older browser may not know),
the cards played in front of each player, whose turn it is, the dice, the
result of each hand, the money, and a QR code linking to
`davenn.com/join?CODE`, which goes on to `sheepshead.html?join=CODE`. The QR code is drawn by an encoder in the page
itself (byte mode, level M, versions 1–10).

**Chromecast** goes through Google's Cast SDK and a Cast app registered in
the owner's Google Cast developer account: app ID `6FFA7BCC` (`CAST_APP` in
`sheepshead.html`), whose receiver URL is `https://davenn.com/sheepshead-cast.html`.
The Presentation API that Pomodoro and Glucose use cannot do this: Chrome on
Android only casts registered Cast apps, never an arbitrary page.

- The phone loads `cast_sender.js` only for the host of a running game, and
  only in Chrome (no other browser can cast from a page). The Cast logo in
  the nav is the page's own button calling `requestSession()`, which opens
  Chrome's device list. Google's `<google-cast-launcher>` was used at first
  and dropped: it hides itself whenever Chrome reports that no TV can run the
  app, which left the host with no button and no reason. A failure now shows
  its error code (`receiver_unavailable` means no TV can run app `6FFA7BCC`:
  check it is still published in the Cast console).
- A Cast app's URL is fixed, so the TV page cannot get `?g=`. The phone sends
  `{ code }` on the namespace `urn:x-cast:com.davenn.sheepshead` when the
  session starts or resumes, and again if the host moves to another game.
- Opened with no `?g=` (as a Cast app always is), or on a `CrKey` browser,
  the TV page loads the CAF receiver, turns the idle timeout off and skips
  the media player. It then polls the server itself.
- The CAF library stops the app when the last phone disconnects, and a phone
  disconnects whenever Chrome goes to the background or the screen locks: the
  first live cast closed this way. The page replaces `ctx.stop` with a no-op,
  so the table stays up while phones come and go. A sender's stop request
  also arrives through `ctx.stop`, so the real one is kept and called when a
  phone asks: "Stop casting" sends `{ stop: true }` before ending the
  session, and a sender leaving with `REQUESTED_BY_SENDER` stops it too
  (that covers the other apps sharing this receiver).
- If the app ID ever changes, or the receiver URL moves, both the constant
  and the registration in the Cast console have to change together.
- Ski Patrol shares this Cast app: a message with `{ ski }` puts that game over
  the table (`skiShow`), and the next `{ code }` takes it away.
- So does Cribbage: `{ cr }` frames `cribbage-cast.html` (`crShow`). A `{ ski }`
  or `{ code }` takes it away, and `{ cr }` takes Ski Patrol away.

**Roku** and other TVs cannot run a Cast app: the menu's **Put the table on a
TV** shows the TV page's address, to open on a laptop or tablet and mirror.

## The phone

- Every screen fits one phone screen without scrolling, down to about
  300×570 (a small phone at a large display size). `main` is exactly the
  viewport's height; on the game screen the table takes whatever height is
  left and sizes its cards from it (`cqw`, `cqh`), and the hand's cards are
  capped at about a sixth of the screen's height. `main` still scrolls as a last resort, for
  example with the keyboard open.
- The table has one side per player: a square for 4, a pentagon for 5, a
  hexagon for 6, in blue felt with a black leather rail and a stitched seam.
  `fitTable()` draws it as SVG and puts each seat on the middle of its side,
  with this phone's seat on the flat bottom side (`seatAngle`); play goes
  clockwise, to the left. It sizes the table, the played cards and the
  middle from the space left on screen. The TV draws the same table.
- The seats are small name tags with the player's role (dealer, picker,
  partner). Tapping one opens a bubble with their money, buy-ins and
  whether a bot plays it, which closes after four seconds (`seatTap`). Each played card sits in front of the seat that played it.
  The middle holds the messages, the blind, the dice and the hand's result.
- The seats: seat chips (money, dealer, picker, partner once known, bot,
  buy-ins), the felt with the current or last trick, the action buttons for
  this seat's move, and the hand. Playing a card takes two taps, so a stray
  tap never plays one. Trump cards carry a thin gold mark.
- There is no stats page: an earlier Stats tab (standings, a net-winnings
  chart and the hand history) was removed at the owner's request. The server
  still keeps the hand log in the state (`log`), which the results and final
  standings use.
- The **⋯** menu: buy back in, turn notifications, share the join link,
  cast, hand a seat to a bot, end the game, leave.

Turn notifications use the same Web Push code as Cribbage (`crPushSend`,
with the key from `cr_push_key`), one subscription per seat in `sh_push`.
`shNotify` tells a person when a move becomes theirs. It skips "Next hand",
and it skips anyone whose page is on screen (sw.js).

`localStorage`: `sh_net` (this phone's game code and seat token),
`sh_name`, `sh_players` (the last player count chosen), `sh_push`, and
`sheepshead_theme`.

## Tests

```
node tools/test-sheepshead.mjs
```

Needs `php`. Plays 1,800 bot hands at each table size and checks every
hand: legal plays, all 120 points accounted for, money that sums to zero and
matches the payout rules. Then checks each rule on hands set up by hand:
following suit, the forced pick and jack call, the 6-handed blind and the
dice distribution, buried points, schneider and reinert, the 4-handed jacks,
and leaving and buying back in.
