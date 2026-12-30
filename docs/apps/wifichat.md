# Wi-Fi Chat

Text chat between phones on one Wi-Fi network, with or without internet.

**File:** [`wifichat.html`](../../wifichat.html)
**Tables:** none
**Auth:** none — nothing touches `api.php` but the page-view beacon

## Joining

A web page cannot search the network for other phones, and offline there is no
server to introduce them. So the WebRTC handshake travels as QR codes:

1. **Start a chat** makes an offer and shows it as a link with the code after
   the `#`, so a phone's own camera app can open it too.
2. The joiner scans it and shows an answer code.
3. The first phone scans that, and the chat opens on both.

Each code adds one person. `pack()` keeps only what differs between offers
(ICE credentials, fingerprint, addresses) and `unpack()` rebuilds the SDP,
rejecting anything that could add a line to it. The code must fit QR version
10, so `pack()` drops the least likely addresses when it is too long.

The first phone turns on the camera *before* making its offer. Browsers hide
the phone's local address behind a `.local` name until then, and many networks
cannot look those up. One real address between the two phones is enough.

There are no STUN or TURN servers, as in Buddy Brawl. Networks that isolate
clients (guest, hotel, school) will not work; a phone's hotspot will.

## The chat

Phones form a tree. Each scan is one link, and every message is passed on over
all links but the one it came from, with ids to drop repeats. Anyone can add
someone. A link to someone already in the chat is refused, since it would make
a loop. If a phone in the middle drops out, people reached through it do too,
until someone scans again; messages missed meanwhile are sent on reconnecting.

A new person is sent the chat so far. Messages live only in memory. A phone
that locks or leaves the app for long drops out, so the screen is kept on.

## Offline

`sw.js` precaches the page, so each phone must have opened davenn.com once
while online. jsQR (Apache 2.0) is inlined for reading codes, because Safari
has no `BarcodeDetector`.
