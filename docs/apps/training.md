# Training Coach

`training.html` · tables `tc_docs` `tc_auth` `tc_sessions` `tc_tries` · endpoints `tc_*`

One person's training log and coach: goals, a weekly check-in with pain scores,
a weekly plan, a momentum timeline, a body map, lifts and benchmarks. On the
home grid but `noindex`, and nothing loads without the PIN.

**This repo is public and the app holds health notes.** Never put anything
personal in the page, the API or these docs. It all lives in `tc_docs`.

## Signing in

The PIN is six digits, set on the page itself under "Set or change PIN" with the
admin secret (`tc_setup`), so nothing is added to `.env`. Setting it signs every
device out. A device stays signed in for a year (`localStorage['training_token']`).
The first setup also shows the **daily update key** once. It is stored as a
hash, so a lost key means ticking "Make a new daily update key".

## The daily update

The server never calls Strava, Hevy or Claude. A scheduled Claude task, which
has those connections, does it once a day:

1. `GET tc_sync`: the pain gate, unanswered messages, recent training
2. reads new activities from Strava and Hevy
3. `POST tc_sync`: the new activities, a short note for the Week tab, a reply
   if one is waiting, and a drafted week when it is time for one

It sends its key as `X-TC-Sync-Token`, saved as a network secret on the Claude
environment. If it stops running, the page says so after 36 hours. A draft
becomes the plan only when the person taps "Use this plan".

## The pain gate

`gate()` in the page and `tcGate()` in `api.php` hold the same rules, so change
both together. Any red flag bans running, jumping and court sports. Pain of 5 or
more bans jumping and court sports. Pain of 3 or more, or no clinician's
clearance, means hold. The page applies it the moment a check-in is saved, and
`tc_sync` refuses a draft that breaks it.

## Scores

Worked out in the page from the synced activities, never stored. 100 is the
hardest of the last 24 weeks. Runs, rides and sports use Strava's relative effort
within a sensible range per minute; lifting is scored by time. A Hevy workout
is matched to the Strava one that started within 150 minutes on the same day, so
it counts once. Hevy sets are mapped to body areas by exercise name (`MAP`).
Weekly miles come from the activities, and from `sync-miles` for weeks before
the first one.
