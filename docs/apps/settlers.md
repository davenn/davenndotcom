# Settlers of Silicon

A satirical settling-and-trading board game for three or four: cover a county
in data centers. First to 10 points. Against the computer, passing one phone
around, or online with a phone each.

**File:** [`settlers.html`](../../settlers.html)
**Tables:** `st_games` `st_log` `st_push` (online only)
**Auth:** online, a random per-seat token in `X-ST-Token`, handed out by
`st_new` and `st_join`. No accounts

## The rules, and our names for things

The classic rules, unchanged, with original names and art. Keep other games'
names, art and card names out of it.

| Ours | What it does |
|---|---|
| Land, power, water, influence, chips | the five resources (numbered 0 to 4) |
| Pipeline | land, power |
| Data center, 1 point | land, power, water, influence |
| Hyperscale campus, 2 points | 2 influence, 3 chips |
| Card | water, influence, chips |
| Protest | moves on a 7. Blocks a tile and takes a card; hands over 7 lose half |
| Lobbyist, rushed permit, tax break, corner the market, puff piece | the five cards |
| Longest pipeline (5+), biggest lobby (3+) | 2 points each |

## Two copies of the rules

The ENGINE block in the page runs offline games. The ST-ENGINE block in
`api.php` runs online ones, function for function. The page also uses its copy
online, only to show where you may build.

```
node tools/test-settlers.mjs
```

plays whole games in the page's engine, records every random number, replays
them in PHP and compares every step, computer players included. Needs `php`.

## Online

Built like [Sheepshead](sheepshead.md): one JSON document per game, changed under
a row lock; bots fill empty seats and move when a phone polls (`stTick`), one
move per look; leaving hands your seat to a bot, and joining takes one over; a
four-digit code from `siteCode()`.

- `stView` sends each phone its own cards. Everyone else's are counts, and a
  stolen card is named only to the two players involved.
- **Trading.** `offer` puts one on the table. Bots answer at once. People who
  can pay are asked; people who can't are not, and the offerer is never told
  which. The offerer picks among the yeses with `deal`. Any other move by them
  withdraws it. A bot's offer waits up to 20 seconds (`ST_ANSWER`) for people.
- Notifications (`stNotify`): your roll, placing at the start, giving up cards,
  an offer for you, and who won.

`localStorage`: `settlebuddy-v1` (an offline game) and `settlebuddy-v1-who`,
`st_net` (the online seat), `st_name`, `st_push`.
