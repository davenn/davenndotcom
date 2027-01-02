# Travel Buddy

A personal log of flights and the trips they belong to, shown as a map, a list
of trips, yearly statistics and a timeline. It was called Flight Tracker, and
the tables and endpoints keep that app's `ft_` prefix.

**Files:** [`travelbuddy.html`](../../travelbuddy.html);
[`flighttracker.html`](../../flighttracker.html) redirects to it
**Tables:** `ft_users` `ft_sessions` `ft_flights` `ft_trips` `ft_drives`
**Auth:** account, `X-Auth-Token`

## Where flights come from

- **The Android app**, in `davenndotcomAndroid/travelbuddy`. It notices a
  flight from the phone's location, finds the flight number through FlightAware,
  and sends whole trips to `ft_sync_trip`.
- **By hand**, one at a time or as a CSV, on the page. The CSV import reads the
  account's flights first and skips any row with the same date and route as one
  already there, or as an earlier row in the file. If it cannot read them, it
  offers no import.

The phone works out everything itself. The server never receives a location,
only airports, dates, city names and miles, and `privacy.html` promises that.

## Sync

`ft_sync_trip` takes one whole trip and can be sent any number of times. The
phone resends when a flight number arrives later or a drive gets its
city name. Rules that matter:

- `client_id`, made on the phone, is what identifies a trip or a flight.
- A flight already logged by hand for the same day and route is joined to the
  trip, not duplicated, and what was typed by hand is kept.
- `source` is `auto` for flights the phone added. Only those are ever removed
  when the phone drops a flight or deletes a trip.
- A flight deleted on the page comes back if the phone sends that trip again.
  Delete it on the phone instead.

## Sessions

Each sign-in adds a row to `ft_sessions`, so the phone and the website stay
signed in together. The `token` column on `ft_users` is the older scheme, one
device at a time. It is still accepted so nobody was signed out, but nothing
writes to it.

## Flights

A flight is two airport codes, a date, and optional airline, seat class and
flight number. A flight that lands where it started is rejected. Deletion is
scoped by owner inside the `WHERE` clause, so a guessed id belonging to someone
else answers 404.

`ft_add_flights` skips rows that fail validation and counts what landed.
Compare `inserted` against what was sent.

`departed_at` and `arrived_at` are UTC and only known for flights the phone
matched, so "Hours in the air" says how many flights it covers.

## Endpoints

`ft_register` `ft_login` `ft_logout` `ft_flights` `ft_add_flight`
`ft_add_flights` `ft_delete_flight` `ft_trips` `ft_sync_trip`

Full detail in [`../api.md`](../api.md).

## Front-end notes

- Four views: Map, Trips, Stats, Timeline. Stats can be limited to one year.
- Distances use the haversine formula client-side; nothing is stored.
- Airport lookup is a bundled list, with a second, compact list for the smaller
  airports in and near the US that the Android app can detect.
- Token and user cached in `localStorage` as `ft_token` and `ft_user`.
