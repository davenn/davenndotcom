# Secret Santa

The family gift exchange, built to replace Elfster for relatives who found its
ads and menus hard to use. People sign up with a name and a 4-digit PIN, the
organizer draws names, and each person then sees who they buy for and has two
anonymous chats. Everything is sized for older eyes on a phone: 17px body
text, 54px buttons, and a bottom tab bar once signed in.

**File:** [`secretsanta.html`](../../secretsanta.html)
**Tables:** `ss_people`, `ss_state`, `ss_msgs`, `ss_push`, `ss_tries`
**Auth:** name + 4-digit PIN, which hands the device the person's token (`X-SS-Token`)

## On the home grid, out of search

It has a card on the home grid, but carries `noindex, nofollow`: the home
view lists everyone's first name, which is why it stays out of search.

## Accounts

- **Sign up** (before the draw) takes a name and a 4-digit PIN. Names are
  unique ignoring case, because the name is how people log in.
- **Log in** picks the name from a list (no typing) and asks for the PIN.
  Wrong PINs are capped at 10 per address in 15 minutes (`ss_tries`).
- PINs are stored as typed, on purpose: the organizer looks them up for anyone
  who forgets. Each person has one token, shared by all their devices, so
  logging in on a new phone does not sign out the old one.
- **The organizer** is the row with `is_admin = 1`, named Davenn. `ssSetup()`
  makes it on first use from `SS_ADMIN_PIN` in the server `.env`, so the PIN
  never appears in this public repo. Unset, there is no organizer.

## The draw

`ss_draw` shuffles everyone into one circle and gives each person the next one
round it. Nobody can get themselves, and with three or more people nobody is
paired both ways. It needs at least three people and closes sign up.
`ss_undraw` reopens sign up for a latecomer; it clears every pairing and every
chat message (interests are kept), so it is meant for before anyone has
started chatting.

Once the names are drawn, the organizer's Admin tab has a "Who drew who" card
listing every pair (`giftee` in `ss_admin`). It stays hidden until they tap
Show, because the organizer is in the exchange too and the list names their
own Secret Santa.

## The two chats

Each pair (santa, giftee) has one conversation in `ss_msgs`. For the santa it
is "Anonymous questions" on the My Person tab, labelled with the giftee's
name; for the giftee it is "From my Secret Santa" on the My Santa tab, where
the other side is only ever "Secret Santa". `ss_me` never sends a person's
own santa's name or id. The page polls `ss_me` every 20 seconds while open
(`&poll=1`, left out of the API counts) and shows a red count on a tab for
messages not yet seen (`secretsanta_seen` in localStorage).

## Notification blast

`ss_notice` stores one notice that shows at the top of every view until it is
replaced or taken down, and pushes it to everyone who turned notifications on
(`ss_push`). Push uses the same Web Push code as Cribbage (`crPushSend`, the
site's VAPID key in `cr_vapid`) and the shared service worker. New chat
messages and the draw push too. On an iPhone, push only works once the page
is added to the Home Screen, so the Me tab says so and shows the steps.
Nothing here sends SMS or email: the family's numbers are not collected, and
the site's SMS campaign covers only `notify.html` subscribers.

## Emoji

The chat boxes have a smiley button that opens a tray of emoji (holiday ones
first), for anyone who does not know their phone's emoji keyboard; a tap adds
one where the cursor is. A message of only one to three emoji shows large.
The `ss_` tables were first made in the database's default character set,
which turned every emoji into "?", so `ssSetup()` converts `ss_people`,
`ss_state` and `ss_msgs` to utf8mb4 once, as `ml_movies` was.
