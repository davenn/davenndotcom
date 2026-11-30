# Gifts

A list of the people you buy for and the gift ideas you have for each
of them. Every idea moves from **idea** to **bought** to **given**, and given
gifts are kept, so next year's list can avoid repeats. It is meant to stay
simple: a person is just a name, and each card shows only that person's ideas.

**File:** [`gifts.html`](../../gifts.html)
**Tables:** `gf_people`, `gf_ideas`, `gf_scan_log`
**Auth:** none. One shared list, open to anyone with the link (`gfOwner()`)

## Unlisted, and open

Like `stats.html`, it is deliberately not on the home grid, and it carries
`noindex, nofollow`. That is now the only thing keeping it out of view: by the
owner's choice there is no sign-in, so anyone who has the link can see and
change the list, including the people the gifts are for. The page is counted
by the analytics beacon, and its endpoints appear in the public
`docs/api.html`.

## Whose list it is

Gifts used to sign in with a Toolshare account and keep a list per account,
and the tables still have a `user_id` on every row. Now every endpoint works on
one list, the one kept under the owner's account, which `gfOwner()` in
`api.php` finds: `GIFTS_USER_ID` from the server `.env` if set, else the only
account that has ever had Gifts data. So the list the owner built while signed
in became the shared list with no setup. If a second account ever had a Gifts
list, or on a fresh database, `gfOwner()` cannot tell and every call answers
503 until `GIFTS_USER_ID` is set. Any other account's old list stays in the
tables, unreachable from the page.

The page keeps the last list it loaded in `localStorage` (`gifts_cache`) so it
opens instantly and offline; a copy saved while it still had accounts is shown
too, since it is the same list. Toolshare and Daily Tasks sign-ins
(`tb_token`) are left alone: the page no longer reads them.

Photo reading (`gf_scan`) is the one paid call, so `gfScanLimit()` caps it at
30 an hour for the whole list rather than per address, which cannot be dodged
by changing address.

## Christmas dress

From 15 November to 6 January the head script adds `xmas` to `<html>`, and the
page dresses up: a candy-stripe under the nav, holly beside the title, a pine
wash in the background, a flip-clock countdown right-aligned on the title's
line (two split-flap digit tiles and "days" under them, counting calendar days
to the 25th, flipping in on load and again at midnight; hidden 26 Dec to 6
Jan, and on Christmas Day a red "Merry Christmas" line shows above the title
instead; there is no line above the title the rest of the time), and a light snowfall of
small dots behind everything (about 22 on a phone, 40 wider). The snow is
skipped for `prefers-reduced-motion`. It is decoration only: status colours,
layout and behaviour do not change, and the rest of the year the page is plain,
since the list is also used for birthdays.

## Installing

The nav has an install icon whenever the page is open in a browser, and hides
it once Gifts runs as the installed app. Where the browser offers its own
install prompt (Chrome, Edge, Android) the icon opens it; elsewhere (iPhone and
iPad, Safari, Firefox) it opens a short sheet with the steps to add it by hand,
such as Share, then Add to Home Screen on iOS.

## Data

`gf_people` holds a name. It also has a `note` and a `birthday` (`MM-DD`)
column, and `gf_person_save` still accepts both, but the page stopped
collecting them when it was simplified to name-only, so it sends neither and
they stay empty. Renaming a person from the page clears them if they were set.
`gf_ideas` holds a title, an http(s) link, an optional price, a note and the
status. `status_at` changes only when the status does, so editing a given
gift's note keeps the date it was given. Removing a person removes their ideas
through the foreign key, and deleting a Toolshare account removes the lot.

`gf_list` returns everything in one call and the page groups ideas under people
itself. The last copy is cached in `localStorage` (`gifts_cache`, tagged with
the user id) so the page opens instantly and can be read offline. Writes need
the network; each returns the saved row and the page swaps it in.

## On the page

**Layout.** On a phone: four stats in a row, then search, filter, the
add-a-person icon (a person with a plus, in the accent colour) and the
add-a-list icon, then the people as small cards, two to a row (three from 640px).
From 1000px it follows the WildcatsXC meets view: stats and controls sit in a
280px column on the left that stays in view while scrolling, and the cards fill
the right. People are always in name order.

- **A card** is a drop-down with no arrow or buttons on it. Closed, it shows
  only the person's name and, right-aligned on the same line, 💡 and the
  number of open ideas, then a green ✓ and the number bought but not yet
  given, then what has been spent on them this year: the prices of their
  bought and given gifts, dated by when each was bought or given (the same
  rule as "spent in" at the top), rounded to whole dollars (each left out at
  zero); tap the name to open it to one line per
  idea and an add box at the bottom. **Hold** the card (500 ms, or right-click
  on a computer) to rename or remove the person; a hold on the card's own
  controls (status pills, idea names, links, the add box) does not count, and
  moving the finger, as in a scroll, cancels it. Cards start closed, and which are open is remembered
  per device in `localStorage` (`gifts_open`). A search opens every matching
  card without changing what is remembered, and adding a person, or moving an
  idea to someone, opens that person's card.
- **Status pill** on each idea is a button that cycles idea → bought → given →
  idea. An open idea shows only a 💡, to keep cards narrow; bought and given
  keep their word, because they are the coloured states and colour is never
  shown alone. Tapping the idea's name opens the edit window: the
  name as its top line, link and price on one line, and notes that start as
  one line and grow. Status and person are not in it: the slide and the pill
  set the status, an idea stays with the person it was added under (to move
  one, add it again under the other person and delete this one), and a save
  keeps both as they are. The 🗑 deletes after a confirm, Save (at the end of the notes line, not on
  a line of its own) saves, and
  a tap outside or a swipe down closes without saving (every dialog on the page
  closes that way). Every dialog is centred in the visible part of the screen,
  which `window.visualViewport` gives as `--vv-top` / `--vv-bottom`, so when
  the phone keyboard opens it moves up above it rather than behind it, and
  scrolls if it no longer fits. A link shows as an accent-coloured chip with an open-in-new icon at the
  end of the row, sized for a thumb; tapping it opens the link in a new tab.
- **Slide** an idea to the right to mark it bought, or a bought one to the
  left to put it back to an idea. Green with "Bought" (or "Idea") shows behind
  the row as it moves; past the threshold (40% of the row, at most 90px) it
  commits, short of it it springs back. A drag that starts mostly up or down
  stays a scroll, and ideas under Given before do not slide. Marking a bought
  gift as given is still a tap on its pill.
- **Quick add** takes a line of text and adds it on Enter; there is no button. A pasted link becomes the idea's link and
  the rest of the line its name; a bare link is named after its site until
  edited.
- **Add a list** (the list-with-plus icon beside the add-a-person icon) takes many ideas
  at once: paste lines or pick a text file, and choose someone on the list or
  **+ New person**. One idea per line; list markers (`- `, `* `, `1. `, `[ ] `)
  are dropped, a link is picked up as in quick add, and a `$25` on the line
  becomes the price. Blank lines, repeats, and names the person already has as
  a current idea are skipped, and the count says how many. Up to 100 lines at
  a time. There is no bulk endpoint: the page creates the person if needed,
  then saves each line through `gf_idea_save` in order, so if one fails the
  lines not yet saved stay in the box to try again, now aimed at the person
  already created.
- **A photo or screenshot of a list** can go in the same box: **Or pick a
  photo or file** takes an image as well as a text file (on a phone that
  includes taking a photo). The page shrinks it to a 1568px JPEG, which also
  turns an iPhone HEIC into something the server takes, and sends it to
  `gf_scan`. That reads it with Claude the way Confidence Pool's `cp_scan`
  reads a pick sheet: one image, a JSON-schema answer, the photo never written
  to disk, token use logged with `anLogAi()`. It saves nothing. The items come
  back as lines in the box (`Fuzzy socks $12`, `Candle https://…`), followed
  by a short note to check them, and only **Add** saves them. A photo with no
  list says so. The list can scan 30 photos an hour (`gf_scan_log`; see above).
- **No gift / Got one** filters on whether a person has an idea marked
  bought (and not yet given). Given gifts fold into "Given before" under each
  person, newest first.
- **Spent in YEAR** adds the price of everything marked bought or given during
  the current calendar year, rounded to the dollar. The filter is remembered
  per device under `gifts_filter`.
