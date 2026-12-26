# Confidence Pool

An NFL confidence pool. Each player picks every game of the week against the
spread and assigns each pick a confidence value; a correct pick earns its
confidence, a wrong one earns nothing. Highest total wins the week.

**File:** [`nflpool.html`](../../nflpool.html)
**Tables:** `cp_weeks` `cp_games` `cp_entries` `cp_picks` `cp_players` `cp_pending`
**Auth:** open for reading and entering picks; operator endpoints need the admin secret

## Getting picks in

This is the part the app exists for, and there are three routes:

1. **Fill the sheet in the app** — pick and rank every game by hand, from
   `Make picks for Week N` under the board. It only appears once a sheet has
   set up the week, since there are no matchups or spreads to pick against
   before that, and it opens the same review grid as an upload with nothing
   filled in.
2. **Photograph a filled paper sheet** and upload it (`cp_scan`).
3. **Text a photo of the sheet in**, handled by `cp_sms` as a Twilio webhook.

Routes 2 and 3 both read the sheet with Claude, and neither saves anything
directly. The read result is staged in `cp_pending` behind a single-use
32-character token and the sender gets a link back to confirm or correct it
first. The reasoning is in the endpoint comment: a misread confidence number
costs more than a misread team name, and both happen.

A texted sheet gets two replies. Twilio gives up on a webhook after 15 seconds
and a sheet read takes longer, so `cp_sms` answers at once with a "reading it
now" TwiML reply, closes the connection, and keeps running; the review link
(or the failure) follows as a separate outbound text through the REST API.
Answering after the read instead shows up in Twilio's log as error 11200 and
the sender hears nothing.

Texting a sheet in maps a phone number to a player through `cp_players`. That
table is the one place a person is tied to a phone number, which is why the
roster endpoints are admin-guarded while nothing else in the pool is. The
linked name is only a fallback, though: the review form defaults to the name
written on the sheet, because one person often texts in sheets for several
players. The read prompt asks for a best guess at that name rather than a
blank, since unlike a confidence number it is checked by eye before saving.

### One number, two programs

The pool's inbound number is also the number update notifications are sent
from, so `cp_sms` sees traffic for both. `START` is the one keyword that has to
tell them apart: from a number in `cp_players` it resumes the pool; from any
other number it is an opt-in to update notifications, inserts the same
`subscribers` row the web form does, and replies with `optInMessage()` — the
confirmation text filed on the A2P campaign. Both opt-in routes call that one
function so the wording cannot drift.

### Saving over an existing sheet

`cp_save_entry` upserts on `(week_id, player_name)`, so entering a name that
already has a sheet replaces its picks rather than creating a second entry.
That is intended — re-uploading after fixing a misread row is the normal way
to correct an entry.

The review screen warns before it happens: it names the existing entry, says
how many picks would be lost, and relabels the button `Replace picks`. It does
not block, because replacing is usually what the person means to do.

The match is **case-insensitive and trimmed**, deliberately. MySQL's default
collation is case-insensitive, so `dave` and `Dave` are the same row to the
database; matching exactly here would let a lower-cased name overwrite a sheet
with no warning at all. The message shows the spelling already stored rather
than the one just typed, so the collision is obvious.

## Weeks and scoring

A week is a row in `cp_weeks` holding the games and the rule for pushes:
`push_rule` is `void` (a push earns nothing) or `award` (a push earns its
confidence). It defaults to `void` and is set per week when the week is
created, because the answer depends on which pool you are running.

Scores come from ESPN's public, undocumented feed. It is not a supported API
and it breaks without warning, so the code tries more than one endpoint and
more than one user agent before giving up. When scores stop updating,
`cp_diag` probes the outbound path from the web host itself — the one thing
that cannot be checked from a laptop. It is admin-guarded because its reply
describes the server.

## Endpoints

Public: `cp_week` `cp_weeks` `cp_scan` `cp_save_week` `cp_save_entry`
`cp_sms` `cp_pending` (GET and DELETE) `cp_entry` (DELETE) `cp_week` (DELETE)
Operator: `cp_roster` (GET and DELETE) `cp_purge_photos` `cp_diag`

Operator endpoints are excluded from the public reference. Full detail in
[`../api.md`](../api.md).

## Front-end notes

- Polls for score updates while a week is in progress (`schedulePoll`).
- Remembers who you are in `localStorage['nflpool_player']`, so returning to
  the board does not mean re-identifying yourself.
- Team logos are keyed off abbreviations normalised in `cpTeamAbbr()`, which
  exists because the feed is not consistent about them.
- A long press (or right-click) on a standings row opens a menu: **Edit
  picks** or **Delete picks**. Both sit behind the press because on a phone,
  next to a scrollable board, a single tap was too easy to hit by accident;
  delete then asks again. Keyboard: `E` edits, `Delete` deletes.
- **Editing** reuses the review grid with the saved picks filled in, and saves
  through `cp_save_entry` with the entry's id. That updates the sheet in place,
  so the name can be corrected too; renaming onto another player's sheet is
  refused (409) rather than replacing it. Picks stay editable after kickoff,
  the same as re-uploading a sheet always was.
- **Picking a number** — tapping a game's confidence box opens a grid of every
  number for the week, not a keyboard. Numbers used on another game are greyed
  out, cannot be tapped, and show the logo of the team they went to (or the
  matchup, if that game has no team marked). To move a number, clear it on the
  game that holds it first.
- **Team records** — each team's season record ("7-2") shows small beside
  its name in the pick grid (making, scanning or editing picks). The score
  refresh reads it off the same ESPN scoreboard and saves it in `cp_records`,
  one row per season and team, and `cp_week` adds `away_record` and
  `home_record` to each game. A sheet that is setting up a new week has no
  records yet, because there are no games to hang them on until it saves.
- Uploaded sheet photos accumulate; `cp_purge_photos` clears them.
- **Exporting a sheet** turns saved picks back into the paper sheet: same
  columns as the pool's printed sheet (date/time Pacific, favourite, underdog
  with "at" on the home side, spread, pick, score), the picked team circled
  and the confidence number in the PICK column. `Export sheet` sits at the
  foot of an expanded player. It is front-end only: the sheet is built into a
  hidden `#print-sheet` element and handed to `window.print()`, which is also
  where every browser and phone offers Save as PDF, so there is no PDF library.
  The document title is swapped for the dialog so the suggested file name reads
  like the pool's own (`2026 - Week 9 - Football Pool - Dave`). SCORE and TOTAL
  stay blank, as on a sheet when it is handed in.
