# Build Buddy

`buildbuddy.html` · tables `tc_docs` `tc_auth` `tc_sessions` `tc_tries` · endpoints `tc_*`

One person's training log and coach, in four tabs: Week (what was done
each day, the plan, a short pain check), Momentum (a timeline, a body map, activities), Goals and Coach. On the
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
   if one is waiting, new advice, goals the person asked for, and a drafted
   week when it is time for one

It sends its key as `X-TC-Sync-Token`, saved as a network secret on the Claude
environment. If it stops running, the page says so after 36 hours. A draft
becomes the plan only when the person taps "Use this plan".

## The week view

`rGlance()` draws a column a day: a block per activity, its height by time, red
for strength, blue for running, cardio and sport, grey for walks, and a dashed
block for each planned session not done. Tapping a day lists that day. The pain
gate shows at the top only when it says stop or back off; otherwise it sits in
the pain check at the bottom.

## The Coach tab

At the top, the advice from the last check-in (`advice`, or the daily note until
there is one). Below it, the message box: a message waits there, and can be
removed, until a daily update answers it. Answered ones move to Past messages.

## Goals

There are no fixed goal categories. A `goal-*` document holds what counts
toward it and how it is measured:

- `acts`: kinds of activity, as `keysOf()` names them (Run, Volleyball,
  Strength, Rehab...). The choices come from what has been logged
- `parts`: muscles, by their keys in `PART`. Any lifting that works one of them
  counts. With muscles picked, "Strength" means only that lifting
- `plus`, `minus`: ids of single activities counted or left out by hand, on the
  Momentum tab
- `m`: `{ type, target?, lift?, test?, unit? }`. `type` is `miles`, `hours`,
  `days` or `sets` (a week, averaged over 4), `lift` (top set of one Hevy
  exercise), `result` (a logged benchmark) or `none`

`counts()` decides whether an activity belongs to a goal and `track()` works out
its progress, both on the page; nothing derived is stored. A lift or result is
measured from where it stood when the goal was made, a weekly amount from zero.
Hours and sessions a week count only the picked activities, not lifting that
shares a muscle. The page has no form for goals: Claude
adds and changes them through `tc_sync` (`goals`, `remove_goals`), and the page
shows them, logs results and marks them achieved.

Results for a `result` goal are logged on the goal and saved as `bench-*`, in any
unit (`unit`). Ones saved before units were
stored get theirs from `TESTS`.

## The pain gate

`gate()` in the page and `tcGate()` in `api.php` hold the same rules, so change
both together. Any red flag bans running, jumping and court sports. Pain of 5 or
more bans jumping and court sports. Pain of 3 or more, or no clinician's
clearance, means hold. The scores come from the pain check on the Week tab, a `checkin-*` document.
The page applies them the moment one is saved, and
`tc_sync` refuses a draft that breaks it.

## Scores

Worked out in the page from the synced activities, never stored. 100 is the
hardest of the last 24 weeks. Runs, rides and sports use Strava's relative effort
within a sensible range per minute; lifting is scored by time. A Hevy workout
is matched to the Strava one that started within 150 minutes on the same day, so
it counts once. Hevy sets are mapped to body areas by exercise name (`MAP`).
`sync-miles`, weekly miles from before the first activity, is no longer shown.
