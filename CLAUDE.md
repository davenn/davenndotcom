# davenn.com

A personal site hosting a dozen small self-contained web apps, backed by one PHP
file and one MySQL database, deployed by FTP to shared GoDaddy hosting.

There is **no build step, no framework, no package manager, and no `node_modules`**.
What is in the repo is byte-for-byte what is served. Do not introduce a bundler,
a transpiler, or a dependency manifest without being asked — the whole design
depends on a file being editable and deployable on its own.

## Architecture in one breath

Each app is a single `.html` file at the site root containing its own markup,
CSS and JS. Apps that need to persist anything call `api.php` — one 3,000-line
PHP script that serves **every** app — which talks to a single MySQL database.
Pushing to `main` FTPs the changed files to `/public_html/`.

```
Browser ──► /appname.html  (self-contained: HTML + CSS + JS)
                │
                └─ fetch ──► /api.php?action=<verb> ──► MySQL (one DB, prefixed tables)
                                      │
                                      └─► Anthropic API · Twilio · ESPN
```

## Layout

| Path | What it is |
|---|---|
| `index.html` | Home page — the app grid, in four categories (Games, Friends & Family, Sports, Everyday Tools) with buttons that jump to each. A new app's card goes in one of them. "Get updates" links to `notify.html` |
| `join/index.html` | `davenn.com/join?1234`: the one join link for every game joined by code (Cribbage, Sheepshead, Settlers of Silicon, Buddy Brawl, Bowl Buddy). Asks `join_find` which game owns the code and goes on to that game's `?join=` link. The codes are four digits, unique across the five games' tables (`siteCode()`), so a new game that others join by code must take its code from `siteCode()` and be added to `join_find` |
| `notify.html` | The **only** update-notification signup. It is the opt-in page filed with the A2P campaign (`docs/a2p-campaign.md`), so do not add a second signup form anywhere |
| `<app>.html` | One file per app; see the inventory below |
| `stats.html` | Analytics dashboard. **Unlisted** — deliberately not on the home grid |
| `finance.html` | Owner's private finance tracker. **Unlisted**, like Stats |
| `gifts.html` | Gift-idea list. **Unlisted** — not on the home grid, `noindex` — but open to anyone with the link, with no sign-in |
| `tapelab.html` | Bluetooth diagnostic for the owner's Smart Life (Tuya) laser tape measure: pairs with the Tuya BLE protocol and logs its data points. **Unlisted**, `noindex`, no backend; the device keys stay in the browser's `localStorage` |
| `videopoker.html` | Video Poker, a bartop machine with nine games. On the home grid but `noindex`, play money, no backend |
| `merrychristmaserik.html` | Erik: Ski Patrol, a Game Boy style skiing game made as a gift. On the home grid but `noindex`; no sign-in. `skipatrol.html`, its first address, redirects to it |
| `signbuddy/` | Sign Buddy's sign videos and hand-tracking files. Its code is all in `signbuddy.html`. The clips are CC BY-NC-SA, so the app must stay free, ad-free and credited (`LICENSE.txt`) |
| `secretsanta.html` | The family Secret Santa. On the home grid but `noindex`; name + 4-digit PIN sign-in |
| `buildbuddy.html` | Build Buddy, the owner's training log. On the home grid but `noindex`; 6-digit PIN. It holds health notes, so nothing personal goes in this public repo. `training.html`, its first address, redirects to it |
| `api.php` | The entire backend. Every app, every endpoint |
| `manifest-<app>.json` | PWA manifest, one per installable app |
| `sw.js` | Single service worker shared by all apps |
| `icons/` | Per-app SVG icons, plus 192/512 PNGs for older installers |
| `.well-known/assetlinks.json` | Links the site to its Android apps (repo `davenndotcomAndroid`). One entry per package ID, listing the upload key's and the Play signing key's SHA-256 fingerprints. Without a match, the Android app shows a browser address bar |
| `brand/` | RCS/SMS sender branding assets |
| `docs/` | `api.md` (generated reference) and public styled HTML doc pages |
| `tools/` | Repo tooling. Not deployed |
| `.claude/agents/` | Claude Code agent definitions (`xc-data-gatherer`). Not deployed |
| `CHANGELOG.md` | **Load-bearing** — edits here text and email subscribers. See Deploy |
| `.github/workflows/deploy.yml` | Lint, FTP deploy, changelog notification |
| `.env` | Credentials. Never deployed (excluded in the workflow) |
| `mannixbros.com/` | On the server only, not in this repo: the document root of mannixbros.com, the owner's brother's site, an addon domain on the same hosting account. It is deployed by the `davenn/mannixbros` repo with its own FTP login, which is locked to that folder. This repo's deploy leaves it alone because it only touches files listed in its own FTP state file: never create a `mannixbros.com/` path here, and never set `dangerous-clean-slate`, which would wipe it. PHP there runs as the same user as `api.php` and could read `.env` |
| `uploads/` | Server only, never in git or deployed. `tools/` holds Toolshare's public photos; `diy/` holds DIY Projects' private photos behind a deny-all `.htaccess` the API writes itself |

## App inventory

| App | File(s) | Tables | Auth |
|---|---|---|---|
| Home / notify | `index.html`, `notify.html` | `subscribers` `subscribe_attempts` | — |
| Meeting Cost Timer | `meetingtimer.html` | `meetings` | — |
| Track Timer | `tracktimer.html` | `track_sessions` | — |
| Toolshare | `toolshare.html` | `tb_users` `tb_tools` `tb_requests` `tb_sessions` `tb_friendships` | `X-Auth-Token` |
| Travel Buddy | `travelbuddy.html` (`flighttracker.html`, its first address, redirects to it), plus the native Android app in `davenndotcomAndroid/travelbuddy` | `ft_users` `ft_sessions` `ft_flights` `ft_trips` `ft_drives` | `X-Auth-Token` |
| Glucose | `glucose.html`, `bgcast.html`, `glucose-report.html` (unlisted snapshot, data built in) | `bg_readings` `bg_events` `bg_pump` `bg_pump_cursor` | `X-BG-Token` (read), `X-Admin-Secret` (ingest) |
| Confidence Pool | `nflpool.html` | `cp_weeks` `cp_games` `cp_entries` `cp_picks` `cp_players` `cp_pending` | `X-Admin-Secret` (admin only) |
| WildcatsXC | `wildcatsxc.html` | `xc_meets` `xc_athletes` `xc_results` `xc_pin_attempts` | `X-XC-PIN` (shared team PIN) on every endpoint |
| Daily Tasks | `dailytasks.html` | `dt_scores` `dt_tasks` | none for the leaderboard; `X-Auth-Token` (Toolshare accounts) for cross-device sync |
| DIY Projects | `diyprojects.html` | `diy_projects` `diy_photos` | `X-Auth-Token` (Toolshare accounts) on every endpoint; private per user, photos served only through `diy_photo` |
| Face Breaker | `facebreaker.html` | `fb_scores` | — |
| Ski Patrol | `merrychristmaserik.html` | `sk_scores` | — |
| Crumple | `crumple.html` | — | local only |
| Video Poker | `videopoker.html` (after changing a pay table or `evaluate()`, run `node tools/videopoker-check.mjs`) | — | local only |
| Reaction Test | `reactiontest.html` | `reaction_scores` | — |
| Pomodoro | `pomodoro.html`, `pomodoro-cast.html` | — | local only |
| Sign Spotter | `signspotter.html` | — | local only |
| Sign Buddy | `signbuddy.html`, plus `signbuddy/` (ASL Signbank clips, MediaPipe) | — | local only |
| Work Approver | `workapprover.html` (a joke: every photo is approved) | — | local only |
| Wi-Fi Chat | `wifichat.html` (phone to phone over WebRTC with no server, so it works offline; joined by scanning QR codes both ways) | — | local only |
| Cribbage | `cribbage.html` (scorekeeper for 2 or 3, a game against one or two computers, and online games against one or two friends, as three icon tabs), `cribbage-cast.html` (the board on a TV, framed by Sheepshead's Cast receiver) | `cr_games` `cr_log` `cr_push` `cr_vapid` (online only) | local only, except online games: a per-seat token in `X-CR-Token` |
| Buddy Brawl | `buddybrawl.html` (a fighting game with two modes, 1v1 and Party Brawl for up to eight: `?tv` is the big screen, which runs the game; without it the page is a phone controller; `?tv&phones` in a hidden frame runs a party with no TV). On the home grid but `noindex`, since its fighters are real people. `rumpus.html`, its first address, and `bonk.html`, once Bonk Arena, redirect to it | `bk_rooms` `bk_players` `bk_msgs` `bk_log` | `X-BK-Token`, a random per-phone token from `bk_new` / `bk_join`; no accounts |
| Sheepshead | `sheepshead.html` (4–6 phones, house rules, play money, bots in empty seats), `sheepshead-cast.html` (the TV table, with a join QR code) | `sh_games` `sh_log` `sh_push` | `X-SH-Token`, a random per-seat token from `sh_new` / `sh_join`; the TV's `sh_watch` needs only the code |
| Settlers of Silicon | `settlers.html` (a satirical settling game: against the computer, or online for 3-4 phones with bots in empty seats). Its rules are in the page and, for online games, in `api.php`; after changing either, run `node tools/test-settlers.mjs` | `st_games` `st_log` `st_push` (online only) | local only, except online games: a per-seat token in `X-ST-Token` |
| Bowl Buddy | `bowlbuddy.html` (8-bit football, Notre Dame vs. Iowa: against the computer, or two phones on one Wi-Fi network). On the home grid but `noindex`, since its players have real surnames. After changing its ENGINE block, run `node tools/test-bowlbuddy.mjs` | `bw_games` (two phones only) | local only, except two phones: a per-phone token in `X-BW-Token` |
| Solitaire | `solitaire.html` (three-card Klondike, one undo; score is seconds plus moves, lowest wins; plays offline and posts scores later) | `so_scores` | none |
| Cali's Movie List | `movielist.html` | `ml_movies` `ml_watched` `ml_draft_log` | — (anyone can add, remove or check off; drafts rate-limited per IP) |
| Gifts (unlisted) | `gifts.html` | `gf_people` `gf_ideas` `gf_scan_log` | — (one shared list, open to anyone with the link, kept under the owner's Toolshare account by `gfOwner()`) |
| Secret Santa | `secretsanta.html` | `ss_people` `ss_state` `ss_msgs` `ss_push` `ss_tries` | `X-SS-Token`, from name + 4-digit PIN; the organizer's account is made from `SS_ADMIN_PIN` |
| Build Buddy | `buildbuddy.html` | `tc_docs` `tc_auth` `tc_sessions` `tc_tries` | `X-TC-Token`, from a 6-digit PIN set on the page with the admin secret; `X-TC-Sync-Token` for the daily Claude update |
| Legal | `privacy.html`, `terms.html` | — | static |
| Finance | `finance.html` | `fn_vault` | `X-Admin-Secret` (the Stats secret; the vault is also encrypted in the browser with a key derived from it) |
| Stats | `stats.html`, plus the beacon on every page | `an_hits` `an_daily` `an_salt` `an_api` `an_ai` `an_fixed_costs` `an_cache` | `X-Admin-Secret` to read; beacon open |

## api.php

**A syntax error here takes down all twelve apps at once.** CI runs `php -l`
before deploying for exactly this reason. Never push PHP you have not linted.

- **Dispatch** is a flat sequence of guard clauses, not a router or a switch:
  ```php
  if ($method === 'GET' && $action === 'week') { ... exit; }
  ```
  `$action` comes from `?action=`. Each branch ends by echoing JSON and exiting.
  Add new endpoints in the same shape, grouped with their app's other branches.
- **Table prefixes** namespace each app: `tb_` Toolshare, `ft_` Travel Buddy,
  `bg_` glucose, `dt_` Daily Tasks, `diy_` DIY Projects, `cp_` Confidence Pool, `xc_` WildcatsXC,
  `ml_` Cali's Movie List, `cr_` Cribbage (online), `bk_` Buddy Brawl, `sh_` Sheepshead, `bw_` Bowl Buddy, `st_` Settlers of Silicon, `so_` Solitaire, `fn_` Finance, `gf_` Gifts, `ss_` Secret Santa, `sk_` Ski Patrol, `tc_` Build Buddy, `an_` analytics. Unprefixed tables (`meetings`, `track_sessions`, `subscribers`, `fb_scores`, `reaction_scores`)
  predate the convention — leave their names alone.
- **Schema is self-migrating.** Every request runs the `CREATE TABLE IF NOT
  EXISTS` block at the top of the file. To add a table, add it there. There are
  no migration files, so column *changes* to an existing table need a manual
  `ALTER` against the live DB — `CREATE TABLE IF NOT EXISTS` will not apply them.
- **Auth** is ten unrelated schemes, by design:
  - `X-Auth-Token` → two separate implementations that share the header name:
    `authUser()` / `requireAuth()` resolves it against `tb_sessions` (Toolshare
    supports multiple sessions per user), while `ftAuthUser()` /
    `ftRequireAuth()` resolves it against `ft_sessions` (kept as SHA-256), falling
    back to the old `token` column on `ft_users`. A Toolshare
    token is meaningless to Travel Buddy and vice versa. Daily Tasks'
    cross-device sync (`dt_get_tasks`, `dt_save_tasks`) reuses Toolshare
    accounts via `requireAuth()` — its leaderboard endpoints stay open.
    DIY Projects (`diy_*`) uses Toolshare accounts the same way, for every
    endpoint. `diy_photo` serves photo files only to their owner
  - `X-BG-Token` → `bgRequireRead()`, a single shared read token for glucose
  - `X-XC-PIN` → `xcRequirePin()`, one shared team PIN for every WildcatsXC
    endpoint, checked against `XC_PIN` in `.env` and rate-limited per IP in
    `xc_pin_attempts`. It guards minors' names, so it is never hardcoded
  - `X-CR-Token` → `crSeat()`, a seat in one online cribbage game: a random
    token `cr_new` / `cr_join` hand out, stored only as its SHA-256. No
    accounts; making and joining games is capped per IP in `cr_log`
  - `X-BK-Token` → `bkMe()`, one phone (or the TV) in a Buddy Brawl room: a random token
    `bk_new` / `bk_join` hand out, stored only as its SHA-256. The game itself
    never reaches the server; see External services for the WebRTC note
  - `X-SH-Token` → `shSeat()`, a seat in one Sheepshead game, from `sh_new` /
    `sh_join`, kept only as a SHA-256 hash inside the game's state. The TV's
    `sh_watch` is open to anyone with the game code, which is also the join
    code, and shows no cards. Bots move only when a phone or the TV polls
    (`shTick`), since nothing runs between requests
  - `X-ST-Token` → `stSeat()`, a seat in one online game of Settlers of Silicon,
    from `st_new` / `st_join`, kept only as a SHA-256 hash inside the game's
    state. Its bots move like Sheepshead's, when a phone polls (`stTick`)
  - `X-BW-Token` → `bwMe()`, one of the two phones in a Bowl Buddy game, from
    `bw_new` / `bw_join`, kept only as a SHA-256 hash. The game runs on the
    host's phone; the server introduces the phones and is the slow fallback
  - `X-TC-Token` → `tcRequire()`, a device signed in to Build Buddy with its
    PIN; `X-TC-Sync-Token` → `tcRequireSync()`, the daily scheduled Claude
    task that writes its activities and coach replies. Both kept as hashes
  - `X-Admin-Secret` → operator-only endpoints (ingest, notify, roster, purge),
    plus Stats and Finance, the owner's two unlisted apps
  - none → the leaderboard and timer apps write unauthenticated, and so do
    the page-view beacon `an_hit`, Cali's Movie List and Gifts (both by the
    owner's choice). `ml_draft` is a paid Claude call, so `mlDraftLimit()`
    caps it at 30 per IP per hour in `ml_draft_log` instead. Gifts' `gf_scan`
    is too, so `gfScanLimit()` caps it at 30 an hour for the whole list.
    Gifts was signed in with Toolshare accounts until the owner opened it;
    its rows still carry a `user_id`, which `gfOwner()` fills with the owner's
- **Endpoint comments already exist** above the non-obvious branches and explain
  intent, not mechanics. Read them before changing a branch, and keep the habit.

**Diagnostic endpoints get the admin guard too.** `cp_diag` returns
`PHP_VERSION`, `curl_version`, `open_basedir` and `SERVER_ADDR`. It holds no
credentials and no user data, which is why it was originally left open — but
that combination is reconnaissance, so it is admin-gated like the other
operator endpoints. Apply the same reasoning to anything new that reports on
the host rather than on the apps.

## Documentation

Docs come in two tiers, split by audience:

- **In the repo, for building.** `CLAUDE.md`, `docs/api.md` and
  [`docs/apps/`](docs/apps/) — one page per app, covering what a single
  endpoint cannot: how an app's parts fit together and why it behaves as it
  does. Read on GitHub or in an editor, never deployed. On GitHub the
  per-endpoint source links resolve to real lines in `api.php`, which is why
  it is the better surface for `api.md`.
- **On the site, for using.** `docs/*.html`, deployed, reachable from the
  `Docs` nav link → [`docs/index.html`](docs/index.html), which is the hub.

Both API references are **generated** from `api.php` by one script — do not
edit either by hand. Regenerate after touching `api.php`:

```
node tools/gen-api-docs.mjs          # rewrite docs/api.md and docs/api.html
node tools/gen-api-docs.mjs --check  # exit 1 if either is stale (what CI runs)
```

`docs/api.md` and `docs/api.html` come from a single parse, so the two cannot
drift from each other. Output must stay byte-identical between runs — never
put a timestamp or anything environment-dependent in it, or `--check` becomes
meaningless.

`docs/index.html`, `docs/architecture.html` and `docs/glucose-api.html` are
hand-written. When adding a hand-written doc page, link it from the hub and add
it to `sw.js`.

Nothing checks `docs/apps/` against the code, so when you change how an app
works, that is the file to update. Endpoint-level detail does not belong
there — it goes in a comment above the branch in `api.php`, which is what the
generated reference is built from.

### What the public pages deliberately leave out

`docs/architecture.html` is the public counterpart of this file, and it is
hand-written rather than derived from it **on purpose**: a redaction script
cannot judge new content, so anything added here would leak the moment it was
generated. Keeping the two separate means every public sentence was chosen.
When the architecture here changes, update that page by hand.

It omits, and should keep omitting: environment variable names, the
operator-secret header, which endpoints accept unauthenticated writes, where
credentials live and how they are loaded, deploy mechanics and server paths,
and the fact that one bad parse takes the whole API down.

`docs/api.html` omits every endpoint where `isOperator()` in the generator
returns true — anything admin-gated, plus anything named in the
`OPERATOR_ACTIONS` escape hatch. `docs/api.md` stays complete.

`OPERATOR_ACTIONS` is empty, and that is the healthy state. Needing an entry
means an endpoint is exposed in a way the code does not express — fix the
endpoint rather than hiding it from the page.

The generator parses the dispatch branches, the `CREATE TABLE` block, and **the
comment block directly above each branch**, which is where endpoint
descriptions come from. So document an endpoint by writing a comment next to
the code, not by editing Markdown. Roughly two thirds of the endpoints have one
today; the rest are listed under "Not yet described" at the bottom of the
generated file, which is the to-do list.

Because the parser relies on the file's shape, keep new branches in the exact
existing form — `if (...) {` starting at column 0, closing `}` at column 0.

The staleness check is its own CI job and does **not** gate the deploy: a stale
doc marks the commit red but never blocks a production fix.

## Front-end conventions

Every app file follows the same shape. Match it when adding or editing one.

- **Theme stamp before first paint** — an inline IIFE in `<head>` reads
  `localStorage['<app>_theme']`, falls back to `prefers-color-scheme`, and sets
  `data-theme` on `<html>`. This runs before any CSS so there is no flash of the
  wrong theme. Each app uses its own storage key.
- **Shared design tokens** — `--page`, `--surface`, `--surface-2`, `--border`,
  `--text-primary`, `--text-secondary`, `--text-muted`, defined under
  `:root, [data-theme="light"]` and redefined under `[data-theme="dark"]`.
  Status colors are deliberately *not* themed and are always paired with a word,
  so red/green distinctions survive colorblind vision.
- **DM Mono** from Google Fonts, preconnected, is the house typeface.
- **The house look.** Every app should look like part of the site, at the owner's
  request: the black 52px nav with the `davenndotcom` logo and theme switch, Syne
  for headings, `#0f0f0f` / `#f5f4f0` pages, bordered rounded boxes, and one
  accent color per app. Copy `sheepshead.html` when starting a new one.
- **API base** is inconsistent across apps — some use `/api.php`, some the
  absolute `https://davenn.com/api.php`. Both work. Follow whatever the file you
  are editing already does rather than normalizing it as a drive-by.

## PWA

An installable app needs three things in sync: `manifest-<app>.json`, an entry
in `icons/`, and **its path added to the `SHELL` array in `sw.js`**. Forgetting
the third is the usual bug — the app installs but will not open offline.

When changing anything cached, bump the `CACHE` constant in `sw.js`
(`davenn-v16` → `v17`) or clients keep serving the old assets. HTML is
network-first (always fresh, cache as offline fallback), everything else is
cache-first, and `/api.php` is never intercepted.

`SHELL` entries must be **real file paths**. `addAll()` rejects as a whole if
any one URL fails, so a directory URL like `/docs/` that depends on a server
index rule can silently leave every app uncached. Link to `/docs/` in markup;
precache `/docs/index.html`.

## Deploy

Push to `main` and that is the deploy. The workflow:

1. `php -l` every tracked `.php` file — a failure blocks the deploy
2. FTP **only the changed files** to `/public_html/`, excluding `.env`,
   `uploads/`, and git metadata
3. If the push changed `CHANGELOG.md`, POST the topmost `## ` entry to
   `?action=notify_subscribers`, which **texts and emails every subscriber**

**Consequence:** editing `CHANGELOG.md` sends real SMS to real people. Only add
an entry when an update is genuinely worth announcing, keep it SMS-short, and
add it at the top. Everything under the newest `## YYYY-MM-DD` heading goes out
verbatim.

The trigger is `git diff --name-only … | grep -qx 'CHANGELOG.md'`, so **any**
change to that file fires a send — including editing a comment or fixing a
typo in an old entry. It does not compare entries. A touch-up to the file
therefore re-sends whatever is currently at the top. Do not edit it for
anything other than announcing something.

Keep entries plain ASCII. An em dash, curly quote or emoji forces the text
into UCS-2, cutting a segment from 160 characters to 70 and roughly doubling
what the send costs. The body of an update text is the changelog entry
verbatim.

Per the owner's standing rule, **do not `git commit` unless asked for that
specific commit** — on this repo a commit to `main` is a production deploy.

## Configuration

`.env` sits beside `api.php` on the server and is parsed by hand at the top of
the file (not a library). It is excluded from deploys, so **server-side changes
must be made on the host** — pushing will not update it.

`DB_HOST` `DB_NAME` `DB_USER` `DB_PASS` · `UPLOAD_DIR` `UPLOAD_URL` ·
`MAIL_FROM` `MAIL_FROM_NAME` `MAIL_REPLY_TO` `APP_URL` ·
`TWILIO_ACCOUNT_SID` `TWILIO_AUTH_TOKEN` `TWILIO_FROM_NUMBER` ·
`ADMIN_SECRET` `BG_READ_TOKEN` `BG_TIMEZONE` · `TEST_PHONE` · `XC_PIN` · `GEOIP_DB` ·
`TMDB_API_KEY` · `GIFTS_USER_ID` · `SS_ADMIN_PIN`

`TEST_PHONE` is the one number `?action=resetTestPhone` may delete from
`subscribers`, in stored form (`+1` and ten digits). The repo is public, so it
lives only in the server `.env`. Unset, the endpoint does nothing.

`XC_PIN` is the WildcatsXC team PIN, for the same reason only in the server
`.env`. Unset, every WildcatsXC endpoint answers 503 — locked, not open.

`GIFTS_USER_ID` is optional: the Toolshare account id whose Gifts list is the
one shared list. Unset, `gfOwner()` uses the only account that has Gifts data,
which covers the owner's existing list; it must be set if a second account
ever had a Gifts list, or on a fresh database, or every Gifts call answers
503.

`SS_ADMIN_PIN` is the organizer's 4-digit Secret Santa PIN. The first
request after it is set makes the organizer's account (Davenn) with it; it is
only in the server `.env` because the repo is public. Unset, Secret Santa has
no organizer, so nobody can draw names or send notices.

`TMDB_API_KEY` is optional: a free TMDB API key (v3 key or v4 read access
token, either works) used to look up posters for movies added to Cali's Movie
List. Unset, added movies show their emoji, as before, and are filled in by
`ml_poster` once it is set. Server `.env` only.

`GEOIP_DB` is optional: the path to MaxMind's `GeoLite2-City.mmdb`. Unset, it
defaults to one level above the web root. The file is licensed, never
committed (`*.mmdb` is gitignored) and uploaded by hand; without it, page views
are stored with no location. See `docs/apps/stats.md`.

`ANTHROPIC_API_KEY` is read by `api.php` but is **not** in the local `.env` —
it exists only in the server copy. Vision features will fail when testing
against a local env file.

## External services

- **Anthropic API** — Toolshare's `tb_identify_tool` (photo → tool details),
  Confidence Pool's `cp_scan` (photo of a filled pick sheet → picks) and
  WildcatsXC's `xc_scan` (results PDF → runners and times), Cali's Movie
  List's `ml_draft` (title → year, emoji, tissue rating, vibe, tags), and
  Gifts' `gf_scan` (photo or screenshot of a list → items to check, built on
  `cp_scan`'s pattern and its `cpPrepareImage`; capped at 30 an hour for the
  whole list by `gfScanLimit()` in `gf_scan_log`). Uses `claude-opus-5`,
  `claude-opus-5-5` (WildcatsXC streamed, Movie List and Gifts, all with
  server-side refusal fallbacks) and `claude-haiku-4-5-20251001`.
- **TMDB** (`api.themoviedb.org`) — Cali's Movie List looks up the poster of
  each added movie by title and year (`mlTmdbPoster()`, from `ml_add`, and
  `ml_poster` for movies added before a key was set). Images are hotlinked
  from `image.tmdb.org`, as the built-ins' are, and the page footer credits
  TMDB as its terms require.
- **Wikipedia** (`en.wikipedia.org`) — the fallback for Movie List posters
  when TMDB cannot supply one (no key, or no poster): `mlWikiPoster()`
  searches for the film article and takes its lead image, hotlinked from
  `upload.wikimedia.org`. No key; it sends a descriptive User-Agent, as
  Wikimedia asks. `mlFindPoster()` tries TMDB first, then Wikipedia.
- **Twilio** — outbound SMS for subscriber notifications; inbound webhook at
  `?action=cp_sms` for Confidence Pool pick submission by text.
- **ESPN** (`site.api.espn.com`, `cdn.espn.com`) — unofficial, unauthenticated
  scores and schedule feed for Confidence Pool. It breaks without notice;
  `?action=cp_diag` probes the outbound path from the web host itself.
- **Web Push services** (Google FCM, Mozilla, Apple, Microsoft) — online
  Cribbage's, Sheepshead's and Settlers of Silicon's turn notifications, and Secret Santa's notices
  and messages (through the same `crPushSend`). `crPushSeat` POSTs encrypted messages
  straight to the endpoint each browser gave, only on the hosts
  `crPushHostOk` allows. The VAPID key is generated on first use and kept in
  `cr_vapid`, not `.env`, so there is nothing to configure.
- **Google Cast** — Sheepshead's Chromecast button is Google's Cast SDK
  (`cast_sender.js`, loaded only for the host of a running game in Chrome)
  launching a Cast app registered in the owner's Cast developer console,
  app ID `6FFA7BCC`, receiver `https://davenn.com/sheepshead-cast.html`. The
  game code reaches the TV in a Cast message, since a Cast app's URL is fixed.
  Buddy Brawl uses the same app and receiver page (`{ rumpus }` messages, its `?tv`
  page in a frame). Ski Patrol's cast button does too, and so does
  Cribbage's (`{ cr }` messages, drawn by `cribbage-cast.html` in a frame;
  `cast_sender.js` loads on the first tap, or at load once that phone has cast).
  Glucose does as well (`{ bg }` messages carrying the read token, its
  `bgcast.html` in a frame). Pomodoro casts with the Presentation API instead, which works
  only from Chrome on a computer.
  Pages that run on the TV (`sheepshead-cast.html` and what it frames) must
  not depend on CSS container units (`cqi`, `cqw`, `cqh`): a Chromecast's
  built-in browser ignores them, which once drew the table at zero size and
  card faces tiny. Size from `vw`/`vh` or a known width instead.
- **WebRTC, with no servers** — Buddy Brawl's phones talk to the TV, or to the phone running a party,
  directly over data channels. `RTC_CFG` lists **no STUN or TURN servers on
  purpose**: no third party sees anyone's address, which `privacy.html`
  promises, at the cost that only phones on one network connect directly.
  The rest fall back to `bk_relay` through `api.php`. Phones ask
  for the microphone on joining, only because browsers then
  reveal the phone's real local address; no sound is ever used. Do not add a public
  STUN server without updating the privacy page.
  Bowl Buddy's two phones connect the same way, falling back to `bw_sync`. It
  asks for the microphone only when someone taps "Faster link".
- **MileSplit** (`*.milesplit.com`) — WildcatsXC's `xc_milesplit` imports one
  meet from a link a coach pastes, through the same unofficial, unauthenticated
  performances API MileSplit's own results page loads. In the app it is **one
  link, one import**, never scheduled or retried, and PRO-only files are
  skipped. Outside the app, the owner allows **bulk gathering** for the team's
  own data: the `xc-data-gatherer` agent (`.claude/agents/`) reads team and
  meet pages to find the season's meets, and `tools/xc-import.mjs` imports a
  list of links through `xc_milesplit`, one at a time with a pause between.
  Both are run by a person, never on a schedule, and nothing saves until
  `--commit`. MileSplit's terms discourage scraping and the owner accepted
  that risk on these terms. Whatever reads MileSplit, never add anything that
  works around a block, rate limit, captcha, sign-in or paywall: stop and
  report instead. Like ESPN, it can break without notice.

## Analytics

Every page ends with an inline beacon that posts one anonymous page view to
`?action=an_hit`; `stats.html` reads it back through `an_stats`. **A new page
needs the beacon pasted before `</body>`** (copy it from any app), or it will
not be counted. `docs/api.html` gets it from the generator template.

It stores no IP, no cookie and no full user agent or referrer. Visitors are a
daily-salted hash, and city comes from a local GeoLite2 lookup. Keep it that
way: anything that would identify a person across days, or send visitor data
to a third party, contradicts `privacy.html`. Separately, a shutdown hook
counts every `api.php` request into `an_api`, so new endpoints are tracked
without doing anything. A branch can set `$an_skip` to leave its request
out: `cr_state` does for polls that find nothing new, which online cribbage
sends every few seconds. Details are in `docs/apps/stats.md`.

**Per-app view.** `stats.html` can narrow to one app, using the list in
`anApps()` in `api.php`: each app's pages, its actions, and a few counts from
its own tables. **A new app needs an entry there**, or its views show under
the raw page name and its endpoints only appear under "All apps". Those counts
are numbers only, never names or content.

**Costs.** Every Claude API call logs its token use through `anLogAi()` into
`an_ai`, and `stats.html` prices it with the table in `anAiPrice()`. **A new
Claude call needs an `anLogAi()` call after it**, and a new model needs a row in
`anAiPrice()`, or its cost shows as "no price". Twilio spend is read from
Twilio's own usage report, and fixed costs (hosting, domain) are entered on the
page.

## Rules of thumb

- Keep each app file self-contained. Resist extracting shared CSS or JS into a
  common file — independent deployability is the point of this architecture.
- Add backend behavior to `api.php` as a new guard clause; do not split the file.
- Lint PHP locally before pushing.
- Bump the `sw.js` cache version whenever cached assets change.
- Treat `CHANGELOG.md` as a send button.
