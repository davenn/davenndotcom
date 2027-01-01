# Per-app notes

One page per app: what it does, the behaviour that is not obvious from reading
the code, its tables and its endpoints.

These are hand-written and in-repo only — they are not deployed. For the
generated endpoint reference see [`../api.md`](../api.md); for how the site
fits together see [`../../CLAUDE.md`](../../CLAUDE.md).

| App | Page | Backend |
|---|---|---|
| Toolshare | [toolshare.md](toolshare.md) | accounts, tools, borrowing, friends |
| Confidence Pool | [nflpool.md](nflpool.md) | weeks, games, entries, picks, SMS |
| WildcatsXC | [wildcatsxc.md](wildcatsxc.md) | meets, athletes, results, sheet reading |
| Glucose | [glucose.md](glucose.md) | CGM readings and annotations |
| Travel Buddy | [travelbuddy.md](travelbuddy.md) | accounts, flights, trips from the Android app |
| Daily Tasks | [dailytasks.md](dailytasks.md) | leaderboard, optional sync |
| DIY Projects | [diyprojects.md](diyprojects.md) | private projects, private photos (Toolshare accounts) |
| Meeting Cost Timer | [meetingtimer.md](meetingtimer.md) | weekly board |
| Track Timer | [tracktimer.md](tracktimer.md) | saved sessions |
| Reaction Test | [reactiontest.md](reactiontest.md) | weekly top ten |
| Face Breaker | [facebreaker.md](facebreaker.md) | weekly top ten |
| Ski Patrol | [skipatrol.md](skipatrol.md) | all-time leaderboard |
| Crumple | [crumple.md](crumple.md) | none |
| Video Poker | [videopoker.md](videopoker.md) | none |
| Pomodoro | [pomodoro.md](pomodoro.md) | none |
| Cribbage | [cribbage.md](cribbage.md) | none |
| Buddy Brawl | [buddybrawl.md](buddybrawl.md) | 1v1 and Party Brawl; rooms, the phone-to-TV handshake, and playing with no TV |
| Sheepshead | [sheepshead.md](sheepshead.md) | the whole game: dealing, rules, bots, money; a TV page |
| Settlers of Silicon | [settlers.md](settlers.md) | online games: the board, rules, bots, trading |
| Bowl Buddy | [bowlbuddy.md](bowlbuddy.md) | the football engine, the two-phone link, balancing |
| Solitaire | [solitaire.md](solitaire.md) | scoring, the clock, the one undo, offline scores |
| Cali's Movie List | [movielist.md](movielist.md) | added movies, Claude drafting |
| Sign Spotter | [signspotter.md](signspotter.md) | none |
| Sign Buddy | [signbuddy.md](signbuddy.md) | none |
| Wi-Fi Chat | [wifichat.md](wifichat.md) | none; phone to phone, joined by QR codes |
| Work Approver | [workapprover.md](workapprover.md) | none |
| Gifts (unlisted) | [gifts.md](gifts.md) | people, gift ideas (Toolshare accounts) |
| Secret Santa | [secretsanta.md](secretsanta.md) | sign up, the draw, anonymous chats, notices |
| Build Buddy | [buildbuddy.md](buildbuddy.md) | private documents behind a PIN, a daily Claude update |
| Stats (unlisted) | [stats.md](stats.md) | page views, API usage, city lookup |
| Finance (unlisted) | [finance.md](finance.md) | one encrypted vault |

## Keeping these true

Unlike `api.md`, nothing checks these against the code. They describe intent
and behaviour, which changes far more slowly than the code does, but when you
change how an app works this is the file to update.

Endpoint-level detail belongs in a comment above the branch in `api.php`, not
here — that is what the generated reference is built from. These pages are for
what a single endpoint cannot tell you: how the parts of an app fit together
and why it behaves the way it does.
