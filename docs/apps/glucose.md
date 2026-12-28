# Glucose

A dashboard over continuous glucose monitor readings, plus a way to annotate
why a stretch of the graph looked the way it did.

**Files:** [`glucose.html`](../../glucose.html) (dashboard), [`bgcast.html`](../../bgcast.html) (display view), [`glucose-report.html`](../../glucose-report.html) (clinic report snapshot)
**Tables:** `bg_readings` `bg_events` `bg_pump` `bg_pump_cursor`
**Auth:** a shared read token — `X-BG-Token` or `?token=`; ingest needs the admin secret
**Public API page:** [`../glucose-api.html`](../glucose-api.html)

## Why readings are stored at all

Dexcom's Share API only ever serves a rolling 24-hour window. Anything older
is simply gone. So a poller pushes readings into `bg_readings` through
`bg_ingest`, and everything the app shows is served from storage — no request
from a reader ever reaches the CGM vendor.

`bg_ingest` is idempotent on purpose. The poller deliberately re-sends an
overlapping window, and replaying it refreshes rows that already exist rather
than duplicating them. That makes a missed run self-healing instead of
something to reconcile by hand.

### When the push is blocked, the store pulls

On Dec 8 and again on Dec 20, 2026, the hosting answered the poller's pushes
with a bot-check web page instead of running `api.php`, for most of a day each
time. Nothing was saved, though the poller kept reading Dexcom fine. Calls in
the other direction, from `api.php` out to the poller, kept working.

So the poller also keeps everything it read from Dexcom in the last 24 hours in
memory, whether or not the push landed, and serves it at
`GET <poller>/readings?since=<newest stored>` (admin secret). `bg_latest` and
`bg_embed` pull from it when the newest stored reading is over 10 minutes old,
at most once a minute, and `bg_refresh` always pulls after its poll. A pull is
answered from memory, so it never adds a request to Dexcom. While pushes work,
nothing is pulled at all.

The limit is that something has to ask: with the push blocked, the gap closes
when a page or display next loads. The poller holds 24 hours, but a restart
empties that, and Share itself reaches back only about 14 hours, so a blocked
push nobody looks at for longer than that still loses the oldest readings. The
pull URL is derived from `BG_POLL_URL` by swapping its `/poll` for `/readings`.

## Reading the data

| Endpoint | For |
|---|---|
| `bg_latest` | the newest reading, with `minutes_ago` |
| `bg_history` | a window of readings for the curve |
| `bg_daily` | per-day rollup for the calendar view |
| `bg_embed` | plain text, for devices that cannot parse JSON |
| `bg_export` | every reading for up to 180 days, for clinic reports and time-of-day profiles |
| `bg_pump` | insulin pump records overlapping a window, up to 90 days |

`bg_latest` returns `minutes_ago` rather than leaving the caller to work it
out, because the decision every display has to make is whether the number has
gone stale. An old reading presented as current is worse than no reading.

`bg_embed` exists for microcontrollers. Trend is an integer following Dexcom's
own ordering, so a device can index an arrow glyph straight off it:

```
0 unknown · 1 up-up · 2 up · 3 up-45 · 4 flat · 5 down-45 · 6 down · 7 down-down
```

`mgdl` of 0 means nothing is stored yet — distinct from a real low.

## Insulin pump data

Levi's Omnipod 5 uploads to Glooko by itself, roughly hourly. The davenn-mcp
poller (the same service that reads Dexcom Share) signs in to that Glooko
account every 30 minutes and pushes what it finds to `bg_pump_ingest`:
boluses with insulin delivered and carbs entered, basal segments, suspends,
pod events, alarms, and Omnipod 5 mode intervals (automated, limited, manual,
activity) with automated-delivery bars.

- Glooko has no public API for individuals. The poller uses the unofficial one
  Glooko's own apps use, following the contracts the Nightscout community
  tested in nightscout-connect. It can break without notice, like Share.
- Pump times arrive as the pump's local clock marked as UTC. The poller turns
  them into real UTC with `GLOOKO_TIMEZONE` before they are stored.
- `bg_pump.raw` keeps each record exactly as Glooko sent it, so a wrong
  mapping can be fixed from what is stored rather than fetched again.
- Each feed's cursor lives in `bg_pump_cursor`, saved in the same transaction
  as its records. The poller's host sleeps and restarts; a restart resumes.
- Mode intervals are redrawn on every sync, so for those the poller replaces a
  two-day window instead of upserting.
- A rejected Glooko password, or a request for two-factor sign-in, stops the
  pump sync until someone fixes it. It is never retried, so the account cannot
  be locked out by the poller.

## Days and time zones

`bg_daily` groups into local days from a timezone name (`BG_TIMEZONE`) so it
follows daylight saving, using today's offset across the whole window. A day
either side of a DST change can land in the neighbouring bucket. That is a
deliberate trade: it is fine for a dashboard and avoids depending on MySQL's
timezone tables being loaded, which on shared hosting they often are not.

## Events

`bg_events` holds human annotations — a tagged span of time with an optional
note, answering "why did it look like that". Events can be open-ended (a start
with no end). Tags come from a fixed vocabulary in `bgEventTags()` rather than
free text, so they stay groupable.

## Front-end notes

- The token is entered once and kept in `localStorage['bg_token']`, shared with
  the [API console page](../glucose-api.html) so it carries over.
- The client passes it as `?token=`, not the header — both are accepted.
- Range switcher is 3H / 6H / 12H / 24H; the curve is hand-drawn SVG.
- Shows time in range, excursions, and current-run / longest-run figures.
- `bgcast.html` is the view for a wall display or cast target: the number
  first, then the 24-hour chart with boluses, time in range, the day's insulin
  and the last 7 days. It polls glucose each minute and the pump every ten.
- The Cast button uses the same registered Cast app as the games (`6FFA7BCC`,
  receiver `sheepshead-cast.html`), so it works from Chrome on Android as well as
  a computer. The phone sends `{ bg: { token, tz } }`, the receiver shows
  `bgcast.html` in a frame and hands it the token, and the TV fetches readings on
  its own from then on. The token is held in memory on the TV, never stored.
- A **Reports** card, shown once unlocked, links to `glucose-report.html`.

The app draws boluses on the glucose chart itself, as bars standing on the
floor of the plot behind the line: bar height is units, the number below is
carbs. Filled bars had carbs entered and outlined ones did not, which is not
the same as a correction, since food can go unentered. Crowded labels are
dropped, largest bolus kept; pointing at a bar gives its details. The newest
stretch is hatched when the pump data does not reach it yet, so a late upload
is not mistaken for no insulin. The Insulin
panel below is laid out like Time in range and covers one calendar day, whatever
window is picked: today, or yesterday until today's first upload.
`bg_pump` is optional to the page, so a failure there hides only
the bars and the panel. Insulin the Omnipod 5 delivers
automatically is not in the bolus totals. Glooko states it only as an amount per
calendar day (`day_basal`, beside `day_bolus`), so it is shown
in Last 14 days, as a basal and bolus bar under each day's glucose. The average
there counts finished days only.

Glooko sends insulin on board with every bolus (`detail=1` on `bg_pump`): the
pump's own figure, before counting that bolus. The app shows it per bolus,
always with its time. It does not estimate a live figure, on purpose. Pump data arrives
up to an hour or more late and leaves out automatic insulin, so an estimate
would read low just when someone was deciding on another dose.

## Clinic report

`glucose-report.html` is a fixed snapshot for an endocrinology visit
(Sep 17 - Nov 24, 2026): consensus CGM metrics, an ambulatory glucose profile,
lows and highs, weekly trend and a day calendar. **Its numbers are built into the
page**, by the owner's choice, so unlike the dashboard it needs no token: anyone
with the URL can read it, and the data is in this public repo's history. It is
`noindex`, not on the home grid and not in the service worker's `SHELL`.

The numbers were worked out from every reading via `bg_export`, and the page's
drawings use d3 from jsDelivr. To make a new report, regenerate the page from a
fresh export rather than editing the numbers by hand.
- Panel open/closed state persists under `bg_panel_*` keys.
