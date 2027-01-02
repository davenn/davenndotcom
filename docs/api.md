# API reference

<!-- Generated from api.php by tools/gen-api-docs.mjs. Do not edit by hand.
     Endpoint descriptions come from the comment block above each branch in
     api.php — edit them there and regenerate. -->

Every app on davenn.com is served by a single `api.php`. Endpoints are selected
by an `action` query parameter and always return JSON.

```
GET|POST|DELETE  /api.php?action=<action>
```

**166 endpoints · 74 tables**

## Endpoints at a glance

| Action | Method | App | Auth |
|---|---|---|---|
| [`clear_week`](#delete-actionclear_week) | DELETE | Meeting Cost Timer | None |
| [`save`](#post-actionsave) | POST | Meeting Cost Timer | None |
| [`week`](#get-actionweek) | GET | Meeting Cost Timer | None |
| [`clear_track_sessions`](#delete-actionclear_track_sessions) | DELETE | Track Timer | None |
| [`delete_track_session`](#delete-actiondelete_track_session) | DELETE | Track Timer | None |
| [`save_track_session`](#post-actionsave_track_session) | POST | Track Timer | None |
| [`track_sessions`](#get-actiontrack_sessions) | GET | Track Timer | None |
| [`tb_accept_invite`](#post-actiontb_accept_invite) | POST | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_add_tool`](#post-actiontb_add_tool) | POST | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_delete_tool`](#delete-actiontb_delete_tool) | DELETE | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_edit_tool`](#post-actiontb_edit_tool) | POST | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_friends`](#get-actiontb_friends) | GET | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_identify_tool`](#post-actiontb_identify_tool) | POST | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_invite_preview`](#get-actiontb_invite_preview) | GET | Toolshare | None |
| [`tb_login`](#post-actiontb_login) | POST | Toolshare | None |
| [`tb_logout`](#post-actiontb_logout) | POST | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_my_invite`](#get-actiontb_my_invite) | GET | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_my_tools`](#get-actiontb_my_tools) | GET | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_register`](#post-actiontb_register) | POST | Toolshare | None |
| [`tb_remove_friend`](#delete-actiontb_remove_friend) | DELETE | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_request`](#post-actiontb_request) | POST | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_request_count`](#get-actiontb_request_count) | GET | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_requests`](#get-actiontb_requests) | GET | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_respond_request`](#post-actiontb_respond_request) | POST | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_return_tool`](#post-actiontb_return_tool) | POST | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_tag_suggestions`](#get-actiontb_tag_suggestions) | GET | Toolshare | Toolshare account — `X-Auth-Token` |
| [`tb_tools`](#get-actiontb_tools) | GET | Toolshare | Toolshare account — `X-Auth-Token` |
| [`ft_add_flight`](#post-actionft_add_flight) | POST | Travel Buddy | Travel Buddy account — `X-Auth-Token` |
| [`ft_add_flights`](#post-actionft_add_flights) | POST | Travel Buddy | Travel Buddy account — `X-Auth-Token` |
| [`ft_delete_flight`](#delete-actionft_delete_flight) | DELETE | Travel Buddy | Travel Buddy account — `X-Auth-Token` |
| [`ft_flights`](#get-actionft_flights) | GET | Travel Buddy | Travel Buddy account — `X-Auth-Token` |
| [`ft_login`](#post-actionft_login) | POST | Travel Buddy | None |
| [`ft_logout`](#post-actionft_logout) | POST | Travel Buddy | Travel Buddy account — `X-Auth-Token` |
| [`ft_register`](#post-actionft_register) | POST | Travel Buddy | None |
| [`ft_sync_trip`](#post-actionft_sync_trip) | POST | Travel Buddy | Travel Buddy account — `X-Auth-Token` |
| [`ft_trips`](#get-actionft_trips) | GET | Travel Buddy | Travel Buddy account — `X-Auth-Token` |
| [`bg_daily`](#get-actionbg_daily) | GET | Glucose | Glucose read token — `X-BG-Token` or `?token=` |
| [`bg_embed`](#get-actionbg_embed) | GET | Glucose | Glucose read token — `X-BG-Token` or `?token=` |
| [`bg_event_delete`](#delete-actionbg_event_delete) | DELETE | Glucose | Glucose read token — `X-BG-Token` or `?token=` |
| [`bg_event_save`](#post-actionbg_event_save) | POST | Glucose | Glucose read token — `X-BG-Token` or `?token=` |
| [`bg_events`](#get-actionbg_events) | GET | Glucose | Glucose read token — `X-BG-Token` or `?token=` |
| [`bg_export`](#get-actionbg_export) | GET | Glucose | Glucose read token — `X-BG-Token` or `?token=` |
| [`bg_history`](#get-actionbg_history) | GET | Glucose | Glucose read token — `X-BG-Token` or `?token=` |
| [`bg_ingest`](#post-actionbg_ingest) | POST | Glucose | Admin — `X-Admin-Secret` |
| [`bg_latest`](#get-actionbg_latest) | GET | Glucose | Glucose read token — `X-BG-Token` or `?token=` |
| [`bg_pump`](#get-actionbg_pump) | GET | Glucose | Glucose read token — `X-BG-Token` or `?token=` |
| [`bg_pump_ingest`](#post-actionbg_pump_ingest) | POST | Glucose | Admin — `X-Admin-Secret` |
| [`bg_refresh`](#post-actionbg_refresh) | POST | Glucose | Glucose read token — `X-BG-Token` or `?token=` |
| [`cp_diag`](#get-actioncp_diag) | GET | Confidence Pool | Admin — `X-Admin-Secret` |
| [`cp_entry`](#delete-actioncp_entry) | DELETE | Confidence Pool | None |
| [`cp_pending`](#delete-actioncp_pending) | DELETE | Confidence Pool | Single-use link token — `?token=` |
| [`cp_pending`](#get-actioncp_pending) | GET | Confidence Pool | Single-use link token — `?token=` |
| [`cp_purge_photos`](#post-actioncp_purge_photos) | POST | Confidence Pool | Admin — `X-Admin-Secret` |
| [`cp_roster`](#delete-actioncp_roster) | DELETE | Confidence Pool | Admin — `X-Admin-Secret` |
| [`cp_roster`](#get-actioncp_roster) | GET | Confidence Pool | Admin — `X-Admin-Secret` |
| [`cp_save_entry`](#post-actioncp_save_entry) | POST | Confidence Pool | None |
| [`cp_save_week`](#post-actioncp_save_week) | POST | Confidence Pool | None |
| [`cp_scan`](#post-actioncp_scan) | POST | Confidence Pool | None |
| [`cp_sms`](#post-actioncp_sms) | POST | Confidence Pool | None |
| [`cp_week`](#delete-actioncp_week) | DELETE | Confidence Pool | None |
| [`cp_week`](#get-actioncp_week) | GET | Confidence Pool | None |
| [`cp_weeks`](#get-actioncp_weeks) | GET | Confidence Pool | None |
| [`xc_match`](#post-actionxc_match) | POST | WildcatsXC | WildcatsXC team PIN — `X-XC-PIN` |
| [`xc_meet`](#delete-actionxc_meet) | DELETE | WildcatsXC | WildcatsXC team PIN — `X-XC-PIN` |
| [`xc_meet`](#get-actionxc_meet) | GET | WildcatsXC | WildcatsXC team PIN — `X-XC-PIN` |
| [`xc_meets`](#get-actionxc_meets) | GET | WildcatsXC | WildcatsXC team PIN — `X-XC-PIN` |
| [`xc_milesplit`](#post-actionxc_milesplit) | POST | WildcatsXC | WildcatsXC team PIN — `X-XC-PIN` |
| [`xc_results`](#get-actionxc_results) | GET | WildcatsXC | WildcatsXC team PIN — `X-XC-PIN` |
| [`xc_save_meet`](#post-actionxc_save_meet) | POST | WildcatsXC | WildcatsXC team PIN — `X-XC-PIN` |
| [`xc_scan`](#post-actionxc_scan) | POST | WildcatsXC | WildcatsXC team PIN — `X-XC-PIN` |
| [`xc_schools`](#get-actionxc_schools) | GET | WildcatsXC | WildcatsXC team PIN — `X-XC-PIN` |
| [`dt_get_tasks`](#get-actiondt_get_tasks) | GET | Daily Tasks | Toolshare account — `X-Auth-Token` |
| [`dt_save`](#post-actiondt_save) | POST | Daily Tasks | None |
| [`dt_save_tasks`](#post-actiondt_save_tasks) | POST | Daily Tasks | Toolshare account — `X-Auth-Token` |
| [`dt_week`](#get-actiondt_week) | GET | Daily Tasks | None |
| [`diy_add_project`](#post-actiondiy_add_project) | POST | DIY Projects | Toolshare account — `X-Auth-Token` |
| [`diy_delete_photo`](#delete-actiondiy_delete_photo) | DELETE | DIY Projects | Toolshare account — `X-Auth-Token` |
| [`diy_delete_project`](#delete-actiondiy_delete_project) | DELETE | DIY Projects | Toolshare account — `X-Auth-Token` |
| [`diy_edit_project`](#post-actiondiy_edit_project) | POST | DIY Projects | Toolshare account — `X-Auth-Token` |
| [`diy_photo`](#get-actiondiy_photo) | GET | DIY Projects | Toolshare account — `X-Auth-Token` |
| [`diy_project`](#get-actiondiy_project) | GET | DIY Projects | Toolshare account — `X-Auth-Token` |
| [`diy_projects`](#get-actiondiy_projects) | GET | DIY Projects | Toolshare account — `X-Auth-Token` |
| [`diy_set_cover`](#post-actiondiy_set_cover) | POST | DIY Projects | Toolshare account — `X-Auth-Token` |
| [`diy_upload_photo`](#post-actiondiy_upload_photo) | POST | DIY Projects | Toolshare account — `X-Auth-Token` |
| [`fb_leaderboard`](#get-actionfb_leaderboard) | GET | Face Breaker | None |
| [`fb_save_score`](#post-actionfb_save_score) | POST | Face Breaker | None |
| [`sk_board`](#get-actionsk_board) | GET | Ski Patrol | None |
| [`sk_save`](#post-actionsk_save) | POST | Ski Patrol | None |
| [`clear_reaction_week`](#delete-actionclear_reaction_week) | DELETE | Reaction Test | None |
| [`reaction_week`](#get-actionreaction_week) | GET | Reaction Test | None |
| [`save_reaction`](#post-actionsave_reaction) | POST | Reaction Test | None |
| [`ml_add`](#post-actionml_add) | POST | Movie List | None |
| [`ml_delete`](#post-actionml_delete) | POST | Movie List | None |
| [`ml_draft`](#post-actionml_draft) | POST | Movie List | None |
| [`ml_movies`](#get-actionml_movies) | GET | Movie List | None |
| [`ml_poster`](#post-actionml_poster) | POST | Movie List | None |
| [`ml_watch`](#post-actionml_watch) | POST | Movie List | None |
| [`join_find`](#get-actionjoin_find) | GET | Join Codes | None |
| [`cr_join`](#post-actioncr_join) | POST | Cribbage | None |
| [`cr_move`](#post-actioncr_move) | POST | Cribbage | Cribbage seat token — `X-CR-Token` |
| [`cr_new`](#post-actioncr_new) | POST | Cribbage | None |
| [`cr_push`](#post-actioncr_push) | POST | Cribbage | Cribbage seat token — `X-CR-Token` |
| [`cr_push_key`](#get-actioncr_push_key) | GET | Cribbage | None |
| [`cr_state`](#get-actioncr_state) | GET | Cribbage | Cribbage seat token — `X-CR-Token` |
| [`bk_host`](#post-actionbk_host) | POST | Buddy Brawl | Buddy Brawl room token — `X-BK-Token` |
| [`bk_join`](#post-actionbk_join) | POST | Buddy Brawl | None |
| [`bk_leave`](#post-actionbk_leave) | POST | Buddy Brawl | Buddy Brawl room token — `X-BK-Token` |
| [`bk_new`](#post-actionbk_new) | POST | Buddy Brawl | None |
| [`bk_poll`](#get-actionbk_poll) | GET | Buddy Brawl | Buddy Brawl room token — `X-BK-Token` |
| [`bk_relay`](#post-actionbk_relay) | POST | Buddy Brawl | Buddy Brawl room token — `X-BK-Token` |
| [`bk_send`](#post-actionbk_send) | POST | Buddy Brawl | Buddy Brawl room token — `X-BK-Token` |
| [`bw_join`](#post-actionbw_join) | POST | Bowl Buddy | None |
| [`bw_leave`](#post-actionbw_leave) | POST | Bowl Buddy | None |
| [`bw_new`](#post-actionbw_new) | POST | Bowl Buddy | None |
| [`bw_sync`](#post-actionbw_sync) | POST | Bowl Buddy | None |
| [`sh_join`](#post-actionsh_join) | POST | Sheepshead | None |
| [`sh_move`](#post-actionsh_move) | POST | Sheepshead | None |
| [`sh_new`](#post-actionsh_new) | POST | Sheepshead | None |
| [`sh_push`](#post-actionsh_push) | POST | Sheepshead | None |
| [`sh_state`](#get-actionsh_state) | GET | Sheepshead | None |
| [`sh_watch`](#get-actionsh_watch) | GET | Sheepshead | None |
| [`st_join`](#post-actionst_join) | POST | Settlers of Silicon | None |
| [`st_move`](#post-actionst_move) | POST | Settlers of Silicon | None |
| [`st_new`](#post-actionst_new) | POST | Settlers of Silicon | None |
| [`st_push`](#post-actionst_push) | POST | Settlers of Silicon | None |
| [`st_state`](#get-actionst_state) | GET | Settlers of Silicon | None |
| [`so_board`](#get-actionso_board) | GET | Solitaire | None |
| [`so_save`](#post-actionso_save) | POST | Solitaire | None |
| [`fn_save`](#post-actionfn_save) | POST | Finance | Admin — `X-Admin-Secret` |
| [`fn_vault`](#get-actionfn_vault) | GET | Finance | Admin — `X-Admin-Secret` |
| [`gf_idea_delete`](#post-actiongf_idea_delete) | POST | Gifts | None |
| [`gf_idea_save`](#post-actiongf_idea_save) | POST | Gifts | None |
| [`gf_list`](#get-actiongf_list) | GET | Gifts | None |
| [`gf_person_delete`](#post-actiongf_person_delete) | POST | Gifts | None |
| [`gf_person_save`](#post-actiongf_person_save) | POST | Gifts | None |
| [`gf_scan`](#post-actiongf_scan) | POST | Gifts | None |
| [`ss_admin`](#get-actionss_admin) | GET | Secret Santa | Admin — Secret Santa organizer, `X-SS-Token` |
| [`ss_draw`](#post-actionss_draw) | POST | Secret Santa | Admin — Secret Santa organizer, `X-SS-Token` |
| [`ss_home`](#get-actionss_home) | GET | Secret Santa | None |
| [`ss_interests`](#post-actionss_interests) | POST | Secret Santa | Secret Santa sign-in — `X-SS-Token` |
| [`ss_login`](#post-actionss_login) | POST | Secret Santa | None |
| [`ss_me`](#get-actionss_me) | GET | Secret Santa | Secret Santa sign-in — `X-SS-Token` |
| [`ss_notice`](#post-actionss_notice) | POST | Secret Santa | Admin — Secret Santa organizer, `X-SS-Token` |
| [`ss_push`](#post-actionss_push) | POST | Secret Santa | Secret Santa sign-in — `X-SS-Token` |
| [`ss_remove`](#post-actionss_remove) | POST | Secret Santa | Admin — Secret Santa organizer, `X-SS-Token` |
| [`ss_send`](#post-actionss_send) | POST | Secret Santa | Secret Santa sign-in — `X-SS-Token` |
| [`ss_signup`](#post-actionss_signup) | POST | Secret Santa | None |
| [`ss_undraw`](#post-actionss_undraw) | POST | Secret Santa | Admin — Secret Santa organizer, `X-SS-Token` |
| [`tc_home`](#get-actiontc_home) | GET | Build Buddy | Build Buddy sign-in — `X-TC-Token` |
| [`tc_login`](#post-actiontc_login) | POST | Build Buddy | None |
| [`tc_logout`](#post-actiontc_logout) | POST | Build Buddy | Build Buddy sign-in — `X-TC-Token` |
| [`tc_save`](#post-actiontc_save) | POST | Build Buddy | Build Buddy sign-in — `X-TC-Token` |
| [`tc_setup`](#post-actiontc_setup) | POST | Build Buddy | Admin — `X-Admin-Secret` |
| [`tc_sync`](#get-actiontc_sync) | GET | Build Buddy | Admin — Build Buddy daily update, `X-TC-Sync-Token` |
| [`tc_sync`](#post-actiontc_sync) | POST | Build Buddy | Admin — Build Buddy daily update, `X-TC-Sync-Token` |
| [`delete_subscriber`](#post-actiondelete_subscriber) | POST | Update Notifications | Admin — `X-Admin-Secret` |
| [`notify_subscribers`](#post-actionnotify_subscribers) | POST | Update Notifications | Admin — `X-Admin-Secret` |
| [`resetTestPhone`](#get-actionresettestphone) | GET | Update Notifications | None |
| [`sms_diag`](#get-actionsms_diag) | GET | Update Notifications | Admin — `X-Admin-Secret` |
| [`sms_diag`](#post-actionsms_diag) | POST | Update Notifications | Admin — `X-Admin-Secret` |
| [`subscribe`](#post-actionsubscribe) | POST | Update Notifications | None |
| [`unsubscribe`](#get-actionunsubscribe) | GET | Update Notifications | Single-use link token — `?token=` |
| [`an_fixed_cost`](#delete-actionan_fixed_cost) | DELETE | Analytics | Admin — `X-Admin-Secret` |
| [`an_fixed_cost`](#post-actionan_fixed_cost) | POST | Analytics | Admin — `X-Admin-Secret` |
| [`an_hit`](#post-actionan_hit) | POST | Analytics | None |
| [`an_stats`](#get-actionan_stats) | GET | Analytics | Admin — `X-Admin-Secret` |

## Meeting Cost Timer

### DELETE `?action=clear_week`

Answers with the number of rows removed, so the caller can tell a cleared
week from a week_key that matched nothing.

- **Auth:** None
- **Takes:** &week_key=YYYY-MM-DD — drop one week's meetings.
- **Query parameters:** `week_key`
- **Source:** [`api.php:1112`](../api.php#L1112)

### POST `?action=save`

Title, cost and length must all be present and positive. A meeting with no
cost is a timer that was never really started, and keeping it only adds noise
to the week.

- **Auth:** None
- **Takes:** body: { title, cost, seconds, week_key }
- **Source:** [`api.php:1095`](../api.php#L1095)

### GET `?action=week`

Cost is the entire point of the app, so the ranking leads with it.

- **Auth:** None
- **Takes:** &week_key=YYYY-MM-DD — one week's meetings, dearest first.
- **Query parameters:** `week_key`
- **Source:** [`api.php:1081`](../api.php#L1081)

## Track Timer

### DELETE `?action=clear_track_sessions`

Not scoped to a week or a user: it empties the table.

- **Auth:** None
- **Takes:** remove every saved session.
- **Source:** [`api.php:1162`](../api.php#L1162)

### DELETE `?action=delete_track_session`

- **Auth:** None
- **Takes:** &id=X — remove a single session.
- **Query parameters:** `id`
- **Source:** [`api.php:1152`](../api.php#L1152)

### POST `?action=save_track_session`

Athletes are stored as given — the app owns their shape, not the database.

- **Auth:** None
- **Takes:** body: { name, duration, athletes[] }
- **Source:** [`api.php:1138`](../api.php#L1138)

### GET `?action=track_sessions`

Athletes ride along as a JSON blob and are decoded on the way out: the
roster changes every session, so there is nothing stable to make columns of.

- **Auth:** None
- **Takes:** every saved session, newest first.
- **Source:** [`api.php:1129`](../api.php#L1129)

## Toolshare

### POST `?action=tb_accept_invite`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** body: { invite_code }
- **Source:** [`api.php:1635`](../api.php#L1635)

### POST `?action=tb_add_tool`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** (multipart for photo upload OR JSON)
- **Source:** [`api.php:1271`](../api.php#L1271)

### DELETE `?action=tb_delete_tool`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** &id=X
- **Query parameters:** `id`
- **Source:** [`api.php:1410`](../api.php#L1410)

### POST `?action=tb_edit_tool`

Multipart, owner only. A new photo replaces the old one and the old file is
deleted; sending no photo keeps the current one.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** &id=X
- **Query parameters:** `id`
- **Source:** [`api.php:1297`](../api.php#L1297)

### GET `?action=tb_friends`

each of them has. Friendships are stored undirected, so the query checks both
columns and takes whichever side is not you.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** everyone this user shares with, and how many tools
- **Source:** [`api.php:1655`](../api.php#L1655)

### POST `?action=tb_identify_tool`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** vision-based auto-fill via Claude
- **Source:** [`api.php:1327`](../api.php#L1327)

### GET `?action=tb_invite_preview`

- **Auth:** None
- **Takes:** &code=xxx  (no auth required)
- **Query parameters:** `code`
- **Source:** [`api.php:1624`](../api.php#L1624)

### POST `?action=tb_login`

- **Auth:** None
- **Takes:** body: { username, password }
- **Source:** [`api.php:1208`](../api.php#L1208)

### POST `?action=tb_logout`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** ends only this device's session, other devices stay signed in
- **Source:** [`api.php:1226`](../api.php#L1226)

### GET `?action=tb_my_invite`

Codes are created lazily, so an account that never shares anything never
carries one.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** this user's invite code, minted on first request.
- **Source:** [`api.php:1617`](../api.php#L1617)

### GET `?action=tb_my_tools`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** current user's tools only
- **Source:** [`api.php:1253`](../api.php#L1253)

### POST `?action=tb_register`

Signs the new account straight in and returns its token — registering and
then being asked to log in is a step with no purpose. A taken username is the
only way the insert can fail, so that is what the conflict reports.

- **Auth:** None
- **Takes:** body: { username, display_name, email, password }
- **Source:** [`api.php:1175`](../api.php#L1175)

### DELETE `?action=tb_remove_friend`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** &id=X
- **Query parameters:** `id`
- **Source:** [`api.php:1670`](../api.php#L1670)

### POST `?action=tb_request`

Only friends of the owner may ask. A stranger's tool answers exactly like a
missing one, so sequential ids cannot be walked to email every owner.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** create borrow request + email owner
- **Source:** [`api.php:1433`](../api.php#L1433)

### GET `?action=tb_request_count`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** badge count of pending incoming requests
- **Source:** [`api.php:1496`](../api.php#L1496)

### GET `?action=tb_requests`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** inbox (owner) + outbox (requester) for current user
- **Source:** [`api.php:1468`](../api.php#L1468)

### POST `?action=tb_respond_request`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** &id=X  body: { status: "approved"\|"declined" }
- **Query parameters:** `id`
- **Source:** [`api.php:1504`](../api.php#L1504)

### POST `?action=tb_return_tool`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** &id=X  (request id) — mark tool as returned
- **Query parameters:** `id`
- **Source:** [`api.php:1546`](../api.php#L1546)

### GET `?action=tb_tag_suggestions`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** unique tags from visible tools
- **Source:** [`api.php:1594`](../api.php#L1594)

### GET `?action=tb_tools`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** friends-gated community view
- **Source:** [`api.php:1680`](../api.php#L1680)

## Travel Buddy

### POST `?action=ft_add_flight`

body: { from_code, to_code, from_city, to_city, flight_date,
        airline?, seat_class?, flight_number? }
Airport codes are upper-cased on the way in, and a flight that lands where it
started is refused rather than stored as a curiosity.

- **Auth:** Travel Buddy account — `X-Auth-Token`
- **Source:** [`api.php:2054`](../api.php#L2054)

### POST `?action=ft_add_flights`

Rows that fail validation are skipped instead of failing the batch, and the
reply counts what landed. An import of fifty flights is still worth keeping
when two lines are malformed, and the caller can see the shortfall.

- **Auth:** Travel Buddy account — `X-Auth-Token`
- **Takes:** body: { flights: [ … ] } — bulk import.
- **Source:** [`api.php:2080`](../api.php#L2080)

### DELETE `?action=ft_delete_flight`

Ownership is part of the WHERE clause, so a guessed id belonging to someone
else matches nothing and answers 404 rather than deleting their row.

- **Auth:** Travel Buddy account — `X-Auth-Token`
- **Takes:** &id=X — remove one of this user's flights.
- **Query parameters:** `id`
- **Source:** [`api.php:2109`](../api.php#L2109)

### GET `?action=ft_flights`

- **Auth:** Travel Buddy account — `X-Auth-Token`
- **Takes:** this user's flights, most recent first.
- **Source:** [`api.php:2042`](../api.php#L2042)

### POST `?action=ft_login`

Adds a session for this device and leaves the others alone, so the phone app
keeps syncing when someone signs in on the website.

- **Auth:** None
- **Takes:** body: { username, password }
- **Source:** [`api.php:2017`](../api.php#L2017)

### POST `?action=ft_logout`

- **Auth:** Travel Buddy account — `X-Auth-Token`
- **Takes:** ends this device's session only.
- **Source:** [`api.php:2033`](../api.php#L2033)

### POST `?action=ft_register`

Signs the new account in on this device.

- **Auth:** None
- **Takes:** body: { username, display_name, password }
- **Source:** [`api.php:1990`](../api.php#L1990)

### POST `?action=ft_sync_trip`

body: { client_id, name, started_on, ended_on?, deleted?,
        flights: [{ client_id, from_code, to_code, from_city, to_city,
                    flight_date, airline?, flight_number?, departed_at?, arrived_at? }],
        drives:  [{ from_label, to_label, drive_date, miles }] }
Sending the same trip again updates it, so the phone can retry freely and
fill in a flight number later. A flight already logged by hand for the
same day and route is joined to the trip instead of being duplicated, and
what was typed by hand wins. A flight the phone no longer lists is removed
only if the phone added it; one added by hand just leaves the trip. deleted
removes the trip the same way. departed_at and arrived_at are Unix seconds.

- **Auth:** Travel Buddy account — `X-Auth-Token`
- **Takes:** the Android app sends one whole trip.
- **Source:** [`api.php:2147`](../api.php#L2147)

### GET `?action=ft_trips`

Flights are not repeated here: each one in ft_flights carries its trip_id.

- **Auth:** Travel Buddy account — `X-Auth-Token`
- **Takes:** this user's trips with their drives, newest first.
- **Source:** [`api.php:2121`](../api.php#L2121)

## Glucose

### GET `?action=bg_daily`

This is the shape the streak calendar and time-in-range bars want; the
aggregation happens in SQL so a year of history stays a small response.

- **Auth:** Glucose read token — `X-BG-Token` or `?token=`
- **Takes:** &token=…&days=30&low=70&high=180 → one row per local day.
- **Query parameters:** `days`, `low`, `high`
- **Source:** [`api.php:3222`](../api.php#L3222)

### GET `?action=bg_embed`

mgdl 0 means nothing is stored yet. Trend follows Dexcom's own ordering, so a
device can index an arrow glyph straight off it:
  0 unknown · 1 up-up · 2 up · 3 up-45 · 4 flat · 5 down-45 · 6 down · 7 down-down

- **Auth:** Glucose read token — `X-BG-Token` or `?token=`
- **Query parameters:** `low`, `high`, `spark`
- **Source:** [`api.php:3131`](../api.php#L3131)

### DELETE `?action=bg_event_delete`

- **Auth:** Glucose read token — `X-BG-Token` or `?token=`
- **Takes:** &id=…&token=…
- **Query parameters:** `id`
- **Source:** [`api.php:3620`](../api.php#L3620)

### POST `?action=bg_event_save`

body: { id?, start_at, end_at?, tag, note? }
Creates, or updates when id is given. Returns the stored row.

- **Auth:** Glucose read token — `X-BG-Token` or `?token=`
- **Takes:** &token=…
- **Source:** [`api.php:3545`](../api.php#L3545)

### GET `?action=bg_events`

Read token: anything that may read the readings may read what explains them.

- **Auth:** Glucose read token — `X-BG-Token` or `?token=`
- **Takes:** &token=…&hours=24 → annotations overlapping the window.
- **Query parameters:** `hours`
- **Source:** [`api.php:3510`](../api.php#L3510)

### GET `?action=bg_export`

Kept compact on purpose — 90 days is roughly 26,000 rows — so each reading is
a two-element array [unix_seconds, mgdl], oldest first, and rows are streamed
rather than collected, keeping PHP's memory flat on shared hosting.

- **Auth:** Glucose read token — `X-BG-Token` or `?token=`
- **Query parameters:** `days`
- **Source:** [`api.php:3287`](../api.php#L3287)

### GET `?action=bg_history`

- **Auth:** Glucose read token — `X-BG-Token` or `?token=`
- **Takes:** &token=…&hours=24&low=70&high=180 → raw readings + summary.
- **Query parameters:** `hours`, `low`, `high`
- **Source:** [`api.php:3175`](../api.php#L3175)

### POST `?action=bg_ingest`

body: { readings: [ { at: ISO8601, mgdl: int, trend: string|null } ] }
Idempotent — the poller deliberately re-sends an overlapping window, and
replaying it just refreshes rows already stored.
A database failure answers 500 with the reason in JSON. Left uncaught, PHP
can print the error as a page with a 200 status, which the poller reads as
success while nothing is saved; a real error status makes it report the
failure instead.

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** header: X-Admin-Secret
- **Source:** [`api.php:3006`](../api.php#L3006)

### GET `?action=bg_latest`

minutes_ago is what a display should use to decide it has gone stale: show
the age, and never present an old number as though it were current.
When the newest stored reading is over 10 minutes old, it first pulls what
the poller holds (bgPullFromPoller), so an open page heals a failed push.

- **Auth:** Glucose read token — `X-BG-Token` or `?token=`
- **Takes:** &token=…  → the newest stored reading.
- **Source:** [`api.php:3105`](../api.php#L3105)

### GET `?action=bg_pump`

Insulin pump records overlapping a window, oldest first: boluses with insulin
and carbs, basal segments, pod events, alarms and Omnipod 5 mode intervals.
Up to 90 days. raw is left out; it exists to re-derive rows, not to display.
last_synced_at says how fresh the pump data is: Glooko itself trails the pump
by up to about an hour. day_basal and day_bolus are Glooko's own totals for a
calendar day, stored at its local midnight; basal includes what an Omnipod 5
gives automatically, and today's figures are still growing.
With detail=1, each bolus also carries the numbers and flags Glooko sent with
it, under Glooko's own names (what the bolus calculator saw and suggested).
Text is left out, and so is anything that identifies a device or account.

- **Auth:** Glucose read token — `X-BG-Token` or `?token=`
- **Takes:** &token=…&hours=24
- **Query parameters:** `detail`, `hours`
- **Source:** [`api.php:3440`](../api.php#L3440)

### POST `?action=bg_pump_ingest`

body: { records: [ { source_id, kind, start_at, end_at?, units?, rate?, carbs?, label?, raw? } ],
        replace?: { kinds: ['mode','delivery'], from, to },
        cursors?: { <feed>: { last_updated_at, last_guid } } }
Insulin pump data from the poller's Glooko sync. Idempotent on source_id, so
the poller can re-send a window freely. Omnipod 5 mode intervals are redrawn on
every sync and may come back split or merged differently, so for those the
poller names a window to replace instead. Everything lands in one transaction
and cursors are saved with their records, so a failed batch is fetched again
rather than skipped. An empty call returns the saved cursors, which is how a
restarted poller finds its place.

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** header: X-Admin-Secret
- **Source:** [`api.php:3323`](../api.php#L3323)

### POST `?action=bg_refresh`

Asks the poller to pull from Dexcom now, so a manual refresh reflects live
data rather than whatever was last stored. The admin secret stays here on the
server — the page only ever holds the read-only token, which is why this is a
proxy rather than the browser calling the poller directly.

- **Auth:** Glucose read token — `X-BG-Token` or `?token=`
- **Takes:** &token=…
- **Source:** [`api.php:3046`](../api.php#L3046)

## Confidence Pool

### GET `?action=cp_diag`

Admin-guarded despite holding no credentials or user data: the reply names
the PHP and curl versions, open_basedir and the server's own address, and
that combination is worth more to someone scanning for a way in than it is
to anyone else. Nothing in the site calls this — it is run by hand.

- **Auth:** Admin — `X-Admin-Secret`
- **Query parameters:** `season`, `week`
- **Source:** [`api.php:4957`](../api.php#L4957)

### DELETE `?action=cp_entry`

- **Auth:** None
- **Takes:** &id=X
- **Query parameters:** `id`
- **Source:** [`api.php:5017`](../api.php#L5017)

### DELETE `?action=cp_pending`

- **Auth:** Single-use link token — `?token=`
- **Takes:** &token=… — drop a staged sheet once it is saved.
- **Query parameters:** `token`
- **Source:** [`api.php:4880`](../api.php#L4880)

### GET `?action=cp_pending`

- **Auth:** Single-use link token — `?token=`
- **Takes:** &token=… — collect a staged sheet for review.
- **Query parameters:** `token`
- **Source:** [`api.php:4858`](../api.php#L4858)

### POST `?action=cp_purge_photos`

One-shot cleanup for sheet photos written before the app stopped keeping
them. Nothing creates these files any more, so this should report 0 on every
run after the first.

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** header: X-Admin-Secret
- **Source:** [`api.php:4924`](../api.php#L4924)

### DELETE `?action=cp_roster`

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** &id=…  header: X-Admin-Secret — unlink a number.
- **Query parameters:** `id`
- **Source:** [`api.php:4909`](../api.php#L4909)

### GET `?action=cp_roster`

Admin-guarded because this is the one table that maps a person to a phone
number, which is the most sensitive thing the pool holds.

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** header: X-Admin-Secret — who is linked to what number.
- **Source:** [`api.php:4892`](../api.php#L4892)

### POST `?action=cp_save_entry`

Without entry_id it upserts on (week, name), so a re-uploaded sheet replaces
that player's picks. With entry_id it is an edit of that one saved sheet
(the long-press Edit in the standings): the entry keeps its id and takes the
new name and picks together, so fixing a misspelt name cannot leave the old
sheet behind. Renaming onto another player's sheet is refused rather than
silently replacing theirs.

- **Auth:** None
- **Takes:** {season, week, player_name, picks:[{game_id,pick,confidence}], entry_id?}
- **Source:** [`api.php:4446`](../api.php#L4446)

### POST `?action=cp_save_week`

Creates the week, or updates the spreads on one that already has entries.

- **Auth:** None
- **Takes:** {season, week, push_rule, games:[{away,home,favorite,spread}]}
- **Source:** [`api.php:4349`](../api.php#L4349)

### POST `?action=cp_scan`

Reads a filled-in sheet. Saves no picks — the app shows the result for
correction first, because a misread confidence number costs more than a
misread team name and both happen.

- **Auth:** None
- **Takes:** (multipart: photo, optional season + week)
- **Query parameters:** `season`, `week`
- **Source:** [`api.php:4296`](../api.php#L4296)

### POST `?action=cp_sms`

- **Auth:** None
- **Takes:** Twilio inbound webhook.
- **Source:** [`api.php:4714`](../api.php#L4714)

### DELETE `?action=cp_week`

- **Auth:** None
- **Takes:** &season=&week=
- **Query parameters:** `season`, `week`
- **Source:** [`api.php:5026`](../api.php#L5026)

### GET `?action=cp_week`

- **Auth:** None
- **Takes:** &season=&week=
- **Query parameters:** `season`, `week`, `force`
- **Source:** [`api.php:4539`](../api.php#L4539)

### GET `?action=cp_weeks`

- **Auth:** None
- **Takes:** every week that has been set up, newest first.
- **Source:** [`api.php:5002`](../api.php#L5002)

## WildcatsXC

### POST `?action=xc_match`

Lines rows the app parsed itself — results pasted from a site such as
MileSplit — up against the stored athletes, exactly as xc_scan does for a
read sheet, so a paste gets the same known / new / "same as" tags. Saves
nothing. The parsing stays in the browser: pasted text is regular enough
that a model read would only add cost and minutes.

- **Auth:** WildcatsXC team PIN — `X-XC-PIN`
- **Takes:** {rows:[{race, distance_m, place, name, grade, school, time}]}
- **Source:** [`api.php:5481`](../api.php#L5481)

### DELETE `?action=xc_meet`

results anywhere go with it.

- **Auth:** WildcatsXC team PIN — `X-XC-PIN`
- **Takes:** &id=X — the meet and its results; runners left with no
- **Query parameters:** `id`
- **Source:** [`api.php:5847`](../api.php#L5847)

### GET `?action=xc_meet`

xc_scan returns, so the app edits a saved meet with the grid it checks a scan in.

- **Auth:** WildcatsXC team PIN — `X-XC-PIN`
- **Takes:** &id=X — one meet with every result, in the same row shape
- **Query parameters:** `id`
- **Source:** [`api.php:5817`](../api.php#L5817)

### GET `?action=xc_meets`

holds and how many came from each school (`schools`: name → count), so the
app can show just the meets the coach's own school ran. Also what the app
calls to check a PIN when it is first entered.

- **Auth:** WildcatsXC team PIN — `X-XC-PIN`
- **Takes:** every meet, newest first, with how many runners each
- **Source:** [`api.php:5736`](../api.php#L5736)

### POST `?action=xc_milesplit`

Imports one MileSplit meet's results from a link a coach pasted. Only ever
runs because a person pasted a link and pressed Import — never on a
schedule, never following links to other meets. Two requests: the results
page (meet name, date, which results files exist) and the performances data
that page itself loads. Files MileSplit marks as PRO-only are skipped, not
fetched. The link's own event / gender / division filters choose the race;
a link without them imports every race. Saves nothing — the rows come back
in xc_scan's shape for checking.

- **Auth:** WildcatsXC team PIN — `X-XC-PIN`
- **Takes:** {url}
- **Source:** [`api.php:5540`](../api.php#L5540)

### GET `?action=xc_results`

date order, for the Team tab to arrange. `school[]=A&school[]=B` (up to 40)
returns several at once, each row carrying its school — what the
Conference and Section tabs ask for. Flat rather than pre-arranged: how
rows are grouped (boys and girls, which distance, top ten per school) is a
view choice that belongs in the browser.

- **Auth:** WildcatsXC team PIN — `X-XC-PIN`
- **Takes:** &school=X — every result for one school, flat and in
- **Query parameters:** `school`
- **Source:** [`api.php:5784`](../api.php#L5784)

### POST `?action=xc_save_meet`

With meet_id, the rows replace that meet's results — the edit path, where a
renamed runner must not leave their old row behind. Without one, a meet with
the same name and date is added to rather than duplicated, so a sheet's
second page can be scanned later; a runner already in it is updated.
A race under 5000 m is saved as 5K: each time becomes its xcTo5k() equivalent
and the distance 5000, so a 3K or 2-mile meet lands on the same trend line.
The original distance and times are not kept. Under 1000 m is refused as a
typo (3 for 3000) rather than turned into an absurd 5K time.

- **Auth:** WildcatsXC team PIN — `X-XC-PIN`
- **Takes:** {meet_id?, name, date, location, rows:[{race, distance_m, place, name, grade, school, time}]}
- **Source:** [`api.php:5644`](../api.php#L5644)

### POST `?action=xc_scan`

Reads a results PDF. PDFs only, by the owner's choice: results come in as a
PDF, a results link (xc_milesplit) or pasted text (xc_match), never a
photo. Saves nothing — the app shows every row for checking
first. Rows come back flat, each carrying its race, and already lined up
against the stored athletes: an exact name + school match takes the stored
spelling, and a new name close to an existing teammate's carries that name
as `similar` for the coach to accept or ignore. The files are never written
to disk. With `page` (and a single PDF), reads just that page — how the app
reads a PDF, a page per request, so no request runs long enough for the
host to kill it. Every reply carries page_count.

- **Auth:** WildcatsXC team PIN — `X-XC-PIN`
- **Takes:** (multipart: files[] — PDFs; optional schools, page)
- **Source:** [`api.php:5370`](../api.php#L5370)

### GET `?action=xc_schools`

counts, most results first. Feeds the team picker on the Team tab.

- **Auth:** WildcatsXC team PIN — `X-XC-PIN`
- **Takes:** every school on record with its runner and result
- **Source:** [`api.php:5765`](../api.php#L5765)

## Daily Tasks

### GET `?action=dt_get_tasks`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** &date=YYYY-MM-DD — load this user's task list for a given day
- **Query parameters:** `date`
- **Source:** [`api.php:2283`](../api.php#L2283)

### POST `?action=dt_save`

- **Auth:** None
- **Takes:** body: { name, task_count, total_seconds, week_key }
- **Source:** [`api.php:2264`](../api.php#L2264)

### POST `?action=dt_save_tasks`

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** body: { date, tasks, next_id } — upsert this user's task list for a given day
- **Source:** [`api.php:2303`](../api.php#L2303)

### GET `?action=dt_week`

Ranked by tasks finished, then by time taken: doing more wins, and doing the
same amount faster settles the tie.

- **Auth:** None
- **Takes:** &week_key=YYYY-MM-DD — the week's leaderboard.
- **Query parameters:** `week_key`
- **Source:** [`api.php:2253`](../api.php#L2253)

## DIY Projects

### POST `?action=diy_add_project`

Only the title is required. A project starts in Ideation unless told
otherwise, and with no start date: it has not started yet.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** body: { title, category?, status?, start_date?, end_date?, notes? }
- **Source:** [`api.php:2463`](../api.php#L2463)

### DELETE `?action=diy_delete_photo`

cover, the project's oldest remaining photo takes over, or none is left.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** &id=X — the photo and its files. If it was the
- **Query parameters:** `id`
- **Source:** [`api.php:2600`](../api.php#L2600)

### DELETE `?action=diy_delete_project`

cascade) and their image files. Rows go first: a file left behind by a
failed unlink is harmless, a row pointing at a missing file is not.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** &id=X — the project, its photo rows (by
- **Query parameters:** `id`
- **Source:** [`api.php:2499`](../api.php#L2499)

### POST `?action=diy_edit_project`

Partial: only the fields sent change, so the detail view saves one field as
it is edited and a drag on the board sends just the status. Status moves
freely in either direction; nothing here enforces an order.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** body: { id, and any of title, category, status, start_date, end_date, notes }
- **Source:** [`api.php:2481`](../api.php#L2481)

### GET `?action=diy_photo`

only. The page fetches it with the token and shows it from a blob, because an
<img> cannot send the header. A stored photo never changes, so the browser
may keep it for a year: privately, and keyed to the token that fetched it.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** &id=X&size=thumb\|full — the image itself, to its owner
- **Query parameters:** `id`, `size`
- **Source:** [`api.php:2568`](../api.php#L2568)

### GET `?action=diy_project`

for the detail view.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** &id=X — one project and its photos, oldest first,
- **Query parameters:** `id`
- **Source:** [`api.php:2449`](../api.php#L2449)

### GET `?action=diy_projects`

canvas and the board, most recently changed first. The page lays them out.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** every project of the signed-in user, for the
- **Source:** [`api.php:2434`](../api.php#L2434)

### POST `?action=diy_set_cover`

belong to that project.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** body: { project_id, photo_id } — the photo must
- **Source:** [`api.php:2585`](../api.php#L2585)

### POST `?action=diy_upload_photo`

The browser has already downscaled the image and re-encoded it as JPEG, which
also strips its metadata — a phone photo's GPS position would otherwise give
away where the house is. Both parts are checked to really be JPEGs before
they are kept, under random names. A project's first photo becomes its cover.

- **Auth:** Toolshare account — `X-Auth-Token`
- **Takes:** multipart: project_id, photo, thumb
- **Source:** [`api.php:2515`](../api.php#L2515)

## Face Breaker

### GET `?action=fb_leaderboard`

- **Auth:** None
- **Takes:** top 10 for the current ISO week (no auth)
- **Source:** [`api.php:1710`](../api.php#L1710)

### POST `?action=fb_save_score`

- **Auth:** None
- **Takes:** body: { name, score } — no auth required
- **Source:** [`api.php:1720`](../api.php#L1720)

## Ski Patrol

### GET `?action=sk_board`

One row per name, holding that name's best time.

- **Auth:** None
- **Takes:** the ten fastest patrollers of all time (no auth).
- **Source:** [`api.php:1748`](../api.php#L1748)

### POST `?action=sk_save`

A name keeps only its fastest time, so a slower run answers success with
improved:false and the rank of the time already on the board. Times under
45 seconds are refused: the four hills alone take longer than that flat out.

- **Auth:** None
- **Takes:** body: { name, ms } — no auth required.
- **Source:** [`api.php:1759`](../api.php#L1759)

## Reaction Test

### DELETE `?action=clear_reaction_week`

- **Auth:** None
- **Takes:** &week_key=YYYY-MM-DD — reset one week.
- **Query parameters:** `week_key`
- **Source:** [`api.php:1858`](../api.php#L1858)

### GET `?action=reaction_week`

- **Auth:** None
- **Takes:** &week_key=YYYY-MM-DD — the week's ten fastest.
- **Query parameters:** `week_key`
- **Source:** [`api.php:1823`](../api.php#L1823)

### POST `?action=save_reaction`

Only a top-ten time is kept. A slower one comes back as success:false with a
200, not an error — missing the board is an ordinary outcome of playing, and
the app should be able to say so without dressing it up as a failure.

- **Auth:** None
- **Takes:** body: { name, avg_ms, week_key }
- **Source:** [`api.php:1837`](../api.php#L1837)

## Movie List

### POST `?action=ml_add`

Saves a movie and returns it in the ml_movies shape. rt takes a full Rotten
Tomatoes link or a bare slug and keeps only the slug. poster is an https
image link, or a bare TMDB file name that the page expands. critics,
audience, rt and poster may all be left empty; an empty poster is looked up
by title and year on TMDB, then Wikipedia (mlFindPoster), and stored as ""
when neither has one, or left NULL for ml_poster to retry when no lookup
could run.

- **Auth:** None
- **Takes:** {title, year, emoji, tissues, vibe, tags, critics, audience, rt, poster}
- **Source:** [`api.php:8596`](../api.php#L8596)

### POST `?action=ml_delete`

Removes a movie that was added from the page, and its watched row. The
built-in list in movielist.html is not in this table; it changes by editing
the file.

- **Auth:** None
- **Takes:** {id}
- **Source:** [`api.php:8668`](../api.php#L8668)

### POST `?action=ml_draft`

Claude drafts the year, emoji, tissue rating, vibe and tags from a title.
Saves nothing itself: the page passes the draft straight on to ml_add.
found is false when Claude does not recognize the title, with note saying
why, and nothing is added. Rotten Tomatoes scores and the poster are never
drafted. Open to anyone, so it is rate-limited per address (mlDraftLimit).

- **Auth:** None
- **Takes:** {title}
- **Source:** [`api.php:8558`](../api.php#L8558)

### GET `?action=ml_movies`

Everything the page keeps on the server, in one request: every movie added
from the page, oldest first, so the page can append them after its built-in
list in the order they were added; and watched, keyed by the page's movie
id, as {at: epoch ms, tissues: 0-5}.

- **Auth:** None
- **Source:** [`api.php:8522`](../api.php#L8522)

### POST `?action=ml_poster`

Looks up the poster (TMDB, then Wikipedia) for an added movie that has never had one looked
up (poster NULL), stores it, and returns the movie. The page calls it for
such movies after loading the list, which fills in movies added before
lookups existed, or while neither source answered. A movie whose poster is
already set, or already known to have none (""), is returned unchanged, so
each movie costs at most one successful lookup however often this is called.

- **Auth:** None
- **Takes:** {id}
- **Source:** [`api.php:8647`](../api.php#L8647)

### POST `?action=ml_watch`

Checks a movie off (watched true) or un-checks it (false, which also drops
its tissue count). tissues, 0-5, is how many it took; 0 means not rated.
Re-sending watched true for a checked movie only updates tissues and keeps
the original watched time. id is not checked against the built-in list,
which only the page knows, so it is held to the shape of a page id.

- **Auth:** None
- **Takes:** {id, watched, tissues}
- **Source:** [`api.php:8538`](../api.php#L8538)

## Join Codes

### GET `?action=join_find`

Which game a code belongs to, for davenn.com/join: answers { app, url },
the game's own join link, or 404. It says only which game, never anything
in it; joining is still each game's own call, with its own cap. Capped at
60 lookups per address per hour (logged in cr_log as kind 'find'), so live
codes cannot be listed at speed.

- **Auth:** None
- **Takes:** &code=1234
- **Query parameters:** `code`
- **Source:** [`api.php:5898`](../api.php#L5898)

## Cribbage

### POST `?action=cr_join`

Takes the next empty seat of a game from its code, and deals the first
hand once every seat is taken. A full game answers 409. Capped at 30 tries
per address per hour, so codes cannot be guessed at speed.

- **Auth:** None
- **Takes:** body: { code, name }
- **Source:** [`api.php:6337`](../api.php#L6337)

### POST `?action=cr_move`

One move: discard (cards: the two for the crib, or one with three players), play (card), go, ready
(for the next hand, or a rematch once the game is over) or leave. The
server checks it is this seat's move and legal, then runs on through
anything automatic. Answers the new state, or 409 with the reason and the
current state, so the page can catch up. Then, if the move hands another
player something to do, sends them a turn notification (crNotify).

- **Auth:** Cribbage seat token — `X-CR-Token`
- **Takes:** body: { code, move, cards?, card? }  header: X-CR-Token
- **Source:** [`api.php:6399`](../api.php#L6399)

### POST `?action=cr_new`

Starts an online cribbage game for two players, or three with players: 3,
and takes the first seat. Answers the game's four-digit code (siteCode),
which the player sends to their friends, and a seat token the page keeps and sends as
X-CR-Token from then on. No account: losing the token means losing the
seat. Capped at 20 games per address per hour.

- **Auth:** None
- **Takes:** body: { name, players? }
- **Source:** [`api.php:6310`](../api.php#L6310)

### POST `?action=cr_push`

header: X-CR-Token
Turns turn notifications on or off for this seat of a game. The
subscription must point at a known push service. One per seat; a new one
replaces the old.

- **Auth:** Cribbage seat token — `X-CR-Token`
- **Takes:** body: { code, sub: { endpoint, keys: { p256dh, auth } } } or { code, off: true }
- **Source:** [`api.php:6639`](../api.php#L6639)

### GET `?action=cr_push_key`

The site's VAPID public key, which the page passes to the browser when it
subscribes to turn notifications. Public by design. 503 if this host
cannot make the key.

- **Auth:** None
- **Source:** [`api.php:6627`](../api.php#L6627)

### GET `?action=cr_state`

The game as this seat sees it. The page polls this while it waits on the
other player; if the game is still at version N it answers only
{v, same: true}, and that poll is left out of the an_api request counts,
which polling would otherwise swamp.

- **Auth:** Cribbage seat token — `X-CR-Token`
- **Takes:** &code=X&v=N  header: X-CR-Token
- **Query parameters:** `code`, `v`
- **Source:** [`api.php:6377`](../api.php#L6377)

## Buddy Brawl

### POST `?action=bk_host`

The host's heartbeat, every second, or four times a second while any phone
is relayed. Stores snap, the latest game snapshot, for relayed phones to
read, and answers the handshake messages for the host above `after` and
every phone in the room: pid, name, critter, its latest controls, and
whether it is relayed (sent controls through bk_relay in the last ten
seconds). Beats with no messages are left out of the an_api counts.

- **Auth:** Buddy Brawl room token — `X-BK-Token`
- **Takes:** body: { after, snap? }  header: X-BK-Token (host only)
- **Source:** [`api.php:9556`](../api.php#L9556)

### POST `?action=bk_join`

Joins a room from its code, as the next pid. Answers the pid and a token
for X-BK-Token; the phone then sends the host a WebRTC offer with bk_send.
A full room, eight phones and the host, answers 409. Capped at 60 tries per address per
hour, so codes cannot be guessed at speed.

- **Auth:** None
- **Takes:** body: { code, name, critter }
- **Source:** [`api.php:9497`](../api.php#L9497)

### POST `?action=bk_leave`

Leaves the room. When the host leaves, the room closes for everyone.

- **Auth:** Buddy Brawl room token — `X-BK-Token`
- **Takes:** header: X-BK-Token
- **Source:** [`api.php:9607`](../api.php#L9607)

### POST `?action=bk_new`

Opens a room with this phone as its host (pid 0). Answers the four-digit
code (siteCode) the others type to join, and the token this phone sends as
X-BK-Token from then on. Capped at 30 rooms per address per hour.

- **Auth:** None
- **Takes:** body: { name, critter }
- **Source:** [`api.php:9472`](../api.php#L9472)

### GET `?action=bk_poll`

Handshake messages for this phone with an id above N. A joining phone polls
this until the host answers its offer, then stops. An empty poll is left
out of the an_api request counts.

- **Auth:** Buddy Brawl room token — `X-BK-Token`
- **Takes:** &after=N  header: X-BK-Token
- **Query parameters:** `after`
- **Source:** [`api.php:9539`](../api.php#L9539)

### POST `?action=bk_relay`

For a phone that could not connect to the host directly: stores its
controls (a short JSON string) and answers the host's latest snapshot.
Sent a few times a second, so it is left out of the an_api counts.

- **Auth:** Buddy Brawl room token — `X-BK-Token`
- **Takes:** body: { input }  header: X-BK-Token
- **Source:** [`api.php:9590`](../api.php#L9590)

### POST `?action=bk_send`

Leaves one handshake message (a WebRTC offer or answer, as JSON text) for
another phone in the same room, which picks it up with bk_poll or bk_host.
At most 30 a minute per phone; messages are kept ten minutes.

- **Auth:** Buddy Brawl room token — `X-BK-Token`
- **Takes:** body: { to, body }  header: X-BK-Token
- **Source:** [`api.php:9520`](../api.php#L9520)

## Bowl Buddy

### POST `?action=bw_join`

Takes the other side of a game from its code. Answers a token for X-BW-Token.
A game with both phones already in it answers 409. Capped at 60 tries per
address per hour, so codes cannot be guessed at speed.

- **Auth:** None
- **Takes:** body: { code }
- **Source:** [`api.php:9656`](../api.php#L9656)

### POST `?action=bw_leave`

Ends the game for both phones and deletes it.

- **Auth:** None
- **Takes:** header: X-BW-Token
- **Source:** [`api.php:9702`](../api.php#L9702)

### POST `?action=bw_new`

Starts a two-phone game with this phone as its host. Answers the four-digit
code (siteCode) the other types or scans to join, and the token this phone
sends as X-BW-Token from then on. Capped at 30 per address per hour.

- **Auth:** None
- **Source:** [`api.php:9642`](../api.php#L9642)

### POST `?action=bw_sync`

The heartbeat of both phones. Stores this phone's handshake (sig, a WebRTC
offer or answer as JSON text) and, with no direct link, its latest game
message (msg), and answers the other phone's { sig, msg }, and on: whether it
has called in the last eight seconds. Sent many times a second without a
direct link, so it is left out of the an_api request counts.

- **Auth:** None
- **Takes:** body: { sig?, msg? }  header: X-BW-Token
- **Source:** [`api.php:9682`](../api.php#L9682)

## Sheepshead

### POST `?action=sh_join`

Takes a seat in a game from its code (or the link in the TV's QR code).
Before the game starts it is a new seat; once it has started, it is a seat
a bot is playing, whose cards and money the newcomer takes over. A game
with every seat held by a person answers 409. Capped at 30 tries per
address per hour, so codes cannot be guessed at speed.

- **Auth:** None
- **Takes:** body: { code, name }
- **Source:** [`api.php:7376`](../api.php#L7376)

### POST `?action=sh_move`

One move: pick, pass, call (alone or the next jack), take (at: two of the
three face-down blind cards, 6-handed), roll, bury (cards), play (card), next (ready for the
next hand), buyin, leave; and for the host: players (n, in the lobby),
start, deal (without waiting for everyone), bot (hand a seat to a bot)
and end. The server checks it is this seat's move and legal. Answers the
new state, or 409 with the reason and the current state, so the page can
catch up. Then tells anyone it hands a move to (shNotify).

- **Auth:** None
- **Takes:** body: { code, move, card?, cards?, at?, alone?, n?, seat? }  header: X-SH-Token
- **Source:** [`api.php:7464`](../api.php#L7464)

### POST `?action=sh_new`

Starts a Sheepshead game for n players (4-6) and takes the first seat, as
host. Answers the game's four-digit code (siteCode), which others join with, and
a seat token the page keeps and sends as X-SH-Token from then on. No
account: losing the token means losing the seat (a bot keeps it warm, and
joining again takes it back). Capped at 20 games per address per hour.

- **Auth:** None
- **Takes:** body: { name, n }
- **Source:** [`api.php:7345`](../api.php#L7345)

### POST `?action=sh_push`

header: X-SH-Token
Turns turn notifications on or off for this seat of a game. The page gets
the key to subscribe with from cr_push_key, which Cribbage shares. The
subscription must point at a known push service. One per seat.

- **Auth:** None
- **Takes:** body: { code, sub: { endpoint, keys: { p256dh, auth } } } or { code, off: true }
- **Source:** [`api.php:7493`](../api.php#L7493)

### GET `?action=sh_state`

The game as this seat sees it. Phones poll this; each poll may let a due
bot move first (shTick). If the game is still at version N it answers only
{v, same: true}, and that poll is left out of the an_api request counts,
which polling would otherwise swamp.

- **Auth:** None
- **Takes:** &code=X&v=N  header: X-SH-Token
- **Query parameters:** `code`, `v`
- **Source:** [`api.php:7416`](../api.php#L7416)

### GET `?action=sh_watch`

The table as the TV shows it: everything everyone can see, and no one's
cards. Open to anyone with the code, which is the same code that joins
the game. Polls like sh_state, and lets a due bot move the same way.

- **Auth:** None
- **Takes:** &code=X&v=N
- **Query parameters:** `code`, `v`
- **Source:** [`api.php:7439`](../api.php#L7439)

## Settlers of Silicon

### POST `?action=st_join`

Takes a seat in a game from its code. Before the game starts it is a new
seat; after, it is a seat a bot is playing, with everything that bot has
built: one the same name left, if there is one. A game with a person in
every seat answers 409. Capped at 30 tries per address per hour, so codes
cannot be guessed at speed.

- **Auth:** None
- **Takes:** body: { code, name }
- **Source:** [`api.php:8156`](../api.php#L8156)

### POST `?action=st_move`

One request from a seat. act plays a move in the game (a: roll, pipe, dc,
campus, card, play, bank, protest, discard, skip, end). Trading between
players is offer (give, get), answer (yes, and the offer's at), deal (with)
and cancel. leave gives the seat to a bot. For the host: players (n, in the
lobby), start, bot (hand a seat to a bot), again (a new game at the same
table) and end. The server checks it is this seat's move and legal. Answers
the new state, or 409 with the reason and the current state, so the page
can catch up. Then tells anyone it hands a move to (stNotify).

- **Auth:** None
- **Takes:** body: { code, move, a?, give?, get?, with?, yes?, at?, n?, seat? }  header: X-ST-Token
- **Source:** [`api.php:8212`](../api.php#L8212)

### POST `?action=st_new`

Starts an online game of Settlers of Silicon for n players (3 or 4) and
takes the first seat, as host. Answers the game's four-digit code
(siteCode), which others join with, and a seat token the page keeps and
sends as X-ST-Token from then on. No account: losing the token means losing
the seat, though joining again takes back a seat a bot is keeping warm.
Capped at 20 games per address per hour.

- **Auth:** None
- **Takes:** body: { name, n }
- **Source:** [`api.php:8128`](../api.php#L8128)

### POST `?action=st_push`

header: X-ST-Token
Turns turn notifications on or off for this seat of a game, exactly as
sh_push does for Sheepshead.

- **Auth:** None
- **Takes:** body: { code, sub: { endpoint, keys: { p256dh, auth } } } or { code, off: true }
- **Source:** [`api.php:8237`](../api.php#L8237)

### GET `?action=st_state`

The game as this seat sees it. Phones poll this; each poll may let a due
bot move first (stTick). If the game is still at version N it answers only
{v, same: true, bot}, and that poll is left out of the an_api request counts,
which polling would otherwise swamp.

- **Auth:** None
- **Takes:** &code=X&v=N  header: X-ST-Token
- **Query parameters:** `code`, `v`
- **Source:** [`api.php:8187`](../api.php#L8187)

## Solitaire

### GET `?action=so_board`

A score is seconds plus moves, so the lowest is first. One row per name,
holding that name's best game.

- **Auth:** None
- **Takes:** the ten best Solitaire scores of all time (no auth).
- **Source:** [`api.php:1787`](../api.php#L1787)

### POST `?action=so_save`

The score is worked out here. A name keeps only its best game. Phones post
games finished offline later and may post one twice, which changes nothing.
Fewer than 60 moves is refused: 52 cards to put up and at least 8 draws to
see the whole deck. So is under 20 seconds.

- **Auth:** None
- **Takes:** body: { name, secs, moves } — no auth required.
- **Source:** [`api.php:1799`](../api.php#L1799)

## Finance

### POST `?action=fn_save`

Replaces the vault. version is the one the page last loaded; if another
device has saved since, nothing is written and the reply is 409 with the
current version, so the page reloads instead of overwriting newer data.
blob is opaque ciphertext, held to a plain-text shape and 1 MB.

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** {blob, version}
- **Source:** [`api.php:8708`](../api.php#L8708)

### GET `?action=fn_vault`

The encrypted vault and its version. blob is null until the first save.
Unlocked with the admin secret, the same one Stats uses. The page also
derives its AES key from that secret (PBKDF2, in the browser), so the
database only ever holds and returns ciphertext.

- **Auth:** Admin — `X-Admin-Secret`
- **Source:** [`api.php:8688`](../api.php#L8688)

## Gifts

### POST `?action=gf_idea_delete`

- **Auth:** None
- **Takes:** {id}
- **Source:** [`api.php:8900`](../api.php#L8900)

### POST `?action=gf_idea_save`

Adds an idea (no id) or replaces one (id), which can also move it to another
person. link must be http(s) so it is safe to render as a link; price is
optional. status_at moves only when status actually changes, so re-saving a
given gift's note keeps the date it was given.

- **Auth:** None
- **Takes:** {id?, person_id, title, link, price, note, status}
- **Source:** [`api.php:8858`](../api.php#L8858)

### GET `?action=gf_list`

The whole shared list in one request: people by name, and ideas oldest
first. The page groups ideas under people itself. Open, like every Gifts
endpoint: the list belongs to the owner's account (gfOwner).

- **Auth:** None
- **Source:** [`api.php:8803`](../api.php#L8803)

### POST `?action=gf_person_delete`

Removes a person and, through the foreign key, every idea filed under them.

- **Auth:** None
- **Takes:** {id}
- **Source:** [`api.php:8843`](../api.php#L8843)

### POST `?action=gf_person_save`

Adds a person (no id) or replaces one's details (id). birthday is 'MM-DD',
or empty to leave it unknown; Feb 29 is allowed.

- **Auth:** None
- **Takes:** {id?, name, note, birthday}
- **Source:** [`api.php:8817`](../api.php#L8817)

### POST `?action=gf_scan`

Reads a photo or screenshot of a gift list into items {title, price, link}.
Saves nothing: the page puts the items in the Add a list box as lines for
the person to check and edit, and only Add saves them, through
gf_idea_save. The photo is never written to disk, and is shrunk with
cpPrepareImage first. Rate-limited for the whole list (gfScanLimit).

- **Auth:** None
- **Takes:** (multipart: photo)
- **Source:** [`api.php:9026`](../api.php#L9026)

## Secret Santa

### GET `?action=ss_admin`

Everyone's name and PIN, so the organizer can help anyone who forgets,
and whether each has notifications on. Once the names are drawn, also who
each person buys for (giftee). Only the organizer can see the whole list.

- **Auth:** Admin — Secret Santa organizer, `X-SS-Token`
- **Takes:** header: X-SS-Token (the organizer's)
- **Source:** [`api.php:9331`](../api.php#L9331)

### POST `?action=ss_draw`

Starts the Secret Santa: shuffles everyone into one circle and gives each
person the next one round it. Nobody gets themselves, and with three or
more nobody is paired both ways. Closes sign up and tells everyone with
notifications on.

- **Auth:** Admin — Secret Santa organizer, `X-SS-Token`
- **Takes:** header: X-SS-Token (the organizer's)
- **Source:** [`api.php:9346`](../api.php#L9346)

### GET `?action=ss_home`

The front page: whether the names have been drawn, everyone who has
signed up (names only, in sign-up order), and the organizer's notice.

- **Auth:** None
- **Source:** [`api.php:9184`](../api.php#L9184)

### POST `?action=ss_interests`

Saves "My current interests and gift ideas", which their Secret Santa sees.

- **Auth:** Secret Santa sign-in — `X-SS-Token`
- **Takes:** body: { text }  header: X-SS-Token
- **Source:** [`api.php:9266`](../api.php#L9266)

### POST `?action=ss_login`

Signs a device in. Every device of one person shares the same token, so
signing in on a new phone does not sign out the old one. Wrong PINs are
limited by ssTryLimit().

- **Auth:** None
- **Takes:** body: { name, pin }
- **Source:** [`api.php:9216`](../api.php#L9216)

### GET `?action=ss_me`

Everything on a person's own page: their name and interests, and once the
names are drawn, who they buy for (with that person's interests) and both
anonymous chats. Their own Secret Santa's name is never sent.

- **Auth:** Secret Santa sign-in — `X-SS-Token`
- **Takes:** header: X-SS-Token  (&poll=1 for the page's background refresh)
- **Query parameters:** `poll`
- **Source:** [`api.php:9235`](../api.php#L9235)

### POST `?action=ss_notice`

The notification blast: the text shows at the top of everyone's page
until replaced, and goes out as a push to everyone who turned
notifications on. Empty text clears the notice without sending anything.

- **Auth:** Admin — Secret Santa organizer, `X-SS-Token`
- **Takes:** body: { text }  header: X-SS-Token (the organizer's)
- **Source:** [`api.php:9392`](../api.php#L9392)

### POST `?action=ss_push`

Turns notifications on or off for this person: the organizer's notices
and new chat messages. One device per person; a new one replaces the old.
The page gets the public key from cr_push_key.

- **Auth:** Secret Santa sign-in — `X-SS-Token`
- **Takes:** body: { sub: { endpoint, keys: { p256dh, auth } } } or { off: true }  header: X-SS-Token
- **Source:** [`api.php:9308`](../api.php#L9308)

### POST `?action=ss_remove`

Takes someone off the list (a duplicate, or someone not coming). Only
before the draw, and never the organizer.

- **Auth:** Admin — Secret Santa organizer, `X-SS-Token`
- **Takes:** body: { id }  header: X-SS-Token (the organizer's)
- **Source:** [`api.php:9378`](../api.php#L9378)

### POST `?action=ss_send`

Sends an anonymous message: to the person they buy for ("giftee"), or back
to their own Secret Santa ("santa"). The other side gets a push if they
turned notifications on. Neither message names who is buying.

- **Auth:** Secret Santa sign-in — `X-SS-Token`
- **Takes:** body: { to: 'giftee' \| 'santa', body }  header: X-SS-Token
- **Source:** [`api.php:9280`](../api.php#L9280)

### POST `?action=ss_signup`

Joins the exchange with a name and a 4-digit PIN, and signs this device
in. Closed once the names are drawn. A name already taken (ignoring case)
is refused, since the name is how people log in.

- **Auth:** None
- **Takes:** body: { name, pin }
- **Source:** [`api.php:9195`](../api.php#L9195)

### POST `?action=ss_undraw`

Undoes the draw so someone late can still sign up: clears everyone's
person and every chat message, and reopens sign up. Interests are kept.

- **Auth:** Admin — Secret Santa organizer, `X-SS-Token`
- **Takes:** header: X-SS-Token (the organizer's)
- **Source:** [`api.php:9366`](../api.php#L9366)

## Build Buddy

### GET `?action=tc_home`

Everything the page shows, as { docs: { id: document } }.

- **Auth:** Build Buddy sign-in — `X-TC-Token`
- **Takes:** header: X-TC-Token
- **Source:** [`api.php:9834`](../api.php#L9834)

### POST `?action=tc_login`

Signs a device in for a year. Wrong PINs are limited to 10 an hour from one
address and 60 an hour from everywhere together, so a guesser with many
addresses still needs about a year for the million PINs. Devices already
signed in are not affected by the limit.

- **Auth:** None
- **Takes:** body: { pin }
- **Source:** [`api.php:9801`](../api.php#L9801)

### POST `?action=tc_logout`

Signs this device out.

- **Auth:** Build Buddy sign-in — `X-TC-Token`
- **Takes:** header: X-TC-Token
- **Source:** [`api.php:9825`](../api.php#L9825)

### POST `?action=tc_save`

Saves one document, or deletes it when data is null. The sync-*, note and
advice documents belong to the daily update and cannot be written here.

- **Auth:** Build Buddy sign-in — `X-TC-Token`
- **Takes:** header: X-TC-Token  body: { id, data }
- **Source:** [`api.php:9844`](../api.php#L9844)

### POST `?action=tc_setup`

Sets or changes the PIN (6 digits), signs every other device out and signs
this one in. The daily update's key is made the first time, or again when
new_key is true, and is returned only then: it is stored as a hash.

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** header: X-Admin-Secret  body: { pin, new_key? }
- **Source:** [`api.php:9778`](../api.php#L9778)

### GET `?action=tc_sync`

What the daily update needs before it writes: the gate and the session
types it bans, when the last update ran, messages and check-ins waiting for
a reply, the last 60 days of activities, recent lifts, and every document
the person wrote.

- **Auth:** Admin — Build Buddy daily update, `X-TC-Sync-Token`
- **Takes:** header: X-TC-Sync-Token
- **Source:** [`api.php:9863`](../api.php#L9863)

### POST `?action=tc_sync`

body: { activities?, workouts?, miles?, note?, advice?, goals?, remove_goals?, reply?, reply_to?, draft?, import? }
The daily update's write. activities and workouts are merged by id, so
sending an overlapping window is safe; anything older than 400 days is
dropped. note replaces the note on the Week tab, reply is added to the chat
(reply_to is the "at" of the last message it answers), draft is a week for the person to accept (refused if it holds a session type
the gate bans), miles is { Monday: miles } for weeks before the activities
start, and import adds documents that do not exist yet, never replacing one.
advice replaces the check-in advice on the Coach tab. goals adds goals, or
changes only the fields sent when an entry has the id of a goal; a new one
with the title of a goal still open changes that goal, so a resend is safe.
remove_goals is a list of goal ids to delete.
All of it is saved, or none.

- **Auth:** Admin — Build Buddy daily update, `X-TC-Sync-Token`
- **Takes:** header: X-TC-Sync-Token
- **Source:** [`api.php:9899`](../api.php#L9899)

## Update Notifications

### POST `?action=delete_subscriber`

Removes one contact from the update list, e.g. to test the sign-up flow from
a clean slate. Normalizes the value the same way subscribe does, so "555 010 0199"
finds the row stored as "+15550100199". Admin-gated because it removes
someone else's consent record and confirms whether a contact is on the list.

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** header: X-Admin-Secret  body: { contact_value }
- **Source:** [`api.php:2815`](../api.php#L2815)

### POST `?action=notify_subscribers`

Called by the GitHub Actions deploy workflow when CHANGELOG.md changes.

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** header: X-Admin-Secret  body: { message }
- **Source:** [`api.php:2769`](../api.php#L2769)

### GET `?action=resetTestPhone`

Removes the operator's own test phone from the list so sign-up can be tested
from a clean slate. Takes no input and needs no secret, so it
can be tapped from a phone browser. Safe to leave open only because it can
touch exactly one row: the number comes from server configuration, never
from the request, and the repo is public so it is not written here. With no
test phone configured it does nothing.

- **Auth:** None
- **Source:** [`api.php:2849`](../api.php#L2849)

### GET `?action=sms_diag`

Why did a text not arrive? Reports whether this server has Twilio configured
and whether the number is on the subscriber list, which between them explain
most silent failures. Sends nothing. Admin-gated because it reports on the
host's configuration.

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** &to=…  header: X-Admin-Secret
- **Query parameters:** `to`
- **Source:** [`api.php:2724`](../api.php#L2724)

### POST `?action=sms_diag`

Sends the opt-in confirmation to one number and returns Twilio's verdict
verbatim — HTTP status, message SID and error code. The only way to see why
a send failed without reading the host's error log. Costs one message.

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** &to=…  header: X-Admin-Secret
- **Query parameters:** `to`
- **Source:** [`api.php:2756`](../api.php#L2756)

### POST `?action=subscribe`

"website" is an invisible honeypot field — real users never fill it in.

- **Auth:** None
- **Takes:** body: { contact_type: 'email'\|'phone', contact_value, website? }
- **Source:** [`api.php:2624`](../api.php#L2624)

### GET `?action=unsubscribe`

- **Auth:** Single-use link token — `?token=`
- **Takes:** &token=xxx — clicked from an email/SMS, so it renders HTML, not JSON
- **Query parameters:** `token`
- **Source:** [`api.php:2705`](../api.php#L2705)

## Analytics

### DELETE `?action=an_fixed_cost`

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** &id=X  header: X-Admin-Secret
- **Query parameters:** `id`
- **Source:** [`api.php:10664`](../api.php#L10664)

### POST `?action=an_fixed_cost`

Add a recurring cost for stats.html, or update one when id is given. period
is 'month' or 'year'.

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** header: X-Admin-Secret  body: { id?, label, amount, period }
- **Source:** [`api.php:10641`](../api.php#L10641)

### POST `?action=an_hit`

The page-view beacon every page sends on load: path, referrer, device class,
installed-as-app, theme and language. Open by necessity, and it always
answers 204 so a caller cannot tell whether a hit was kept. The server adds
browser and OS families and the city, which is looked up from the IP; the IP
itself is never stored.

- **Auth:** None
- **Takes:** body: { p, r, d, i, t, l }
- **Source:** [`api.php:10454`](../api.php#L10454)

### GET `?action=an_stats`

Everything stats.html shows, for the last `days` days (1–90, today included)
in the caller's timezone, given as minutes east of UTC. "Visitors" counts
each visitor once per day, because the hash that identifies them changes
daily — so over a range it is visitor-days, not people. `history` is the
daily series for all time, in UTC days, including days already rolled up
out of an_hits. `app` (a key from anApps, listed in `apps`) narrows every
number to that app's pages and API actions, and adds `app` with its own
table counts. Twilio and fixed costs are site-wide, so they are left out for
one app; `app_views` (views grouped by app) only comes for the whole site.

- **Auth:** Admin — `X-Admin-Secret`
- **Takes:** &days=30&tz=-300&app=toolshare  header: X-Admin-Secret
- **Query parameters:** `days`, `tz`, `app`
- **Source:** [`api.php:10506`](../api.php#L10506)

## Schema

All tables live in one database and are created on demand — the
`CREATE TABLE IF NOT EXISTS` block at the top of `api.php` runs on every
request. New tables appear automatically; column changes to an existing
table need a manual `ALTER` against the live database.

### Meeting Cost Timer

#### `meetings`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
title      VARCHAR(120)  NOT NULL
cost       DECIMAL(12,2) NOT NULL
seconds    INT           NOT NULL
week_key   DATE          NOT NULL
created_at DATETIME      DEFAULT CURRENT_TIMESTAMP
```

### Track Timer

#### `track_sessions`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
name       VARCHAR(120)  NOT NULL
duration   BIGINT        NOT NULL
athletes   LONGTEXT      NOT NULL
created_at DATETIME      DEFAULT CURRENT_TIMESTAMP
```

### Toolshare

#### `tb_users`

```sql
id            INT AUTO_INCREMENT PRIMARY KEY
username      VARCHAR(60)  NOT NULL UNIQUE
password_hash VARCHAR(255) NOT NULL
display_name  VARCHAR(80)  NOT NULL
email         VARCHAR(120) NOT NULL
token         VARCHAR(64)  DEFAULT NULL
created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP
```

#### `tb_tools`

```sql
id          INT AUTO_INCREMENT PRIMARY KEY
owner_id    INT           NOT NULL
name        VARCHAR(120)  NOT NULL
brand       VARCHAR(80)   DEFAULT NULL
category    VARCHAR(60)   DEFAULT NULL
notes       TEXT          DEFAULT NULL
photo_url   VARCHAR(255)  DEFAULT NULL
status      ENUM('available','borrowed') DEFAULT 'available'
created_at  DATETIME      DEFAULT CURRENT_TIMESTAMP
FOREIGN KEY (owner_id) REFERENCES tb_users(id) ON DELETE CASCADE
```

#### `tb_requests`

```sql
id           INT AUTO_INCREMENT PRIMARY KEY
tool_id      INT           NOT NULL
requester_id INT           NOT NULL
owner_id     INT           NOT NULL
status       ENUM('pending','approved','declined','returned') DEFAULT 'pending'
message      TEXT          DEFAULT NULL
created_at   DATETIME      DEFAULT CURRENT_TIMESTAMP
updated_at   DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
FOREIGN KEY (tool_id)      REFERENCES tb_tools(id)   ON DELETE CASCADE
FOREIGN KEY (requester_id) REFERENCES tb_users(id)   ON DELETE CASCADE
FOREIGN KEY (owner_id)     REFERENCES tb_users(id)   ON DELETE CASCADE
```

#### `tb_sessions`

```sql
token      VARCHAR(64) PRIMARY KEY
user_id    INT         NOT NULL
created_at DATETIME    DEFAULT CURRENT_TIMESTAMP
INDEX idx_user (user_id)
FOREIGN KEY (user_id) REFERENCES tb_users(id) ON DELETE CASCADE
```

#### `tb_friendships`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
user_a     INT NOT NULL
user_b     INT NOT NULL
created_at DATETIME DEFAULT CURRENT_TIMESTAMP
UNIQUE KEY unique_pair (user_a, user_b)
FOREIGN KEY (user_a) REFERENCES tb_users(id) ON DELETE CASCADE
FOREIGN KEY (user_b) REFERENCES tb_users(id) ON DELETE CASCADE
```

### Travel Buddy

#### `ft_users`

```sql
id            INT AUTO_INCREMENT PRIMARY KEY
username      VARCHAR(60)  NOT NULL UNIQUE
password_hash VARCHAR(255) NOT NULL
display_name  VARCHAR(80)  NOT NULL
token         VARCHAR(64)  DEFAULT NULL
created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP
```

#### `ft_flights`

```sql
id             INT AUTO_INCREMENT PRIMARY KEY
user_id        INT          NOT NULL
from_code      VARCHAR(4)   NOT NULL
to_code        VARCHAR(4)   NOT NULL
from_city      VARCHAR(100) NOT NULL
to_city        VARCHAR(100) NOT NULL
flight_date    DATE         NOT NULL
airline        VARCHAR(80)  DEFAULT NULL
seat_class     VARCHAR(30)  DEFAULT NULL
flight_number  VARCHAR(20)  DEFAULT NULL
created_at     DATETIME     DEFAULT CURRENT_TIMESTAMP
FOREIGN KEY (user_id) REFERENCES ft_users(id) ON DELETE CASCADE
```

#### `ft_sessions`

```sql
token_hash CHAR(64)  PRIMARY KEY
user_id    INT       NOT NULL
created_at DATETIME  DEFAULT CURRENT_TIMESTAMP
INDEX idx_user (user_id)
FOREIGN KEY (user_id) REFERENCES ft_users(id) ON DELETE CASCADE
```

#### `ft_trips`

```sql
id          INT AUTO_INCREMENT PRIMARY KEY
user_id     INT          NOT NULL
client_id   CHAR(36)     NOT NULL
name        VARCHAR(120) NOT NULL
started_on  DATE         NOT NULL
ended_on    DATE         DEFAULT NULL
created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP
UNIQUE KEY uq_client (user_id, client_id)
FOREIGN KEY (user_id) REFERENCES ft_users(id) ON DELETE CASCADE
```

#### `ft_drives`

```sql
id          INT AUTO_INCREMENT PRIMARY KEY
trip_id     INT          NOT NULL
from_label  VARCHAR(100) NOT NULL
to_label    VARCHAR(100) NOT NULL
drive_date  DATE         NOT NULL
miles       INT          NOT NULL
FOREIGN KEY (trip_id) REFERENCES ft_trips(id) ON DELETE CASCADE
```

### Glucose

#### `bg_readings`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
reading_at DATETIME     NOT NULL
mgdl       SMALLINT     NOT NULL
trend      VARCHAR(20)  DEFAULT NULL
created_at DATETIME     DEFAULT CURRENT_TIMESTAMP
UNIQUE KEY uniq_reading_at (reading_at)
```

#### `bg_events`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
start_at   DATETIME     NOT NULL
end_at     DATETIME     DEFAULT NULL
tag        VARCHAR(32)  NOT NULL
note       VARCHAR(500) DEFAULT NULL
created_at DATETIME     DEFAULT CURRENT_TIMESTAMP
updated_at DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
INDEX idx_start (start_at)
```

#### `bg_pump`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
source_id  VARCHAR(120) NOT NULL
kind       VARCHAR(16)  NOT NULL
start_at   DATETIME     NOT NULL
end_at     DATETIME     DEFAULT NULL
units      DECIMAL(8,3) DEFAULT NULL
rate       DECIMAL(8,3) DEFAULT NULL
carbs      DECIMAL(6,1) DEFAULT NULL
label      VARCHAR(64)  DEFAULT NULL
raw        MEDIUMTEXT   DEFAULT NULL
updated_at DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
UNIQUE KEY uniq_source (source_id)
INDEX idx_start (start_at)
```

#### `bg_pump_cursor`

```sql
feed            VARCHAR(32) PRIMARY KEY
last_updated_at VARCHAR(40) NOT NULL
last_guid       VARCHAR(64) NOT NULL
updated_at      DATETIME    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
```

### Confidence Pool

#### `cp_weeks`

```sql
id                INT AUTO_INCREMENT PRIMARY KEY
season            INT          NOT NULL
week              INT          NOT NULL
push_rule         ENUM('award','void') DEFAULT 'void'
scores_fetched_at DATETIME     DEFAULT NULL
created_at        DATETIME     DEFAULT CURRENT_TIMESTAMP
UNIQUE KEY uk_season_week (season, week)
```

#### `cp_games`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
week_id    INT          NOT NULL
sort_order INT          NOT NULL
away_team  VARCHAR(8)   NOT NULL
home_team  VARCHAR(8)   NOT NULL
favorite   ENUM('home','away') NOT NULL
spread     DECIMAL(4,1) NOT NULL
espn_id    VARCHAR(24)  DEFAULT NULL
away_score INT          DEFAULT 0
home_score INT          DEFAULT 0
state      ENUM('pre','in','post') DEFAULT 'pre'
detail     VARCHAR(60)  DEFAULT NULL
kickoff    DATETIME     DEFAULT NULL
UNIQUE KEY uk_week_order (week_id, sort_order)
FOREIGN KEY (week_id) REFERENCES cp_weeks(id) ON DELETE CASCADE
```

#### `cp_records`

```sql
season     INT          NOT NULL
team       VARCHAR(8)   NOT NULL
record     VARCHAR(12)  NOT NULL
updated_at DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
PRIMARY KEY (season, team)
```

#### `cp_entries`

```sql
id          INT AUTO_INCREMENT PRIMARY KEY
week_id     INT          NOT NULL
player_name VARCHAR(60)  NOT NULL
created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP
updated_at  DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
UNIQUE KEY uk_week_player (week_id, player_name)
FOREIGN KEY (week_id) REFERENCES cp_weeks(id) ON DELETE CASCADE
```

#### `cp_picks`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
entry_id   INT NOT NULL
game_id    INT NOT NULL
pick       ENUM('home','away') NOT NULL
confidence INT NOT NULL
UNIQUE KEY uk_entry_game (entry_id, game_id)
UNIQUE KEY uk_entry_conf (entry_id, confidence)
FOREIGN KEY (entry_id) REFERENCES cp_entries(id) ON DELETE CASCADE
FOREIGN KEY (game_id)  REFERENCES cp_games(id)   ON DELETE CASCADE
```

#### `cp_players`

```sql
id          INT AUTO_INCREMENT PRIMARY KEY
phone       VARCHAR(20)  NOT NULL UNIQUE
player_name VARCHAR(60)  NOT NULL
opted_out   TINYINT(1)   DEFAULT 0
created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP
updated_at  DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
```

#### `cp_pending`

```sql
id          INT AUTO_INCREMENT PRIMARY KEY
token       VARCHAR(40)  NOT NULL UNIQUE
week_id     INT          NOT NULL
player_name VARCHAR(60)  NOT NULL
phone       VARCHAR(20)  DEFAULT NULL
rows_json   LONGTEXT     NOT NULL
note        VARCHAR(255) DEFAULT NULL
claimed_at  DATETIME     DEFAULT NULL
created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP
INDEX idx_week (week_id)
FOREIGN KEY (week_id) REFERENCES cp_weeks(id) ON DELETE CASCADE
```

### WildcatsXC

#### `xc_meets`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
name       VARCHAR(160) NOT NULL
meet_date  DATE         NOT NULL
location   VARCHAR(160) DEFAULT NULL
created_at DATETIME     DEFAULT CURRENT_TIMESTAMP
INDEX idx_date (meet_date)
```

#### `xc_athletes`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
name       VARCHAR(80)  NOT NULL
school     VARCHAR(120) NOT NULL
match_key  VARCHAR(210) NOT NULL
created_at DATETIME     DEFAULT CURRENT_TIMESTAMP
UNIQUE KEY uniq_athlete (match_key)
```

#### `xc_results`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
meet_id    INT          NOT NULL
athlete_id INT          NOT NULL
race       VARCHAR(80)  NOT NULL
distance_m SMALLINT     DEFAULT NULL
place      SMALLINT     DEFAULT NULL
grade      TINYINT      DEFAULT NULL
time_ms    INT          NOT NULL
UNIQUE KEY uniq_run (meet_id, athlete_id)
INDEX idx_athlete (athlete_id)
FOREIGN KEY (meet_id)    REFERENCES xc_meets(id)    ON DELETE CASCADE
FOREIGN KEY (athlete_id) REFERENCES xc_athletes(id) ON DELETE CASCADE
```

#### `xc_pin_attempts`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
ip         VARCHAR(45) NOT NULL
created_at DATETIME    DEFAULT CURRENT_TIMESTAMP
KEY idx_ip (ip, created_at)
```

### Daily Tasks

#### `dt_scores`

```sql
id            INT AUTO_INCREMENT PRIMARY KEY
name          VARCHAR(60)  NOT NULL
task_count    INT          NOT NULL
total_seconds INT          NOT NULL
week_key      DATE         NOT NULL
created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP
INDEX idx_week (week_key, task_count, total_seconds)
```

#### `dt_tasks`

```sql
user_id     INT          NOT NULL
date_key    DATE         NOT NULL
tasks_json  LONGTEXT     NOT NULL
next_id     INT          NOT NULL DEFAULT 1
updated_at  DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
PRIMARY KEY (user_id, date_key)
FOREIGN KEY (user_id) REFERENCES tb_users(id) ON DELETE CASCADE
```

### DIY Projects

#### `diy_projects`

```sql
id             INT AUTO_INCREMENT PRIMARY KEY
user_id        INT           NOT NULL
title          VARCHAR(120)  NOT NULL
category       VARCHAR(60)   DEFAULT NULL
status         ENUM('ideation','design','planning','in_progress','done') NOT NULL DEFAULT 'ideation'
start_date     DATE          DEFAULT NULL
end_date       DATE          DEFAULT NULL
notes          TEXT          DEFAULT NULL
cover_photo_id INT           DEFAULT NULL
created_at     DATETIME      DEFAULT CURRENT_TIMESTAMP
updated_at     DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
INDEX idx_user (user_id, status)
FOREIGN KEY (user_id) REFERENCES tb_users(id) ON DELETE CASCADE
```

#### `diy_photos`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
project_id INT          NOT NULL
user_id    INT          NOT NULL
file       VARCHAR(40)  NOT NULL
width      INT          NOT NULL
height     INT          NOT NULL
bytes      INT          NOT NULL
created_at DATETIME     DEFAULT CURRENT_TIMESTAMP
INDEX idx_project (project_id)
INDEX idx_user (user_id)
FOREIGN KEY (project_id) REFERENCES diy_projects(id) ON DELETE CASCADE
FOREIGN KEY (user_id)    REFERENCES tb_users(id)     ON DELETE CASCADE
```

### Face Breaker

#### `fb_scores`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
name       VARCHAR(32)  NOT NULL
score      INT          NOT NULL
week_start DATE         NOT NULL
created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
INDEX idx_week_score (week_start, score)
```

### Ski Patrol

#### `sk_scores`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
name       VARCHAR(10)  NOT NULL UNIQUE
ms         INT          NOT NULL
created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
INDEX idx_ms (ms)
```

### Reaction Test

#### `reaction_scores`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
name       VARCHAR(60)  NOT NULL
avg_ms     INT          NOT NULL
week_key   DATE         NOT NULL
created_at DATETIME     DEFAULT CURRENT_TIMESTAMP
INDEX idx_week (week_key, avg_ms)
```

### Movie List

#### `ml_movies`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
title      VARCHAR(200) NOT NULL
year       SMALLINT     NOT NULL DEFAULT 0
emoji      VARCHAR(16)  NOT NULL DEFAULT ''
tissues    TINYINT      NOT NULL DEFAULT 3
vibe       VARCHAR(400) NOT NULL DEFAULT ''
tags       VARCHAR(200) NOT NULL DEFAULT ''
critics    TINYINT      DEFAULT NULL
audience   TINYINT      DEFAULT NULL
rt         VARCHAR(120) DEFAULT NULL
poster     VARCHAR(300) DEFAULT NULL
created_at DATETIME     DEFAULT CURRENT_TIMESTAMP
```

#### `ml_draft_log`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
ip         VARCHAR(45) NOT NULL
created_at DATETIME    DEFAULT CURRENT_TIMESTAMP
KEY idx_ip (ip, created_at)
```

#### `ml_watched`

```sql
movie_id   VARCHAR(20) NOT NULL PRIMARY KEY
tissues    TINYINT     NOT NULL DEFAULT 0
watched_at DATETIME    DEFAULT CURRENT_TIMESTAMP
```

### Cribbage

#### `cr_games`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
code       CHAR(6)     NOT NULL UNIQUE
tok0       CHAR(64)    NOT NULL
tok1       CHAR(64)    DEFAULT NULL
name0      VARCHAR(16) NOT NULL DEFAULT ''
name1      VARCHAR(16) NOT NULL DEFAULT ''
state      MEDIUMTEXT  NOT NULL
version    INT         NOT NULL DEFAULT 1
created_at DATETIME    DEFAULT CURRENT_TIMESTAMP
updated_at DATETIME    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
```

#### `cr_log`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
ip         VARCHAR(45) NOT NULL
kind       VARCHAR(8)  NOT NULL
created_at DATETIME    DEFAULT CURRENT_TIMESTAMP
KEY idx_ip (ip, kind, created_at)
```

#### `cr_push`

```sql
game_id    INT           NOT NULL
seat       TINYINT       NOT NULL
endpoint   VARCHAR(1000) NOT NULL
p256dh     VARCHAR(100)  NOT NULL
auth       VARCHAR(40)   NOT NULL
created_at DATETIME      DEFAULT CURRENT_TIMESTAMP
PRIMARY KEY (game_id, seat)
```

#### `cr_vapid`

```sql
id         TINYINT  NOT NULL PRIMARY KEY
pem        TEXT     NOT NULL
created_at DATETIME DEFAULT CURRENT_TIMESTAMP
```

### Buddy Brawl

#### `bk_rooms`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
code       CHAR(4)    NOT NULL UNIQUE
snap       MEDIUMTEXT DEFAULT NULL
next_pid   INT        NOT NULL DEFAULT 1
created_at DATETIME   DEFAULT CURRENT_TIMESTAMP
updated_at DATETIME   DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
```

#### `bk_players`

```sql
room_id    INT          NOT NULL
pid        INT          NOT NULL
tok        CHAR(64)     NOT NULL
name       VARCHAR(16)  NOT NULL DEFAULT ''
critter    TINYINT      NOT NULL DEFAULT 0
input      VARCHAR(255) NOT NULL DEFAULT ''
relay_at   DATETIME     DEFAULT NULL
created_at DATETIME     DEFAULT CURRENT_TIMESTAMP
PRIMARY KEY (room_id, pid)
UNIQUE KEY uq_tok (tok)
```

#### `bk_msgs`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
room_id    INT        NOT NULL
to_pid     INT        NOT NULL
from_pid   INT        NOT NULL
body       MEDIUMTEXT NOT NULL
created_at DATETIME   DEFAULT CURRENT_TIMESTAMP
KEY idx_to (room_id, to_pid, id)
```

#### `bk_log`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
ip         VARCHAR(45) NOT NULL
kind       VARCHAR(8)  NOT NULL
created_at DATETIME    DEFAULT CURRENT_TIMESTAMP
KEY idx_ip (ip, kind, created_at)
```

### Bowl Buddy

#### `bw_games`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
code       CHAR(4)    NOT NULL UNIQUE
tok0       CHAR(64)   NOT NULL
tok1       CHAR(64)   DEFAULT NULL
sig0       MEDIUMTEXT DEFAULT NULL
sig1       MEDIUMTEXT DEFAULT NULL
msg0       MEDIUMTEXT DEFAULT NULL
msg1       MEDIUMTEXT DEFAULT NULL
seen0      DATETIME   DEFAULT NULL
seen1      DATETIME   DEFAULT NULL
created_at DATETIME   DEFAULT CURRENT_TIMESTAMP
updated_at DATETIME   DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
KEY idx_tok0 (tok0)
KEY idx_tok1 (tok1)
```

### Sheepshead

#### `sh_games`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
code       CHAR(5)    NOT NULL UNIQUE
state      MEDIUMTEXT NOT NULL
version    INT        NOT NULL DEFAULT 1
created_at DATETIME   DEFAULT CURRENT_TIMESTAMP
updated_at DATETIME   DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
```

#### `sh_log`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
ip         VARCHAR(45) NOT NULL
kind       VARCHAR(8)  NOT NULL
created_at DATETIME    DEFAULT CURRENT_TIMESTAMP
KEY idx_ip (ip, kind, created_at)
```

#### `sh_push`

```sql
game_id    INT           NOT NULL
seat       TINYINT       NOT NULL
endpoint   VARCHAR(1000) NOT NULL
p256dh     VARCHAR(100)  NOT NULL
auth       VARCHAR(40)   NOT NULL
created_at DATETIME      DEFAULT CURRENT_TIMESTAMP
PRIMARY KEY (game_id, seat)
```

### Settlers of Silicon

#### `st_games`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
code       CHAR(5)    NOT NULL UNIQUE
state      MEDIUMTEXT NOT NULL
version    INT        NOT NULL DEFAULT 1
created_at DATETIME   DEFAULT CURRENT_TIMESTAMP
updated_at DATETIME   DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
```

#### `st_log`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
ip         VARCHAR(45) NOT NULL
kind       VARCHAR(8)  NOT NULL
created_at DATETIME    DEFAULT CURRENT_TIMESTAMP
KEY idx_ip (ip, kind, created_at)
```

#### `st_push`

```sql
game_id    INT           NOT NULL
seat       TINYINT       NOT NULL
endpoint   VARCHAR(1000) NOT NULL
p256dh     VARCHAR(100)  NOT NULL
auth       VARCHAR(40)   NOT NULL
created_at DATETIME      DEFAULT CURRENT_TIMESTAMP
PRIMARY KEY (game_id, seat)
```

### Solitaire

#### `so_scores`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
name       VARCHAR(12)  NOT NULL UNIQUE
score      INT          NOT NULL
secs       INT          NOT NULL
moves      INT          NOT NULL
created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
INDEX idx_score (score)
```

### Finance

#### `fn_vault`

```sql
id         TINYINT     NOT NULL PRIMARY KEY
ciphertext MEDIUMTEXT  NOT NULL
version    INT         NOT NULL DEFAULT 0
updated_at DATETIME    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
```

### Gifts

#### `gf_people`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
user_id    INT          NOT NULL
name       VARCHAR(80)  NOT NULL
note       VARCHAR(600) NOT NULL DEFAULT ''
birthday   CHAR(5)      DEFAULT NULL
created_at DATETIME     DEFAULT CURRENT_TIMESTAMP
KEY idx_user (user_id)
FOREIGN KEY (user_id) REFERENCES tb_users(id) ON DELETE CASCADE
```

#### `gf_ideas`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
user_id    INT           NOT NULL
person_id  INT           NOT NULL
title      VARCHAR(200)  NOT NULL
link       VARCHAR(600)  NOT NULL DEFAULT ''
price      DECIMAL(9,2)  DEFAULT NULL
note       VARCHAR(600)  NOT NULL DEFAULT ''
status     VARCHAR(8)    NOT NULL DEFAULT 'idea'
status_at  DATETIME      DEFAULT CURRENT_TIMESTAMP
created_at DATETIME      DEFAULT CURRENT_TIMESTAMP
KEY idx_user (user_id)
FOREIGN KEY (user_id)   REFERENCES tb_users(id)  ON DELETE CASCADE
FOREIGN KEY (person_id) REFERENCES gf_people(id) ON DELETE CASCADE
```

#### `gf_scan_log`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
user_id    INT      NOT NULL
created_at DATETIME DEFAULT CURRENT_TIMESTAMP
KEY idx_user_time (user_id, created_at)
```

### Secret Santa

#### `ss_people`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
name       VARCHAR(40)  NOT NULL
name_key   VARCHAR(40)  NOT NULL UNIQUE
pin        CHAR(4)      NOT NULL
token      CHAR(48)     NOT NULL UNIQUE
is_admin   TINYINT      NOT NULL DEFAULT 0
interests  TEXT         NULL
giftee_id  INT          NULL
created_at DATETIME     DEFAULT CURRENT_TIMESTAMP
```

#### `ss_state`

```sql
id         TINYINT  NOT NULL PRIMARY KEY
drawn_at   DATETIME NULL
notice     TEXT     NULL
notice_at  DATETIME NULL
```

#### `ss_msgs`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
santa_id   INT           NOT NULL
giftee_id  INT           NOT NULL
from_santa TINYINT       NOT NULL
body       VARCHAR(1000) NOT NULL
created_at DATETIME      DEFAULT CURRENT_TIMESTAMP
KEY idx_pair (santa_id, giftee_id, id)
```

#### `ss_push`

```sql
person_id  INT           NOT NULL PRIMARY KEY
endpoint   VARCHAR(1000) NOT NULL
p256dh     VARCHAR(100)  NOT NULL
auth       VARCHAR(40)   NOT NULL
created_at DATETIME      DEFAULT CURRENT_TIMESTAMP
```

#### `ss_tries`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
ip         VARCHAR(45) NOT NULL
created_at DATETIME    DEFAULT CURRENT_TIMESTAMP
KEY idx_ip_time (ip, created_at)
```

### Build Buddy

#### `tc_docs`

```sql
id         VARCHAR(40) NOT NULL PRIMARY KEY
body       LONGTEXT    NOT NULL
updated_at DATETIME    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4");
// The Build Buddy PIN (a password hash) and the daily update's key (a
// SHA-256). One row, made by tc_setup.
$pdo->exec("CREATE TABLE IF NOT EXISTS tc_auth (
id        TINYINT      NOT NULL PRIMARY KEY
pin_hash  VARCHAR(255) NOT NULL
sync_hash CHAR(64)     NOT NULL
```

#### `tc_sessions`

```sql
token_hash CHAR(64) NOT NULL PRIMARY KEY
created_at DATETIME DEFAULT CURRENT_TIMESTAMP
```

#### `tc_tries`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
ip         VARCHAR(45) NOT NULL
created_at DATETIME    DEFAULT CURRENT_TIMESTAMP
KEY idx_time (created_at)
```

### Update Notifications

#### `subscribers`

```sql
id            INT AUTO_INCREMENT PRIMARY KEY
contact_type  ENUM('email','phone') NOT NULL
contact_value VARCHAR(120) NOT NULL
unsub_token   VARCHAR(64)  NOT NULL
created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP
UNIQUE KEY uniq_contact (contact_type, contact_value)
```

### Analytics

#### `an_hits`

```sql
id        BIGINT AUTO_INCREMENT PRIMARY KEY
ts        DATETIME     NOT NULL
page      VARCHAR(60)  NOT NULL
vid       CHAR(16)     NOT NULL
referrer  VARCHAR(100) DEFAULT NULL
device    VARCHAR(8)   DEFAULT NULL
browser   VARCHAR(16)  DEFAULT NULL
os        VARCHAR(16)  DEFAULT NULL
installed TINYINT(1)   NOT NULL DEFAULT 0
theme     VARCHAR(5)   DEFAULT NULL
lang      VARCHAR(15)  DEFAULT NULL
city      VARCHAR(80)  DEFAULT NULL
region    VARCHAR(80)  DEFAULT NULL
country   CHAR(2)      DEFAULT NULL
lat       DECIMAL(5,2) DEFAULT NULL
lon       DECIMAL(5,2) DEFAULT NULL
KEY idx_ts (ts)
KEY idx_vid (vid, ts)
```

#### `an_daily`

```sql
day      DATE        NOT NULL
page     VARCHAR(60) NOT NULL
views    INT         NOT NULL
visitors INT         NOT NULL
PRIMARY KEY (day, page)
```

#### `an_salt`

```sql
day  DATE     NOT NULL PRIMARY KEY
salt CHAR(64) NOT NULL
```

#### `an_api`

```sql
day      DATE        NOT NULL
method   VARCHAR(7)  NOT NULL
action   VARCHAR(40) NOT NULL
calls    INT         NOT NULL DEFAULT 0
errors   INT         NOT NULL DEFAULT 0
total_ms BIGINT      NOT NULL DEFAULT 0
max_ms   INT         NOT NULL DEFAULT 0
PRIMARY KEY (day, method, action)
```

#### `an_ai`

```sql
day         DATE        NOT NULL
action      VARCHAR(40) NOT NULL
model       VARCHAR(60) NOT NULL
calls       INT         NOT NULL DEFAULT 0
input       BIGINT      NOT NULL DEFAULT 0
output      BIGINT      NOT NULL DEFAULT 0
cache_write BIGINT      NOT NULL DEFAULT 0
cache_read  BIGINT      NOT NULL DEFAULT 0
PRIMARY KEY (day, action, model)
```

#### `an_fixed_costs`

```sql
id         INT AUTO_INCREMENT PRIMARY KEY
label      VARCHAR(80)            NOT NULL
amount     DECIMAL(10,2)          NOT NULL
period     ENUM('month','year')   NOT NULL
created_at DATETIME               DEFAULT CURRENT_TIMESTAMP
```

#### `an_cache`

```sql
k          VARCHAR(80) NOT NULL PRIMARY KEY
v          MEDIUMTEXT  NOT NULL
fetched_at DATETIME    NOT NULL
```

### Other

#### `subscribe_attempts`

```sql
id            INT AUTO_INCREMENT PRIMARY KEY
ip            VARCHAR(45)  NOT NULL
contact_value VARCHAR(120) NOT NULL
texted        TINYINT(1)   NOT NULL DEFAULT 0
created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP
KEY idx_ip (ip, created_at)
KEY idx_contact (contact_value, created_at)
```
