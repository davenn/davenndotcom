<?php
// ============================================================
// davenn.com — Unified API v3
// Apps: Meeting Cost Timer · Track Timer · Toolshare
// Upload to GoDaddy hosting root. Fill in credentials below.
// ============================================================

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // lock to 'https://davenn.com' in production
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Auth-Token, X-BG-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

// ── LOAD .env ──────────────────────────────────────────────────────────────
$env_file = __DIR__ . '/.env';
if (file_exists($env_file)) {
    foreach (file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if ($line[0] === '#' || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $_ENV[trim($k)] = trim($v);
    }
}

// ── DB CONFIG ──────────────────────────────────────────────────────────────
$host = $_ENV['DB_HOST'] ?? 'localhost';
$db   = $_ENV['DB_NAME'] ?? '';
$user = $_ENV['DB_USER'] ?? '';
$pass = $_ENV['DB_PASS'] ?? '';

// ── UPLOAD CONFIG ──────────────────────────────────────────────────────────
$upload_dir = __DIR__ . ($_ENV['UPLOAD_DIR'] ?? '/uploads/tools/');
$upload_url = $_ENV['UPLOAD_URL'] ?? '';

// ── EMAIL CONFIG ───────────────────────────────────────────────────────────
$mail_from      = $_ENV['MAIL_FROM']      ?? '';
$mail_from_name = $_ENV['MAIL_FROM_NAME'] ?? '';
$app_url        = $_ENV['APP_URL']        ?? '';
// ──────────────────────────────────────────────────────────────────────────

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'DB connection failed: ' . $e->getMessage()]);
    exit;
}

// ── CREATE TABLES ──────────────────────────────────────────────────────────
$pdo->exec("CREATE TABLE IF NOT EXISTS meetings (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    title      VARCHAR(120)  NOT NULL,
    cost       DECIMAL(12,2) NOT NULL,
    seconds    INT           NOT NULL,
    week_key   DATE          NOT NULL,
    created_at DATETIME      DEFAULT CURRENT_TIMESTAMP
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS track_sessions (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(120)  NOT NULL,
    duration   BIGINT        NOT NULL,
    athletes   LONGTEXT      NOT NULL,
    created_at DATETIME      DEFAULT CURRENT_TIMESTAMP
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS tb_users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(60)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    display_name  VARCHAR(80)  NOT NULL,
    email         VARCHAR(120) NOT NULL,
    token         VARCHAR(64)  DEFAULT NULL,
    created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS tb_tools (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    owner_id    INT           NOT NULL,
    name        VARCHAR(120)  NOT NULL,
    brand       VARCHAR(80)   DEFAULT NULL,
    category    VARCHAR(60)   DEFAULT NULL,
    notes       TEXT          DEFAULT NULL,
    photo_url   VARCHAR(255)  DEFAULT NULL,
    status      ENUM('available','borrowed') DEFAULT 'available',
    created_at  DATETIME      DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES tb_users(id) ON DELETE CASCADE
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS tb_requests (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    tool_id      INT           NOT NULL,
    requester_id INT           NOT NULL,
    owner_id     INT           NOT NULL,
    status       ENUM('pending','approved','declined','returned') DEFAULT 'pending',
    message      TEXT          DEFAULT NULL,
    created_at   DATETIME      DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (tool_id)      REFERENCES tb_tools(id)   ON DELETE CASCADE,
    FOREIGN KEY (requester_id) REFERENCES tb_users(id)   ON DELETE CASCADE,
    FOREIGN KEY (owner_id)     REFERENCES tb_users(id)   ON DELETE CASCADE
)");

// Add invite_code column if not already present (safe migration — runs harmlessly)
try { $pdo->exec("ALTER TABLE tb_users ADD COLUMN invite_code VARCHAR(16) UNIQUE DEFAULT NULL"); } catch(PDOException $e) {}
// Expand category to TEXT to support multiple comma-separated tags
try { $pdo->exec("ALTER TABLE tb_tools MODIFY COLUMN category TEXT DEFAULT NULL"); } catch(PDOException $e) {}

// tb_sessions — one row per logged-in device, so signing in on a second device
// doesn't invalidate the first (tb_users.token used to be a single column, which
// meant only the most-recently-logged-in device stayed authenticated).
$pdo->exec("CREATE TABLE IF NOT EXISTS tb_sessions (
    token      VARCHAR(64) PRIMARY KEY,
    user_id    INT         NOT NULL,
    created_at DATETIME    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user (user_id),
    FOREIGN KEY (user_id) REFERENCES tb_users(id) ON DELETE CASCADE
)");
// Carry over any still-active legacy single-column token so existing sessions aren't logged out.
try { $pdo->exec("INSERT IGNORE INTO tb_sessions (token, user_id) SELECT token, id FROM tb_users WHERE token IS NOT NULL"); } catch(PDOException $e) {}

$pdo->exec("CREATE TABLE IF NOT EXISTS reaction_scores (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(60)  NOT NULL,
    avg_ms     INT          NOT NULL,
    week_key   DATE         NOT NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_week (week_key, avg_ms)
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS fb_scores (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(32)  NOT NULL,
    score      INT          NOT NULL,
    week_start DATE         NOT NULL,
    created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_week_score (week_start, score)
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS sk_scores (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(10)  NOT NULL UNIQUE,
    ms         INT          NOT NULL,
    created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ms (ms)
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS so_scores (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(12)  NOT NULL UNIQUE,
    score      INT          NOT NULL,
    secs       INT          NOT NULL,
    moves      INT          NOT NULL,
    created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_score (score)
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS dt_scores (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(60)  NOT NULL,
    task_count    INT          NOT NULL,
    total_seconds INT          NOT NULL,
    week_key      DATE         NOT NULL,
    created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_week (week_key, task_count, total_seconds)
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS dt_tasks (
    user_id     INT          NOT NULL,
    date_key    DATE         NOT NULL,
    tasks_json  LONGTEXT     NOT NULL,
    next_id     INT          NOT NULL DEFAULT 1,
    updated_at  DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, date_key),
    FOREIGN KEY (user_id) REFERENCES tb_users(id) ON DELETE CASCADE
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS tb_friendships (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_a     INT NOT NULL,
    user_b     INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_pair (user_a, user_b),
    FOREIGN KEY (user_a) REFERENCES tb_users(id) ON DELETE CASCADE,
    FOREIGN KEY (user_b) REFERENCES tb_users(id) ON DELETE CASCADE
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS subscribers (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    contact_type  ENUM('email','phone') NOT NULL,
    contact_value VARCHAR(120) NOT NULL,
    unsub_token   VARCHAR(64)  NOT NULL,
    created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_contact (contact_type, contact_value)
)");

// One row per accepted sign-up form submission, kept for a day. Exists only to
// rate-limit the public form: per IP, and per number for the confirmation text.
$pdo->exec("CREATE TABLE IF NOT EXISTS subscribe_attempts (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    ip            VARCHAR(45)  NOT NULL,
    contact_value VARCHAR(120) NOT NULL,
    texted        TINYINT(1)   NOT NULL DEFAULT 0,
    created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip (ip, created_at),
    KEY idx_contact (contact_value, created_at)
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS bg_readings (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    reading_at DATETIME     NOT NULL,
    mgdl       SMALLINT     NOT NULL,
    trend      VARCHAR(20)  DEFAULT NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_reading_at (reading_at)
)");

// reading_at is snapped to the 5-minute grid so the unique key collapses the
// duplicates Share sends; observed_at keeps the reading's real time, which is
// what freshness and chart positions must use. Older rows have NULL here and
// fall back to the snapped value.
$bg_cols = $pdo->query(
    "SELECT COLUMN_NAME FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bg_readings'"
)->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('observed_at', $bg_cols, true)) {
    $pdo->exec("ALTER TABLE bg_readings ADD COLUMN observed_at DATETIME NULL AFTER reading_at");
}

// Human annotations on the glucose record: why a stretch looked the way it did.
// Kept apart from bg_readings because the two differ in every way that matters —
// readings are machine-written and rewritten by the poller every few minutes,
// events are hand-written and edited. An event also spans a range rather than a
// row, carries more than one per period, and most usefully is logged BEFORE the
// excursion it explains (the pizza, not the high), when no reading exists to
// hang it on.
//
// No kind column: high/low is derivable from the readings in the range, and
// storing it lets it drift from the data it describes. No foreign key either —
// the link is time overlap, computed at render, so an event stays valid across
// sensor gaps, which is exactly when knowing what happened matters most.
$pdo->exec("CREATE TABLE IF NOT EXISTS bg_events (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    start_at   DATETIME     NOT NULL,
    end_at     DATETIME     DEFAULT NULL,
    tag        VARCHAR(32)  NOT NULL,
    note       VARCHAR(500) DEFAULT NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_start (start_at)
)");

// Insulin pump records, pulled from Glooko by the davenn-mcp poller: boluses,
// basal segments, pod events, alarms and Omnipod 5 mode intervals. source_id is
// stable per Glooko record, so re-sending a window updates rows rather than
// adding them. raw keeps each record as Glooko sent it: the API is unofficial
// and its fields carry no guarantee, so a wrong mapping can be re-derived from
// what is stored instead of fetched again.
$pdo->exec("CREATE TABLE IF NOT EXISTS bg_pump (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    source_id  VARCHAR(120) NOT NULL,
    kind       VARCHAR(16)  NOT NULL,
    start_at   DATETIME     NOT NULL,
    end_at     DATETIME     DEFAULT NULL,
    units      DECIMAL(8,3) DEFAULT NULL,
    rate       DECIMAL(8,3) DEFAULT NULL,
    carbs      DECIMAL(6,1) DEFAULT NULL,
    label      VARCHAR(64)  DEFAULT NULL,
    raw        MEDIUMTEXT   DEFAULT NULL,
    updated_at DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_source (source_id),
    INDEX idx_start (start_at)
)");

// How far the poller has read each Glooko feed. Kept here, not in the poller,
// because its host sleeps and restarts: a restart resumes from these instead of
// re-reading months of history.
$pdo->exec("CREATE TABLE IF NOT EXISTS bg_pump_cursor (
    feed            VARCHAR(32) PRIMARY KEY,
    last_updated_at VARCHAR(40) NOT NULL,
    last_guid       VARCHAR(64) NOT NULL,
    updated_at      DATETIME    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// WildcatsXC. A runner is identified by match_key — name and school,
// normalised — so the same athlete on two sheets is one row. Results hang off
// a meet and an athlete; one result per athlete per meet. One shared team
// record behind a PIN, so no owner column.
$pdo->exec("CREATE TABLE IF NOT EXISTS xc_meets (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(160) NOT NULL,
    meet_date  DATE         NOT NULL,
    location   VARCHAR(160) DEFAULT NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_date (meet_date)
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS xc_athletes (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(80)  NOT NULL,
    school     VARCHAR(120) NOT NULL,
    match_key  VARCHAR(210) NOT NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_athlete (match_key)
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS xc_results (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    meet_id    INT          NOT NULL,
    athlete_id INT          NOT NULL,
    race       VARCHAR(80)  NOT NULL,
    distance_m SMALLINT     DEFAULT NULL,
    place      SMALLINT     DEFAULT NULL,
    grade      TINYINT      DEFAULT NULL,
    time_ms    INT          NOT NULL,
    UNIQUE KEY uniq_run (meet_id, athlete_id),
    INDEX idx_athlete (athlete_id),
    FOREIGN KEY (meet_id)    REFERENCES xc_meets(id)    ON DELETE CASCADE,
    FOREIGN KEY (athlete_id) REFERENCES xc_athletes(id) ON DELETE CASCADE
)");

// WildcatsXC first shipped with Toolshare accounts and a user_id owner column
// on meets and athletes. It is now one shared record behind a PIN, so tables
// created by that first deploy lose the column — keeping their rows, which
// simply join the shared record. A no-op once the column is gone.
//
// Caught, because this block runs for every app: if it cannot apply (two
// accounts saved the same runner, so match_key is no longer unique), WildcatsXC
// saves fail until that is fixed by hand, but the rest of the site stays up.
try {
    $xc_cols = $pdo->query(
        "SELECT TABLE_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('xc_meets','xc_athletes') AND COLUMN_NAME = 'user_id'"
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($xc_cols as $xc_table) {
        $fks = $pdo->prepare(
            "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'user_id' AND REFERENCED_TABLE_NAME IS NOT NULL"
        );
        $fks->execute([$xc_table]);
        foreach ($fks->fetchAll(PDO::FETCH_COLUMN) as $fk) $pdo->exec("ALTER TABLE `$xc_table` DROP FOREIGN KEY `$fk`");
        if ($xc_table === 'xc_meets') {
            $pdo->exec("ALTER TABLE xc_meets DROP INDEX idx_user_date, DROP COLUMN user_id, ADD INDEX idx_date (meet_date)");
        } else {
            $pdo->exec("ALTER TABLE xc_athletes DROP INDEX uniq_athlete, DROP COLUMN user_id, ADD UNIQUE KEY uniq_athlete (match_key)");
        }
    }
} catch (PDOException $e) {}

// One row per wrong WildcatsXC PIN, kept for a day. A four-digit PIN is only
// 10,000 guesses, so this is the thing actually protecting it.
$pdo->exec("CREATE TABLE IF NOT EXISTS xc_pin_attempts (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    ip         VARCHAR(45) NOT NULL,
    created_at DATETIME    DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip (ip, created_at)
)");

// Movies added to Cali's Movie List from the page. The starting list lives in
// movielist.html itself; these rows are appended after it. tags is
// comma-separated. critics/audience/rt/poster stay NULL until someone fills
// them in, since none of them can be drafted reliably.
$pdo->exec("CREATE TABLE IF NOT EXISTS ml_movies (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    title      VARCHAR(200) NOT NULL,
    year       SMALLINT     NOT NULL DEFAULT 0,
    emoji      VARCHAR(16)  NOT NULL DEFAULT '',
    tissues    TINYINT      NOT NULL DEFAULT 3,
    vibe       VARCHAR(400) NOT NULL DEFAULT '',
    tags       VARCHAR(200) NOT NULL DEFAULT '',
    critics    TINYINT      DEFAULT NULL,
    audience   TINYINT      DEFAULT NULL,
    rt         VARCHAR(120) DEFAULT NULL,
    poster     VARCHAR(300) DEFAULT NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP
)");
// The table was created in the database's default character set, which
// cannot hold a four-byte emoji, so every drafted emoji was stored as "?".
// Convert it once; the check is a cheap metadata read on later requests.
try {
    $ml_coll = $pdo->query("SELECT TABLE_COLLATION FROM information_schema.TABLES
                            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ml_movies'")->fetchColumn();
    if ($ml_coll && strpos($ml_coll, 'utf8mb4') !== 0) {
        $pdo->exec("ALTER TABLE ml_movies CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }
} catch (PDOException $e) {}

// One row per Movie List draft request, kept for a day. Adding a movie is
// open to anyone and every draft is a paid Claude call, so this caps how many
// one address can ask for in an hour.
$pdo->exec("CREATE TABLE IF NOT EXISTS ml_draft_log (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    ip         VARCHAR(45) NOT NULL,
    created_at DATETIME    DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip (ip, created_at)
)");

// Cribbage online games, one row per game between two players. The whole game
// (hands, deck, pegging, scores) is one JSON document in `state`, read and
// written under a row lock, and only ever sent to a player trimmed to what
// that seat may see. Seats are claimed with a random token the server keeps
// only as a SHA-256 hash; there are no accounts. version counts changes, so a
// poll that has nothing new answers in a few bytes. Rows untouched for 60
// days are deleted when a new game is made.
$pdo->exec("CREATE TABLE IF NOT EXISTS cr_games (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    code       CHAR(6)     NOT NULL UNIQUE,
    tok0       CHAR(64)    NOT NULL,
    tok1       CHAR(64)    DEFAULT NULL,
    name0      VARCHAR(16) NOT NULL DEFAULT '',
    name1      VARCHAR(16) NOT NULL DEFAULT '',
    state      MEDIUMTEXT  NOT NULL,
    version    INT         NOT NULL DEFAULT 1,
    created_at DATETIME    DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// One row per attempt to make or join a cribbage game, kept for a day, so
// one address cannot mint games or guess codes without limit.
$pdo->exec("CREATE TABLE IF NOT EXISTS cr_log (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    ip         VARCHAR(45) NOT NULL,
    kind       VARCHAR(8)  NOT NULL,
    created_at DATETIME    DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip (ip, kind, created_at)
)");

// Turn notifications for online cribbage: one browser push subscription per
// seat of a game, given by cr_push. endpoint is the push service's address
// for that browser (only known push services are accepted); p256dh and auth
// are the keys messages are encrypted to. Deleted with the seat's game, when
// the player turns notifications off or leaves, and when the push service
// says the subscription is gone.
$pdo->exec("CREATE TABLE IF NOT EXISTS cr_push (
    game_id    INT           NOT NULL,
    seat       TINYINT       NOT NULL,
    endpoint   VARCHAR(1000) NOT NULL,
    p256dh     VARCHAR(100)  NOT NULL,
    auth       VARCHAR(40)   NOT NULL,
    created_at DATETIME      DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (game_id, seat)
)");

// The site's VAPID key pair for web push (one row, id 1), made on first use
// by crVapid(). The public half is handed to browsers; the private half signs
// each push so push services know it came from this site.
$pdo->exec("CREATE TABLE IF NOT EXISTS cr_vapid (
    id         TINYINT  NOT NULL PRIMARY KEY,
    pem        TEXT     NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

// Sheepshead games, one row per game for four to six phones. The whole game
// (seats, hands, blind, tricks, money, the hand log) is one JSON document in
// `state`, read and written under a row lock, and only ever sent trimmed to
// what one seat (or the TV, which sees no hands) may see. A seat is claimed
// with a random token the server keeps only as a SHA-256 hash, inside the
// state; there are no accounts. version counts changes, so a poll that has
// nothing new answers in a few bytes. Rows untouched for 60 days are deleted
// when a new game is made.
$pdo->exec("CREATE TABLE IF NOT EXISTS sh_games (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    code       CHAR(5)    NOT NULL UNIQUE,
    state      MEDIUMTEXT NOT NULL,
    version    INT        NOT NULL DEFAULT 1,
    created_at DATETIME   DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME   DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// One row per attempt to make or join a Sheepshead game, kept for a day, so
// one address cannot mint games or guess codes without limit.
$pdo->exec("CREATE TABLE IF NOT EXISTS sh_log (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    ip         VARCHAR(45) NOT NULL,
    kind       VARCHAR(8)  NOT NULL,
    created_at DATETIME    DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip (ip, kind, created_at)
)");

// Turn notifications for Sheepshead: one browser push subscription per seat
// of a game, given by sh_push and sent through Cribbage's crPushSend. Deleted
// with the game, when the player turns notifications off or leaves the seat,
// and when the push service says the subscription is gone.
$pdo->exec("CREATE TABLE IF NOT EXISTS sh_push (
    game_id    INT           NOT NULL,
    seat       TINYINT       NOT NULL,
    endpoint   VARCHAR(1000) NOT NULL,
    p256dh     VARCHAR(100)  NOT NULL,
    auth       VARCHAR(40)   NOT NULL,
    created_at DATETIME      DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (game_id, seat)
)");

// Online games of Settlers of Silicon, one row per game, built like
// sh_games: the whole game is one JSON document in `state`, changed under a
// row lock and only ever sent trimmed to what one seat may see. Seat tokens
// are kept in it only as SHA-256 hashes. Rows untouched for 60 days are
// deleted when a new game is made.
$pdo->exec("CREATE TABLE IF NOT EXISTS st_games (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    code       CHAR(5)    NOT NULL UNIQUE,
    state      MEDIUMTEXT NOT NULL,
    version    INT        NOT NULL DEFAULT 1,
    created_at DATETIME   DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME   DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// One row per attempt to make or join a Settlers of Silicon game, kept for a
// day, so one address cannot mint games or guess codes without limit.
$pdo->exec("CREATE TABLE IF NOT EXISTS st_log (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    ip         VARCHAR(45) NOT NULL,
    kind       VARCHAR(8)  NOT NULL,
    created_at DATETIME    DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip (ip, kind, created_at)
)");

// Turn notifications for Settlers of Silicon: one browser push subscription
// per seat of a game, kept and deleted as sh_push's are.
$pdo->exec("CREATE TABLE IF NOT EXISTS st_push (
    game_id    INT           NOT NULL,
    seat       TINYINT       NOT NULL,
    endpoint   VARCHAR(1000) NOT NULL,
    p256dh     VARCHAR(100)  NOT NULL,
    auth       VARCHAR(40)   NOT NULL,
    created_at DATETIME      DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (game_id, seat)
)");

// Buddy Brawl rooms, one row per room. A room is a TV, or one phone, hosting a
// game for up to eight phones. The game itself runs on the host and goes
// straight between it and the phones (WebRTC), so the server only introduces the
// phones to each other and, for a phone that cannot connect directly, relays:
// snap is the host's latest game snapshot, which such a phone reads instead.
// next_pid numbers the players, so a pid is never reused within a room. Rooms
// untouched for a day are deleted when a new one is made.
$pdo->exec("CREATE TABLE IF NOT EXISTS bk_rooms (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    code       CHAR(4)    NOT NULL UNIQUE,
    snap       MEDIUMTEXT DEFAULT NULL,
    next_pid   INT        NOT NULL DEFAULT 1,
    created_at DATETIME   DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME   DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// One row per phone in a Buddy Brawl room; pid 0 is the host. tok is the
// SHA-256 of the random token the phone sends as X-BK-Token: there are no
// accounts. input is the phone's latest controller state, and relay_at when
// it last sent one through the server, for phones that could not connect
// directly; the host reads both from bk_host.
$pdo->exec("CREATE TABLE IF NOT EXISTS bk_players (
    room_id    INT          NOT NULL,
    pid        INT          NOT NULL,
    tok        CHAR(64)     NOT NULL,
    name       VARCHAR(16)  NOT NULL DEFAULT '',
    critter    TINYINT      NOT NULL DEFAULT 0,
    input      VARCHAR(255) NOT NULL DEFAULT '',
    relay_at   DATETIME     DEFAULT NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (room_id, pid),
    UNIQUE KEY uq_tok (tok)
)");

// The connection handshake between two phones of a Buddy Brawl room: each
// row is one WebRTC offer or answer, addressed to a pid. Kept ten minutes.
$pdo->exec("CREATE TABLE IF NOT EXISTS bk_msgs (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    room_id    INT        NOT NULL,
    to_pid     INT        NOT NULL,
    from_pid   INT        NOT NULL,
    body       MEDIUMTEXT NOT NULL,
    created_at DATETIME   DEFAULT CURRENT_TIMESTAMP,
    KEY idx_to (room_id, to_pid, id)
)");

// One row per attempt to make or join a Buddy Brawl room, kept for a day, so
// one address cannot mint rooms or guess codes without limit.
$pdo->exec("CREATE TABLE IF NOT EXISTS bk_log (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    ip         VARCHAR(45) NOT NULL,
    kind       VARCHAR(8)  NOT NULL,
    created_at DATETIME    DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip (ip, kind, created_at)
)");

// Bowl Buddy games between two phones, one row each. The game runs on the host's
// phone (player 0) and goes straight to the other one (WebRTC), so this only
// introduces them: sig0 and sig1 are each phone's latest handshake. msg0 and
// msg1 carry the game itself, latest message only, while there is no direct
// link. tok0 and tok1 are SHA-256 hashes of each phone's random token; seen0
// and seen1 are when each last called. Rows untouched for a day are deleted
// when a new game is made.
$pdo->exec("CREATE TABLE IF NOT EXISTS bw_games (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    code       CHAR(4)    NOT NULL UNIQUE,
    tok0       CHAR(64)   NOT NULL,
    tok1       CHAR(64)   DEFAULT NULL,
    sig0       MEDIUMTEXT DEFAULT NULL,
    sig1       MEDIUMTEXT DEFAULT NULL,
    msg0       MEDIUMTEXT DEFAULT NULL,
    msg1       MEDIUMTEXT DEFAULT NULL,
    seen0      DATETIME   DEFAULT NULL,
    seen1      DATETIME   DEFAULT NULL,
    created_at DATETIME   DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME   DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_tok0 (tok0),
    KEY idx_tok1 (tok1)
)");

// Which Movie List films Cali has watched, one row each, and how many tissues
// each took (0 = not rated yet). movie_id is the page's id: a built-in's short
// id ('dps') or 'ml' + an ml_movies id. There is one list, shared by every
// device, so there is no user column.
$pdo->exec("CREATE TABLE IF NOT EXISTS ml_watched (
    movie_id   VARCHAR(20) NOT NULL PRIMARY KEY,
    tissues    TINYINT     NOT NULL DEFAULT 0,
    watched_at DATETIME    DEFAULT CURRENT_TIMESTAMP
)");

// Finance: the owner's one vault, a single row. ciphertext is all it holds — the
// page encrypts with a key it derives from the admin secret, which is never
// stored in the database, so this table (or a backup of it) reveals no number.
// version counts saves, so two devices cannot silently overwrite each other.
$pdo->exec("CREATE TABLE IF NOT EXISTS fn_vault (
    id         TINYINT     NOT NULL PRIMARY KEY,
    ciphertext MEDIUMTEXT  NOT NULL,
    version    INT         NOT NULL DEFAULT 0,
    updated_at DATETIME    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// Gifts: the people someone buys for, one row each, owned by a Toolshare
// account (tb_users) and visible only to it. birthday is 'MM-DD' with no year,
// since the page only needs to count down to the next one; NULL when unknown.
$pdo->exec("CREATE TABLE IF NOT EXISTS gf_people (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT          NOT NULL,
    name       VARCHAR(80)  NOT NULL,
    note       VARCHAR(600) NOT NULL DEFAULT '',
    birthday   CHAR(5)      DEFAULT NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    KEY idx_user (user_id),
    FOREIGN KEY (user_id) REFERENCES tb_users(id) ON DELETE CASCADE
)");

// Gift ideas, each for one gf_people row. status runs idea -> bought -> given;
// status_at is when it last changed, so a given gift remembers when it was
// given and next year's list can avoid repeating it. user_id is repeated here
// so every query can be scoped to the owner without a join.
$pdo->exec("CREATE TABLE IF NOT EXISTS gf_ideas (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT           NOT NULL,
    person_id  INT           NOT NULL,
    title      VARCHAR(200)  NOT NULL,
    link       VARCHAR(600)  NOT NULL DEFAULT '',
    price      DECIMAL(9,2)  DEFAULT NULL,
    note       VARCHAR(600)  NOT NULL DEFAULT '',
    status     VARCHAR(8)    NOT NULL DEFAULT 'idea',
    status_at  DATETIME      DEFAULT CURRENT_TIMESTAMP,
    created_at DATETIME      DEFAULT CURRENT_TIMESTAMP,
    KEY idx_user (user_id),
    FOREIGN KEY (user_id)   REFERENCES tb_users(id)  ON DELETE CASCADE,
    FOREIGN KEY (person_id) REFERENCES gf_people(id) ON DELETE CASCADE
)");

// One row per gf_scan (photo of a list read by Claude), for gfScanLimit().
// user_id is the list owner's (gfOwner), so the cap covers the whole list.
// Rows older than a day are pruned on the next scan.
$pdo->exec("CREATE TABLE IF NOT EXISTS gf_scan_log (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT      NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    KEY idx_user_time (user_id, created_at)
)");

// Secret Santa: one family exchange. ss_people is everyone who signed up,
// with the 4-digit PIN kept as typed (the organizer can look it up for anyone
// who forgets) and the token their devices keep once signed in. giftee_id is
// who they buy for, empty until the organizer starts the draw.
$pdo->exec("CREATE TABLE IF NOT EXISTS ss_people (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(40)  NOT NULL,
    name_key   VARCHAR(40)  NOT NULL UNIQUE,
    pin        CHAR(4)      NOT NULL,
    token      CHAR(48)     NOT NULL UNIQUE,
    is_admin   TINYINT      NOT NULL DEFAULT 0,
    interests  TEXT         NULL,
    giftee_id  INT          NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP
)");

// One row (id 1): when the names were drawn, and the organizer's latest
// notice, which every page shows at the top.
$pdo->exec("CREATE TABLE IF NOT EXISTS ss_state (
    id         TINYINT  NOT NULL PRIMARY KEY,
    drawn_at   DATETIME NULL,
    notice     TEXT     NULL,
    notice_at  DATETIME NULL
)");

// The anonymous chats. Each pair (santa, giftee) has one conversation: it is
// the santa's "Anonymous questions" chat and the giftee's "From my Secret
// Santa" chat. from_santa says which side wrote the message.
$pdo->exec("CREATE TABLE IF NOT EXISTS ss_msgs (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    santa_id   INT           NOT NULL,
    giftee_id  INT           NOT NULL,
    from_santa TINYINT       NOT NULL,
    body       VARCHAR(1000) NOT NULL,
    created_at DATETIME      DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pair (santa_id, giftee_id, id)
)");

// One web push subscription per person, for the organizer's notices and new
// chat messages. Signed with the site's VAPID key (cr_vapid).
$pdo->exec("CREATE TABLE IF NOT EXISTS ss_push (
    person_id  INT           NOT NULL PRIMARY KEY,
    endpoint   VARCHAR(1000) NOT NULL,
    p256dh     VARCHAR(100)  NOT NULL,
    auth       VARCHAR(40)   NOT NULL,
    created_at DATETIME      DEFAULT CURRENT_TIMESTAMP
)");

// Wrong PINs, one row each, for ssTryLimit(). Pruned after a day.
$pdo->exec("CREATE TABLE IF NOT EXISTS ss_tries (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    ip         VARCHAR(45) NOT NULL,
    created_at DATETIME    DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ip_time (ip, created_at)
)");

// Build Buddy: everything in it is one JSON document per row, named by what
// it is (profile, goal-<ms>, checkin-<ms>, plan-<Monday>, msg-<ms> and so on),
// plus the sync-* rows the daily update writes. One person's data, so no owner
// column.
$pdo->exec("CREATE TABLE IF NOT EXISTS tc_docs (
    id         VARCHAR(40) NOT NULL PRIMARY KEY,
    body       LONGTEXT    NOT NULL,
    updated_at DATETIME    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) CHARACTER SET utf8mb4");

// The Build Buddy PIN (a password hash) and the daily update's key (a
// SHA-256). One row, made by tc_setup.
$pdo->exec("CREATE TABLE IF NOT EXISTS tc_auth (
    id        TINYINT      NOT NULL PRIMARY KEY,
    pin_hash  VARCHAR(255) NOT NULL,
    sync_hash CHAR(64)     NOT NULL
)");

// One row per signed-in device; only the token's SHA-256 is kept.
$pdo->exec("CREATE TABLE IF NOT EXISTS tc_sessions (
    token_hash CHAR(64) NOT NULL PRIMARY KEY,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)");

// Wrong Build Buddy PINs, for tcLogin limits. Pruned after a day.
$pdo->exec("CREATE TABLE IF NOT EXISTS tc_tries (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    ip         VARCHAR(45) NOT NULL,
    created_at DATETIME    DEFAULT CURRENT_TIMESTAMP,
    KEY idx_time (created_at)
)");

// Analytics: one row per page view, sent by the beacon at the bottom of every
// page. No IP and no cookie — vid is a hash of IP + user agent + a salt that is
// replaced every UTC day, so it counts unique visitors within a day and cannot
// follow anyone across days. ts is UTC, truncated to the hour. Rows older than
// 90 days are rolled up into an_daily and deleted.
$pdo->exec("CREATE TABLE IF NOT EXISTS an_hits (
    id        BIGINT AUTO_INCREMENT PRIMARY KEY,
    ts        DATETIME     NOT NULL,
    page      VARCHAR(60)  NOT NULL,
    vid       CHAR(16)     NOT NULL,
    referrer  VARCHAR(100) DEFAULT NULL,
    device    VARCHAR(8)   DEFAULT NULL,
    browser   VARCHAR(16)  DEFAULT NULL,
    os        VARCHAR(16)  DEFAULT NULL,
    installed TINYINT(1)   NOT NULL DEFAULT 0,
    theme     VARCHAR(5)   DEFAULT NULL,
    lang      VARCHAR(15)  DEFAULT NULL,
    city      VARCHAR(80)  DEFAULT NULL,
    region    VARCHAR(80)  DEFAULT NULL,
    country   CHAR(2)      DEFAULT NULL,
    lat       DECIMAL(5,2) DEFAULT NULL,
    lon       DECIMAL(5,2) DEFAULT NULL,
    KEY idx_ts (ts),
    KEY idx_vid (vid, ts)
)");

// Per-page daily totals for days that have aged out of an_hits. page '*' is the
// whole site, since unique visitors do not add up across pages.
$pdo->exec("CREATE TABLE IF NOT EXISTS an_daily (
    day      DATE        NOT NULL,
    page     VARCHAR(60) NOT NULL,
    views    INT         NOT NULL,
    visitors INT         NOT NULL,
    PRIMARY KEY (day, page)
)");

// Today's visitor-hash salt. Only one row is ever kept: once a day's salt is
// gone, that day's vids cannot be recomputed from an IP.
$pdo->exec("CREATE TABLE IF NOT EXISTS an_salt (
    day  DATE     NOT NULL PRIMARY KEY,
    salt CHAR(64) NOT NULL
)");

// One row per endpoint per UTC day: how often it is called, how often it fails
// (status 400+ or a fatal error), and how long it takes. Written by the
// shutdown hook below the dispatch, so no branch has to remember to log.
$pdo->exec("CREATE TABLE IF NOT EXISTS an_api (
    day      DATE        NOT NULL,
    method   VARCHAR(7)  NOT NULL,
    action   VARCHAR(40) NOT NULL,
    calls    INT         NOT NULL DEFAULT 0,
    errors   INT         NOT NULL DEFAULT 0,
    total_ms BIGINT      NOT NULL DEFAULT 0,
    max_ms   INT         NOT NULL DEFAULT 0,
    PRIMARY KEY (day, method, action)
)");

// Claude API token use, one row per UTC day, endpoint and model. Written by
// anLogAi() after every call, so stats.html can price it. Tokens, not dollars:
// prices change, and re-pricing history from tokens is always possible.
$pdo->exec("CREATE TABLE IF NOT EXISTS an_ai (
    day         DATE        NOT NULL,
    action      VARCHAR(40) NOT NULL,
    model       VARCHAR(60) NOT NULL,
    calls       INT         NOT NULL DEFAULT 0,
    input       BIGINT      NOT NULL DEFAULT 0,
    output      BIGINT      NOT NULL DEFAULT 0,
    cache_write BIGINT      NOT NULL DEFAULT 0,
    cache_read  BIGINT      NOT NULL DEFAULT 0,
    PRIMARY KEY (day, action, model)
)");

// Recurring costs that no API reports (hosting, the domain), entered on the
// stats page and prorated over whatever range it shows.
$pdo->exec("CREATE TABLE IF NOT EXISTS an_fixed_costs (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    label      VARCHAR(80)            NOT NULL,
    amount     DECIMAL(10,2)          NOT NULL,
    period     ENUM('month','year')   NOT NULL,
    created_at DATETIME               DEFAULT CURRENT_TIMESTAMP
)");

// Twilio's usage report for a date range, kept for an hour so a dashboard
// refresh does not call Twilio every time.
$pdo->exec("CREATE TABLE IF NOT EXISTS an_cache (
    k          VARCHAR(80) NOT NULL PRIMARY KEY,
    v          MEDIUMTEXT  NOT NULL,
    fetched_at DATETIME    NOT NULL
)");

// DIY Projects — private per Toolshare account. No start date means the
// project has not started yet, which is why the column is nullable.
// cover_photo_id has no foreign key because diy_photos points back here; the
// photo endpoints keep it valid instead.
$pdo->exec("CREATE TABLE IF NOT EXISTS diy_projects (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    user_id        INT           NOT NULL,
    title          VARCHAR(120)  NOT NULL,
    category       VARCHAR(60)   DEFAULT NULL,
    status         ENUM('ideation','design','planning','in_progress','done') NOT NULL DEFAULT 'ideation',
    start_date     DATE          DEFAULT NULL,
    end_date       DATE          DEFAULT NULL,
    notes          TEXT          DEFAULT NULL,
    cover_photo_id INT           DEFAULT NULL,
    created_at     DATETIME      DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_user (user_id, status),
    FOREIGN KEY (user_id) REFERENCES tb_users(id) ON DELETE CASCADE
)");

// One row per progress photo. The image and its thumbnail are files under
// uploads/diy/ (see diyPhotoDir), named by `file`; user_id is copied from the
// project so serving a photo is a one-row ownership check.
$pdo->exec("CREATE TABLE IF NOT EXISTS diy_photos (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT          NOT NULL,
    user_id    INT          NOT NULL,
    file       VARCHAR(40)  NOT NULL,
    width      INT          NOT NULL,
    height     INT          NOT NULL,
    bytes      INT          NOT NULL,
    created_at DATETIME     DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_project (project_id),
    INDEX idx_user (user_id),
    FOREIGN KEY (project_id) REFERENCES diy_projects(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES tb_users(id)     ON DELETE CASCADE
)");

// ── HELPERS ────────────────────────────────────────────────────────────────
function authUser(PDO $pdo): ?array {
    $token = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
    if (!$token) return null;
    $stmt = $pdo->prepare("SELECT u.* FROM tb_sessions s JOIN tb_users u ON u.id = s.user_id WHERE s.token = ?");
    $stmt->execute([trim($token)]);
    return $stmt->fetch() ?: null;
}

function requireAuth(PDO $pdo): array {
    $user = authUser($pdo);
    if (!$user) { http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit; }
    return $user;
}

// Record one Claude API response's token use in an_ai, under the endpoint that
// made the call. With server-side fallbacks, usage.iterations is the per-attempt
// truth (a refused attempt and its fallback are billed separately, each at its
// own model's rates), so it is used when present. Never throws: losing a cost
// row must not lose the user's result.
function anLogAi(string $model, array $usage): void {
    global $pdo, $action;
    try {
        $parts = !empty($usage['iterations']) && is_array($usage['iterations']) ? $usage['iterations'] : [$usage];
        $st = $pdo->prepare("INSERT INTO an_ai (day, action, model, calls, input, output, cache_write, cache_read)
                             VALUES (?, ?, ?, 1, ?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE calls = calls + 1, input = input + VALUES(input),
                                 output = output + VALUES(output), cache_write = cache_write + VALUES(cache_write),
                                 cache_read = cache_read + VALUES(cache_read)");
        foreach ($parts as $u) {
            if (!is_array($u)) continue;
            $st->execute([gmdate('Y-m-d'), substr((string)$action, 0, 40), substr((string)($u['model'] ?? $model), 0, 60),
                          (int)($u['input_tokens'] ?? 0), (int)($u['output_tokens'] ?? 0),
                          (int)($u['cache_creation_input_tokens'] ?? 0), (int)($u['cache_read_input_tokens'] ?? 0)]);
        }
    } catch (Throwable $e) {}
}

function sendEmail(string $to, string $to_name, string $subject, string $body_html,
                   string $from, string $from_name): void {
    // The From stays a send-only address, but replies are pointed at a mailbox
    // somebody actually reads. A support channel that silently swallows replies
    // is worse than none, and messaging compliance expects a working one.
    $reply_to = $_ENV['MAIL_REPLY_TO'] ?? 'support@davenn.com';

    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: {$from_name} <{$from}>\r\n";
    $headers .= "Reply-To: {$reply_to}\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();
    @mail($to, $subject, $body_html, $headers);
}

/**
 * The update-notification opt-in confirmation, word for word as filed on the
 * A2P campaign. Sent from both opt-in routes — the web form and the START
 * keyword — so it lives in one place and the two cannot drift apart.
 */
function optInMessage(): string {
    return "davenn.com Update Notifications: you're signed up. "
         . "Expect a text when a new app or feature ships, typically no more than "
         . "a few messages per month. Message and data rates may apply. "
         . "Reply HELP for help, STOP to cancel.";
}

/**
 * One Twilio send, keeping the outcome instead of throwing it away.
 * Returns ['ok' => bool, 'http' => int, 'sid' => ?string, 'status' => ?string, 'error' => ?string].
 */
function twilioSend(string $to, string $body): array {
    $sid   = $_ENV['TWILIO_ACCOUNT_SID'] ?? '';
    $token = $_ENV['TWILIO_AUTH_TOKEN']  ?? '';
    $from  = $_ENV['TWILIO_FROM_NUMBER'] ?? '';
    if (!$sid || !$token || !$from) {
        return ['ok' => false, 'http' => 0, 'sid' => null, 'status' => null,
                'error' => 'Twilio account SID, auth token or from-number missing from .env'];
    }

    $ch = curl_init("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_USERPWD        => "{$sid}:{$token}",
        CURLOPT_POSTFIELDS     => http_build_query(['To' => $to, 'From' => $from, 'Body' => $body]),
        CURLOPT_TIMEOUT        => 15,
    ]);
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    $j  = is_string($res) ? (json_decode($res, true) ?: []) : [];
    $ok = $code >= 200 && $code < 300;
    return [
        'ok'     => $ok,
        'http'   => $code,
        'sid'    => $j['sid']    ?? null,
        'status' => $j['status'] ?? null,
        // Twilio's own error code and text, e.g. "21610 Attempt to send to
        // unsubscribed recipient" — the thing worth knowing when a text never
        // turns up.
        'error'  => $ok ? null : trim(($j['code'] ?? '') . ' ' . ($j['message'] ?? ($cerr ?: 'HTTP ' . $code))),
    ];
}

function sendSms(string $to, string $body): bool {
    $r = twilioSend($to, $body);
    // Failures used to be discarded outright, which is how a missing opt-in
    // confirmation went unexplained. They now land in the PHP error log.
    if (!$r['ok']) error_log('sendSms to ' . substr($to, 0, 5) . '... failed: ' . $r['error']);
    return $r['ok'];
}

function borrowRequestEmail(array $owner, array $requester, array $tool, array $request,
                             string $app_url, string $from, string $from_name): void {
    $subject = "📦 {$requester['display_name']} wants to borrow your {$tool['name']}";
    $msg     = $request['message'] ? "<p><strong>Message:</strong> " . htmlspecialchars($request['message']) . "</p>" : '';
    $body = "
    <div style='font-family:sans-serif;max-width:520px;margin:0 auto;padding:24px;'>
      <h2 style='margin:0 0 16px;'>New Borrow Request</h2>
      <p><strong>{$requester['display_name']}</strong> wants to borrow your
         <strong>" . htmlspecialchars($tool['name']) . "</strong>.</p>
      {$msg}
      <p style='margin-top:24px;'>
        <a href='{$app_url}' style='background:#111;color:#fff;padding:10px 20px;
           border-radius:6px;text-decoration:none;font-weight:bold;'>
          Review Request in Toolshare
        </a>
      </p>
      <p style='margin-top:24px;font-size:12px;color:#999;'>davenn.com Toolshare</p>
    </div>";
    sendEmail($owner['email'], $owner['display_name'], $subject, $body, $from, $from_name);
}

function requestUpdateEmail(array $requester, array $owner, array $tool, string $status,
                             string $app_url, string $from, string $from_name): void {
    $verb    = $status === 'approved' ? 'approved ✅' : 'declined ❌';
    $subject = "{$owner['display_name']} {$verb} your request for {$tool['name']}";
    $body = "
    <div style='font-family:sans-serif;max-width:520px;margin:0 auto;padding:24px;'>
      <h2 style='margin:0 0 16px;'>Request Update</h2>
      <p><strong>{$owner['display_name']}</strong> has <strong>{$verb}</strong> your request
         to borrow <strong>" . htmlspecialchars($tool['name']) . "</strong>.</p>
      <p style='margin-top:24px;'>
        <a href='{$app_url}' style='background:#111;color:#fff;padding:10px 20px;
           border-radius:6px;text-decoration:none;font-weight:bold;'>
          Open Toolshare
        </a>
      </p>
      <p style='margin-top:24px;font-size:12px;color:#999;'>davenndotcom Toolshare</p>
    </div>";
    sendEmail($requester['email'], $requester['display_name'], $subject, $body, $from, $from_name);
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// Count every request into an_api once it has finished, however it finished:
// every branch ends in exit, which still runs shutdown functions, and so does
// an uncaught exception — which is exactly the failure worth seeing. Unknown
// actions are pooled under one name so junk URLs cannot grow the table. The
// beacon and the dashboard are left out; an_hits already counts the beacon.
$an_unknown = false;
$an_skip = false;   // set by a branch whose request should not count (cr_state's idle polls)
register_shutdown_function(function () use ($pdo, $method, $action) {
    global $an_unknown, $an_skip;
    if ($an_skip || $action === 'an_hit' || $action === 'an_stats') return;
    try {
        $err    = error_get_last();
        $fatal  = $err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true);
        $status = $fatal ? 500 : (int)http_response_code();
        $ms     = (int)round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000);
        $name   = ($an_unknown || !preg_match('/^[A-Za-z0-9_]{1,40}$/', $action)) ? '(unknown)' : $action;
        $pdo->prepare("INSERT INTO an_api (day, method, action, calls, errors, total_ms, max_ms)
                       VALUES (?, ?, ?, 1, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE calls = calls + 1, errors = errors + VALUES(errors),
                           total_ms = total_ms + VALUES(total_ms), max_ms = GREATEST(max_ms, VALUES(max_ms))")
            ->execute([gmdate('Y-m-d'), substr($method, 0, 7), $name, $status >= 400 ? 1 : 0, $ms, $ms]);
    } catch (Throwable $e) {}
});

// ══════════════════════════════════════════════════════════════
// MEETING TIMER
// ══════════════════════════════════════════════════════════════

// GET ?action=week&week_key=YYYY-MM-DD — one week's meetings, dearest first.
// Cost is the entire point of the app, so the ranking leads with it.
if ($method === 'GET' && $action === 'week') {
    $week_key = $_GET['week_key'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $week_key)) {
        http_response_code(400); echo json_encode(['error' => 'Invalid week_key.']); exit;
    }
    $stmt = $pdo->prepare("SELECT * FROM meetings WHERE week_key = ? ORDER BY cost DESC");
    $stmt->execute([$week_key]);
    echo json_encode($stmt->fetchAll()); exit;
}

// POST ?action=save  body: { title, cost, seconds, week_key }
// Title, cost and length must all be present and positive. A meeting with no
// cost is a timer that was never really started, and keeping it only adds noise
// to the week.
if ($method === 'POST' && $action === 'save') {
    $body     = json_decode(file_get_contents('php://input'), true);
    $title    = trim($body['title']    ?? '');
    $cost     = floatval($body['cost']    ?? 0);
    $seconds  = intval($body['seconds']  ?? 0);
    $week_key = trim($body['week_key'] ?? '');
    if (!$title || $cost <= 0 || $seconds <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $week_key)) {
        http_response_code(400); echo json_encode(['error' => 'Missing or invalid fields.']); exit;
    }
    $stmt = $pdo->prepare("INSERT INTO meetings (title, cost, seconds, week_key) VALUES (?, ?, ?, ?)");
    $stmt->execute([$title, $cost, $seconds, $week_key]);
    echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]); exit;
}

// DELETE ?action=clear_week&week_key=YYYY-MM-DD — drop one week's meetings.
// Answers with the number of rows removed, so the caller can tell a cleared
// week from a week_key that matched nothing.
if ($method === 'DELETE' && $action === 'clear_week') {
    $week_key = $_GET['week_key'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $week_key)) {
        http_response_code(400); echo json_encode(['error' => 'Invalid week_key.']); exit;
    }
    $stmt = $pdo->prepare("DELETE FROM meetings WHERE week_key = ?");
    $stmt->execute([$week_key]);
    echo json_encode(['success' => true, 'deleted' => $stmt->rowCount()]); exit;
}

// ══════════════════════════════════════════════════════════════
// TRACK TIMER
// ══════════════════════════════════════════════════════════════

// GET ?action=track_sessions — every saved session, newest first.
// Athletes ride along as a JSON blob and are decoded on the way out: the
// roster changes every session, so there is nothing stable to make columns of.
if ($method === 'GET' && $action === 'track_sessions') {
    $stmt = $pdo->query("SELECT * FROM track_sessions ORDER BY created_at DESC");
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) { $row['athletes'] = json_decode($row['athletes'], true); $row['duration'] = (int)$row['duration']; }
    echo json_encode($rows); exit;
}

// POST ?action=save_track_session  body: { name, duration, athletes[] }
// Athletes are stored as given — the app owns their shape, not the database.
if ($method === 'POST' && $action === 'save_track_session') {
    $body     = json_decode(file_get_contents('php://input'), true);
    $name     = trim($body['name']     ?? '');
    $duration = intval($body['duration'] ?? 0);
    $athletes = $body['athletes'] ?? [];
    if (!$name || $duration <= 0 || !is_array($athletes)) {
        http_response_code(400); echo json_encode(['error' => 'Missing fields.']); exit;
    }
    $stmt = $pdo->prepare("INSERT INTO track_sessions (name, duration, athletes) VALUES (?, ?, ?)");
    $stmt->execute([$name, $duration, json_encode($athletes)]);
    echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]); exit;
}

// DELETE ?action=delete_track_session&id=X — remove a single session.
if ($method === 'DELETE' && $action === 'delete_track_session') {
    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); echo json_encode(['error' => 'Invalid id.']); exit; }
    $stmt = $pdo->prepare("DELETE FROM track_sessions WHERE id = ?");
    $stmt->execute([$id]);
    echo json_encode(['success' => true]); exit;
}

// DELETE ?action=clear_track_sessions — remove every saved session.
// Not scoped to a week or a user: it empties the table.
if ($method === 'DELETE' && $action === 'clear_track_sessions') {
    $pdo->exec("DELETE FROM track_sessions");
    echo json_encode(['success' => true]); exit;
}

// ══════════════════════════════════════════════════════════════
// Toolshare — AUTH
// ══════════════════════════════════════════════════════════════

// POST ?action=tb_register  body: { username, display_name, email, password }
// Signs the new account straight in and returns its token — registering and
// then being asked to log in is a step with no purpose. A taken username is the
// only way the insert can fail, so that is what the conflict reports.
if ($method === 'POST' && $action === 'tb_register') {
    $body  = json_decode(file_get_contents('php://input'), true);
    $uname = trim($body['username']     ?? '');
    $dname = trim($body['display_name'] ?? '');
    $email = trim($body['email']        ?? '');
    $pw    = $body['password'] ?? '';
    if (!$uname || !$dname || !$email || !$pw) {
        http_response_code(400); echo json_encode(['error' => 'All fields required.']); exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400); echo json_encode(['error' => 'Invalid email.']); exit;
    }
    $hash  = password_hash($pw, PASSWORD_DEFAULT);
    $token = bin2hex(random_bytes(32));
    try {
        $stmt = $pdo->prepare("INSERT INTO tb_users (username, password_hash, display_name, email) VALUES (?,?,?,?)");
        $stmt->execute([$uname, $hash, $dname, $email]);
        $id = $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO tb_sessions (token, user_id) VALUES (?, ?)")->execute([$token, $id]);
        echo json_encode(['success' => true, 'token' => $token, 'user' => ['id' => (int)$id, 'username' => $uname, 'display_name' => $dname, 'email' => $email]]);
    } catch (PDOException $e) {
        // 1062 is MySQL's duplicate-key error; anything else is a real failure
        // and must not be reported to the user as a naming problem.
        if (($e->errorInfo[1] ?? 0) == 1062) {
            http_response_code(409); echo json_encode(['error' => 'Username already taken.']);
        } else {
            http_response_code(500); echo json_encode(['error' => 'Could not create account. Please try again.']);
        }
    }
    exit;
}

// POST ?action=tb_login  body: { username, password }
if ($method === 'POST' && $action === 'tb_login') {
    $body  = json_decode(file_get_contents('php://input'), true);
    $uname = trim($body['username'] ?? '');
    $pw    = $body['password'] ?? '';
    $stmt  = $pdo->prepare("SELECT * FROM tb_users WHERE username = ?");
    $stmt->execute([$uname]);
    $u = $stmt->fetch();
    if (!$u || !password_verify($pw, $u['password_hash'])) {
        http_response_code(401); echo json_encode(['error' => 'Invalid username or password.']); exit;
    }
    $token = bin2hex(random_bytes(32));
    // A new session per login — does not invalidate tokens issued to other devices.
    $pdo->prepare("INSERT INTO tb_sessions (token, user_id) VALUES (?, ?)")->execute([$token, $u['id']]);
    echo json_encode(['success' => true, 'token' => $token, 'user' => ['id' => $u['id'], 'username' => $u['username'], 'display_name' => $u['display_name'], 'email' => $u['email']]]);
    exit;
}

// POST ?action=tb_logout — ends only this device's session, other devices stay signed in
if ($method === 'POST' && $action === 'tb_logout') {
    requireAuth($pdo);
    $token = trim($_SERVER['HTTP_X_AUTH_TOKEN'] ?? '');
    $pdo->prepare("DELETE FROM tb_sessions WHERE token = ?")->execute([$token]);
    echo json_encode(['success' => true]); exit;
}

// ══════════════════════════════════════════════════════════════
// Toolshare — TOOLS
// ══════════════════════════════════════════════════════════════

// Helper: validate and store the uploaded $_FILES['photo'], returning its public
// URL. Ends the request with a 400/500 itself, so callers only see success.
function tbSavePhoto(string $upload_dir, string $upload_url): string {
    $ext   = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
    $allow = ['jpg','jpeg','png','gif','webp'];
    if (!in_array($ext, $allow)) { http_response_code(400); echo json_encode(['error' => 'Invalid image type.']); exit; }
    if ($_FILES['photo']['size'] > 5 * 1024 * 1024) { http_response_code(400); echo json_encode(['error' => 'Photo must be under 5 MB.']); exit; }
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
    $fname = uniqid('tool_', true) . '.' . $ext;
    if (!move_uploaded_file($_FILES['photo']['tmp_name'], $upload_dir . $fname)) {
        http_response_code(500); echo json_encode(['error' => 'Could not save photo.']); exit;
    }
    return $upload_url . $fname;
}

// GET ?action=tb_my_tools — current user's tools only
if ($method === 'GET' && $action === 'tb_my_tools') {
    $me = requireAuth($pdo);
    $stmt = $pdo->prepare("
        SELECT t.*,
               r.id            AS active_request_id,
               r.requester_id  AS borrower_id,
               bu.display_name AS borrower_name
        FROM   tb_tools t
        LEFT JOIN tb_requests r  ON r.tool_id = t.id AND r.status = 'approved'
        LEFT JOIN tb_users    bu ON bu.id = r.requester_id
        WHERE  t.owner_id = ?
        ORDER  BY t.name
    ");
    $stmt->execute([$me['id']]);
    echo json_encode($stmt->fetchAll()); exit;
}

// POST ?action=tb_add_tool  (multipart for photo upload OR JSON)
if ($method === 'POST' && $action === 'tb_add_tool') {
    $me        = requireAuth($pdo);
    $name      = trim($_POST['name']     ?? '');
    $brand     = trim($_POST['brand']    ?? '');
    $category  = trim($_POST['category'] ?? '');
    $notes     = trim($_POST['notes']    ?? '');
    $photo_url = null;

    if (!$name) { http_response_code(400); echo json_encode(['error' => 'Tool name required.']); exit; }

    if (!empty($_FILES['photo']['tmp_name'])) {
        $photo_url = tbSavePhoto($upload_dir, $upload_url);
    }

    $stmt = $pdo->prepare("INSERT INTO tb_tools (owner_id, name, brand, category, notes, photo_url) VALUES (?,?,?,?,?,?)");
    $stmt->execute([$me['id'], $name, $brand ?: null, $category ?: null, $notes ?: null, $photo_url]);
    $id = $pdo->lastInsertId();

    $row = $pdo->prepare("SELECT * FROM tb_tools WHERE id = ?");
    $row->execute([$id]);
    echo json_encode(['success' => true, 'tool' => $row->fetch()]); exit;
}

// POST ?action=tb_edit_tool&id=X
// Multipart, owner only. A new photo replaces the old one and the old file is
// deleted; sending no photo keeps the current one.
if ($method === 'POST' && $action === 'tb_edit_tool') {
    $me    = requireAuth($pdo);
    $id    = intval($_POST['id'] ?? $_GET['id'] ?? 0);
    $check = $pdo->prepare("SELECT * FROM tb_tools WHERE id = ? AND owner_id = ?");
    $check->execute([$id, $me['id']]);
    $existing = $check->fetch();
    if (!$existing) { http_response_code(403); echo json_encode(['error' => 'Not your tool.']); exit; }

    $name     = trim($_POST['name']     ?? '');
    $brand    = trim($_POST['brand']    ?? '');
    $category = trim($_POST['category'] ?? '');
    $notes    = trim($_POST['notes']    ?? '');
    if (!$name) { http_response_code(400); echo json_encode(['error' => 'Tool name required.']); exit; }

    if (!empty($_FILES['photo']['tmp_name'])) {
        $photo_url = tbSavePhoto($upload_dir, $upload_url);
        $pdo->prepare("UPDATE tb_tools SET name=?,brand=?,category=?,notes=?,photo_url=? WHERE id=?")
            ->execute([$name, $brand ?: null, $category ?: null, $notes ?: null, $photo_url, $id]);
        // The replaced photo is referenced by nothing once the row points at the new one.
        if ($existing['photo_url']) @unlink($upload_dir . basename($existing['photo_url']));
    } else {
        $pdo->prepare("UPDATE tb_tools SET name=?,brand=?,category=?,notes=? WHERE id=?")
            ->execute([$name, $brand ?: null, $category ?: null, $notes ?: null, $id]);
    }
    $row = $pdo->prepare("SELECT * FROM tb_tools WHERE id = ?");
    $row->execute([$id]);
    echo json_encode(['success' => true, 'tool' => $row->fetch()]); exit;
}

// POST ?action=tb_identify_tool — vision-based auto-fill via Claude
if ($method === 'POST' && $action === 'tb_identify_tool') {
    requireAuth($pdo);

    $api_key = $_ENV['ANTHROPIC_API_KEY'] ?? '';
    if (!$api_key) { http_response_code(500); echo json_encode(['error' => 'Vision API not configured.']); exit; }

    if (empty($_FILES['photo']['tmp_name'])) {
        http_response_code(400); echo json_encode(['error' => 'No image provided.']); exit;
    }

    $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
    $mime_map = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
    if (!isset($mime_map[$ext])) { http_response_code(400); echo json_encode(['error' => 'Invalid image type.']); exit; }
    if ($_FILES['photo']['size'] > 5 * 1024 * 1024) { http_response_code(400); echo json_encode(['error' => 'Photo must be under 5 MB.']); exit; }

    $image_data = base64_encode(file_get_contents($_FILES['photo']['tmp_name']));
    $media_type = $mime_map[$ext];

    $prompt = 'Analyse this image. Respond with ONLY a JSON object (no markdown, no explanation) with these exact keys:
"appropriate": true if this is a photo of a real tool or equipment suitable for a tool-sharing app, false if it contains people, nudity, explicit content, offensive material, or is clearly not a tool
"name": the specific tool name (e.g. "Circular Saw", "Cordless Drill", "Tape Measure"), or "" if not appropriate
"brand": the brand/manufacturer if clearly visible (e.g. "DeWalt", "Milwaukee", "Makita"), or "" if not visible or not appropriate
"tags": a JSON array of 1-4 short relevant tags (e.g. ["Power Tools", "Cordless", "Drilling"]), or [] if not appropriate

Example (tool): {"appropriate":true,"name":"Cordless Drill","brand":"DeWalt","tags":["Power Tools","Cordless","Drilling"]}
Example (not a tool): {"appropriate":false,"name":"","brand":"","tags":[]}';

    $payload = json_encode([
        'model'      => 'claude-haiku-4-5-20251001',
        'max_tokens' => 150,
        'messages'   => [[
            'role'    => 'user',
            'content' => [
                ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $media_type, 'data' => $image_data]],
                ['type' => 'text',  'text'   => $prompt],
            ],
        ]],
    ]);

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'x-api-key: ' . $api_key,
            'anthropic-version: 2023-06-01',
            'content-type: application/json',
        ],
        CURLOPT_TIMEOUT => 20,
    ]);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!$response || $http_code !== 200) {
        http_response_code(502); echo json_encode(['error' => 'Vision API error.']); exit;
    }

    $data = json_decode($response, true);
    anLogAi((string)($data['model'] ?? 'claude-haiku-4-5'), (array)($data['usage'] ?? []));
    $text = trim($data['content'][0]['text'] ?? '');
    // Strip markdown code fences if Claude wrapped the JSON
    $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
    $text = preg_replace('/\s*```$/m', '', $text);
    $text = trim($text);
    $result = json_decode($text, true);

    if (!$result || !array_key_exists('appropriate', $result)) {
        http_response_code(502); echo json_encode(['error' => 'Could not identify tool.']); exit;
    }

    $tags = array_values(array_filter(array_map('trim', (array)($result['tags'] ?? []))));
    echo json_encode(['success' => true, 'tool' => [
        'appropriate' => (bool)$result['appropriate'],
        'name'        => $result['name']  ?? '',
        'brand'       => $result['brand'] ?? '',
        'tags'        => $tags,
    ]]);
    exit;
}

// DELETE ?action=tb_delete_tool&id=X
if ($method === 'DELETE' && $action === 'tb_delete_tool') {
    $me = requireAuth($pdo);
    $id = intval($_GET['id'] ?? 0);
    $check = $pdo->prepare("SELECT * FROM tb_tools WHERE id = ? AND owner_id = ?");
    $check->execute([$id, $me['id']]);
    $tool = $check->fetch();
    if (!$tool) { http_response_code(403); echo json_encode(['error' => 'Not your tool.']); exit; }
    // delete photo file if exists
    if ($tool['photo_url']) {
        $fname = basename($tool['photo_url']);
        @unlink($upload_dir . $fname);
    }
    $pdo->prepare("DELETE FROM tb_tools WHERE id = ?")->execute([$id]);
    echo json_encode(['success' => true]); exit;
}

// ══════════════════════════════════════════════════════════════
// Toolshare — BORROW REQUESTS
// ══════════════════════════════════════════════════════════════

// POST ?action=tb_request  — create borrow request + email owner
// Only friends of the owner may ask. A stranger's tool answers exactly like a
// missing one, so sequential ids cannot be walked to email every owner.
if ($method === 'POST' && $action === 'tb_request') {
    $me   = requireAuth($pdo);
    $body = json_decode(file_get_contents('php://input'), true);
    $tool_id = intval($body['tool_id'] ?? 0);
    $message = mb_substr(trim($body['message'] ?? ''), 0, 1000);

    // fetch tool + owner
    $stmt = $pdo->prepare("SELECT t.*, u.id AS uid, u.display_name, u.email FROM tb_tools t JOIN tb_users u ON u.id = t.owner_id WHERE t.id = ?");
    $stmt->execute([$tool_id]);
    $tool = $stmt->fetch();
    if ($tool && $tool['owner_id'] == $me['id']) { http_response_code(400); echo json_encode(['error' => "You can't borrow your own tool."]); exit; }
    if (!$tool || !areFriends($pdo, (int)$me['id'], (int)$tool['owner_id'])) {
        http_response_code(404); echo json_encode(['error' => 'Tool not found.']); exit;
    }
    if ($tool['status'] === 'borrowed') { http_response_code(409); echo json_encode(['error' => 'Tool is already borrowed.']); exit; }

    // check no open pending request from this user
    $dup = $pdo->prepare("SELECT id FROM tb_requests WHERE tool_id=? AND requester_id=? AND status='pending'");
    $dup->execute([$tool_id, $me['id']]);
    if ($dup->fetch()) { http_response_code(409); echo json_encode(['error' => 'You already have a pending request for this tool.']); exit; }

    $ins = $pdo->prepare("INSERT INTO tb_requests (tool_id, requester_id, owner_id, message) VALUES (?,?,?,?)");
    $ins->execute([$tool_id, $me['id'], $tool['owner_id'], $message ?: null]);
    $req_id = $pdo->lastInsertId();

    // email owner
    $owner     = ['email' => $tool['email'], 'display_name' => $tool['display_name']];
    $tool_info = ['name' => $tool['name']];
    $req_info  = ['message' => $message];
    borrowRequestEmail($owner, $me, $tool_info, $req_info, $app_url, $mail_from, $mail_from_name);

    echo json_encode(['success' => true, 'request_id' => $req_id]); exit;
}

// GET ?action=tb_requests — inbox (owner) + outbox (requester) for current user
if ($method === 'GET' && $action === 'tb_requests') {
    $me = requireAuth($pdo);
    // incoming
    $inc = $pdo->prepare("
        SELECT r.*, t.name AS tool_name, t.brand, t.category, t.photo_url,
               u.display_name AS requester_name, u.username AS requester_username
        FROM   tb_requests r
        JOIN   tb_tools t ON t.id = r.tool_id
        JOIN   tb_users u ON u.id = r.requester_id
        WHERE  r.owner_id = ? AND r.status = 'pending'
        ORDER  BY r.created_at DESC
    ");
    $inc->execute([$me['id']]);
    // outgoing
    $out = $pdo->prepare("
        SELECT r.*, t.name AS tool_name, t.brand, t.category, t.photo_url,
               u.display_name AS owner_name
        FROM   tb_requests r
        JOIN   tb_tools t ON t.id = r.tool_id
        JOIN   tb_users u ON u.id = r.owner_id
        WHERE  r.requester_id = ?
        ORDER  BY r.created_at DESC
    ");
    $out->execute([$me['id']]);
    echo json_encode(['incoming' => $inc->fetchAll(), 'outgoing' => $out->fetchAll()]); exit;
}

// GET ?action=tb_request_count — badge count of pending incoming requests
if ($method === 'GET' && $action === 'tb_request_count') {
    $me   = requireAuth($pdo);
    $stmt = $pdo->prepare("SELECT COUNT(*) AS cnt FROM tb_requests WHERE owner_id = ? AND status = 'pending'");
    $stmt->execute([$me['id']]);
    echo json_encode(['count' => (int)$stmt->fetch()['cnt']]); exit;
}

// POST ?action=tb_respond_request&id=X  body: { status: "approved"|"declined" }
if ($method === 'POST' && $action === 'tb_respond_request') {
    $me     = requireAuth($pdo);
    $req_id = intval($_GET['id'] ?? 0);
    $body   = json_decode(file_get_contents('php://input'), true);
    $status = $body['status'] ?? '';
    if (!in_array($status, ['approved', 'declined'])) {
        http_response_code(400); echo json_encode(['error' => 'status must be approved or declined.']); exit;
    }

    // Verify ownership and apply the change in one transaction, locking the
    // request and tool rows so two taps (or two devices) cannot both approve,
    // and a tool that is already out cannot be lent a second time.
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT r.*, t.name AS tool_name, t.status AS tool_status FROM tb_requests r JOIN tb_tools t ON t.id = r.tool_id WHERE r.id = ? AND r.owner_id = ? AND r.status = 'pending' FOR UPDATE");
    $stmt->execute([$req_id, $me['id']]);
    $req = $stmt->fetch();
    if (!$req) { $pdo->rollBack(); http_response_code(404); echo json_encode(['error' => 'Request not found or already actioned.']); exit; }
    if ($status === 'approved' && $req['tool_status'] === 'borrowed') {
        $pdo->rollBack(); http_response_code(409); echo json_encode(['error' => 'That tool is already lent out.']); exit;
    }

    $pdo->prepare("UPDATE tb_requests SET status = ? WHERE id = ?")->execute([$status, $req_id]);

    if ($status === 'approved') {
        // mark tool borrowed and decline all other pending requests for same tool
        $pdo->prepare("UPDATE tb_tools SET status = 'borrowed' WHERE id = ?")->execute([$req['tool_id']]);
        $pdo->prepare("UPDATE tb_requests SET status = 'declined' WHERE tool_id = ? AND id != ? AND status = 'pending'")
            ->execute([$req['tool_id'], $req_id]);
    }
    $pdo->commit();

    // email requester
    $req_user = $pdo->prepare("SELECT * FROM tb_users WHERE id = ?");
    $req_user->execute([$req['requester_id']]);
    $requester = $req_user->fetch();
    $tool_info = ['name' => $req['tool_name']];
    requestUpdateEmail($requester, $me, $tool_info, $status, $app_url, $mail_from, $mail_from_name);

    echo json_encode(['success' => true]); exit;
}

// POST ?action=tb_return_tool&id=X  (request id) — mark tool as returned
if ($method === 'POST' && $action === 'tb_return_tool') {
    $me     = requireAuth($pdo);
    $req_id = intval($_GET['id'] ?? 0);
    // owner or borrower can mark returned
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT * FROM tb_requests WHERE id = ? AND status = 'approved' AND (owner_id = ? OR requester_id = ?) FOR UPDATE");
    $stmt->execute([$req_id, $me['id'], $me['id']]);
    $req = $stmt->fetch();
    if (!$req) { $pdo->rollBack(); http_response_code(404); echo json_encode(['error' => 'Active loan not found.']); exit; }
    $pdo->prepare("UPDATE tb_requests SET status = 'returned' WHERE id = ?")->execute([$req_id]);
    $pdo->prepare("UPDATE tb_tools SET status = 'available' WHERE id = ?")->execute([$req['tool_id']]);
    $pdo->commit();
    echo json_encode(['success' => true]); exit;
}


// =============================================================
// Toolshare — FRIENDS
// =============================================================

// Helper: ensure a user has an invite code
function ensureInviteCode(PDO $pdo, int $user_id): string {
    $row = $pdo->prepare("SELECT invite_code FROM tb_users WHERE id = ?");
    $row->execute([$user_id]);
    $code = $row->fetchColumn();
    if (!$code) {
        $code = strtolower(bin2hex(random_bytes(8)));
        $pdo->prepare("UPDATE tb_users SET invite_code = ? WHERE id = ?")->execute([$code, $user_id]);
    }
    return $code;
}

// Helper: add friendship (always store with lower id as user_a)
function addFriendship(PDO $pdo, int $a, int $b): void {
    $lo = min($a,$b); $hi = max($a,$b);
    try { $pdo->prepare("INSERT IGNORE INTO tb_friendships (user_a, user_b) VALUES (?,?)")->execute([$lo,$hi]); }
    catch(PDOException $e) {}
}

// Helper: check friendship
function areFriends(PDO $pdo, int $a, int $b): bool {
    $lo = min($a,$b); $hi = max($a,$b);
    $stmt = $pdo->prepare("SELECT id FROM tb_friendships WHERE user_a = ? AND user_b = ?");
    $stmt->execute([$lo,$hi]);
    return (bool)$stmt->fetch();
}

// GET ?action=tb_tag_suggestions — unique tags from visible tools
if ($method === 'GET' && $action === 'tb_tag_suggestions') {
    $me = requireAuth($pdo);
    $stmt = $pdo->prepare("
        SELECT category FROM tb_tools
        WHERE category IS NOT NULL AND category != ''
          AND (owner_id = :me OR owner_id IN (
              SELECT IF(user_a = :me2, user_b, user_a) FROM tb_friendships WHERE user_a = :me3 OR user_b = :me4
          ))
    ");
    $stmt->execute([':me'=>$me['id'],':me2'=>$me['id'],':me3'=>$me['id'],':me4'=>$me['id']]);
    $tags = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $row) {
        foreach (explode(',', $row) as $tag) {
            $tag = trim($tag);
            if ($tag) $tags[$tag] = true;
        }
    }
    echo json_encode(array_values(array_keys($tags))); exit;
}

// GET ?action=tb_my_invite — this user's invite code, minted on first request.
// Codes are created lazily, so an account that never shares anything never
// carries one.
if ($method === 'GET' && $action === 'tb_my_invite') {
    $me   = requireAuth($pdo);
    $code = ensureInviteCode($pdo, $me['id']);
    echo json_encode(['success' => true, 'invite_code' => $code]); exit;
}

// GET ?action=tb_invite_preview&code=xxx  (no auth required)
if ($method === 'GET' && $action === 'tb_invite_preview') {
    $code = trim($_GET['code'] ?? '');
    if (!$code) { http_response_code(400); echo json_encode(['error' => 'Missing code.']); exit; }
    $stmt = $pdo->prepare("SELECT id, display_name, username FROM tb_users WHERE invite_code = ?");
    $stmt->execute([$code]);
    $inviter = $stmt->fetch();
    if (!$inviter) { http_response_code(404); echo json_encode(['error' => 'Invalid invite code.']); exit; }
    echo json_encode(['success' => true, 'inviter' => $inviter]); exit;
}

// POST ?action=tb_accept_invite  body: { invite_code }
if ($method === 'POST' && $action === 'tb_accept_invite') {
    $me   = requireAuth($pdo);
    $body = json_decode(file_get_contents('php://input'), true);
    $code = trim($body['invite_code'] ?? '');
    if (!$code) { http_response_code(400); echo json_encode(['error' => 'Missing invite_code.']); exit; }
    $stmt = $pdo->prepare("SELECT id, display_name FROM tb_users WHERE invite_code = ?");
    $stmt->execute([$code]);
    $inviter = $stmt->fetch();
    if (!$inviter) { http_response_code(404); echo json_encode(['error' => 'Invite code not found.']); exit; }
    if ($inviter['id'] == $me['id']) { http_response_code(400); echo json_encode(['error' => "You can't add yourself."]); exit; }
    if (areFriends($pdo, $me['id'], $inviter['id'])) {
        echo json_encode(['success' => true, 'already_friends' => true, 'friend' => $inviter]); exit;
    }
    addFriendship($pdo, $me['id'], $inviter['id']);
    echo json_encode(['success' => true, 'friend' => $inviter]); exit;
}

// GET ?action=tb_friends — everyone this user shares with, and how many tools
// each of them has. Friendships are stored undirected, so the query checks both
// columns and takes whichever side is not you.
if ($method === 'GET' && $action === 'tb_friends') {
    $me = requireAuth($pdo);
    $stmt = $pdo->prepare("
        SELECT u.id, u.username, u.display_name,
               (SELECT COUNT(*) FROM tb_tools WHERE owner_id = u.id) AS tool_count
        FROM   tb_friendships f
        JOIN   tb_users u ON u.id = IF(f.user_a = :uid, f.user_b, f.user_a)
        WHERE  f.user_a = :uid2 OR f.user_b = :uid3
        ORDER  BY u.display_name
    ");
    $stmt->execute([':uid' => $me['id'], ':uid2' => $me['id'], ':uid3' => $me['id']]);
    echo json_encode($stmt->fetchAll()); exit;
}

// DELETE ?action=tb_remove_friend&id=X
if ($method === 'DELETE' && $action === 'tb_remove_friend') {
    $me  = requireAuth($pdo);
    $fid = intval($_GET['id'] ?? 0);
    if (!$fid) { http_response_code(400); echo json_encode(['error' => 'Missing friend id.']); exit; }
    $lo = min($me['id'],$fid); $hi = max($me['id'],$fid);
    $pdo->prepare("DELETE FROM tb_friendships WHERE user_a = ? AND user_b = ?")->execute([$lo,$hi]);
    echo json_encode(['success' => true]); exit;
}

// GET ?action=tb_tools — friends-gated community view
if ($method === 'GET' && $action === 'tb_tools') {
    $me = requireAuth($pdo);
    $stmt = $pdo->prepare("
        SELECT t.*,
               u.display_name  AS owner_name,
               u.username      AS owner_username,
               r.id            AS active_request_id,
               r.requester_id  AS borrower_id,
               bu.display_name AS borrower_name
        FROM   tb_tools t
        JOIN   tb_users u  ON u.id = t.owner_id
        LEFT JOIN tb_requests r  ON r.tool_id = t.id AND r.status = 'approved'
        LEFT JOIN tb_users    bu ON bu.id = r.requester_id
        WHERE  t.owner_id = :me
           OR  t.owner_id IN (
               SELECT IF(user_a = :me2, user_b, user_a)
               FROM   tb_friendships
               WHERE  user_a = :me3 OR user_b = :me4
           )
        ORDER  BY u.display_name, t.name
    ");
    $stmt->execute([':me'=>$me['id'],':me2'=>$me['id'],':me3'=>$me['id'],':me4'=>$me['id']]);
    echo json_encode($stmt->fetchAll()); exit;
}

// ══════════════════════════════════════════════════════════════
// FACE BREAKER — LEADERBOARD
// ══════════════════════════════════════════════════════════════

// GET ?action=fb_leaderboard — top 10 for the current ISO week (no auth)
if ($method === 'GET' && $action === 'fb_leaderboard') {
    $now = new DateTime();
    $now->setISODate((int)$now->format('o'), (int)$now->format('W'));
    $weekStart = $now->format('Y-m-d');
    $stmt = $pdo->prepare("SELECT name, score FROM fb_scores WHERE week_start = ? ORDER BY score DESC LIMIT 10");
    $stmt->execute([$weekStart]);
    echo json_encode(['success' => true, 'scores' => $stmt->fetchAll()]); exit;
}

// POST ?action=fb_save_score  body: { name, score } — no auth required
if ($method === 'POST' && $action === 'fb_save_score') {
    $body  = json_decode(file_get_contents('php://input'), true);
    $name  = mb_substr(strip_tags(trim($body['name'] ?? '')), 0, 32);
    $score = intval($body['score'] ?? 0);
    if (!$name || $score <= 0) {
        http_response_code(400); echo json_encode(['error' => 'Invalid input.']); exit;
    }
    $now = new DateTime();
    $now->setISODate((int)$now->format('o'), (int)$now->format('W'));
    $weekStart = $now->format('Y-m-d');
    // Count how many scores strictly beat this one this week
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM fb_scores WHERE week_start = ? AND score > ?");
    $stmt->execute([$weekStart, $score]);
    $above = (int)$stmt->fetchColumn();
    if ($above >= 10) {
        echo json_encode(['success' => false, 'message' => 'Score did not make top 10.']); exit;
    }
    $pdo->prepare("INSERT INTO fb_scores (name, score, week_start) VALUES (?, ?, ?)")
        ->execute([$name, $score, $weekStart]);
    echo json_encode(['success' => true, 'rank' => $above + 1]); exit;
}

// ══════════════════════════════════════════════════════════════
// SKI PATROL — LEADERBOARD
// ══════════════════════════════════════════════════════════════

// GET ?action=sk_board — the ten fastest patrollers of all time (no auth).
// One row per name, holding that name's best time.
if ($method === 'GET' && $action === 'sk_board') {
    $rows = $pdo->query("SELECT name, ms FROM sk_scores ORDER BY ms ASC, id ASC LIMIT 10")->fetchAll();
    foreach ($rows as &$r) $r['ms'] = (int)$r['ms'];
    unset($r);
    echo json_encode(['success' => true, 'scores' => $rows]); exit;
}

// POST ?action=sk_save  body: { name, ms } — no auth required.
// A name keeps only its fastest time, so a slower run answers success with
// improved:false and the rank of the time already on the board. Times under
// 45 seconds are refused: the four hills alone take longer than that flat out.
if ($method === 'POST' && $action === 'sk_save') {
    $body = json_decode(file_get_contents('php://input'), true);
    // The game's own keyboard only has these characters
    $name = preg_replace('/[^A-Z0-9 ]/', '', strtoupper((string)($body['name'] ?? '')));
    $name = trim(substr(trim($name), 0, 10));
    $ms   = intval($body['ms'] ?? 0);
    if ($name === '' || $ms < 45000 || $ms > 3600000) {
        http_response_code(400); echo json_encode(['error' => 'Invalid input.']); exit;
    }
    $stmt = $pdo->prepare("SELECT ms FROM sk_scores WHERE name = ?");
    $stmt->execute([$name]);
    $old = $stmt->fetchColumn();
    $improved = $old === false || $ms < (int)$old;
    $pdo->prepare("INSERT INTO sk_scores (name, ms) VALUES (?, ?) ON DUPLICATE KEY UPDATE ms = LEAST(ms, VALUES(ms))")
        ->execute([$name, $ms]);
    $best = $improved ? $ms : (int)$old;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM sk_scores WHERE ms < ?");
    $stmt->execute([$best]);
    echo json_encode(['success' => true, 'improved' => $improved, 'best' => $best, 'rank' => (int)$stmt->fetchColumn() + 1]); exit;
}

// ══════════════════════════════════════════════════════════════
// SOLITAIRE — LEADERBOARD
// ══════════════════════════════════════════════════════════════

// GET ?action=so_board — the ten best Solitaire scores of all time (no auth).
// A score is seconds plus moves, so the lowest is first. One row per name,
// holding that name's best game.
if ($method === 'GET' && $action === 'so_board') {
    $rows = $pdo->query("SELECT name, score, secs, moves FROM so_scores ORDER BY score ASC, id ASC LIMIT 10")->fetchAll();
    foreach ($rows as &$r) foreach (['score', 'secs', 'moves'] as $k) $r[$k] = (int)$r[$k];
    unset($r);
    echo json_encode(['success' => true, 'scores' => $rows]); exit;
}

// POST ?action=so_save  body: { name, secs, moves } — no auth required.
// The score is worked out here. A name keeps only its best game. Phones post
// games finished offline later and may post one twice, which changes nothing.
// Fewer than 60 moves is refused: 52 cards to put up and at least 8 draws to
// see the whole deck. So is under 20 seconds.
if ($method === 'POST' && $action === 'so_save') {
    $body  = json_decode(file_get_contents('php://input'), true);
    $name  = is_string($body['name'] ?? null) ? trim(mb_substr(trim(preg_replace('/[<>\p{C}]/u', '', $body['name']) ?? ''), 0, 12)) : '';
    $secs  = intval($body['secs'] ?? 0);
    $moves = intval($body['moves'] ?? 0);
    if ($name === '' || $secs < 20 || $secs > 86400 || $moves < 60 || $moves > 20000) {
        http_response_code(400); echo json_encode(['error' => 'Invalid input.']); exit;
    }
    $score = $secs + $moves;
    $stmt = $pdo->prepare("SELECT score FROM so_scores WHERE name = ?");
    $stmt->execute([$name]);
    $old = $stmt->fetchColumn();
    if ($old === false || $score < (int)$old) {
        $pdo->prepare("INSERT INTO so_scores (name, score, secs, moves) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE score = VALUES(score), secs = VALUES(secs), moves = VALUES(moves)")
            ->execute([$name, $score, $secs, $moves]);
    }
    echo json_encode(['success' => true, 'improved' => $old === false || $score < (int)$old]); exit;
}

// ══════════════════════════════════════════════════════════════
// REACTION TEST — LEADERBOARD
// ══════════════════════════════════════════════════════════════

// GET ?action=reaction_week&week_key=YYYY-MM-DD — the week's ten fastest.
if ($method === 'GET' && $action === 'reaction_week') {
    $week_key = $_GET['week_key'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $week_key)) {
        http_response_code(400); echo json_encode(['error' => 'Invalid week_key.']); exit;
    }
    $stmt = $pdo->prepare("SELECT id, name, avg_ms, created_at FROM reaction_scores WHERE week_key = ? ORDER BY avg_ms ASC LIMIT 10");
    $stmt->execute([$week_key]);
    echo json_encode($stmt->fetchAll()); exit;
}

// POST ?action=save_reaction  body: { name, avg_ms, week_key }
// Only a top-ten time is kept. A slower one comes back as success:false with a
// 200, not an error — missing the board is an ordinary outcome of playing, and
// the app should be able to say so without dressing it up as a failure.
if ($method === 'POST' && $action === 'save_reaction') {
    $body     = json_decode(file_get_contents('php://input'), true);
    $name     = mb_substr(strip_tags(trim($body['name'] ?? '')), 0, 60);
    $avg_ms   = intval($body['avg_ms']   ?? 0);
    $week_key = trim($body['week_key'] ?? '');
    if (!$name || $avg_ms <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $week_key)) {
        http_response_code(400); echo json_encode(['error' => 'Missing or invalid fields.']); exit;
    }
    // Only allow save if score is top 10 for the week
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM reaction_scores WHERE week_key = ? AND avg_ms < ?");
    $stmt->execute([$week_key, $avg_ms]);
    $above = (int)$stmt->fetchColumn();
    if ($above >= 10) {
        echo json_encode(['success' => false, 'message' => 'Score did not make top 10.']); exit;
    }
    $pdo->prepare("INSERT INTO reaction_scores (name, avg_ms, week_key) VALUES (?, ?, ?)")
        ->execute([$name, $avg_ms, $week_key]);
    echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]); exit;
}

// DELETE ?action=clear_reaction_week&week_key=YYYY-MM-DD — reset one week.
if ($method === 'DELETE' && $action === 'clear_reaction_week') {
    $week_key = $_GET['week_key'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $week_key)) {
        http_response_code(400); echo json_encode(['error' => 'Invalid week_key.']); exit;
    }
    $stmt = $pdo->prepare("DELETE FROM reaction_scores WHERE week_key = ?");
    $stmt->execute([$week_key]);
    echo json_encode(['success' => true, 'deleted' => $stmt->rowCount()]); exit;
}

// ══════════════════════════════════════════════════════════════
// TRAVEL BUDDY (was Flight Tracker; tables and endpoints keep the ft_ prefix)
// ══════════════════════════════════════════════════════════════

$pdo->exec("CREATE TABLE IF NOT EXISTS ft_users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(60)  NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    display_name  VARCHAR(80)  NOT NULL,
    token         VARCHAR(64)  DEFAULT NULL,
    created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS ft_flights (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    user_id        INT          NOT NULL,
    from_code      VARCHAR(4)   NOT NULL,
    to_code        VARCHAR(4)   NOT NULL,
    from_city      VARCHAR(100) NOT NULL,
    to_city        VARCHAR(100) NOT NULL,
    flight_date    DATE         NOT NULL,
    airline        VARCHAR(80)  DEFAULT NULL,
    seat_class     VARCHAR(30)  DEFAULT NULL,
    flight_number  VARCHAR(20)  DEFAULT NULL,
    created_at     DATETIME     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES ft_users(id) ON DELETE CASCADE
)");

// One row per signed-in device, so the Android app and the website stay signed
// in together. Tokens are kept only as their SHA-256. ft_users.token is the old
// one-device scheme: still accepted, so nobody was signed out by the change,
// but never written again.
$pdo->exec("CREATE TABLE IF NOT EXISTS ft_sessions (
    token_hash CHAR(64)  PRIMARY KEY,
    user_id    INT       NOT NULL,
    created_at DATETIME  DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user (user_id),
    FOREIGN KEY (user_id) REFERENCES ft_users(id) ON DELETE CASCADE
)");

// Trips and drives come from the Android app. client_id is the id the phone
// gave each one, which is what makes sending a trip twice harmless.
$pdo->exec("CREATE TABLE IF NOT EXISTS ft_trips (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT          NOT NULL,
    client_id   CHAR(36)     NOT NULL,
    name        VARCHAR(120) NOT NULL,
    started_on  DATE         NOT NULL,
    ended_on    DATE         DEFAULT NULL,
    created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_client (user_id, client_id),
    FOREIGN KEY (user_id) REFERENCES ft_users(id) ON DELETE CASCADE
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS ft_drives (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    trip_id     INT          NOT NULL,
    from_label  VARCHAR(100) NOT NULL,
    to_label    VARCHAR(100) NOT NULL,
    drive_date  DATE         NOT NULL,
    miles       INT          NOT NULL,
    FOREIGN KEY (trip_id) REFERENCES ft_trips(id) ON DELETE CASCADE
)");

// Columns added to the live table for synced flights. Checked first, because
// CREATE TABLE IF NOT EXISTS above never changes a table that already exists.
// source is 'auto' for flights the phone detected and NULL for ones added by hand.
if (!$pdo->query("SHOW COLUMNS FROM ft_flights LIKE 'client_id'")->fetch()) {
    try {
        $pdo->exec("ALTER TABLE ft_flights
            ADD COLUMN trip_id     INT         DEFAULT NULL,
            ADD COLUMN client_id   CHAR(36)    DEFAULT NULL,
            ADD COLUMN source      VARCHAR(10) DEFAULT NULL,
            ADD COLUMN departed_at DATETIME    DEFAULT NULL,
            ADD COLUMN arrived_at  DATETIME    DEFAULT NULL,
            ADD UNIQUE KEY uq_client (user_id, client_id)");
    } catch (PDOException $e) {} // another request got there first
}

function ftAuthUser(PDO $pdo): ?array {
    $token = trim($_SERVER['HTTP_X_AUTH_TOKEN'] ?? '');
    if (!$token) return null;
    $stmt = $pdo->prepare("SELECT u.* FROM ft_sessions s JOIN ft_users u ON u.id = s.user_id WHERE s.token_hash = ?");
    $stmt->execute([hash('sha256', $token)]);
    $user = $stmt->fetch();
    if ($user) return $user;
    $stmt = $pdo->prepare("SELECT * FROM ft_users WHERE token = ?");
    $stmt->execute([$token]);
    return $stmt->fetch() ?: null;
}

// A new session for this user; returns the token to hand to the device.
function ftNewSession(PDO $pdo, int $user_id): string {
    $token = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO ft_sessions (token_hash, user_id) VALUES (?,?)")
        ->execute([hash('sha256', $token), $user_id]);
    return $token;
}

function ftDate($v): ?string {
    $v = is_string($v) ? trim($v) : '';
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) return null;
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : null;
}

// Unix seconds in, UTC DATETIME out; anything else is stored as unknown.
function ftUtc($v): ?string {
    return is_int($v) && $v > 0 && $v < 4102444800 ? gmdate('Y-m-d H:i:s', $v) : null;
}

function ftText($v, int $max): string {
    return is_scalar($v) ? mb_substr(trim((string)$v), 0, $max) : '';
}

function ftRequireAuth(PDO $pdo): array {
    $user = ftAuthUser($pdo);
    if (!$user) { http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit; }
    return $user;
}

// POST ?action=ft_register  body: { username, display_name, password }
// Signs the new account in on this device.
if ($method === 'POST' && $action === 'ft_register') {
    $body  = json_decode(file_get_contents('php://input'), true);
    $uname = trim($body['username']     ?? '');
    $dname = trim($body['display_name'] ?? '');
    $pw    = $body['password'] ?? '';
    if (!$uname || !$dname || !$pw) {
        http_response_code(400); echo json_encode(['error' => 'All fields required.']); exit;
    }
    if (strlen($pw) < 6) {
        http_response_code(400); echo json_encode(['error' => 'Password must be at least 6 characters.']); exit;
    }
    $hash  = password_hash($pw, PASSWORD_DEFAULT);
    try {
        $stmt = $pdo->prepare("INSERT INTO ft_users (username, password_hash, display_name) VALUES (?,?,?)");
        $stmt->execute([$uname, $hash, $dname]);
        $id    = $pdo->lastInsertId();
        $token = ftNewSession($pdo, (int)$id);
        echo json_encode(['success' => true, 'token' => $token, 'user' => ['id' => $id, 'username' => $uname, 'display_name' => $dname]]);
    } catch (PDOException $e) {
        http_response_code(409); echo json_encode(['error' => 'Username already taken.']);
    }
    exit;
}

// POST ?action=ft_login  body: { username, password }
// Adds a session for this device and leaves the others alone, so the phone app
// keeps syncing when someone signs in on the website.
if ($method === 'POST' && $action === 'ft_login') {
    $body  = json_decode(file_get_contents('php://input'), true);
    $uname = trim($body['username'] ?? '');
    $pw    = $body['password'] ?? '';
    $stmt  = $pdo->prepare("SELECT * FROM ft_users WHERE username = ?");
    $stmt->execute([$uname]);
    $u = $stmt->fetch();
    if (!$u || !password_verify($pw, $u['password_hash'])) {
        http_response_code(401); echo json_encode(['error' => 'Invalid username or password.']); exit;
    }
    $token = ftNewSession($pdo, (int)$u['id']);
    echo json_encode(['success' => true, 'token' => $token, 'user' => ['id' => $u['id'], 'username' => $u['username'], 'display_name' => $u['display_name']]]);
    exit;
}

// POST ?action=ft_logout — ends this device's session only.
if ($method === 'POST' && $action === 'ft_logout') {
    $user = ftRequireAuth($pdo);
    $token = trim($_SERVER['HTTP_X_AUTH_TOKEN'] ?? '');
    $pdo->prepare("DELETE FROM ft_sessions WHERE token_hash = ?")->execute([hash('sha256', $token)]);
    $pdo->prepare("UPDATE ft_users SET token = NULL WHERE id = ? AND token = ?")->execute([$user['id'], $token]);
    echo json_encode(['success' => true]); exit;
}

// GET ?action=ft_flights — this user's flights, most recent first.
if ($method === 'GET' && $action === 'ft_flights') {
    $me   = ftRequireAuth($pdo);
    $stmt = $pdo->prepare("SELECT * FROM ft_flights WHERE user_id = ? ORDER BY flight_date DESC, created_at DESC");
    $stmt->execute([$me['id']]);
    echo json_encode(['success' => true, 'flights' => $stmt->fetchAll()]); exit;
}

// POST ?action=ft_add_flight
// body: { from_code, to_code, from_city, to_city, flight_date,
//         airline?, seat_class?, flight_number? }
// Airport codes are upper-cased on the way in, and a flight that lands where it
// started is refused rather than stored as a curiosity.
if ($method === 'POST' && $action === 'ft_add_flight') {
    $me   = ftRequireAuth($pdo);
    $body = json_decode(file_get_contents('php://input'), true);
    $from_code = strtoupper(trim($body['from_code'] ?? ''));
    $to_code   = strtoupper(trim($body['to_code']   ?? ''));
    $from_city = trim($body['from_city'] ?? '');
    $to_city   = trim($body['to_city']   ?? '');
    $date      = trim($body['flight_date'] ?? '');
    if (!$from_code || !$to_code || !$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        http_response_code(400); echo json_encode(['error' => 'Missing required fields.']); exit;
    }
    if ($from_code === $to_code) {
        http_response_code(400); echo json_encode(['error' => 'Departure and arrival must differ.']); exit;
    }
    $airline       = trim($body['airline']       ?? '') ?: null;
    $seat_class    = trim($body['seat_class']    ?? '') ?: null;
    $flight_number = trim($body['flight_number'] ?? '') ?: null;
    $stmt = $pdo->prepare("INSERT INTO ft_flights (user_id,from_code,to_code,from_city,to_city,flight_date,airline,seat_class,flight_number) VALUES (?,?,?,?,?,?,?,?,?)");
    $stmt->execute([$me['id'],$from_code,$to_code,$from_city,$to_city,$date,$airline,$seat_class,$flight_number]);
    echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]); exit;
}

// POST ?action=ft_add_flights  body: { flights: [ … ] } — bulk import.
// Rows that fail validation are skipped instead of failing the batch, and the
// reply counts what landed. An import of fifty flights is still worth keeping
// when two lines are malformed, and the caller can see the shortfall.
if ($method === 'POST' && $action === 'ft_add_flights') {
    $me   = ftRequireAuth($pdo);
    $body = json_decode(file_get_contents('php://input'), true);
    $rows = $body['flights'] ?? [];
    if (!is_array($rows) || empty($rows)) {
        http_response_code(400); echo json_encode(['error' => 'No flights provided.']); exit;
    }
    $stmt = $pdo->prepare("INSERT INTO ft_flights (user_id,from_code,to_code,from_city,to_city,flight_date,airline,flight_number) VALUES (?,?,?,?,?,?,?,?)");
    $inserted = 0;
    foreach ($rows as $f) {
        $from  = strtoupper(trim($f['from_code'] ?? ''));
        $to    = strtoupper(trim($f['to_code']   ?? ''));
        $date  = trim($f['flight_date'] ?? '');
        if (!$from || !$to || $from === $to || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
        $stmt->execute([
            $me['id'], $from, $to,
            trim($f['from_city'] ?? ''), trim($f['to_city'] ?? ''),
            $date,
            trim($f['airline']       ?? '') ?: null,
            trim($f['flight_number'] ?? '') ?: null,
        ]);
        $inserted++;
    }
    echo json_encode(['success' => true, 'inserted' => $inserted]); exit;
}

// DELETE ?action=ft_delete_flight&id=X — remove one of this user's flights.
// Ownership is part of the WHERE clause, so a guessed id belonging to someone
// else matches nothing and answers 404 rather than deleting their row.
if ($method === 'DELETE' && $action === 'ft_delete_flight') {
    $me = ftRequireAuth($pdo);
    $id = intval($_GET['id'] ?? 0);
    if (!$id) { http_response_code(400); echo json_encode(['error' => 'Missing id.']); exit; }
    $stmt = $pdo->prepare("DELETE FROM ft_flights WHERE id = ? AND user_id = ?");
    $stmt->execute([$id, $me['id']]);
    if (!$stmt->rowCount()) { http_response_code(404); echo json_encode(['error' => 'Not found.']); exit; }
    echo json_encode(['success' => true]); exit;
}

// GET ?action=ft_trips — this user's trips with their drives, newest first.
// Flights are not repeated here: each one in ft_flights carries its trip_id.
if ($method === 'GET' && $action === 'ft_trips') {
    $me   = ftRequireAuth($pdo);
    $stmt = $pdo->prepare("SELECT id, name, started_on, ended_on FROM ft_trips WHERE user_id = ? ORDER BY started_on DESC, id DESC");
    $stmt->execute([$me['id']]);
    $trips = $stmt->fetchAll();
    $stmt  = $pdo->prepare("SELECT d.trip_id, d.from_label, d.to_label, d.drive_date, d.miles
        FROM ft_drives d JOIN ft_trips t ON t.id = d.trip_id WHERE t.user_id = ? ORDER BY d.drive_date, d.id");
    $stmt->execute([$me['id']]);
    $by = [];
    foreach ($stmt->fetchAll() as $d) $by[$d['trip_id']][] = $d;
    foreach ($trips as &$t) $t['drives'] = $by[$t['id']] ?? [];
    unset($t);
    echo json_encode(['success' => true, 'trips' => $trips]); exit;
}

// POST ?action=ft_sync_trip — the Android app sends one whole trip.
// body: { client_id, name, started_on, ended_on?, deleted?,
//         flights: [{ client_id, from_code, to_code, from_city, to_city,
//                     flight_date, airline?, flight_number?, departed_at?, arrived_at? }],
//         drives:  [{ from_label, to_label, drive_date, miles }] }
// Sending the same trip again updates it, so the phone can retry freely and
// fill in a flight number later. A flight already logged by hand for the
// same day and route is joined to the trip instead of being duplicated, and
// what was typed by hand wins. A flight the phone no longer lists is removed
// only if the phone added it; one added by hand just leaves the trip. deleted
// removes the trip the same way. departed_at and arrived_at are Unix seconds.
if ($method === 'POST' && $action === 'ft_sync_trip') {
    $me     = ftRequireAuth($pdo);
    $body   = json_decode(file_get_contents('php://input'), true);
    $uuid   = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/';
    $cid    = is_array($body) ? ftText($body['client_id'] ?? '', 36) : '';
    $gone   = is_array($body) && !empty($body['deleted']);
    $start  = is_array($body) ? ftDate($body['started_on'] ?? null) : null;
    $end    = is_array($body) ? ftDate($body['ended_on'] ?? null) : null;
    $name   = is_array($body) ? (ftText($body['name'] ?? '', 120) ?: 'Trip') : '';
    $in     = is_array($body['flights'] ?? null) ? $body['flights'] : [];
    $drives = is_array($body['drives']  ?? null) ? $body['drives']  : [];
    if (!preg_match($uuid, $cid) || (!$gone && !$start) || count($in) > 60 || count($drives) > 120) {
        http_response_code(400); echo json_encode(['error' => 'That trip is missing something.']); exit;
    }
    $rows = [];
    foreach ($gone ? [] : $in as $f) {
        $f    = is_array($f) ? $f : [];
        $row  = [
            'cid'  => ftText($f['client_id'] ?? '', 36),
            'from' => strtoupper(ftText($f['from_code'] ?? '', 4)),
            'to'   => strtoupper(ftText($f['to_code'] ?? '', 4)),
            'date' => ftDate($f['flight_date'] ?? null),
        ];
        // Refused whole: a flight dropped quietly here would also be deleted below.
        if (!preg_match($uuid, $row['cid']) || !preg_match('/^[A-Z0-9]{3,4}$/', $row['from'])
            || !preg_match('/^[A-Z0-9]{3,4}$/', $row['to']) || $row['from'] === $row['to'] || !$row['date']) {
            http_response_code(400); echo json_encode(['error' => 'One of the flights is not valid.']); exit;
        }
        $rows[] = $row + [
            'from_city' => ftText($f['from_city'] ?? '', 100),
            'to_city'   => ftText($f['to_city'] ?? '', 100),
            'airline'   => ftText($f['airline'] ?? '', 80) ?: null,
            'number'    => ftText($f['flight_number'] ?? '', 20) ?: null,
            'dep'       => ftUtc($f['departed_at'] ?? null),
            'arr'       => ftUtc($f['arrived_at'] ?? null),
        ];
    }
    $pdo->beginTransaction();
    try {
        $trip_id = null;
        if (!$gone) {
            $pdo->prepare("INSERT INTO ft_trips (user_id, client_id, name, started_on, ended_on) VALUES (?,?,?,?,?)
                ON DUPLICATE KEY UPDATE name = VALUES(name), started_on = VALUES(started_on), ended_on = VALUES(ended_on)")
                ->execute([$me['id'], $cid, $name, $start, $end]);
        }
        $stmt = $pdo->prepare("SELECT id FROM ft_trips WHERE user_id = ? AND client_id = ? FOR UPDATE");
        $stmt->execute([$me['id'], $cid]);
        $trip_id = $stmt->fetchColumn();
        if ($trip_id) {
            $keep = array_column($rows, 'cid');
            $not  = $keep ? ' AND client_id NOT IN (' . implode(',', array_fill(0, count($keep), '?')) . ')' : '';
            $args = array_merge([$me['id'], $trip_id], $keep);
            $pdo->prepare("DELETE FROM ft_flights WHERE user_id = ? AND trip_id = ? AND source = 'auto'$not")->execute($args);
            $pdo->prepare("UPDATE ft_flights SET trip_id = NULL, client_id = NULL WHERE user_id = ? AND trip_id = ? AND source IS NULL$not")->execute($args);
            foreach ($rows as $f) {
                $find = $pdo->prepare("SELECT id, source FROM ft_flights WHERE user_id = ? AND client_id = ?");
                $find->execute([$me['id'], $f['cid']]);
                $old = $find->fetch();
                if (!$old) {
                    $find = $pdo->prepare("SELECT id, source FROM ft_flights WHERE user_id = ? AND client_id IS NULL
                        AND from_code = ? AND to_code = ? AND flight_date = ? ORDER BY id LIMIT 1");
                    $find->execute([$me['id'], $f['from'], $f['to'], $f['date']]);
                    $old = $find->fetch();
                }
                if ($old && $old['source'] === null) {
                    $pdo->prepare("UPDATE ft_flights SET trip_id = ?, client_id = ?, airline = COALESCE(airline, ?),
                        flight_number = COALESCE(flight_number, ?), departed_at = ?, arrived_at = ? WHERE id = ?")
                        ->execute([$trip_id, $f['cid'], $f['airline'], $f['number'], $f['dep'], $f['arr'], $old['id']]);
                } elseif ($old) {
                    $pdo->prepare("UPDATE ft_flights SET trip_id = ?, from_code = ?, to_code = ?, from_city = ?, to_city = ?,
                        flight_date = ?, airline = ?, flight_number = ?, departed_at = ?, arrived_at = ? WHERE id = ?")
                        ->execute([$trip_id, $f['from'], $f['to'], $f['from_city'], $f['to_city'], $f['date'],
                            $f['airline'], $f['number'], $f['dep'], $f['arr'], $old['id']]);
                } else {
                    $pdo->prepare("INSERT INTO ft_flights (user_id, trip_id, client_id, source, from_code, to_code, from_city,
                        to_city, flight_date, airline, flight_number, departed_at, arrived_at) VALUES (?,?,?,'auto',?,?,?,?,?,?,?,?,?)")
                        ->execute([$me['id'], $trip_id, $f['cid'], $f['from'], $f['to'], $f['from_city'], $f['to_city'],
                            $f['date'], $f['airline'], $f['number'], $f['dep'], $f['arr']]);
                }
            }
            $pdo->prepare("DELETE FROM ft_drives WHERE trip_id = ?")->execute([$trip_id]);
            foreach ($gone ? [] : $drives as $d) {
                $d     = is_array($d) ? $d : [];
                $date  = ftDate($d['drive_date'] ?? null);
                $miles = (int)($d['miles'] ?? 0);
                if (!$date || $miles < 1 || $miles > 20000) continue;
                $pdo->prepare("INSERT INTO ft_drives (trip_id, from_label, to_label, drive_date, miles) VALUES (?,?,?,?,?)")
                    ->execute([$trip_id, ftText($d['from_label'] ?? '', 100), ftText($d['to_label'] ?? '', 100), $date, $miles]);
            }
            if ($gone) $pdo->prepare("DELETE FROM ft_trips WHERE id = ?")->execute([$trip_id]);
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        http_response_code(500); echo json_encode(['error' => 'Could not save that trip.']); exit;
    }
    echo json_encode(['success' => true, 'trip_id' => $gone ? null : (int)$trip_id]); exit;
}

// ══════════════════════════════════════════════════════════════
// DAILY TASKS — LEADERBOARD
// ══════════════════════════════════════════════════════════════

// GET ?action=dt_week&week_key=YYYY-MM-DD — the week's leaderboard.
// Ranked by tasks finished, then by time taken: doing more wins, and doing the
// same amount faster settles the tie.
if ($method === 'GET' && $action === 'dt_week') {
    $week_key = $_GET['week_key'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $week_key)) {
        http_response_code(400); echo json_encode(['error' => 'Invalid week_key.']); exit;
    }
    $stmt = $pdo->prepare("SELECT * FROM dt_scores WHERE week_key = ? ORDER BY task_count DESC, total_seconds ASC");
    $stmt->execute([$week_key]);
    echo json_encode($stmt->fetchAll()); exit;
}

// POST ?action=dt_save  body: { name, task_count, total_seconds, week_key }
if ($method === 'POST' && $action === 'dt_save') {
    $body          = json_decode(file_get_contents('php://input'), true);
    $name          = mb_substr(strip_tags(trim($body['name'] ?? '')), 0, 60);
    $task_count    = intval($body['task_count']    ?? 0);
    $total_seconds = intval($body['total_seconds'] ?? 0);
    $week_key      = trim($body['week_key'] ?? '');
    if (!$name || $task_count <= 0 || $total_seconds <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $week_key)) {
        http_response_code(400); echo json_encode(['error' => 'Missing or invalid fields.']); exit;
    }
    $stmt = $pdo->prepare("INSERT INTO dt_scores (name, task_count, total_seconds, week_key) VALUES (?, ?, ?, ?)");
    $stmt->execute([$name, $task_count, $total_seconds, $week_key]);
    echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]); exit;
}

// ══════════════════════════════════════════════════════════════
// DAILY TASKS — CROSS-DEVICE SYNC (optional login, shared tb_users accounts)
// ══════════════════════════════════════════════════════════════

// GET ?action=dt_get_tasks&date=YYYY-MM-DD — load this user's task list for a given day
if ($method === 'GET' && $action === 'dt_get_tasks') {
    $me   = requireAuth($pdo);
    $date = $_GET['date'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        http_response_code(400); echo json_encode(['error' => 'Invalid date.']); exit;
    }
    $stmt = $pdo->prepare("SELECT tasks_json, next_id, updated_at FROM dt_tasks WHERE user_id = ? AND date_key = ?");
    $stmt->execute([$me['id'], $date]);
    $row = $stmt->fetch();
    if (!$row) { echo json_encode(['success' => true, 'found' => false]); exit; }
    echo json_encode([
        'success'    => true,
        'found'      => true,
        'tasks'      => json_decode($row['tasks_json'], true) ?: [],
        'next_id'    => (int)$row['next_id'],
        'updated_at' => $row['updated_at'],
    ]); exit;
}

// POST ?action=dt_save_tasks  body: { date, tasks, next_id } — upsert this user's task list for a given day
if ($method === 'POST' && $action === 'dt_save_tasks') {
    $me   = requireAuth($pdo);
    $body = json_decode(file_get_contents('php://input'), true);
    $date = trim($body['date'] ?? '');
    $tasks = $body['tasks'] ?? null;
    $next_id = intval($body['next_id'] ?? 1);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !is_array($tasks)) {
        http_response_code(400); echo json_encode(['error' => 'Missing or invalid fields.']); exit;
    }
    $stmt = $pdo->prepare("
        INSERT INTO dt_tasks (user_id, date_key, tasks_json, next_id) VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE tasks_json = VALUES(tasks_json), next_id = VALUES(next_id)
    ");
    $stmt->execute([$me['id'], $date, json_encode($tasks), $next_id]);
    echo json_encode(['success' => true]); exit;
}

// ══════════════════════════════════════════════════════════════
// DIY PROJECTS — private project tracker on Toolshare accounts
// ══════════════════════════════════════════════════════════════

const DIY_STATUSES = ['ideation', 'design', 'planning', 'in_progress', 'done'];
// Photos arrive already downscaled by the browser (about 2048px on the long
// edge, a few hundred KB), so these caps only stop abuse.
const DIY_MAX_PHOTO_BYTES = 8 * 1024 * 1024;
const DIY_MAX_THUMB_BYTES = 1024 * 1024;
// Registration is open to anyone, so cap what one account can put on the disk.
const DIY_USER_QUOTA_BYTES = 1024 * 1024 * 1024;

function diyBad(string $msg): void {
    http_response_code(400); echo json_encode(['error' => $msg]); exit;
}

// Where one user's photos live. Nothing under uploads/diy/ is served by URL:
// the deny-all .htaccess written here blocks direct requests, so a photo reaches
// a browser only through diy_photo, after the token check. The deploy skips
// uploads/, so that file cannot ship with the site and is written on first use.
function diyPhotoDir(int $user_id): string {
    $root = __DIR__ . '/uploads/diy/';
    if (!is_dir($root)) mkdir($root, 0755, true);
    if (!is_file($root . '.htaccess')) {
        file_put_contents($root . '.htaccess',
            "Options -Indexes\n" .
            "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n" .
            "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
    return $root . 'u' . $user_id . '/';
}

function diyPhotoPath(int $user_id, string $file, bool $thumb): string {
    return diyPhotoDir($user_id) . $file . ($thumb ? '-t' : '') . '.jpg';
}

function diyUnlinkPhoto(int $user_id, string $file): void {
    @unlink(diyPhotoPath($user_id, $file, false));
    @unlink(diyPhotoPath($user_id, $file, true));
}

// One of the caller's projects, or a 404. Someone else's project answers
// exactly like a missing one, so ids cannot be walked to learn what exists.
function diyOwnProject(PDO $pdo, int $id, int $user_id): array {
    $stmt = $pdo->prepare("SELECT * FROM diy_projects WHERE id = ? AND user_id = ?");
    $stmt->execute([$id, $user_id]);
    $p = $stmt->fetch();
    if (!$p) { http_response_code(404); echo json_encode(['error' => 'Project not found.']); exit; }
    return $p;
}

function diyPhotoCount(PDO $pdo, int $project_id): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM diy_photos WHERE project_id = ?");
    $stmt->execute([$project_id]);
    return (int)$stmt->fetchColumn();
}

function diyProjectOut(array $p, int $photo_count): array {
    return [
        'id'             => (int)$p['id'],
        'title'          => $p['title'],
        'category'       => $p['category'],
        'status'         => $p['status'],
        'start_date'     => $p['start_date'],
        'end_date'       => $p['end_date'],
        'notes'          => $p['notes'],
        'cover_photo_id' => $p['cover_photo_id'] !== null ? (int)$p['cover_photo_id'] : null,
        'photo_count'    => $photo_count,
        'created_at'     => $p['created_at'],
        'updated_at'     => $p['updated_at'],
    ];
}

// Validate whichever editable fields $body carries into column => value pairs.
// Keys that are absent are left out, so an edit can send only what changed; a
// blank category, date or notes clears it. Ends the request on anything invalid.
function diyFields(array $body): array {
    $out = [];
    if (array_key_exists('title', $body)) {
        $title = trim((string)$body['title']);
        if ($title === '') diyBad('Title is required.');
        $out['title'] = mb_substr($title, 0, 120);
    }
    if (array_key_exists('category', $body)) {
        $cat = trim((string)$body['category']);
        $out['category'] = $cat === '' ? null : mb_substr($cat, 0, 60);
    }
    if (array_key_exists('status', $body)) {
        if (!in_array($body['status'], DIY_STATUSES, true)) diyBad('Unknown status.');
        $out['status'] = $body['status'];
    }
    foreach (['start_date', 'end_date'] as $key) {
        if (!array_key_exists($key, $body)) continue;
        $d = trim((string)$body[$key]);
        if ($d === '') { $out[$key] = null; continue; }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            diyBad('Dates must be YYYY-MM-DD.');
        }
        $out[$key] = $d;
    }
    if (array_key_exists('notes', $body)) {
        $notes = trim((string)$body['notes']);
        // 16,000 characters is the most that always fits a TEXT column in utf8mb4.
        $out['notes'] = $notes === '' ? null : mb_substr($notes, 0, 16000);
    }
    return $out;
}

function diyCheckDates(?string $start, ?string $end): void {
    if ($start !== null && $end !== null && $end < $start) diyBad('The end date is before the start date.');
}

// GET ?action=diy_projects — every project of the signed-in user, for the
// canvas and the board, most recently changed first. The page lays them out.
if ($method === 'GET' && $action === 'diy_projects') {
    $me   = requireAuth($pdo);
    $stmt = $pdo->prepare("
        SELECT p.*, (SELECT COUNT(*) FROM diy_photos f WHERE f.project_id = p.id) AS photo_count
        FROM   diy_projects p
        WHERE  p.user_id = ?
        ORDER  BY p.updated_at DESC, p.id DESC
    ");
    $stmt->execute([$me['id']]);
    $projects = array_map(fn($p) => diyProjectOut($p, (int)$p['photo_count']), $stmt->fetchAll());
    echo json_encode(['projects' => $projects]); exit;
}

// GET ?action=diy_project&id=X — one project and its photos, oldest first,
// for the detail view.
if ($method === 'GET' && $action === 'diy_project') {
    $me   = requireAuth($pdo);
    $p    = diyOwnProject($pdo, intval($_GET['id'] ?? 0), (int)$me['id']);
    $stmt = $pdo->prepare("SELECT id, width, height, created_at FROM diy_photos WHERE project_id = ? ORDER BY id");
    $stmt->execute([$p['id']]);
    $photos = array_map(fn($f) => [
        'id' => (int)$f['id'], 'width' => (int)$f['width'], 'height' => (int)$f['height'], 'created_at' => $f['created_at'],
    ], $stmt->fetchAll());
    echo json_encode(['project' => diyProjectOut($p, count($photos)), 'photos' => $photos]); exit;
}

// POST ?action=diy_add_project  body: { title, category?, status?, start_date?, end_date?, notes? }
// Only the title is required. A project starts in Ideation unless told
// otherwise, and with no start date: it has not started yet.
if ($method === 'POST' && $action === 'diy_add_project') {
    $me   = requireAuth($pdo);
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) $body = [];
    $f = diyFields($body + ['title' => '']);
    $f += ['status' => 'ideation'];
    diyCheckDates($f['start_date'] ?? null, $f['end_date'] ?? null);
    $cols = array_keys($f);
    $pdo->prepare("INSERT INTO diy_projects (user_id, " . implode(', ', $cols) . ") VALUES (?" . str_repeat(', ?', count($cols)) . ")")
        ->execute(array_merge([$me['id']], array_values($f)));
    $p = diyOwnProject($pdo, (int)$pdo->lastInsertId(), (int)$me['id']);
    echo json_encode(['success' => true, 'project' => diyProjectOut($p, 0)]); exit;
}

// POST ?action=diy_edit_project  body: { id, and any of title, category, status, start_date, end_date, notes }
// Partial: only the fields sent change, so the detail view saves one field as
// it is edited and a drag on the board sends just the status. Status moves
// freely in either direction; nothing here enforces an order.
if ($method === 'POST' && $action === 'diy_edit_project') {
    $me   = requireAuth($pdo);
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) $body = [];
    $p = diyOwnProject($pdo, intval($body['id'] ?? 0), (int)$me['id']);
    $f = diyFields($body);
    if (!$f) diyBad('Nothing to change.');
    $merged = array_merge($p, $f);
    diyCheckDates($merged['start_date'], $merged['end_date']);
    $set = implode(', ', array_map(fn($col) => "$col = ?", array_keys($f)));
    $pdo->prepare("UPDATE diy_projects SET $set WHERE id = ?")->execute(array_merge(array_values($f), [$p['id']]));
    $p = diyOwnProject($pdo, (int)$p['id'], (int)$me['id']);
    echo json_encode(['success' => true, 'project' => diyProjectOut($p, diyPhotoCount($pdo, (int)$p['id']))]); exit;
}

// DELETE ?action=diy_delete_project&id=X — the project, its photo rows (by
// cascade) and their image files. Rows go first: a file left behind by a
// failed unlink is harmless, a row pointing at a missing file is not.
if ($method === 'DELETE' && $action === 'diy_delete_project') {
    $me   = requireAuth($pdo);
    $p    = diyOwnProject($pdo, intval($_GET['id'] ?? 0), (int)$me['id']);
    $stmt = $pdo->prepare("SELECT file FROM diy_photos WHERE project_id = ?");
    $stmt->execute([$p['id']]);
    $files = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $pdo->prepare("DELETE FROM diy_projects WHERE id = ?")->execute([$p['id']]);
    foreach ($files as $file) diyUnlinkPhoto((int)$me['id'], $file);
    echo json_encode(['success' => true]); exit;
}

// POST ?action=diy_upload_photo  multipart: project_id, photo, thumb
// The browser has already downscaled the image and re-encoded it as JPEG, which
// also strips its metadata — a phone photo's GPS position would otherwise give
// away where the house is. Both parts are checked to really be JPEGs before
// they are kept, under random names. A project's first photo becomes its cover.
if ($method === 'POST' && $action === 'diy_upload_photo') {
    $me  = requireAuth($pdo);
    $uid = (int)$me['id'];
    // A body over post_max_size arrives as an empty $_POST, which would
    // otherwise surface as a baffling "Project not found".
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413); echo json_encode(['error' => 'That photo is too large.']); exit;
    }
    $p = diyOwnProject($pdo, intval($_POST['project_id'] ?? 0), $uid);
    $dims = null;
    foreach (['photo' => DIY_MAX_PHOTO_BYTES, 'thumb' => DIY_MAX_THUMB_BYTES] as $part => $max) {
        $up = $_FILES[$part] ?? null;
        if (!$up || $up['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name'])) diyBad('Upload failed. Please try again.');
        if ($up['size'] > $max) diyBad('That photo is too large.');
        $info = @getimagesize($up['tmp_name']);
        if (!$info || $info[2] !== IMAGETYPE_JPEG) diyBad('Photos must be JPEG images.');
        if ($part === 'photo') $dims = $info;
    }
    $bytes = (int)$_FILES['photo']['size'] + (int)$_FILES['thumb']['size'];
    $used  = $pdo->prepare("SELECT COALESCE(SUM(bytes), 0) FROM diy_photos WHERE user_id = ?");
    $used->execute([$uid]);
    if ((int)$used->fetchColumn() + $bytes > DIY_USER_QUOTA_BYTES) {
        http_response_code(413); echo json_encode(['error' => 'Photo storage is full (1 GB per account).']); exit;
    }

    $dir = diyPhotoDir($uid);
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $file = bin2hex(random_bytes(16));
    if (!move_uploaded_file($_FILES['photo']['tmp_name'], diyPhotoPath($uid, $file, false))
        || !move_uploaded_file($_FILES['thumb']['tmp_name'], diyPhotoPath($uid, $file, true))) {
        diyUnlinkPhoto($uid, $file);
        http_response_code(500); echo json_encode(['error' => 'Could not save photo.']); exit;
    }
    $pdo->prepare("INSERT INTO diy_photos (project_id, user_id, file, width, height, bytes) VALUES (?, ?, ?, ?, ?, ?)")
        ->execute([$p['id'], $uid, $file, $dims[0], $dims[1], $bytes]);
    $photo_id = (int)$pdo->lastInsertId();
    // A new photo counts as activity, so it also moves the project up the list.
    $pdo->prepare("UPDATE diy_projects SET cover_photo_id = COALESCE(cover_photo_id, ?), updated_at = NOW() WHERE id = ?")
        ->execute([$photo_id, $p['id']]);
    $p = diyOwnProject($pdo, (int)$p['id'], $uid);
    $row = $pdo->prepare("SELECT created_at FROM diy_photos WHERE id = ?");
    $row->execute([$photo_id]);
    echo json_encode([
        'success'        => true,
        'photo'          => ['id' => $photo_id, 'width' => (int)$dims[0], 'height' => (int)$dims[1], 'created_at' => $row->fetchColumn()],
        'cover_photo_id' => (int)$p['cover_photo_id'],
    ]); exit;
}

// GET ?action=diy_photo&id=X&size=thumb|full — the image itself, to its owner
// only. The page fetches it with the token and shows it from a blob, because an
// <img> cannot send the header. A stored photo never changes, so the browser
// may keep it for a year: privately, and keyed to the token that fetched it.
if ($method === 'GET' && $action === 'diy_photo') {
    $me   = requireAuth($pdo);
    $stmt = $pdo->prepare("SELECT file FROM diy_photos WHERE id = ? AND user_id = ?");
    $stmt->execute([intval($_GET['id'] ?? 0), $me['id']]);
    $file = $stmt->fetchColumn();
    $path = $file ? diyPhotoPath((int)$me['id'], $file, ($_GET['size'] ?? '') === 'thumb') : '';
    if (!$path || !is_file($path)) { http_response_code(404); echo json_encode(['error' => 'Photo not found.']); exit; }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=31536000, immutable');
    header('Vary: X-Auth-Token');
    header('X-Content-Type-Options: nosniff');
    readfile($path); exit;
}

// POST ?action=diy_set_cover  body: { project_id, photo_id } — the photo must
// belong to that project.
if ($method === 'POST' && $action === 'diy_set_cover') {
    $me   = requireAuth($pdo);
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) $body = [];
    $p    = diyOwnProject($pdo, intval($body['project_id'] ?? 0), (int)$me['id']);
    $stmt = $pdo->prepare("SELECT id FROM diy_photos WHERE id = ? AND project_id = ?");
    $stmt->execute([intval($body['photo_id'] ?? 0), $p['id']]);
    $photo_id = $stmt->fetchColumn();
    if (!$photo_id) { http_response_code(404); echo json_encode(['error' => 'Photo not found.']); exit; }
    $pdo->prepare("UPDATE diy_projects SET cover_photo_id = ? WHERE id = ?")->execute([$photo_id, $p['id']]);
    echo json_encode(['success' => true, 'cover_photo_id' => (int)$photo_id]); exit;
}

// DELETE ?action=diy_delete_photo&id=X — the photo and its files. If it was the
// cover, the project's oldest remaining photo takes over, or none is left.
if ($method === 'DELETE' && $action === 'diy_delete_photo') {
    $me   = requireAuth($pdo);
    $uid  = (int)$me['id'];
    $stmt = $pdo->prepare("SELECT * FROM diy_photos WHERE id = ? AND user_id = ?");
    $stmt->execute([intval($_GET['id'] ?? 0), $uid]);
    $photo = $stmt->fetch();
    if (!$photo) { http_response_code(404); echo json_encode(['error' => 'Photo not found.']); exit; }
    $pdo->prepare("DELETE FROM diy_photos WHERE id = ?")->execute([$photo['id']]);
    $pdo->prepare("UPDATE diy_projects SET cover_photo_id = (SELECT MIN(id) FROM diy_photos WHERE project_id = ?)
                   WHERE id = ? AND cover_photo_id = ?")
        ->execute([$photo['project_id'], $photo['project_id'], $photo['id']]);
    diyUnlinkPhoto($uid, $photo['file']);
    $cover = $pdo->prepare("SELECT cover_photo_id FROM diy_projects WHERE id = ?");
    $cover->execute([$photo['project_id']]);
    $cover_id = $cover->fetchColumn();
    echo json_encode(['success' => true, 'cover_photo_id' => $cover_id !== null ? (int)$cover_id : null]); exit;
}

// ══════════════════════════════════════════════════════════════
// UPDATE NOTIFICATIONS — SUBSCRIBERS
// ══════════════════════════════════════════════════════════════

// POST ?action=subscribe  body: { contact_type: 'email'|'phone', contact_value, website? }
// "website" is an invisible honeypot field — real users never fill it in.
if ($method === 'POST' && $action === 'subscribe') {
    $body = json_decode(file_get_contents('php://input'), true);

    if (!empty($body['website'])) { echo json_encode(['success' => true]); exit; } // bot — pretend success

    $type = $body['contact_type']  ?? '';
    $raw  = trim($body['contact_value'] ?? '');

    if ($type === 'email') {
        if (!filter_var($raw, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400); echo json_encode(['error' => 'Enter a valid email address.']); exit;
        }
        $value = strtolower($raw);
    } elseif ($type === 'phone') {
        $digits = preg_replace('/[^\d+]/', '', $raw);
        if (!str_starts_with($digits, '+')) {
            $digits = (strlen($digits) === 10) ? '+1' . $digits : '+' . $digits;
        }
        if (!preg_match('/^\+[1-9]\d{7,14}$/', $digits)) {
            http_response_code(400); echo json_encode(['error' => 'Enter a valid phone number.']); exit;
        }
        // US and Canada only. The A2P 10DLC campaign covers US messaging, and a
        // public form that will text any international number is exactly what
        // SMS-pumping bots look for. NANP shape: area code and exchange both
        // start 2-9. +1 also covers Caribbean nations, so Twilio's Messaging
        // Geo Permissions stay the backstop for those.
        if (!preg_match('/^\+1[2-9]\d{2}[2-9]\d{6}$/', $digits)) {
            http_response_code(400); echo json_encode(['error' => 'Texts are available to US and Canadian numbers only.']); exit;
        }
        $value = $digits;
    } else {
        http_response_code(400); echo json_encode(['error' => 'contact_type must be email or phone.']); exit;
    }

    // At most 5 sign-ups an hour from one IP. A per-number cooldown alone does
    // nothing against a bot cycling through fresh numbers. REMOTE_ADDR, not
    // X-Forwarded-For, because the header is whatever the client says it is.
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $pdo->exec("DELETE FROM subscribe_attempts WHERE created_at < NOW() - INTERVAL 1 DAY");
    $st = $pdo->prepare("SELECT COUNT(*) FROM subscribe_attempts WHERE ip = ? AND created_at > NOW() - INTERVAL 1 HOUR");
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= 5) {
        http_response_code(429); echo json_encode(['error' => 'Too many sign-ups from this connection. Try again in an hour.']); exit;
    }

    $token = bin2hex(random_bytes(16));
    try {
        $stmt = $pdo->prepare("INSERT INTO subscribers (contact_type, contact_value, unsub_token) VALUES (?,?,?)");
        $stmt->execute([$type, $value, $token]);
    } catch (PDOException $e) {
        // already subscribed — treat as success, no need to leak that to the client
    }

    // Confirming an opt-in by text is what the A2P campaign registration
    // declares happens, so it has to actually happen. Word for word the same
    // message filed as the campaign's opt-in message — a reviewer may compare.
    //
    // Sent on every opt-in, not just a new number, matching the START keyword:
    // someone re-submitting the form is asking whether they are signed up, and
    // the confirmation is the answer. It also means the response looks the
    // same either way, so it still does not reveal who is on the list.
    //
    // At most once per number per 10 minutes, so the form cannot be used to
    // flood one phone. A skipped send still reports success, for the same
    // reason.
    $texted = false;
    if ($type === 'phone') {
        $st = $pdo->prepare("SELECT 1 FROM subscribe_attempts WHERE contact_value = ? AND texted = 1 AND created_at > NOW() - INTERVAL 10 MINUTE LIMIT 1");
        $st->execute([$value]);
        if (!$st->fetchColumn()) {
            sendSms($value, optInMessage());
            $texted = true;
        }
    }
    $pdo->prepare("INSERT INTO subscribe_attempts (ip, contact_value, texted) VALUES (?,?,?)")
        ->execute([$ip, $value, $texted ? 1 : 0]);

    echo json_encode(['success' => true]); exit;
}

// GET ?action=unsubscribe&token=xxx — clicked from an email/SMS, so it renders HTML, not JSON
if ($method === 'GET' && $action === 'unsubscribe') {
    $token = trim($_GET['token'] ?? '');
    $stmt  = $pdo->prepare("DELETE FROM subscribers WHERE unsub_token = ?");
    $stmt->execute([$token]);
    $msg = $stmt->rowCount()
        ? "You've been unsubscribed from davenn.com updates."
        : "This unsubscribe link is invalid or already used.";
    header('Content-Type: text/html; charset=utf-8');
    echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>Unsubscribed — davenn.com</title>
    <style>body{font-family:sans-serif;max-width:480px;margin:80px auto;text-align:center;color:#111;padding:0 20px;}
    a{color:#111;}</style></head><body><h2>{$msg}</h2><p><a href='/'>Return to davenn.com</a></p></body></html>";
    exit;
}

// GET ?action=sms_diag&to=…  header: X-Admin-Secret
// Why did a text not arrive? Reports whether this server has Twilio configured
// and whether the number is on the subscriber list, which between them explain
// most silent failures. Sends nothing. Admin-gated because it reports on the
// host's configuration.
if ($method === 'GET' && $action === 'sms_diag') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '')) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }
    $to   = cpNormalisePhone((string)($_GET['to'] ?? ''));
    $from = (string)($_ENV['TWILIO_FROM_NUMBER'] ?? '');
    $sub  = null;
    if ($to !== '') {
        $st = $pdo->prepare("SELECT created_at FROM subscribers WHERE contact_type = 'phone' AND contact_value = ?");
        $st->execute([$to]);
        $sub = $st->fetchColumn() ?: null;
    }
    echo json_encode([
        'success' => true,
        'env'     => [
            'account_sid' => !empty($_ENV['TWILIO_ACCOUNT_SID']),
            'auth_token'  => !empty($_ENV['TWILIO_AUTH_TOKEN']),
            'from_number' => $from === '' ? null : substr($from, 0, 5) . '...' . substr($from, -4),
        ],
        'to'          => $to ?: null,
        'subscribed'  => $sub !== null,
        'subscribed_at' => $sub,
        'curl'        => function_exists('curl_init'),
    ]);
    exit;
}

// POST ?action=sms_diag&to=…  header: X-Admin-Secret
// Sends the opt-in confirmation to one number and returns Twilio's verdict
// verbatim — HTTP status, message SID and error code. The only way to see why
// a send failed without reading the host's error log. Costs one message.
if ($method === 'POST' && $action === 'sms_diag') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '')) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }
    $to = cpNormalisePhone((string)($_GET['to'] ?? ''));
    if ($to === '') { http_response_code(400); echo json_encode(['error' => 'Pass ?to=']); exit; }
    echo json_encode(['success' => true, 'to' => $to, 'twilio' => twilioSend($to, optInMessage())]);
    exit;
}

// POST ?action=notify_subscribers  header: X-Admin-Secret  body: { message }
// Called by the GitHub Actions deploy workflow when CHANGELOG.md changes.
if ($method === 'POST' && $action === 'notify_subscribers') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    $given        = $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $given)) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }

    $body    = json_decode(file_get_contents('php://input'), true);
    $message = trim($body['message'] ?? '');
    if (!$message) { http_response_code(400); echo json_encode(['error' => 'Missing message.']); exit; }

    $subs    = $pdo->query("SELECT * FROM subscribers")->fetchAll();
    $emailed = 0; $texted = 0; $failed = [];

    foreach ($subs as $sub) {
        $unsub_url = "https://davenn.com/api.php?action=unsubscribe&token=" . $sub['unsub_token'];
        if ($sub['contact_type'] === 'email') {
            $html = "<div style='font-family:sans-serif;max-width:520px;margin:0 auto;padding:24px;'>
              <h2 style='margin:0 0 16px;'>New on davenn.com</h2>
              <p style='white-space:pre-line;'>" . nl2br(htmlspecialchars($message)) . "</p>
              <p style='margin-top:24px;'>
                <a href='https://davenn.com' style='background:#111;color:#fff;padding:10px 20px;
                   border-radius:6px;text-decoration:none;font-weight:bold;'>Check it out</a>
              </p>
              <p style='margin-top:24px;font-size:12px;color:#999;'><a href='{$unsub_url}' style='color:#999;'>Unsubscribe</a></p>
            </div>";
            sendEmail($sub['contact_value'], '', 'davenn.com — new update', $html, $mail_from, 'davenn.com Updates');
            $emailed++;
        } elseif ($sub['contact_type'] === 'phone') {
            // Plain hyphen, not an em dash: anything outside GSM-7 forces the
            // whole message to UCS-2, which drops a segment from 160
            // characters to 70 and roughly doubles the cost. Keep CHANGELOG
            // entries ASCII for the same reason — they are the body here.
            $ok = sendSms($sub['contact_value'], $message . "\n\ndavenn.com - Reply STOP to unsubscribe.");
            if ($ok) $texted++; else $failed[] = $sub['contact_value'];
        }
    }

    echo json_encode(['success' => true, 'emailed' => $emailed, 'texted' => $texted, 'failed' => $failed]); exit;
}

// POST ?action=delete_subscriber  header: X-Admin-Secret  body: { contact_value }
// Removes one contact from the update list, e.g. to test the sign-up flow from
// a clean slate. Normalizes the value the same way subscribe does, so "555 010 0199"
// finds the row stored as "+15550100199". Admin-gated because it removes
// someone else's consent record and confirms whether a contact is on the list.
if ($method === 'POST' && $action === 'delete_subscriber') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    $given        = $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $given)) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }

    $body = json_decode(file_get_contents('php://input'), true);
    $raw  = trim($body['contact_value'] ?? '');
    if ($raw === '') { http_response_code(400); echo json_encode(['error' => 'Missing contact_value.']); exit; }

    if (str_contains($raw, '@')) {
        $value = strtolower($raw);
    } else {
        $value = preg_replace('/[^\d+]/', '', $raw);
        if (!str_starts_with($value, '+')) {
            $value = (strlen($value) === 10) ? '+1' . $value : '+' . $value;
        }
    }

    $stmt = $pdo->prepare("DELETE FROM subscribers WHERE contact_value = ?");
    $stmt->execute([$value]);
    // Its rate-limit history too, or a re-test inside 10 minutes gets no text.
    $pdo->prepare("DELETE FROM subscribe_attempts WHERE contact_value = ?")->execute([$value]);
    echo json_encode(['success' => true, 'contact_value' => $value, 'deleted' => $stmt->rowCount()]); exit;
}

// GET ?action=resetTestPhone
// Removes the operator's own test phone from the list so sign-up can be tested
// from a clean slate. Takes no input and needs no secret, so it
// can be tapped from a phone browser. Safe to leave open only because it can
// touch exactly one row: the number comes from server configuration, never
// from the request, and the repo is public so it is not written here. With no
// test phone configured it does nothing.
if ($method === 'GET' && $action === 'resetTestPhone') {
    $phone = $_ENV['TEST_PHONE'] ?? '';
    if ($phone === '') {
        http_response_code(404); echo json_encode(['error' => 'No test phone configured.']); exit;
    }
    $stmt = $pdo->prepare("DELETE FROM subscribers WHERE contact_type = 'phone' AND contact_value = ?");
    $stmt->execute([$phone]);
    // Its rate-limit history too, so the cooldown and the per-IP cap do not
    // block the next test.
    $pdo->prepare("DELETE FROM subscribe_attempts WHERE contact_value = ?")->execute([$phone]);
    echo json_encode(['success' => true, 'deleted' => $stmt->rowCount()]); exit;
}

// ══════════════════════════════════════════════════════════════
// GLUCOSE (CGM)
// ══════════════════════════════════════════════════════════════
// Dexcom's Share API only ever serves a rolling 24h window, so nothing older
// than a day exists unless we capture it. The davenn-mcp poller pushes recent
// readings here; everything downstream (dashboards, wall displays, streaks)
// reads from bg_readings rather than touching Dexcom.
//
// reading_at is always stored in UTC.

// Reads are gated by a low-privilege, read-only token so wall displays and
// microcontrollers never hold the admin secret or the Dexcom credentials.
function bgReadAuth(): bool {
    // TEMPORARY, Nov 24 2026: reads are open without the token for Levi's clinic
    // visit, and close again by themselves at midnight Central (1795586400).
    // Writes (notes, refresh) still need it. Revert this commit to remove.
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && time() < 1795586400) return true;
    $token = $_ENV['BG_READ_TOKEN'] ?? '';
    if (!$token) return false;
    $given = $_SERVER['HTTP_X_BG_TOKEN'] ?? ($_GET['token'] ?? '');
    if (!is_string($given) || $given === '') return false;
    return hash_equals($token, $given);
}

function bgRequireRead(): void {
    if (!bgReadAuth()) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }
}

// Local-day grouping for the daily rollup. Computed from a timezone name so it
// follows DST, using today's offset across the whole window — a day either side
// of a DST change can land in the neighbouring bucket, which is fine for a
// dashboard and avoids depending on MySQL's tz tables being loaded.
function bgTzOffsetMinutes(): int {
    $tz = $_ENV['BG_TIMEZONE'] ?? 'America/New_York';
    try {
        $zone = new DateTimeZone($tz);
        return intdiv($zone->getOffset(new DateTime('now', new DateTimeZone('UTC'))), 60);
    } catch (Exception $e) {
        return 0;
    }
}

// Stores readings in the shape the poller sends them, { at, mgdl, trend }, for
// both bg_ingest (the poller pushing) and bgPullFromPoller (this side pulling).
// Throws on a database failure; callers decide how to report it.
function bgStoreReadings(PDO $pdo, array $readings): array {
    $stored = 0; $skipped = 0;
    $stmt = $pdo->prepare(
        "INSERT INTO bg_readings (reading_at, observed_at, mgdl, trend) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE observed_at = VALUES(observed_at), mgdl = VALUES(mgdl), trend = VALUES(trend)"
    );

    foreach ($readings as $r) {
        if (!is_array($r)) { $skipped++; continue; }
        $ts   = is_string($r['at'] ?? null) ? strtotime($r['at']) : false;
        $mgdl = intval($r['mgdl'] ?? 0);
        // Dexcom pins readings to 40 and 400 at the sensor's floor and ceiling;
        // anything outside this window is not a plausible reading.
        if ($ts === false || $mgdl < 20 || $mgdl > 600) { $skipped++; continue; }
        // Share can deliver one reading twice, seconds apart. Snapping to the
        // 5-minute grid the sensor samples on lets the unique key collapse them,
        // and keeps a complete day at exactly 288 rows, which coverage_pct assumes.
        // The unsnapped time is kept too — flooring it made fresh readings look
        // up to 5 minutes old, so a refresh appeared to do nothing.
        $observed = gmdate('Y-m-d H:i:s', $ts);
        $ts = intdiv($ts, 300) * 300;
        $trend = isset($r['trend']) && is_string($r['trend']) ? substr($r['trend'], 0, 20) : null;
        $stmt->execute([gmdate('Y-m-d H:i:s', $ts), $observed, $mgdl, $trend]);
        $stored++;
    }
    return ['stored' => $stored, 'skipped' => $skipped];
}

// The poller pushes readings to bg_ingest, but twice (Dec 8 and Dec 20, 2026)
// this host answered those pushes with a bot-check page instead of running
// api.php, so nothing was saved for most of a day. Calls from here out to the
// poller kept working throughout, so the store also fetches what it is
// missing: GET <poller>/readings?since=<newest stored> returns what the poller
// has read from Dexcom since. The poller answers from memory, so a pull never
// adds a request to Dexcom. Best-effort — any failure leaves the store as it
// was — and at most once a minute unless $force.
function bgPullFromPoller(PDO $pdo, int $timeout, bool $force = false): ?array {
    $poll_url = $_ENV['BG_POLL_URL']  ?? '';
    $secret   = $_ENV['ADMIN_SECRET'] ?? '';
    $base     = strtok($poll_url, '?');
    if (!$secret || !is_string($base) || !preg_match('#^https?://.+/poll/?$#', $base)) return null;
    $url = preg_replace('#/poll/?$#', '/readings', $base);

    $stamp = sys_get_temp_dir() . '/bg_pull_last';
    $last  = is_readable($stamp) ? (int)file_get_contents($stamp) : 0;
    if (!$force && time() - $last < 60) return null;
    @file_put_contents($stamp, (string)time());

    try {
        $latest = $pdo->query('SELECT MAX(reading_at) FROM bg_readings')->fetchColumn();
    } catch (Throwable $e) {
        return null;
    }
    if ($latest) $url .= '?since=' . rawurlencode(gmdate('c', strtotime($latest . ' UTC')));

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['X-Admin-Secret: ' . $secret],
        CURLOPT_CONNECTTIMEOUT => min($timeout, 5),
        CURLOPT_TIMEOUT        => $timeout,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = is_string($body) ? json_decode($body, true) : null;
    if ($code !== 200 || !is_array($data['readings'] ?? null)) {
        return ['pulled' => false, 'status' => $code];
    }
    try {
        return ['pulled' => true] + bgStoreReadings($pdo, $data['readings']);
    } catch (Throwable $e) {
        return ['pulled' => false, 'error' => 'Could not store readings.'];
    }
}

// A reading lands every 5 minutes and the poller pushes it within half a
// minute, so the newest stored row (snapped to the 5-minute grid) is never more
// than about 8 minutes old while pushes work. Past 10, pull; otherwise don't.
function bgPullIfStale(PDO $pdo): void {
    try {
        $age = $pdo->query('SELECT TIMESTAMPDIFF(SECOND, MAX(reading_at), UTC_TIMESTAMP()) FROM bg_readings')->fetchColumn();
    } catch (Throwable $e) {
        return;
    }
    if ($age === null || (int)$age > 600) bgPullFromPoller($pdo, 6);
}

// POST ?action=bg_ingest  header: X-Admin-Secret
// body: { readings: [ { at: ISO8601, mgdl: int, trend: string|null } ] }
// Idempotent — the poller deliberately re-sends an overlapping window, and
// replaying it just refreshes rows already stored.
// A database failure answers 500 with the reason in JSON. Left uncaught, PHP
// can print the error as a page with a 200 status, which the poller reads as
// success while nothing is saved; a real error status makes it report the
// failure instead.
if ($method === 'POST' && $action === 'bg_ingest') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    $given        = $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $given)) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }

    $body     = json_decode(file_get_contents('php://input'), true);
    $readings = $body['readings'] ?? null;
    if (!is_array($readings)) {
        http_response_code(400); echo json_encode(['error' => 'Missing readings array.']); exit;
    }

    try {
        $result = bgStoreReadings($pdo, $readings);

        // The poller sizes its next window from this, so a restart or an outage
        // asks Dexcom for exactly the gap rather than a fixed guess.
        $latest = $pdo->query('SELECT MAX(reading_at) FROM bg_readings')->fetchColumn();
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'error'  => 'Could not store readings: ' . $e->getMessage(),
            'stored' => 0,
        ]); exit;
    }

    echo json_encode([
        'success'       => true,
        'stored'        => $result['stored'],
        'skipped'       => $result['skipped'],
        'latest_stored' => $latest ? gmdate('c', strtotime($latest . ' UTC')) : null,
    ]); exit;
}

// POST ?action=bg_refresh&token=…
// Asks the poller to pull from Dexcom now, so a manual refresh reflects live
// data rather than whatever was last stored. The admin secret stays here on the
// server — the page only ever holds the read-only token, which is why this is a
// proxy rather than the browser calling the poller directly.
if ($method === 'POST' && $action === 'bg_refresh') {
    bgRequireRead();

    $poll_url = $_ENV['BG_POLL_URL']  ?? '';
    $secret   = $_ENV['ADMIN_SECRET'] ?? '';
    if (!$poll_url || !$secret) {
        http_response_code(503);
        echo json_encode(['error' => 'Refresh is not configured.']); exit;
    }

    // Dexcom's Share API is unofficial, and a button is easy to lean on — one
    // open tab per family member would be enough to turn this into a stream.
    // Within the cooldown we report success without calling out: a poll that
    // recent has already fetched everything this one would.
    $cooldown = 45;
    $stamp    = sys_get_temp_dir() . '/bg_refresh_last';
    $last     = is_readable($stamp) ? (int)file_get_contents($stamp) : 0;
    $age      = time() - $last;
    if ($age < $cooldown) {
        echo json_encode([
            'triggered'   => false,
            'reason'      => 'cooling down',
            'retry_after' => $cooldown - $age,
        ]); exit;
    }
    @file_put_contents($stamp, (string)time());

    $ch = curl_init($poll_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => '',
        CURLOPT_HTTPHEADER     => ['X-Admin-Secret: ' . $secret],
        // Generous, because a suspended instance has to wake before it answers.
        CURLOPT_TIMEOUT        => 25,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // The poll above has just read Dexcom, so whatever its push failed to
    // deliver is waiting on the poller now; fetch it rather than lose it.
    $pull = bgPullFromPoller($pdo, 10, true);

    // A timeout is not proof of failure — the poll may well have run on the
    // other end. The caller re-reads regardless, so report what we saw.
    echo json_encode([
        'triggered' => $code >= 200 && $code < 300,
        'status'    => $code,
        'poller'    => $body ? json_decode($body, true) : null,
        'pull'      => $pull,
    ]); exit;
}

// GET ?action=bg_latest&token=…  → the newest stored reading.
// minutes_ago is what a display should use to decide it has gone stale: show
// the age, and never present an old number as though it were current.
// When the newest stored reading is over 10 minutes old, it first pulls what
// the poller holds (bgPullFromPoller), so an open page heals a failed push.
if ($method === 'GET' && $action === 'bg_latest') {
    bgRequireRead();
    bgPullIfStale($pdo);
    $row = $pdo->query("SELECT reading_at, observed_at, mgdl, trend FROM bg_readings ORDER BY reading_at DESC LIMIT 1")->fetch();
    if (!$row) { echo json_encode(['reading' => null]); exit; }
    $ts = strtotime(($row['observed_at'] ?: $row['reading_at']) . ' UTC');
    echo json_encode(['reading' => [
        'at'          => gmdate('c', $ts),
        'mgdl'        => (int)$row['mgdl'],
        'trend'       => $row['trend'],
        'minutes_ago' => (int)floor((time() - $ts) / 60),
    ]]); exit;
}

// GET ?action=bg_embed&token=…[&spark=N][&low=70][&high=180]
//
// Plain text for microcontrollers: no JSON parser, no heap allocation, a fixed
// buffer and sscanf will do. Reads the stored rows only — a display never
// reaches Dexcom, so hanging more of them on the wall costs the API nothing.
//
//   line 1   mgdl,trend,minutes_ago,in_range        e.g. 84,4,2,1
//   line 2   with spark=N: the last N mg/dL values, oldest first
//
// mgdl 0 means nothing is stored yet. Trend follows Dexcom's own ordering, so a
// device can index an arrow glyph straight off it:
//   0 unknown · 1 up-up · 2 up · 3 up-45 · 4 flat · 5 down-45 · 6 down · 7 down-down
if ($method === 'GET' && $action === 'bg_embed') {
    bgRequireRead();
    bgPullIfStale($pdo);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');

    $codes = [
        'DoubleUp'      => 1, 'SingleUp'   => 2, 'FortyFiveUp'   => 3, 'Flat' => 4,
        'FortyFiveDown' => 5, 'SingleDown' => 6, 'DoubleDown'    => 7,
    ];

    $row = $pdo->query(
        "SELECT reading_at, observed_at, mgdl, trend FROM bg_readings ORDER BY reading_at DESC LIMIT 1"
    )->fetch();

    if (!$row) { echo "0,0,-1,0\n"; exit; }

    $low  = intval($_GET['low']  ?? 70);
    $high = intval($_GET['high'] ?? 180);

    // observed_at is the real reading time; reading_at is snapped to the grid and
    // would make a fresh reading look up to 5 minutes stale.
    $ts   = strtotime(($row['observed_at'] ?: $row['reading_at']) . ' UTC');
    $mgdl = (int)$row['mgdl'];
    $mins = (int)floor((time() - $ts) / 60);
    $code = $codes[$row['trend']] ?? 0;
    $in   = ($mgdl >= $low && $mgdl <= $high) ? 1 : 0;

    echo "{$mgdl},{$code},{$mins},{$in}\n";

    // Optional sparkline: the last N readings, oldest first. Capped so the
    // response stays inside a small fixed buffer on the device.
    $spark = intval($_GET['spark'] ?? 0);
    if ($spark > 0) {
        $spark = min($spark, 60);
        $vals = $pdo->query(
            "SELECT mgdl FROM bg_readings ORDER BY reading_at DESC LIMIT {$spark}"
        )->fetchAll(PDO::FETCH_COLUMN);
        echo implode(',', array_map('intval', array_reverse($vals))) . "\n";
    }
    exit;
}

// GET ?action=bg_history&token=…&hours=24&low=70&high=180 → raw readings + summary.
if ($method === 'GET' && $action === 'bg_history') {
    bgRequireRead();
    $hours = intval($_GET['hours'] ?? 24);
    if ($hours < 1 || $hours > 168) {
        http_response_code(400); echo json_encode(['error' => 'hours must be 1-168.']); exit;
    }
    $low  = intval($_GET['low']  ?? 70);
    $high = intval($_GET['high'] ?? 180);

    $since = gmdate('Y-m-d H:i:s', time() - $hours * 3600);
    $stmt  = $pdo->prepare("SELECT reading_at, observed_at, mgdl, trend FROM bg_readings WHERE reading_at >= ? ORDER BY reading_at");
    $stmt->execute([$since]);

    $readings = []; $values = [];
    foreach ($stmt->fetchAll() as $row) {
        $values[]   = (int)$row['mgdl'];
        $readings[] = [
            'at'    => gmdate('c', strtotime(($row['observed_at'] ?: $row['reading_at']) . ' UTC')),
            'mgdl'  => (int)$row['mgdl'],
            'trend' => $row['trend'],
        ];
    }

    $summary = null;
    if ($values) {
        $count   = count($values);
        $lowCnt  = count(array_filter($values, fn($v) => $v < $low));
        $highCnt = count(array_filter($values, fn($v) => $v > $high));
        $summary = [
            'readings'       => $count,
            'avg_mgdl'       => (int)round(array_sum($values) / $count),
            'min_mgdl'       => min($values),
            'max_mgdl'       => max($values),
            'low_count'      => $lowCnt,
            'high_count'     => $highCnt,
            'in_range_pct'   => (int)round((($count - $lowCnt - $highCnt) / $count) * 100),
            'low_threshold'  => $low,
            'high_threshold' => $high,
        ];
    }

    echo json_encode(['hours' => $hours, 'summary' => $summary, 'readings' => $readings]); exit;
}

// GET ?action=bg_daily&token=…&days=30&low=70&high=180 → one row per local day.
// This is the shape the streak calendar and time-in-range bars want; the
// aggregation happens in SQL so a year of history stays a small response.
if ($method === 'GET' && $action === 'bg_daily') {
    bgRequireRead();
    $days = intval($_GET['days'] ?? 30);
    if ($days < 1 || $days > 365) {
        http_response_code(400); echo json_encode(['error' => 'days must be 1-365.']); exit;
    }
    $low    = intval($_GET['low']  ?? 70);
    $high   = intval($_GET['high'] ?? 180);
    $offset = bgTzOffsetMinutes();
    $since  = gmdate('Y-m-d H:i:s', time() - $days * 86400);

    $stmt = $pdo->prepare(
        "SELECT DATE(COALESCE(observed_at, reading_at) + INTERVAL $offset MINUTE) AS day,
                COUNT(*)         AS readings,
                ROUND(AVG(mgdl)) AS avg_mgdl,
                MIN(mgdl)        AS min_mgdl,
                MAX(mgdl)        AS max_mgdl,
                SUM(mgdl < $low) AS low_count,
                SUM(mgdl > $high) AS high_count
         FROM bg_readings
         WHERE reading_at >= ?
         GROUP BY day
         ORDER BY day"
    );
    $stmt->execute([$since]);

    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $count = (int)$row['readings'];
        $lowC  = (int)$row['low_count'];
        $highC = (int)$row['high_count'];
        $out[] = [
            'day'          => $row['day'],
            'readings'     => $count,
            'avg_mgdl'     => (int)$row['avg_mgdl'],
            'min_mgdl'     => (int)$row['min_mgdl'],
            'max_mgdl'     => (int)$row['max_mgdl'],
            'low_count'    => $lowC,
            'high_count'   => $highC,
            'in_range_pct' => (int)round((($count - $lowC - $highC) / $count) * 100),
            // 288 readings is a complete day at one per 5 minutes; well under
            // that means sensor gaps, so the day's stats are only partial.
            'coverage_pct' => (int)round(min($count / 288, 1) * 100),
        ];
    }

    echo json_encode([
        'days'           => $days,
        'timezone'       => $_ENV['BG_TIMEZONE'] ?? 'America/New_York',
        'low_threshold'  => $low,
        'high_threshold' => $high,
        'daily'          => $out,
    ]); exit;
}

// GET ?action=bg_export&token=…&days=90 → every stored reading in the window.
//
// For longer-range analysis than bg_history allows: clinic reports, the
// ambulatory glucose profile (median and percentile bands by time of day), and
// anything else that needs individual readings rather than daily rollups.
// Read-only, same read token as the other glucose reads.
//
// Kept compact on purpose — 90 days is roughly 26,000 rows — so each reading is
// a two-element array [unix_seconds, mgdl], oldest first, and rows are streamed
// rather than collected, keeping PHP's memory flat on shared hosting.
if ($method === 'GET' && $action === 'bg_export') {
    bgRequireRead();
    $days = intval($_GET['days'] ?? 90);
    if ($days < 1 || $days > 180) {
        http_response_code(400); echo json_encode(['error' => 'days must be 1-180.']); exit;
    }
    header('Cache-Control: no-store');

    $since = gmdate('Y-m-d H:i:s', time() - $days * 86400);
    $stmt  = $pdo->prepare("SELECT reading_at, observed_at, mgdl FROM bg_readings WHERE reading_at >= ? ORDER BY reading_at");
    $stmt->execute([$since]);

    echo '{"days":' . $days
       . ',"timezone":' . json_encode($_ENV['BG_TIMEZONE'] ?? 'America/New_York')
       . ',"readings":[';
    $first = true;
    while ($row = $stmt->fetch()) {
        // observed_at is the real reading time; reading_at is snapped to the grid.
        $ts = strtotime(($row['observed_at'] ?: $row['reading_at']) . ' UTC');
        echo ($first ? '' : ',') . '[' . (int)$ts . ',' . (int)$row['mgdl'] . ']';
        $first = false;
    }
    echo ']}'; exit;
}

// POST ?action=bg_pump_ingest  header: X-Admin-Secret
// body: { records: [ { source_id, kind, start_at, end_at?, units?, rate?, carbs?, label?, raw? } ],
//         replace?: { kinds: ['mode','delivery'], from, to },
//         cursors?: { <feed>: { last_updated_at, last_guid } } }
// Insulin pump data from the poller's Glooko sync. Idempotent on source_id, so
// the poller can re-send a window freely. Omnipod 5 mode intervals are redrawn on
// every sync and may come back split or merged differently, so for those the
// poller names a window to replace instead. Everything lands in one transaction
// and cursors are saved with their records, so a failed batch is fetched again
// rather than skipped. An empty call returns the saved cursors, which is how a
// restarted poller finds its place.
if ($method === 'POST' && $action === 'bg_pump_ingest') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    $given        = $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $given)) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }

    $body    = json_decode(file_get_contents('php://input'), true);
    $records = $body['records'] ?? [];
    if (!is_array($body) || !is_array($records)) {
        http_response_code(400); echo json_encode(['error' => 'Body must be JSON with a records array.']); exit;
    }

    $kinds    = ['bolus', 'carbs', 'basal', 'temp_basal', 'suspend', 'event', 'alarm', 'mode', 'delivery', 'day_basal', 'day_bolus'];
    $redrawn  = ['mode', 'delivery'];
    $utc      = function ($v) { $t = is_string($v) ? strtotime($v) : false; return $t === false ? null : gmdate('Y-m-d H:i:s', $t); };
    $num      = function ($v) { return is_numeric($v) ? (float)$v : null; };

    $stored = 0; $skipped = 0; $replaced = 0;
    try {
        $pdo->beginTransaction();

        $replace = $body['replace'] ?? null;
        if (is_array($replace)) {
            $rk   = array_values(array_intersect((array)($replace['kinds'] ?? []), $redrawn));
            $from = $utc($replace['from'] ?? null);
            $to   = $utc($replace['to'] ?? null);
            if ($rk && $from && $to && $from < $to) {
                $in  = implode(',', array_fill(0, count($rk), '?'));
                $del = $pdo->prepare("DELETE FROM bg_pump WHERE kind IN ($in) AND start_at >= ? AND start_at < ?");
                $del->execute(array_merge($rk, [$from, $to]));
                $replaced = $del->rowCount();
            }
        }

        $ins = $pdo->prepare(
            "INSERT INTO bg_pump (source_id, kind, start_at, end_at, units, rate, carbs, label, raw)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE kind = VALUES(kind), start_at = VALUES(start_at), end_at = VALUES(end_at),
                units = VALUES(units), rate = VALUES(rate), carbs = VALUES(carbs), label = VALUES(label),
                raw = COALESCE(VALUES(raw), raw)"
        );
        foreach ($records as $r) {
            $sid   = is_array($r) && is_string($r['source_id'] ?? null) ? $r['source_id'] : '';
            $kind  = is_array($r) ? ($r['kind'] ?? '') : '';
            $start = is_array($r) ? $utc($r['start_at'] ?? null) : null;
            if ($sid === '' || strlen($sid) > 120 || !in_array($kind, $kinds, true) || !$start) { $skipped++; continue; }
            $raw = isset($r['raw']) ? json_encode($r['raw'], JSON_UNESCAPED_SLASHES) : null;
            if ($raw !== null && strlen($raw) > 20000) $raw = null;
            $label = is_scalar($r['label'] ?? null) ? substr((string)$r['label'], 0, 64) : null;
            $ins->execute([
                $sid, $kind, $start, $utc($r['end_at'] ?? null),
                $num($r['units'] ?? null), $num($r['rate'] ?? null), $num($r['carbs'] ?? null),
                $label, $raw,
            ]);
            $stored++;
        }

        $cur = $pdo->prepare(
            "INSERT INTO bg_pump_cursor (feed, last_updated_at, last_guid, updated_at) VALUES (?, ?, ?, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE last_updated_at = VALUES(last_updated_at), last_guid = VALUES(last_guid),
                updated_at = UTC_TIMESTAMP()"
        );
        foreach ((array)($body['cursors'] ?? []) as $feed => $c) {
            if (!is_string($feed) || !preg_match('/^[a-z_]{1,32}$/', $feed) || !is_array($c)) continue;
            $lu = $c['last_updated_at'] ?? null; $lg = $c['last_guid'] ?? null;
            if (!is_string($lu) || !is_string($lg) || strlen($lu) > 40 || strlen($lg) > 64) continue;
            $cur->execute([$feed, $lu, $lg]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        http_response_code(500); echo json_encode(['error' => 'Could not store pump records.']); exit;
    }

    $cursors = [];
    foreach ($pdo->query('SELECT feed, last_updated_at, last_guid FROM bg_pump_cursor') as $c) {
        $cursors[$c['feed']] = ['last_updated_at' => $c['last_updated_at'], 'last_guid' => $c['last_guid']];
    }
    $latest = $pdo->query('SELECT MAX(start_at) FROM bg_pump')->fetchColumn();

    echo json_encode([
        'success'  => true,
        'stored'   => $stored,
        'skipped'  => $skipped,
        'replaced' => $replaced,
        'cursors'  => (object)$cursors,
        'latest'   => $latest ? gmdate('c', strtotime($latest . ' UTC')) : null,
    ]); exit;
}

// The numbers and flags in a stored Glooko record. Numeric strings count, since
// Glooko sends some amounts that way.
function bgPumpDetail(string $raw): array {
    $row = json_decode($raw, true);
    if (!is_array($row)) return [];
    $out = [];
    foreach ($row as $k => $v) {
        if (preg_match('/guid|serial|token|user|patient|device|account|email|phone|(^|_)id$|Id$/i', (string)$k)) continue;
        if (is_bool($v) || is_int($v) || is_float($v)) $out[$k] = $v;
        elseif (is_string($v) && is_numeric($v)) $out[$k] = (float)$v;
    }
    return $out;
}

// GET ?action=bg_pump&token=…&hours=24
// Insulin pump records overlapping a window, oldest first: boluses with insulin
// and carbs, basal segments, pod events, alarms and Omnipod 5 mode intervals.
// Up to 90 days. raw is left out; it exists to re-derive rows, not to display.
// last_synced_at says how fresh the pump data is: Glooko itself trails the pump
// by up to about an hour. day_basal and day_bolus are Glooko's own totals for a
// calendar day, stored at its local midnight; basal includes what an Omnipod 5
// gives automatically, and today's figures are still growing.
// With detail=1, each bolus also carries the numbers and flags Glooko sent with
// it, under Glooko's own names (what the bolus calculator saw and suggested).
// Text is left out, and so is anything that identifies a device or account.
if ($method === 'GET' && $action === 'bg_pump') {
    bgRequireRead();
    $detail = ($_GET['detail'] ?? '') === '1';
    $hours = intval($_GET['hours'] ?? 24);
    if ($hours < 1 || $hours > 2160) {
        http_response_code(400); echo json_encode(['error' => 'hours must be 1-2160.']); exit;
    }
    $since = gmdate('Y-m-d H:i:s', time() - $hours * 3600);
    $stmt  = $pdo->prepare(
        "SELECT kind, start_at, end_at, units, rate, carbs, label" . ($detail ? ", IF(kind = 'bolus', raw, NULL) AS raw" : '') . " FROM bg_pump
         WHERE start_at >= ? OR (end_at IS NOT NULL AND end_at >= ?) ORDER BY start_at"
    );
    $stmt->execute([$since, $since]);
    $iso = function ($v) { return $v ? gmdate('c', strtotime($v . ' UTC')) : null; };
    $out = [];
    foreach ($stmt as $r) {
        $rec = [
            'kind'     => $r['kind'],
            'start_at' => $iso($r['start_at']),
            'end_at'   => $iso($r['end_at']),
            'units'    => $r['units'] === null ? null : (float)$r['units'],
            'rate'     => $r['rate'] === null ? null : (float)$r['rate'],
            'carbs'    => $r['carbs'] === null ? null : (float)$r['carbs'],
            'label'    => $r['label'],
        ];
        if ($detail && is_string($r['raw'])) $rec['detail'] = (object)bgPumpDetail($r['raw']);
        $out[] = $rec;
    }
    $synced = $pdo->query('SELECT MAX(updated_at) FROM bg_pump_cursor')->fetchColumn();
    echo json_encode([
        'hours'          => $hours,
        'records'        => $out,
        'last_synced_at' => $synced ? gmdate('c', strtotime($synced . ' UTC')) : null,
    ]); exit;
}

// ══════════════════════════════════════════════════════════════
// GLUCOSE EVENTS
// ══════════════════════════════════════════════════════════════
// Human annotations: why a stretch of readings looked the way it did.
//
// These are the only endpoints here that accept input from a browser. They use
// the same read token as everything else: one credential to manage, and the
// validation below — a closed tag set, bounded times, capped notes — is what
// actually keeps bad input out.

// A closed set. An open text field would be unqueryable ("what causes his
// highs?" is the whole point), and a whitelist is also the primary input
// validation on a write path.
function bgEventTags(): array {
    return ['carbs', 'missed_dose', 'dose_timing', 'exercise', 'illness', 'stress', 'sensor', 'sleep', 'other'];
}


// Accepts anything strtotime understands, but only within a plausible window —
// a typo or a bad client clock should be rejected, not stored forever.
function bgParseEventTime($value, bool $required = true) {
    if ($value === null || $value === '') {
        if ($required) return false;
        return null;
    }
    if (!is_string($value)) return false;
    $ts = strtotime($value);
    if ($ts === false) return false;
    if ($ts < 1577836800 || $ts > time() + 86400) return false; // 2020-01-01 .. tomorrow
    return $ts;
}

// GET ?action=bg_events&token=…&hours=24 → annotations overlapping the window.
// Read token: anything that may read the readings may read what explains them.
if ($method === 'GET' && $action === 'bg_events') {
    bgRequireRead();

    $hours = intval($_GET['hours'] ?? 24);
    if ($hours < 1 || $hours > 8760) {
        http_response_code(400); echo json_encode(['error' => 'hours must be 1-8760.']); exit;
    }
    $since = gmdate('Y-m-d H:i:s', time() - $hours * 3600);

    // An event is in the window if it starts inside it, or started earlier and
    // runs into it — a long excursion annotated last night still belongs today.
    $stmt = $pdo->prepare(
        "SELECT id, start_at, end_at, tag, note FROM bg_events
         WHERE start_at >= ? OR (end_at IS NOT NULL AND end_at >= ?)
         ORDER BY start_at"
    );
    $stmt->execute([$since, $since]);

    $events = [];
    foreach ($stmt->fetchAll() as $row) {
        $events[] = [
            'id'       => (int)$row['id'],
            'start_at' => gmdate('c', strtotime($row['start_at'] . ' UTC')),
            'end_at'   => $row['end_at'] ? gmdate('c', strtotime($row['end_at'] . ' UTC')) : null,
            'tag'      => $row['tag'],
            'note'     => $row['note'],
        ];
    }

    echo json_encode(['hours' => $hours, 'tags' => bgEventTags(), 'events' => $events]); exit;
}

// POST ?action=bg_event_save&token=…
// body: { id?, start_at, end_at?, tag, note? }
// Creates, or updates when id is given. Returns the stored row.
if ($method === 'POST' && $action === 'bg_event_save') {
    bgRequireRead();

    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) {
        http_response_code(400); echo json_encode(['error' => 'Expected a JSON object.']); exit;
    }

    $tag = is_string($body['tag'] ?? null) ? $body['tag'] : '';
    if (!in_array($tag, bgEventTags(), true)) {
        http_response_code(400);
        echo json_encode(['error' => 'Unknown tag.', 'tags' => bgEventTags()]); exit;
    }

    $start = bgParseEventTime($body['start_at'] ?? null, true);
    if ($start === false) {
        http_response_code(400); echo json_encode(['error' => 'start_at is missing or out of range.']); exit;
    }

    $end = bgParseEventTime($body['end_at'] ?? null, false);
    if ($end === false) {
        http_response_code(400); echo json_encode(['error' => 'end_at is not a valid time.']); exit;
    }
    if ($end !== null && $end < $start) {
        http_response_code(400); echo json_encode(['error' => 'end_at is before start_at.']); exit;
    }
    // A span longer than a day is a mistake, not an annotation.
    if ($end !== null && ($end - $start) > 86400) {
        http_response_code(400); echo json_encode(['error' => 'end_at is more than 24h after start_at.']); exit;
    }

    $note = null;
    if (isset($body['note']) && is_string($body['note'])) {
        // Strip control characters, keeping newlines and tabs; the column is
        // VARCHAR(500) so cut to length rather than letting MySQL truncate.
        $note = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $body['note']);
        $note = mb_substr(trim($note), 0, 500);
        if ($note === '') $note = null;
    }

    $start_sql = gmdate('Y-m-d H:i:s', $start);
    $end_sql   = $end === null ? null : gmdate('Y-m-d H:i:s', $end);
    $id        = intval($body['id'] ?? 0);

    if ($id > 0) {
        $stmt = $pdo->prepare(
            "UPDATE bg_events SET start_at = ?, end_at = ?, tag = ?, note = ? WHERE id = ?"
        );
        $stmt->execute([$start_sql, $end_sql, $tag, $note, $id]);
        if ($stmt->rowCount() === 0) {
            // Either it is gone, or nothing changed — say which.
            $exists = $pdo->prepare("SELECT 1 FROM bg_events WHERE id = ?");
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) {
                http_response_code(404); echo json_encode(['error' => 'No event with that id.']); exit;
            }
        }
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO bg_events (start_at, end_at, tag, note) VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$start_sql, $end_sql, $tag, $note]);
        $id = (int)$pdo->lastInsertId();
    }

    echo json_encode(['success' => true, 'event' => [
        'id'       => $id,
        'start_at' => gmdate('c', $start),
        'end_at'   => $end === null ? null : gmdate('c', $end),
        'tag'      => $tag,
        'note'     => $note,
    ]]); exit;
}

// DELETE ?action=bg_event_delete&id=…&token=…
if ($method === 'DELETE' && $action === 'bg_event_delete') {
    bgRequireRead();

    $id = intval($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400); echo json_encode(['error' => 'Invalid id.']); exit;
    }

    $stmt = $pdo->prepare("DELETE FROM bg_events WHERE id = ?");
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) {
        http_response_code(404); echo json_encode(['error' => 'No event with that id.']); exit;
    }

    echo json_encode(['success' => true, 'deleted' => $id]); exit;
}

// =============================================================
// CONFIDENCE POOL (nflpool.html) — actions prefixed cp_
//
// A week is defined by the first sheet photo uploaded for it: Claude reads the
// matchups AND the printed spreads off the image, they get confirmed by hand,
// and that becomes the week. Every later sheet is matched against those games.
// Scoring deliberately uses the spread stored here, never a live line — the
// sheet is printed once and the real line keeps moving after that.
// =============================================================

$pdo->exec("CREATE TABLE IF NOT EXISTS cp_weeks (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    season            INT          NOT NULL,
    week              INT          NOT NULL,
    push_rule         ENUM('award','void') DEFAULT 'void',
    scores_fetched_at DATETIME     DEFAULT NULL,
    created_at        DATETIME     DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_season_week (season, week)
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS cp_games (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    week_id    INT          NOT NULL,
    sort_order INT          NOT NULL,
    away_team  VARCHAR(8)   NOT NULL,
    home_team  VARCHAR(8)   NOT NULL,
    favorite   ENUM('home','away') NOT NULL,
    spread     DECIMAL(4,1) NOT NULL,
    espn_id    VARCHAR(24)  DEFAULT NULL,
    away_score INT          DEFAULT 0,
    home_score INT          DEFAULT 0,
    state      ENUM('pre','in','post') DEFAULT 'pre',
    detail     VARCHAR(60)  DEFAULT NULL,
    kickoff    DATETIME     DEFAULT NULL,
    UNIQUE KEY uk_week_order (week_id, sort_order),
    FOREIGN KEY (week_id) REFERENCES cp_weeks(id) ON DELETE CASCADE
)");

// Each team's season record ("7-2", "6-2-1") as ESPN last reported it, shown
// beside the team names while picks are made or edited. Keyed by season and
// team rather than stored on cp_games because a record is a fact about the
// team, and a new table self-migrates where new columns would need an ALTER.
$pdo->exec("CREATE TABLE IF NOT EXISTS cp_records (
    season     INT          NOT NULL,
    team       VARCHAR(8)   NOT NULL,
    record     VARCHAR(12)  NOT NULL,
    updated_at DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (season, team)
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS cp_entries (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    week_id     INT          NOT NULL,
    player_name VARCHAR(60)  NOT NULL,
    created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_week_player (week_id, player_name),
    FOREIGN KEY (week_id) REFERENCES cp_weeks(id) ON DELETE CASCADE
)");

// uk_entry_conf is what enforces "each confidence value once per week" at the
// storage layer, so a bad sheet read can never quietly create a 16-and-16 entry.
$pdo->exec("CREATE TABLE IF NOT EXISTS cp_picks (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    entry_id   INT NOT NULL,
    game_id    INT NOT NULL,
    pick       ENUM('home','away') NOT NULL,
    confidence INT NOT NULL,
    UNIQUE KEY uk_entry_game (entry_id, game_id),
    UNIQUE KEY uk_entry_conf (entry_id, confidence),
    FOREIGN KEY (entry_id) REFERENCES cp_entries(id) ON DELETE CASCADE,
    FOREIGN KEY (game_id)  REFERENCES cp_games(id)   ON DELETE CASCADE
)");

// Added after cp_weeks shipped, so it needs the safe-migration treatment the
// other tables in this file use rather than a change to the CREATE above.
try { $pdo->exec("ALTER TABLE cp_weeks ADD COLUMN scores_error VARCHAR(200) DEFAULT NULL"); } catch (PDOException $e) {}

// Sheet photos are no longer kept, so the column that pointed at them goes too.
// Succeeds once on an existing install, then fails harmlessly forever after.
try { $pdo->exec("ALTER TABLE cp_entries DROP COLUMN photo_url"); } catch (PDOException $e) {}

/** City + nickname per team, keyed by the abbreviation ESPN uses. */
function cpTeams(): array {
    static $t = [
        'ARI' => ['Arizona', 'Cardinals'],    'ATL' => ['Atlanta', 'Falcons'],
        'BAL' => ['Baltimore', 'Ravens'],     'BUF' => ['Buffalo', 'Bills'],
        'CAR' => ['Carolina', 'Panthers'],    'CHI' => ['Chicago', 'Bears'],
        'CIN' => ['Cincinnati', 'Bengals'],   'CLE' => ['Cleveland', 'Browns'],
        'DAL' => ['Dallas', 'Cowboys'],       'DEN' => ['Denver', 'Broncos'],
        'DET' => ['Detroit', 'Lions'],        'GB'  => ['Green Bay', 'Packers'],
        'HOU' => ['Houston', 'Texans'],       'IND' => ['Indianapolis', 'Colts'],
        'JAX' => ['Jacksonville', 'Jaguars'], 'KC'  => ['Kansas City', 'Chiefs'],
        'LV'  => ['Las Vegas', 'Raiders'],    'LAC' => ['Los Angeles', 'Chargers'],
        'LAR' => ['Los Angeles', 'Rams'],     'MIA' => ['Miami', 'Dolphins'],
        'MIN' => ['Minnesota', 'Vikings'],    'NE'  => ['New England', 'Patriots'],
        'NO'  => ['New Orleans', 'Saints'],   'NYG' => ['New York', 'Giants'],
        'NYJ' => ['New York', 'Jets'],        'PHI' => ['Philadelphia', 'Eagles'],
        'PIT' => ['Pittsburgh', 'Steelers'],  'SEA' => ['Seattle', 'Seahawks'],
        'SF'  => ['San Francisco', '49ers'],  'TB'  => ['Tampa Bay', 'Buccaneers'],
        'TEN' => ['Tennessee', 'Titans'],     'WSH' => ['Washington', 'Commanders'],
    ];
    return $t;
}

/**
 * Free text from a pick sheet ("K.C.", "Chiefs", "Kansas City") to an ESPN
 * abbreviation, or '' when nothing matches. Nicknames are registered before
 * cities because the two Los Angeles and two New York teams share a city.
 */
function cpTeamAbbr(string $raw): string {
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (cpTeams() as $abbr => $pair) {
            foreach ([$abbr, $pair[1], $pair[0] . $pair[1]] as $alias) {
                $map[preg_replace('/[^a-z0-9]/', '', strtolower($alias))] = $abbr;
            }
        }
        // Cities last so they never overwrite a nickname key, plus the
        // abbreviations and old city names people still write by hand.
        $extra = [
            'arizona' => 'ARI', 'arz' => 'ARI', 'atlanta' => 'ATL', 'baltimore' => 'BAL',
            'buffalo' => 'BUF', 'carolina' => 'CAR', 'chicago' => 'CHI', 'cincinnati' => 'CIN',
            'cincy' => 'CIN', 'cleveland' => 'CLE', 'dallas' => 'DAL', 'denver' => 'DEN',
            'detroit' => 'DET', 'greenbay' => 'GB', 'gnb' => 'GB', 'houston' => 'HOU',
            'indianapolis' => 'IND', 'indy' => 'IND', 'jacksonville' => 'JAX', 'jac' => 'JAX',
            'kansascity' => 'KC', 'kan' => 'KC', 'lasvegas' => 'LV', 'lvr' => 'LV',
            'oakland' => 'LV', 'oak' => 'LV', 'sandiego' => 'LAC', 'sd' => 'LAC', 'sdg' => 'LAC',
            'stlouis' => 'LAR', 'stl' => 'LAR', 'la' => 'LAR', 'miami' => 'MIA',
            'minnesota' => 'MIN', 'newengland' => 'NE', 'nwe' => 'NE', 'neworleans' => 'NO',
            'nor' => 'NO', 'philadelphia' => 'PHI', 'philly' => 'PHI', 'pittsburgh' => 'PIT',
            'seattle' => 'SEA', 'sanfrancisco' => 'SF', 'sfo' => 'SF', 'niners' => 'SF',
            'tampabay' => 'TB', 'tampa' => 'TB', 'tam' => 'TB', 'bucs' => 'TB',
            'tennessee' => 'TEN', 'washington' => 'WSH', 'was' => 'WSH',
        ];
        foreach ($extra as $k => $v) { if (!isset($map[$k])) $map[$k] = $v; }
    }
    $k = preg_replace('/[^a-z0-9]/', '', strtolower($raw));
    if ($k === '') return '';
    if (isset($map[$k])) return $map[$k];
    // Last resort: longest alias contained in the string, so "at Buffalo Bills"
    // still resolves. Longest wins to keep "la" from beating "chargers".
    $best = ''; $len = 0;
    foreach ($map as $alias => $abbr) {
        if (strlen($alias) > $len && strlen($alias) >= 4 && str_contains($k, $alias)) {
            $best = $abbr; $len = strlen($alias);
        }
    }
    return $best;
}

/**
 * Which side covered, given the spread printed on the sheet.
 * Returns 'home' | 'away' | 'push', or null before the game has any score.
 * It runs on in-progress games too — that is what makes the board live.
 */
function cpCover(array $g): ?string {
    if ($g['state'] === 'pre') return null;
    $margin = (int)$g['home_score'] - (int)$g['away_score'];   // positive: home ahead
    $edge   = $g['favorite'] === 'home'
            ? $margin - (float)$g['spread']
            : -$margin - (float)$g['spread'];
    if (abs($edge) < 0.001) return 'push';
    $dog = $g['favorite'] === 'home' ? 'away' : 'home';
    return $edge > 0 ? $g['favorite'] : $dog;
}

/** ESPN's public scoreboard. Returns null on any failure — scores just stay stale. */
/**
 * GET a URL, keeping the reason on failure instead of discarding it.
 *
 * Shared hosting is fussy about outbound requests, so this does not assume one
 * transport works: some hosts ship curl disabled but allow_url_fopen on, or the
 * reverse, and an edge filter in front of a public feed may turn away a request
 * whose user agent is not in the conventional form. CURLOPT_FOLLOWLOCATION is
 * gone because ESPN does not redirect, not because it is known to be a problem.
 *
 * Returns ['body' => ?string, 'error' => ?string].
 */
/** One GET attempt. Always reports the status, and the body even on failure. */
function cpHttpTry(string $url, string $ua): array {
    if (function_exists('curl_init')) {
        $headers = ['Accept: application/json'];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($ua !== '') curl_setopt($ch, CURLOPT_USERAGENT, $ua);
        $res  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        return [
            'body'  => is_string($res) ? $res : null,
            'code'  => $code,
            'error' => ($res !== false && $code === 200) ? null : ('curl: ' . ($err ?: 'HTTP ' . $code)),
            'via'   => 'curl',
        ];
    }

    if (ini_get('allow_url_fopen')) {
        $hdr = "Accept: application/json\r\n" . ($ua !== '' ? "User-Agent: {$ua}\r\n" : '');
        // ignore_errors keeps the body of a 4xx so it can be reported, but the
        // status still has to be read back from $http_response_header —
        // otherwise a block page is indistinguishable from a real response.
        $ctx = stream_context_create(['http' => [
            'timeout' => 15, 'ignore_errors' => true, 'header' => $hdr,
        ]]);
        $res  = @file_get_contents($url, false, $ctx);
        $code = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $code = (int)$m[1];
        }
        return [
            'body'  => $res === false ? null : $res,
            'code'  => $code,
            'error' => ($res !== false && $code === 200) ? null : ('stream: HTTP ' . $code),
            'via'   => 'stream',
        ];
    }

    return ['body' => null, 'code' => 0, 'error' => 'no outbound transport available', 'via' => 'none'];
}

/**
 * GET a URL, keeping the reason on failure instead of discarding it.
 *
 * The polite identifying user agent is tried first. Public sports feeds sit
 * behind edge filters that turn away unfamiliar agents from datacentre IPs, so
 * a plain browser agent is the fallback rather than the default.
 *
 * Returns ['body' => ?string, 'error' => ?string, 'code' => int].
 */
function cpHttpGet(string $url): array {
    foreach (cpUserAgents() as $ua) {
        $r = cpHttpTry($url, $ua);
        if ($r['error'] === null) return $r;
        $last = $r;
    }
    return ['body' => null, 'error' => $last['error'] ?? 'request failed', 'code' => $last['code'] ?? 0];
}

function cpUserAgents(): array {
    return [
        'Mozilla/5.0 (compatible; davenn.com/1.0; +https://davenn.com)',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
    ];
}

/** The scoreboard, from either endpoint ESPN publishes it on. */
function cpEspnSources(int $season, int $week): array {
    return [
        "https://site.api.espn.com/apis/site/v2/sports/football/nfl/scoreboard?dates={$season}&seasontype=2&week={$week}",
        "https://cdn.espn.com/core/nfl/scoreboard?xhr=1&year={$season}&seasontype=2&week={$week}",
    ];
}

/** Both endpoints carry the same event objects, just at different depths. */
function cpEventsFrom(?array $data): ?array {
    $events = $data['events'] ?? ($data['content']['sbData']['events'] ?? null);
    return is_array($events) && $events ? $events : null;
}

/** Returns ['events' => ?array, 'error' => ?string]. */
function cpFetchEspn(int $season, int $week): array {
    $err = null;
    foreach (cpEspnSources($season, $week) as $url) {
        $r = cpHttpGet($url);
        if ($r['body'] === null) { $err = $err ?? $r['error']; continue; }
        $events = cpEventsFrom(json_decode($r['body'], true));
        if ($events) return ['events' => $events, 'error' => null];
        // Say what came back instead, so "unexpected" is actionable.
        $err = $err ?? ('unexpected response: HTTP ' . $r['code'] . ', ' . strlen($r['body']) . ' bytes');
    }
    return ['events' => null, 'error' => $err ?: 'no data from ESPN'];
}

/**
 * A competitor's season record from an ESPN scoreboard entry. ESPN lists
 * several (overall, home, road); the overall one is typed 'total'. Anything
 * not shaped like W-L or W-L-T is dropped rather than shown.
 */
function cpRecordFrom($records): ?string {
    if (!is_array($records) || !$records) return null;
    $pick = $records[0];
    foreach ($records as $r) {
        if (($r['type'] ?? '') === 'total' || strtolower((string)($r['name'] ?? '')) === 'overall') { $pick = $r; break; }
    }
    $sum = trim((string)($pick['summary'] ?? ''));
    return preg_match('/^\d{1,2}-\d{1,2}(-\d{1,2})?$/', $sum) ? $sum : null;
}

/** Record (or clear) why the last score refresh did not land. */
function cpNoteScoreError(PDO $pdo, $week_id, ?string $err): void {
    $pdo->prepare("UPDATE cp_weeks SET scores_error = ? WHERE id = ?")
        ->execute([$err === null ? null : mb_substr($err, 0, 200), $week_id]);
}

/**
 * Pull live scores into cp_games. The fetch timestamp is written *before* the
 * network call, so a burst of family members polling at once produces one ESPN
 * request rather than one per phone.
 */
function cpRefreshScores(PDO $pdo, array $week, bool $force = false): void {
    $last = $week['scores_fetched_at'] ? strtotime($week['scores_fetched_at'] . ' UTC') : 0;
    if (!$force && $last && (time() - $last) < 25) return;

    $pdo->prepare("UPDATE cp_weeks SET scores_fetched_at = UTC_TIMESTAMP() WHERE id = ?")
        ->execute([$week['id']]);

    $fetch = cpFetchEspn((int)$week['season'], (int)$week['week']);
    if ($fetch['events'] === null) { cpNoteScoreError($pdo, $week['id'], $fetch['error']); return; }

    $live = []; $records = [];
    foreach ($fetch['events'] as $ev) {
        $comp = $ev['competitions'][0] ?? null;
        if (!$comp) continue;
        $row = ['id' => (string)($ev['id'] ?? '')];
        foreach ($comp['competitors'] ?? [] as $c) {
            $side = ($c['homeAway'] ?? '') === 'home' ? 'home' : 'away';
            $row[$side]           = cpTeamAbbr((string)($c['team']['abbreviation'] ?? ''));
            $row[$side . 'Score'] = (int)($c['score'] ?? 0);
            $rec = cpRecordFrom($c['records'] ?? null);
            if ($rec !== null && $row[$side] !== '') $records[$row[$side]] = $rec;
        }
        $state = $ev['status']['type']['state'] ?? 'pre';
        $row['state']   = in_array($state, ['pre', 'in', 'post'], true) ? $state : 'pre';
        $row['detail']  = mb_substr((string)($ev['status']['type']['shortDetail'] ?? ''), 0, 60);
        $row['kickoff'] = isset($ev['date']) ? gmdate('Y-m-d H:i:s', strtotime($ev['date'])) : null;
        if (!empty($row['home']) && !empty($row['away'])) {
            $live[$row['away'] . '@' . $row['home']] = $row;
        }
    }
    // Saved before the match-up check below: a record is still right even when
    // the sheet's games fail to line up with ESPN's week.
    if ($records) {
        $vals = []; $args = [];
        foreach ($records as $team => $rec) {
            $vals[] = '(?,?,?)';
            array_push($args, (int)$week['season'], $team, $rec);
        }
        $pdo->prepare("INSERT INTO cp_records (season, team, record) VALUES " . implode(',', $vals)
                    . " ON DUPLICATE KEY UPDATE record = VALUES(record)")->execute($args);
    }

    if (!$live) { cpNoteScoreError($pdo, $week['id'], 'ESPN returned no usable games'); return; }

    $up = $pdo->prepare("UPDATE cp_games SET espn_id=?, away_score=?, home_score=?, state=?, detail=?, kickoff=? WHERE id=?");
    $gs = $pdo->prepare("SELECT * FROM cp_games WHERE week_id = ?");
    $gs->execute([$week['id']]);

    $matched = 0; $missed = [];
    foreach ($gs->fetchAll() as $g) {
        $m = $live[$g['away_team'] . '@' . $g['home_team']] ?? null;
        if (!$m) { $missed[] = $g['away_team'] . '@' . $g['home_team']; continue; }
        $up->execute([$m['id'], $m['awayScore'], $m['homeScore'], $m['state'], $m['detail'], $m['kickoff'], $g['id']]);
        $matched++;
    }

    // A week where nothing lines up is usually the wrong week number on the
    // sheet, which looks exactly like "no games have started" unless it is said.
    cpNoteScoreError($pdo, $week['id'], $matched === 0
        ? 'None of these games are in ESPN\'s week ' . (int)$week['week'] . ' schedule'
        : ($missed ? count($missed) . ' game(s) not found at ESPN: ' . implode(', ', array_slice($missed, 0, 4)) : null));
}

/** Week row plus games, entries and standings — the whole app state in one shape. */
function cpWeekPayload(PDO $pdo, array $week): array {
    $teams = cpTeams();

    $gs = $pdo->prepare("SELECT * FROM cp_games WHERE week_id = ? ORDER BY sort_order");
    $gs->execute([$week['id']]);
    $games = $gs->fetchAll();

    $rs = $pdo->prepare("SELECT team, record FROM cp_records WHERE season = ?");
    $rs->execute([(int)$week['season']]);
    $record_of = $rs->fetchAll(PDO::FETCH_KEY_PAIR);

    $cover = []; $state_of = []; $order_of = []; $out_games = [];
    foreach ($games as $g) {
        $c = cpCover($g);
        $cover[$g['id']]    = $c;
        $state_of[$g['id']] = $g['state'];
        $order_of[$g['id']] = (int)$g['sort_order'];
        $out_games[] = [
            'id'         => (int)$g['id'],
            'sort_order' => (int)$g['sort_order'],
            'away'       => $g['away_team'],
            'home'       => $g['home_team'],
            'away_name'  => $teams[$g['away_team']][1] ?? $g['away_team'],
            'home_name'  => $teams[$g['home_team']][1] ?? $g['home_team'],
            'away_record' => $record_of[$g['away_team']] ?? null,
            'home_record' => $record_of[$g['home_team']] ?? null,
            'favorite'   => $g['favorite'],
            'spread'     => (float)$g['spread'],
            'away_score' => (int)$g['away_score'],
            'home_score' => (int)$g['home_score'],
            'state'      => $g['state'],
            'detail'     => $g['detail'],
            'kickoff'    => $g['kickoff'] ? gmdate('c', strtotime($g['kickoff'] . ' UTC')) : null,
            'cover'      => $c,
        ];
    }

    $es = $pdo->prepare("SELECT * FROM cp_entries WHERE week_id = ? ORDER BY player_name");
    $es->execute([$week['id']]);
    $entries = $es->fetchAll();

    $ps = $pdo->prepare("SELECT p.* FROM cp_picks p JOIN cp_entries e ON e.id = p.entry_id WHERE e.week_id = ?");
    $ps->execute([$week['id']]);
    $by_entry = [];
    foreach ($ps->fetchAll() as $p) $by_entry[$p['entry_id']][] = $p;

    // A push pays nobody by default: the result landed exactly on the printed
    // number, so the pick was neither right nor wrong.
    $award_push = $week['push_rule'] === 'award';
    $standings  = [];

    foreach ($entries as $e) {
        $locked = 0; $live = 0; $pending = 0; $hits = 0; $decided = 0; $rows = [];
        foreach ($by_entry[$e['id']] ?? [] as $p) {
            $gid   = (int)$p['game_id'];
            $conf  = (int)$p['confidence'];
            $c     = $cover[$gid] ?? null;
            $final = ($state_of[$gid] ?? 'pre') === 'post';
            $won   = $c === null ? null : ($c === 'push' ? $award_push : $c === $p['pick']);
            $pts   = $won ? $conf : 0;
            // A push that pays nobody stays out of the win/loss record too,
            // rather than being counted against the player as a miss.
            $void  = $c === 'push' && !$award_push;

            if ($final) {
                $locked += $pts; $live += $pts;
                if (!$void) { $decided++; if ($won) $hits++; }
            } else {
                // Undecided. It counts towards the live score only while it is
                // currently covering, but its full value goes in the winnable
                // pile either way — which is why the ceiling has to be built on
                // the locked score, never on the live one. Adding $pending to
                // $live would count a covering game's points twice.
                $live    += $pts;
                $pending += $conf;
            }
            $rows[] = [
                'game_id'    => $gid,
                'pick'       => $p['pick'],
                'confidence' => $conf,
                'result'     => $c === null ? 'pending' : ($c === 'push' ? 'push' : ($won ? 'win' : 'loss')),
                'final'      => $final,
            ];
        }
        // Sheet order, not confidence order: someone checking their entry is
        // reading down the paper in their hand, row by row.
        usort($rows, fn($a, $b) => ($order_of[$a['game_id']] ?? 0) <=> ($order_of[$b['game_id']] ?? 0));
        $standings[] = [
            'id'          => (int)$e['id'],
            'player_name' => $e['player_name'],
            'points'      => $locked,             // games that are final
            'live_points' => $live,               // final + currently covering
            'max_points'  => $locked + $pending,  // if every undecided pick lands
            'correct'     => $hits,
            'decided'     => $decided,
            'picks'       => $rows,
        ];
    }
    usort($standings, fn($a, $b) => [$b['live_points'], $b['max_points'], $a['player_name']]
                                <=> [$a['live_points'], $a['max_points'], $b['player_name']]);

    return [
        'week' => [
            'id'           => (int)$week['id'],
            'season'       => (int)$week['season'],
            'week'         => (int)$week['week'],
            'push_rule'    => $week['push_rule'],
            'locked'       => count($entries) > 0,
            // Surfaced so a scoreboard that has quietly stopped updating says so
            // instead of looking like a slate that has not kicked off yet.
            'scores_error' => $week['scores_error'] ?? null,
            'scores_at'    => $week['scores_fetched_at']
                              ? gmdate('c', strtotime($week['scores_fetched_at'] . ' UTC')) : null,
        ],
        'games'     => $out_games,
        'standings' => $standings,
    ];
}

// ── Reading a sheet ──────────────────────────────────────────────────────
// Split out of the cp_scan action so the texting path reads a sheet through
// exactly the same code the web uploader does. One reader, one prompt, one set
// of quirks to reason about.

/**
 * Downscale to the 1568px long edge the model actually uses. A phone photo is
 * far larger, and the extra pixels are resized away server-side anyway.
 * Returns [bytes, mediaType].
 */
function cpPrepareImage(string $bytes, string $media_type): array {
    if (!function_exists('imagecreatefromstring')) return [$bytes, $media_type];
    $img = @imagecreatefromstring($bytes);
    if ($img === false) return [$bytes, $media_type];

    $w = imagesx($img); $h = imagesy($img);
    if (max($w, $h) > 1568) {
        $scale  = 1568 / max($w, $h);
        $scaled = imagescale($img, (int)round($w * $scale), (int)round($h * $scale));
        if ($scaled !== false) {
            ob_start(); imagejpeg($scaled, null, 90); $bytes = ob_get_clean();
            $media_type = 'image/jpeg';
            imagedestroy($scaled);
        }
    }
    imagedestroy($img);
    return [$bytes, $media_type];
}

/** Ask Claude to read the sheet. Returns the decoded object, or null. */
function cpReadSheet(string $bytes, string $media_type, string $api_key): ?array {
    $prompt = 'This is a photo of a filled-in NFL confidence pool pick sheet.

Each row is one game with a point spread. The player marks the team they pick — circled, ticked, boxed, highlighted or otherwise marked — and writes a confidence number for that row. Confidence numbers run from 1 up to the number of games, and each number is used exactly once.

For every game row, report:
- away_team and home_team as written on the sheet. The away team is normally listed first, or is the one with "@" or "at" before the home team.
- favorite: "home" or "away" — which team the spread favours. The favourite is the team the negative number sits beside, so "Bills -3.5" means Buffalo is the favourite.
- spread: the size of the spread as a positive number, so 3.5 for "-3.5". Use 0 for a pick-em.
- pick: "home" or "away" for the team this player marked, or "" if the row is not marked.
- confidence: the number written for that row, or 0 if you cannot read one.

Also report player_name: the name written on the sheet, as your best reading even when the handwriting is unclear. It is shown to a person to check and correct, so a best guess is more useful than a blank. If you are unsure of it, say so in note. Use "" only if no name is written at all.

For the picks, read carefully and do not guess. A wrong confidence number is worse than a 0, so use 0 whenever a digit is ambiguous and say so in note. List the games in the order they appear on the sheet. Set readable to false only if this is not a pick sheet or is too unclear to read at all.';

    $schema = [
        'type'       => 'object',
        'properties' => [
            'readable'    => ['type' => 'boolean'],
            'player_name' => ['type' => 'string'],
            'note'        => ['type' => 'string', 'description' => 'Anything unclear, or "" if the read was clean.'],
            'games'       => [
                'type'  => 'array',
                'items' => [
                    'type'       => 'object',
                    'properties' => [
                        'away_team'  => ['type' => 'string'],
                        'home_team'  => ['type' => 'string'],
                        'favorite'   => ['type' => 'string', 'enum' => ['home', 'away']],
                        'spread'     => ['type' => 'number'],
                        'pick'       => ['type' => 'string', 'enum' => ['home', 'away', '']],
                        'confidence' => ['type' => 'integer'],
                    ],
                    'required'             => ['away_team', 'home_team', 'favorite', 'spread', 'pick', 'confidence'],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required'             => ['readable', 'player_name', 'note', 'games'],
        'additionalProperties' => false,
    ];

    $payload = json_encode([
        'model'         => 'claude-opus-5',
        'max_tokens'    => 8000,
        'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $schema]],
        'messages'      => [[
            'role'    => 'user',
            'content' => [
                ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $media_type, 'data' => base64_encode($bytes)]],
                ['type' => 'text',  'text'   => $prompt],
            ],
        ]],
    ]);

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'x-api-key: ' . $api_key,
            'anthropic-version: 2023-06-01',
            'content-type: application/json',
        ],
        CURLOPT_TIMEOUT => 180,
    ]);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!$response || $http_code !== 200) return null;

    $data = json_decode($response, true);
    anLogAi((string)($data['model'] ?? 'claude-opus-5'), (array)($data['usage'] ?? []));
    $text = '';
    foreach ($data['content'] ?? [] as $blk) {
        if (($blk['type'] ?? '') === 'text') { $text = trim($blk['text']); break; }
    }
    $result = json_decode($text, true);
    return is_array($result) ? $result : null;
}

/**
 * Turn what the model read into rows, matched against the week when one
 * exists. Returns ['rows' => [...], 'warnings' => [...]].
 */
function cpMatchRows(PDO $pdo, array $result, ?array $week_row): array {
    $existing = [];
    if ($week_row) {
        $gs = $pdo->prepare("SELECT * FROM cp_games WHERE week_id = ? ORDER BY sort_order");
        $gs->execute([$week_row['id']]);
        foreach ($gs->fetchAll() as $g) $existing[$g['away_team'] . '@' . $g['home_team']] = $g;
    }

    $teams = cpTeams();
    $rows = []; $warnings = []; $seen_conf = [];
    foreach ($result['games'] as $i => $g) {
        $away = cpTeamAbbr((string)($g['away_team'] ?? ''));
        $home = cpTeamAbbr((string)($g['home_team'] ?? ''));
        if (!$away || !$home) {
            $warnings[] = 'Row ' . ($i + 1) . ': could not recognise "'
                        . trim(($g['away_team'] ?? '') . ' vs ' . ($g['home_team'] ?? '')) . '".';
        }
        $conf = (int)($g['confidence'] ?? 0);
        if ($conf > 0) {
            if (isset($seen_conf[$conf])) $warnings[] = 'Confidence ' . $conf . ' was read on more than one row.';
            $seen_conf[$conf] = true;
        }
        $match = ($away && $home) ? ($existing[$away . '@' . $home] ?? null) : null;
        if ($existing && $away && $home && !$match) {
            $warnings[] = ($teams[$away][1] ?? $away) . ' at ' . ($teams[$home][1] ?? $home) . ' is not a game in this week.';
        }
        $rows[] = [
            'game_id'    => $match ? (int)$match['id'] : null,
            'away'       => $away,
            'home'       => $home,
            'away_name'  => $teams[$away][1] ?? (string)($g['away_team'] ?? ''),
            'home_name'  => $teams[$home][1] ?? (string)($g['home_team'] ?? ''),
            // An established week's own spread always beats a fresh read of it.
            'favorite'   => $match ? $match['favorite']      : (($g['favorite'] ?? 'home') === 'away' ? 'away' : 'home'),
            'spread'     => $match ? (float)$match['spread'] : round(abs((float)($g['spread'] ?? 0)) * 2) / 2,
            'pick'       => in_array($g['pick'] ?? '', ['home', 'away'], true) ? $g['pick'] : '',
            'confidence' => $conf,
        ];
    }
    $n = count($rows);
    foreach ($rows as $r) {
        if ($r['confidence'] > $n) { $warnings[] = 'A confidence above ' . $n . ' was read — check the numbers.'; break; }
    }
    return ['rows' => $rows, 'warnings' => array_values(array_unique($warnings))];
}

// POST ?action=cp_scan  (multipart: photo, optional season + week)
// Reads a filled-in sheet. Saves no picks — the app shows the result for
// correction first, because a misread confidence number costs more than a
// misread team name and both happen.
if ($method === 'POST' && $action === 'cp_scan') {
    $api_key = $_ENV['ANTHROPIC_API_KEY'] ?? '';
    if (!$api_key) { http_response_code(500); echo json_encode(['error' => 'Sheet reading is not configured on the server.']); exit; }

    if (empty($_FILES['photo']['tmp_name'])) {
        http_response_code(400); echo json_encode(['error' => 'No image provided.']); exit;
    }
    $ext      = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
    $mime_map = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    if (!isset($mime_map[$ext])) { http_response_code(400); echo json_encode(['error' => 'Use a JPG, PNG or WebP photo.']); exit; }
    if ($_FILES['photo']['size'] > 10 * 1024 * 1024) { http_response_code(400); echo json_encode(['error' => 'Photo must be under 10 MB.']); exit; }

    // The sheet photo is deliberately never written to disk. It is read from
    // PHP's upload temp file, which is discarded when this request ends.
    [$bytes, $media_type] = cpPrepareImage(file_get_contents($_FILES['photo']['tmp_name']), $mime_map[$ext]);

    $result = cpReadSheet($bytes, $media_type, $api_key);
    if ($result === null) {
        http_response_code(502); echo json_encode(['error' => 'Could not read the sheet.']); exit;
    }
    if (empty($result['readable']) || !is_array($result['games'] ?? null) || !count($result['games'])) {
        echo json_encode([
            'success'  => true,
            'readable' => false,
            'note'     => (string)($result['note'] ?? '') ?: 'No games could be read from that photo.',
        ]); exit;
    }

    $season   = intval($_POST['season'] ?? $_GET['season'] ?? 0);
    $week_n   = intval($_POST['week']   ?? $_GET['week']   ?? 0);
    $week_row = null;
    if ($season && $week_n) {
        $st = $pdo->prepare("SELECT * FROM cp_weeks WHERE season = ? AND week = ?");
        $st->execute([$season, $week_n]);
        $week_row = $st->fetch() ?: null;
    }

    $matched = cpMatchRows($pdo, $result, $week_row);

    echo json_encode([
        'success'     => true,
        'readable'    => true,
        'player_name' => trim((string)($result['player_name'] ?? '')),
        'note'        => (string)($result['note'] ?? ''),
        'week_exists' => (bool)$week_row,
        'rows'        => $matched['rows'],
        'warnings'    => $matched['warnings'],
    ]);
    exit;
}

// POST ?action=cp_save_week  {season, week, push_rule, games:[{away,home,favorite,spread}]}
// Creates the week, or updates the spreads on one that already has entries.
if ($method === 'POST' && $action === 'cp_save_week') {
    $body   = json_decode(file_get_contents('php://input'), true);
    $season = intval($body['season'] ?? 0);
    $week_n = intval($body['week']   ?? 0);
    $games  = is_array($body['games'] ?? null) ? $body['games'] : [];
    $push   = ($body['push_rule'] ?? 'void') === 'award' ? 'award' : 'void';

    if ($season < 2000 || $week_n < 1 || $week_n > 22) {
        http_response_code(400); echo json_encode(['error' => 'Season and week are out of range.']); exit;
    }
    if (count($games) < 1 || count($games) > 20) {
        http_response_code(400); echo json_encode(['error' => 'A week needs between 1 and 20 games.']); exit;
    }

    $clean = []; $seen = [];
    foreach ($games as $i => $g) {
        $away = cpTeamAbbr((string)($g['away'] ?? ''));
        $home = cpTeamAbbr((string)($g['home'] ?? ''));
        if (!$away || !$home || $away === $home) {
            http_response_code(400); echo json_encode(['error' => 'Game ' . ($i + 1) . ' needs two different teams.']); exit;
        }
        foreach ([$away, $home] as $t) {
            if (isset($seen[$t])) {
                http_response_code(400);
                echo json_encode(['error' => (cpTeams()[$t][1] ?? $t) . ' appears in more than one game.']); exit;
            }
            $seen[$t] = true;
        }
        $clean[] = [
            'away'     => $away,
            'home'     => $home,
            'favorite' => ($g['favorite'] ?? 'home') === 'away' ? 'away' : 'home',
            'spread'   => max(0, min(60, round(abs((float)($g['spread'] ?? 0)) * 2) / 2)),
        ];
    }

    $st = $pdo->prepare("SELECT * FROM cp_weeks WHERE season = ? AND week = ?");
    $st->execute([$season, $week_n]);
    $week = $st->fetch();

    $pdo->beginTransaction();
    try {
        if (!$week) {
            $pdo->prepare("INSERT INTO cp_weeks (season, week, push_rule) VALUES (?,?,?)")
                ->execute([$season, $week_n, $push]);
            $week_id = (int)$pdo->lastInsertId();
        } else {
            $week_id = (int)$week['id'];
            $pdo->prepare("UPDATE cp_weeks SET push_rule = ? WHERE id = ?")->execute([$push, $week_id]);

            $cnt = $pdo->prepare("SELECT COUNT(*) FROM cp_entries WHERE week_id = ?");
            $cnt->execute([$week_id]);
            if ((int)$cnt->fetchColumn() > 0) {
                // Picks point at game rows, so replacing the list would orphan
                // them. Once anyone has entered, only the lines stay editable.
                $gs = $pdo->prepare("SELECT * FROM cp_games WHERE week_id = ? ORDER BY sort_order");
                $gs->execute([$week_id]);
                $current = $gs->fetchAll();
                if (count($current) !== count($clean)) {
                    $pdo->rollBack(); http_response_code(409);
                    echo json_encode(['error' => 'Picks are already in for this week, so games cannot be added or removed.']); exit;
                }
                $up = $pdo->prepare("UPDATE cp_games SET favorite = ?, spread = ? WHERE id = ?");
                foreach ($current as $i => $g) {
                    if ($g['away_team'] !== $clean[$i]['away'] || $g['home_team'] !== $clean[$i]['home']) {
                        $pdo->rollBack(); http_response_code(409);
                        echo json_encode(['error' => 'Picks are already in, so the matchups cannot change — only the spreads.']); exit;
                    }
                    $up->execute([$clean[$i]['favorite'], $clean[$i]['spread'], $g['id']]);
                }
                $pdo->commit();
                echo json_encode(['success' => true, 'week_id' => $week_id, 'updated' => 'spreads']); exit;
            }
            $pdo->prepare("DELETE FROM cp_games WHERE week_id = ?")->execute([$week_id]);
        }

        $ins = $pdo->prepare("INSERT INTO cp_games (week_id, sort_order, away_team, home_team, favorite, spread) VALUES (?,?,?,?,?,?)");
        foreach ($clean as $i => $g) {
            $ins->execute([$week_id, $i, $g['away'], $g['home'], $g['favorite'], $g['spread']]);
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        http_response_code(500); echo json_encode(['error' => 'Could not save the week.']); exit;
    }

    echo json_encode(['success' => true, 'week_id' => $week_id]);
    exit;
}

// POST ?action=cp_save_entry  {season, week, player_name, picks:[{game_id,pick,confidence}], entry_id?}
// Without entry_id it upserts on (week, name), so a re-uploaded sheet replaces
// that player's picks. With entry_id it is an edit of that one saved sheet
// (the long-press Edit in the standings): the entry keeps its id and takes the
// new name and picks together, so fixing a misspelt name cannot leave the old
// sheet behind. Renaming onto another player's sheet is refused rather than
// silently replacing theirs.
if ($method === 'POST' && $action === 'cp_save_entry') {
    $body   = json_decode(file_get_contents('php://input'), true);
    $season = intval($body['season'] ?? 0);
    $week_n = intval($body['week']   ?? 0);
    $name   = trim((string)($body['player_name'] ?? ''));
    $picks  = is_array($body['picks'] ?? null) ? $body['picks'] : [];
    $edit_id = intval($body['entry_id'] ?? 0);

    if ($name === '' || mb_strlen($name) > 60) {
        http_response_code(400); echo json_encode(['error' => 'Enter a name for this sheet.']); exit;
    }

    $st = $pdo->prepare("SELECT * FROM cp_weeks WHERE season = ? AND week = ?");
    $st->execute([$season, $week_n]);
    $week = $st->fetch();
    if (!$week) { http_response_code(404); echo json_encode(['error' => 'That week has not been set up yet.']); exit; }

    $gs = $pdo->prepare("SELECT id FROM cp_games WHERE week_id = ?");
    $gs->execute([$week['id']]);
    $valid = array_map('intval', $gs->fetchAll(PDO::FETCH_COLUMN));
    $n     = count($valid);

    $clean = []; $used_conf = []; $used_game = [];
    foreach ($picks as $p) {
        $gid  = intval($p['game_id'] ?? 0);
        $conf = intval($p['confidence'] ?? 0);
        $side = ($p['pick'] ?? '') === 'away' ? 'away' : (($p['pick'] ?? '') === 'home' ? 'home' : '');
        if ($conf === 0 || $side === '') continue;              // a deliberately blank row
        if (!in_array($gid, $valid, true)) {
            http_response_code(400); echo json_encode(['error' => 'A pick refers to a game that is not in this week.']); exit;
        }
        if ($conf < 1 || $conf > $n) {
            http_response_code(400); echo json_encode(['error' => 'Confidence values must be between 1 and ' . $n . '.']); exit;
        }
        if (isset($used_game[$gid])) {
            http_response_code(400); echo json_encode(['error' => 'One game has two picks on it.']); exit;
        }
        if (isset($used_conf[$conf])) {
            http_response_code(400); echo json_encode(['error' => 'Confidence ' . $conf . ' is used twice — each value can only be used once.']); exit;
        }
        $used_game[$gid] = true; $used_conf[$conf] = true;
        $clean[] = ['game_id' => $gid, 'pick' => $side, 'confidence' => $conf];
    }
    if (!$clean) { http_response_code(400); echo json_encode(['error' => 'No picks to save.']); exit; }

    if ($edit_id) {
        $own = $pdo->prepare("SELECT id FROM cp_entries WHERE id = ? AND week_id = ?");
        $own->execute([$edit_id, $week['id']]);
        if (!$own->fetchColumn()) {
            http_response_code(404); echo json_encode(['error' => 'That sheet no longer exists. Refresh and try again.']); exit;
        }
        $clash = $pdo->prepare("SELECT player_name FROM cp_entries WHERE week_id = ? AND player_name = ? AND id <> ?");
        $clash->execute([$week['id'], $name, $edit_id]);
        $other = $clash->fetchColumn();
        if ($other !== false) {
            http_response_code(409); echo json_encode(['error' => $other . ' already has a sheet this week. Pick a different name.']); exit;
        }
    }

    $pdo->beginTransaction();
    try {
        if ($edit_id) {
            $entry_id = $edit_id;
            $pdo->prepare("UPDATE cp_entries SET player_name = ? WHERE id = ?")->execute([$name, $entry_id]);
            $pdo->prepare("DELETE FROM cp_picks WHERE entry_id = ?")->execute([$entry_id]);
        } else {
            $find = $pdo->prepare("SELECT id FROM cp_entries WHERE week_id = ? AND player_name = ?");
            $find->execute([$week['id'], $name]);
            $entry_id = $find->fetchColumn();
            if ($entry_id) {
                // Re-uploading a sheet replaces that player's picks rather than
                // stacking a second entry beside the first.
                $entry_id = (int)$entry_id;
                $pdo->prepare("DELETE FROM cp_picks WHERE entry_id = ?")->execute([$entry_id]);
            } else {
                $pdo->prepare("INSERT INTO cp_entries (week_id, player_name) VALUES (?,?)")
                    ->execute([$week['id'], $name]);
                $entry_id = (int)$pdo->lastInsertId();
            }
        }
        $ins = $pdo->prepare("INSERT INTO cp_picks (entry_id, game_id, pick, confidence) VALUES (?,?,?,?)");
        foreach ($clean as $p) $ins->execute([$entry_id, $p['game_id'], $p['pick'], $p['confidence']]);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        http_response_code(500); echo json_encode(['error' => 'Could not save these picks.']); exit;
    }

    echo json_encode(['success' => true, 'entry_id' => $entry_id, 'saved' => count($clean)]);
    exit;
}

// GET ?action=cp_week&season=&week=
if ($method === 'GET' && $action === 'cp_week') {
    $season = intval($_GET['season'] ?? 0);
    $week_n = intval($_GET['week']   ?? 0);
    $st = $pdo->prepare("SELECT * FROM cp_weeks WHERE season = ? AND week = ?");
    $st->execute([$season, $week_n]);
    $week = $st->fetch();
    if (!$week) { echo json_encode(['success' => true, 'exists' => false]); exit; }

    cpRefreshScores($pdo, $week, !empty($_GET['force']));
    $st->execute([$season, $week_n]);
    $week = $st->fetch();

    echo json_encode(['success' => true, 'exists' => true] + cpWeekPayload($pdo, $week));
    exit;
}

// =============================================================
// TEXTING A SHEET IN — actions prefixed cp_sms / cp_pending / cp_roster
//
// The number a sheet arrives from is the identity. That is strictly better
// than the name someone types into the web form: no typos splitting one player
// into two, and nobody entering picks under somebody else's name.
//
// Nothing a text produces is ever filed straight into the standings. The read
// is staged and a link comes back, because a misread confidence number is
// silent and corrupts everyone's score, not just the sender's.
// =============================================================

$pdo->exec("CREATE TABLE IF NOT EXISTS cp_players (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    phone       VARCHAR(20)  NOT NULL UNIQUE,
    player_name VARCHAR(60)  NOT NULL,
    opted_out   TINYINT(1)   DEFAULT 0,
    created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// A sheet read from a text, waiting for its sender to confirm it. The token is
// the only thing that opens it, so it is long, random, and short-lived.
$pdo->exec("CREATE TABLE IF NOT EXISTS cp_pending (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    token       VARCHAR(40)  NOT NULL UNIQUE,
    week_id     INT          NOT NULL,
    player_name VARCHAR(60)  NOT NULL,
    phone       VARCHAR(20)  DEFAULT NULL,
    rows_json   LONGTEXT     NOT NULL,
    note        VARCHAR(255) DEFAULT NULL,
    claimed_at  DATETIME     DEFAULT NULL,
    created_at  DATETIME     DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_week (week_id),
    FOREIGN KEY (week_id) REFERENCES cp_weeks(id) ON DELETE CASCADE
)");

/**
 * Twilio signs every webhook: HMAC-SHA1 over the exact URL it called plus each
 * POST field in key order, keyed by the account auth token.
 *
 * Without this the webhook is an open endpoint that files data into the pool
 * and spends Anthropic credits for anyone who finds the URL.
 */
function cpTwilioSignatureValid(string $auth_token, string $url, array $post, string $signature): bool {
    if ($auth_token === '' || $signature === '') return false;
    ksort($post);
    $data = $url;
    foreach ($post as $k => $v) {
        if (is_array($v)) continue;               // Twilio never sends these
        $data .= $k . $v;
    }
    $expected = base64_encode(hash_hmac('sha1', $data, $auth_token, true));
    return hash_equals($expected, $signature);
}

/**
 * The URL Twilio signed. Proxies routinely rewrite the scheme, and a mismatch
 * here fails every signature, so an explicit value wins when one is configured.
 */
function cpWebhookUrl(): string {
    if (!empty($_ENV['TWILIO_WEBHOOK_URL'])) {
        $base = $_ENV['TWILIO_WEBHOOK_URL'];
        $qs   = $_SERVER['QUERY_STRING'] ?? '';
        return $qs !== '' && !str_contains($base, '?') ? $base . '?' . $qs : $base;
    }
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'davenn.com';
    return $scheme . '://' . $host . ($_SERVER['REQUEST_URI'] ?? '');
}

/** A TwiML reply. Twilio speaks XML back on the webhook response. */
function cpTwiml(string $message): void {
    header('Content-Type: text/xml; charset=UTF-8');
    echo '<?xml version="1.0" encoding="UTF-8"?><Response><Message>'
       . htmlspecialchars($message, ENT_XML1 | ENT_QUOTES, 'UTF-8')
       . '</Message></Response>';
    exit;
}

/** No reply at all — the correct answer to a message we should stay quiet on. */
function cpTwimlSilent(): void {
    header('Content-Type: text/xml; charset=UTF-8');
    echo '<?xml version="1.0" encoding="UTF-8"?><Response></Response>';
    exit;
}

/**
 * A TwiML reply sent now, with the script carrying on after Twilio has it.
 *
 * Twilio abandons a messaging webhook after 15 seconds (error 11200 / 11203)
 * and the limit cannot be raised. Reading a sheet takes longer than that, so
 * the webhook answers straight away and the result goes out afterwards as a
 * fresh message through the REST API.
 *
 * fastcgi_finish_request() closes the connection cleanly under PHP-FPM; the
 * Content-Length / Connection: close fallback covers other handlers, and
 * Content-Encoding: none stops mod_deflate holding the body back to compress it.
 */
function cpTwimlAndContinue(string $message): void {
    ignore_user_abort(true);
    @set_time_limit(300);
    $xml = '<?xml version="1.0" encoding="UTF-8"?><Response><Message>'
         . htmlspecialchars($message, ENT_XML1 | ENT_QUOTES, 'UTF-8')
         . '</Message></Response>';
    header('Content-Type: text/xml; charset=UTF-8');
    header('Content-Length: ' . strlen($xml));
    header('Content-Encoding: none');
    header('Connection: close');
    echo $xml;
    if (function_exists('fastcgi_finish_request'))   { fastcgi_finish_request();   return; }
    if (function_exists('litespeed_finish_request')) { litespeed_finish_request(); return; }
    while (ob_get_level() > 0) ob_end_flush();
    flush();
}

/**
 * An absolute URL back into this site.
 *
 * Deliberately not built on APP_URL: that points at Toolshare's own page
 * because it is the call-to-action button in Toolshare's borrow emails, so
 * treating it as a base produced /toolbox.html/nflpool.html. The request host
 * is always right here and needs no configuration on the server.
 *
 * Scheme is fixed to https — the only consumer is a link inside a text
 * message, and the site is served over TLS.
 */
function cpSiteUrl(string $path): string {
    $host = $_SERVER['HTTP_HOST'] ?? 'davenn.com';
    return 'https://' . $host . '/' . ltrim($path, '/');
}

/** Best-effort E.164 tidy-up so the same phone is one row, not several. */
function cpNormalisePhone(string $raw): string {
    $digits = preg_replace('/[^0-9]/', '', $raw);
    if ($digits === '') return '';
    if (strlen($digits) === 10) return '+1' . $digits;                 // bare US
    if (strlen($digits) === 11 && $digits[0] === '1') return '+' . $digits;
    return '+' . $digits;
}

/** Fetch Twilio-hosted media. The URL needs the account credentials. */
function cpFetchTwilioMedia(string $url, string $sid, string $token): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERPWD        => $sid . ':' . $token,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['body' => ($body !== false && $code === 200) ? $body : null, 'code' => $code];
}

// POST ?action=cp_sms — Twilio inbound webhook.
if ($method === 'POST' && $action === 'cp_sms') {
    $sid   = $_ENV['TWILIO_ACCOUNT_SID'] ?? '';
    $token = $_ENV['TWILIO_AUTH_TOKEN']  ?? '';

    if (!cpTwilioSignatureValid($token, cpWebhookUrl(), $_POST, $_SERVER['HTTP_X_TWILIO_SIGNATURE'] ?? '')) {
        http_response_code(403);
        header('Content-Type: text/plain');
        echo 'Invalid signature';
        exit;
    }

    $from  = cpNormalisePhone((string)($_POST['From'] ?? ''));
    $body  = trim((string)($_POST['Body'] ?? ''));
    $count = intval($_POST['NumMedia'] ?? 0);
    if ($from === '') cpTwimlSilent();

    $find = $pdo->prepare("SELECT * FROM cp_players WHERE phone = ?");
    $find->execute([$from]);
    $player = $find->fetch() ?: null;

    // ── Keywords ─────────────────────────────────────────────────────────
    // Carriers act on STOP before it reaches us, but our own record has to
    // agree or we would keep the number linked after someone opted out.
    $word = strtoupper(preg_replace('/[^A-Za-z]/', '', $body));
    // The full set Twilio acts on, so the words filed with the campaign and
    // the words we honour are the same list. OPTOUT and REVOKE were missing.
    if (in_array($word, ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'OPTOUT', 'REVOKE'], true)) {
        if ($player) $pdo->prepare("UPDATE cp_players SET opted_out = 1 WHERE id = ?")->execute([$player['id']]);
        cpTwimlSilent();   // the carrier sends its own confirmation
    }
    if (in_array($word, ['START', 'UNSTOP', 'YES'], true)) {
        // One number carries two programs, so START means different things
        // depending on who sends it. A pool player resuming after STOP gets the
        // pool back and nothing more — enrolling them in update alerts they
        // never asked for would be exactly the unsolicited messaging the
        // campaign forbids.
        if ($player) {
            $pdo->prepare("UPDATE cp_players SET opted_out = 0 WHERE id = ?")->execute([$player['id']]);
            // Doubles as the pool campaign's filed opt-in confirmation, so it has
            // to name the program, the rates, and both keyword routes.
            cpTwiml('davenn.com Confidence Pool: you are set up again. Text a photo of your pick sheet any time and I will reply with a link to check it. Message and data rates may apply. Reply HELP for help, STOP to opt out.');
        }

        // Anyone else texting START is opting in to update notifications — the
        // keyword route filed on the A2P campaign alongside the web form. Same
        // row the form creates, same confirmation it sends. A repeat START is
        // answered again rather than ignored: the person is asking whether they
        // are signed up, and the confirmation is the answer.
        try {
            $pdo->prepare("INSERT INTO subscribers (contact_type, contact_value, unsub_token) VALUES ('phone', ?, ?)")
                ->execute([$from, bin2hex(random_bytes(16))]);
        } catch (PDOException $e) {
            // already subscribed
        }
        cpTwiml(optInMessage());
    }
    if ($word === 'HELP' || $word === 'INFO') {
        // This webhook is only on the pool's number — update notifications go
        // out from a different one — so HELP answers for the pool alone.
        // Word for word the help message filed with the pool's own A2P
        // campaign; a reviewer may text the number and compare.
        cpTwiml('davenn.com Confidence Pool: text a photo of your filled-in pick sheet and I will read it and send back a link to check it. Message and data rates may apply. Reply STOP to opt out. Help: support@davenn.com');
    }
    if ($player && $player['opted_out']) cpTwimlSilent();

    // ── Registering a number ─────────────────────────────────────────────
    if (!$player) {
        // A plain bit of text from an unknown number is taken as their name.
        if ($count === 0 && $body !== '' && mb_strlen($body) <= 60) {
            $name = trim(preg_replace('/\s+/', ' ', $body));
            try {
                $pdo->prepare("INSERT INTO cp_players (phone, player_name) VALUES (?,?)")->execute([$from, $name]);
            } catch (PDOException $e) {
                cpTwiml('That name is already taken in the pool. Reply with a different one.');
            }
            cpTwiml('davenn.com Confidence Pool: thanks ' . $name . ', this number is now linked to your picks. Text a photo of your sheet whenever you are ready. Reply STOP to opt out.');
        }
        cpTwiml('I do not recognise this number yet. Reply with your name first, then text a photo of your sheet.');
    }

    if ($count === 0) {
        cpTwiml('Send a photo of your filled-in pick sheet and I will read it. Reply HELP for more.');
    }

    // ── A sheet ──────────────────────────────────────────────────────────
    $api_key = $_ENV['ANTHROPIC_API_KEY'] ?? '';
    if (!$api_key) cpTwiml('Sheet reading is offline right now - try the website instead: ' . cpSiteUrl('nflpool.html'));

    $media_url  = (string)($_POST['MediaUrl0'] ?? '');
    $media_type = (string)($_POST['MediaContentType0'] ?? '');
    if (!in_array($media_type, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        cpTwiml('That attachment is not a photo I can read (' . ($media_type ?: 'unknown type') . '). Send a JPG or PNG.');
    }

    // Stage it against the newest week that has been set up. A text carries no
    // week number, and guessing from the calendar would file a late sheet into
    // the wrong week. Checked before the read so a sheet with nowhere to go
    // costs nothing.
    $week_row = $pdo->query("SELECT * FROM cp_weeks ORDER BY season DESC, week DESC LIMIT 1")->fetch();
    if (!$week_row) cpTwiml('No week is set up yet. The first sheet has to be entered on the website: ' . cpSiteUrl('nflpool.html'));

    // Everything from here outlasts Twilio's 15-second webhook limit, so the
    // sender hears back now and every later answer is a new outbound text.
    cpTwimlAndContinue('davenn.com Confidence Pool: got your sheet, reading it now. I will text you back in about a minute.');
    $later = function (string $msg) use ($from): void { sendSms($from, $msg); exit; };

    $fetched = cpFetchTwilioMedia($media_url, $sid, $token);
    if ($fetched['body'] === null) $later('davenn.com Confidence Pool: I could not download that photo. Try sending it again.');

    [$bytes, $mt] = cpPrepareImage($fetched['body'], $media_type);
    $result = cpReadSheet($bytes, $mt, $api_key);
    if ($result === null || empty($result['readable']) || !is_array($result['games'] ?? null) || !count($result['games'])) {
        $later('davenn.com Confidence Pool: I could not read that sheet. Try again with the whole page in frame, flat, in even light. Reply HELP for help.');
    }

    $matched = cpMatchRows($pdo, $result, $week_row);
    $picked  = 0;
    foreach ($matched['rows'] as $r) if ($r['pick'] !== '' && $r['confidence'] > 0) $picked++;

    // The name written on the sheet wins over the one linked to the phone: one
    // person often texts in sheets for several players. It is only the default
    // in the review form, so a misread name is corrected there before saving.
    $sheet_name = mb_substr(trim(preg_replace('/\s+/', ' ', (string)($result['player_name'] ?? ''))), 0, 60);

    $token_str = bin2hex(random_bytes(16));
    $pdo->prepare("INSERT INTO cp_pending (token, week_id, player_name, phone, rows_json, note) VALUES (?,?,?,?,?,?)")
        ->execute([
            $token_str, $week_row['id'], $sheet_name !== '' ? $sheet_name : $player['player_name'], $from,
            json_encode($matched['rows']),
            mb_substr(trim((string)($result['note'] ?? '')), 0, 255) ?: null,
        ]);

    $link  = cpSiteUrl('nflpool.html?review=' . $token_str);
    // Leads with the brand because the A2P campaign filing requires every
    // sample message to identify who is texting, and this is one of them.
    // ASCII only — see the note on the broadcast suffix above.
    $reply = 'davenn.com Confidence Pool: read ' . $picked . ' of ' . count($matched['rows'])
           . ' picks for Week ' . (int)$week_row['week'] . '.';
    if ($matched['warnings']) $reply .= ' ' . count($matched['warnings']) . ' thing(s) to check.';
    $reply .= ' Nothing is saved yet - open this to confirm: ' . $link;
    $later($reply);
}

// GET ?action=cp_pending&token=… — collect a staged sheet for review.
if ($method === 'GET' && $action === 'cp_pending') {
    $t = (string)($_GET['token'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $t)) {
        http_response_code(400); echo json_encode(['error' => 'Bad link.']); exit;
    }
    $st = $pdo->prepare("SELECT p.*, w.season, w.week FROM cp_pending p JOIN cp_weeks w ON w.id = p.week_id WHERE p.token = ?");
    $st->execute([$t]);
    $row = $st->fetch();
    if (!$row) { http_response_code(404); echo json_encode(['error' => 'That link has expired or was already used.']); exit; }

    echo json_encode([
        'success'     => true,
        'season'      => (int)$row['season'],
        'week'        => (int)$row['week'],
        'player_name' => $row['player_name'],
        'note'        => $row['note'],
        'rows'        => json_decode($row['rows_json'], true) ?: [],
    ]);
    exit;
}

// DELETE ?action=cp_pending&token=… — drop a staged sheet once it is saved.
if ($method === 'DELETE' && $action === 'cp_pending') {
    $t = (string)($_GET['token'] ?? '');
    if (preg_match('/^[a-f0-9]{32}$/', $t)) {
        $pdo->prepare("DELETE FROM cp_pending WHERE token = ?")->execute([$t]);
    }
    echo json_encode(['success' => true]);
    exit;
}

// GET ?action=cp_roster  header: X-Admin-Secret — who is linked to what number.
// Admin-guarded because this is the one table that maps a person to a phone
// number, which is the most sensitive thing the pool holds.
if ($method === 'GET' && $action === 'cp_roster') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '')) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }
    $rows = $pdo->query("SELECT id, phone, player_name, opted_out, created_at FROM cp_players ORDER BY player_name")->fetchAll();
    echo json_encode(['success' => true, 'players' => array_map(fn($r) => [
        'id'          => (int)$r['id'],
        'phone'       => $r['phone'],
        'player_name' => $r['player_name'],
        'opted_out'   => (bool)$r['opted_out'],
        'created_at'  => $r['created_at'],
    ], $rows)]);
    exit;
}

// DELETE ?action=cp_roster&id=…  header: X-Admin-Secret — unlink a number.
if ($method === 'DELETE' && $action === 'cp_roster') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '')) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }
    $stmt = $pdo->prepare("DELETE FROM cp_players WHERE id = ?");
    $stmt->execute([intval($_GET['id'] ?? 0)]);
    echo json_encode(['success' => true, 'deleted' => $stmt->rowCount()]);
    exit;
}

// POST ?action=cp_purge_photos  header: X-Admin-Secret
// One-shot cleanup for sheet photos written before the app stopped keeping
// them. Nothing creates these files any more, so this should report 0 on every
// run after the first.
if ($method === 'POST' && $action === 'cp_purge_photos') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    $given        = $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $given)) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }

    $dir     = rtrim($upload_dir, '/') . '/';
    $deleted = 0; $failed = [];
    // Only ever touches the sheet_ prefix this app used — Toolshare's photos
    // live in the same directory and are not ours to remove.
    foreach (glob($dir . 'sheet_*') ?: [] as $file) {
        if (is_file($file) && @unlink($file)) $deleted++;
        else $failed[] = basename($file);
    }

    echo json_encode([
        'success'   => true,
        'deleted'   => $deleted,
        'failed'    => $failed,
        'directory' => $dir,
    ]);
    exit;
}

// GET ?action=cp_diag&season=&week=  header: X-Admin-Secret — why are scores
// not updating? Probes the outbound path from the web host itself, which is
// the one thing that cannot be checked from a laptop.
//
// Admin-guarded despite holding no credentials or user data: the reply names
// the PHP and curl versions, open_basedir and the server's own address, and
// that combination is worth more to someone scanning for a way in than it is
// to anyone else. Nothing in the site calls this — it is run by hand.
if ($method === 'GET' && $action === 'cp_diag') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '')) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }
    $season = intval($_GET['season'] ?? 0);
    $week_n = intval($_GET['week']   ?? 0);
    // Every endpoint/agent pairing, each reporting what actually came back.
    // Whatever is turning the request away is visible in the body, so a slice
    // of it is included rather than being reduced to a byte count.
    $attempts = [];
    $names    = ['site.api', 'cdn.core'];
    foreach (cpEspnSources($season, $week_n) as $i => $url) {
        foreach (cpUserAgents() as $j => $ua) {
            $started = microtime(true);
            $r       = cpHttpTry($url, $ua);
            $body    = (string)($r['body'] ?? '');
            $events  = cpEventsFrom(json_decode($body, true));
            $attempts[] = [
                'source'     => $names[$i] ?? $i,
                'agent'      => $j === 0 ? 'identifying' : 'browser',
                'via'        => $r['via'],
                'code'       => $r['code'],
                'elapsed_ms' => (int)round((microtime(true) - $started) * 1000),
                'bytes'      => strlen($body),
                'events'     => $events ? count($events) : null,
                'error'      => $r['error'],
                'snippet'    => $events ? null : mb_substr(preg_replace('/\s+/', ' ', $body), 0, 320),
            ];
        }
    }
    echo json_encode([
        'success'         => true,
        'php'             => PHP_VERSION,
        'curl'            => function_exists('curl_init'),
        'curl_version'    => function_exists('curl_version') ? (curl_version()['version'] ?? null) : null,
        'allow_url_fopen' => (bool)ini_get('allow_url_fopen'),
        'open_basedir'    => ini_get('open_basedir') ?: null,
        'server_ip'       => $_SERVER['SERVER_ADDR'] ?? null,
        'attempts'        => $attempts,
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// GET ?action=cp_weeks — every week that has been set up, newest first.
if ($method === 'GET' && $action === 'cp_weeks') {
    $rows = $pdo->query("SELECT w.season, w.week,
                                (SELECT COUNT(*) FROM cp_games   g WHERE g.week_id = w.id) AS games,
                                (SELECT COUNT(*) FROM cp_entries e WHERE e.week_id = w.id) AS entries
                         FROM cp_weeks w ORDER BY w.season DESC, w.week DESC")->fetchAll();
    echo json_encode(['success' => true, 'weeks' => array_map(fn($r) => [
        'season'  => (int)$r['season'],
        'week'    => (int)$r['week'],
        'games'   => (int)$r['games'],
        'entries' => (int)$r['entries'],
    ], $rows)]);
    exit;
}

// DELETE ?action=cp_entry&id=X
if ($method === 'DELETE' && $action === 'cp_entry') {
    $stmt = $pdo->prepare("DELETE FROM cp_entries WHERE id = ?");
    $stmt->execute([intval($_GET['id'] ?? 0)]);
    if ($stmt->rowCount() === 0) { http_response_code(404); echo json_encode(['error' => 'No such entry.']); exit; }
    echo json_encode(['success' => true]);
    exit;
}

// DELETE ?action=cp_week&season=&week=
if ($method === 'DELETE' && $action === 'cp_week') {
    $stmt = $pdo->prepare("DELETE FROM cp_weeks WHERE season = ? AND week = ?");
    $stmt->execute([intval($_GET['season'] ?? 0), intval($_GET['week'] ?? 0)]);
    if ($stmt->rowCount() === 0) { http_response_code(404); echo json_encode(['error' => 'No such week.']); exit; }
    echo json_encode(['success' => true]);
    exit;
}

// =============================================================
// WILDCATSXC (wildcatsxc.html) — actions prefixed xc_
//
// Cross country meet results, read off a results sheet (photo or PDF) by
// Claude, checked by hand, then filed per meet. The point is the athlete over
// a season, so each runner is an xc_athletes row that every later meet joins
// back to — matched on name + school, normalised, never fuzzily. A near miss
// ("Jon" against "John") is offered to the coach as a suggestion rather than
// merged, because two real teammates can be one letter apart.
//
// One shared team record behind a PIN (xcRequirePin), not accounts: every
// coach who has the number sees and edits the same meets. Results name minors,
// so none of it is public, and the PIN lives in the server .env, never in this
// public repo.
// =============================================================

/** Lowercase, punctuation folded to single spaces. "O'Brien, Jr." → "o brien jr" */
function xcNorm(string $s): string {
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
    return trim($s);
}

/** A school with the suffixes sheets add or drop removed, so "Madison West HS" is "Madison West". */
function xcSchoolNorm(string $s): string {
    return trim(preg_replace('/\s+(high school|high|hs|h s|sr high|senior high)$/', '', xcNorm($s)));
}

function xcKey(string $name, string $school): string {
    return xcNorm($name) . '|' . xcSchoolNorm($school);
}

/**
 * "17:23.4", "17:23.45", "17:23" or "1:02:03.5" → milliseconds, or null.
 * Bounded to a minute either side of anything a cross country race produces,
 * which also catches a place number that landed in the time column.
 */
function xcParseTime(string $t): ?int {
    if (!preg_match('/^(?:(\d{1,2}):)?(\d{1,2}):(\d{2})(?:\.(\d{1,3}))?$/', trim($t), $m)) return null;
    $h = (int)($m[1] ?? 0); $min = (int)$m[2]; $sec = (int)$m[3];
    if ($sec > 59 || ($m[1] !== '' && $min > 59)) return null;
    $ms = (($h * 60 + $min) * 60 + $sec) * 1000 + (int)str_pad($m[4] ?? '', 3, '0');
    return ($ms >= 60000 && $ms <= 7200000) ? $ms : null;
}

/** Milliseconds back to the form sheets print: tenths or hundredths only when they were there. */
function xcFormatTime(int $ms): string {
    $s = intdiv($ms, 1000); $frac = $ms % 1000;
    $out = intdiv($s, 60) . ':' . str_pad((string)($s % 60), 2, '0', STR_PAD_LEFT);
    if ($frac === 0) return $out;
    return $out . '.' . ($frac % 100 === 0 ? (string)intdiv($frac, 100) : str_pad((string)intdiv($frac, 10), 2, '0', STR_PAD_LEFT));
}

/**
 * A time over a race shorter than 5K, as its 5K equivalent, by Riegel's
 * formula T2 = T1 × (D2 / D1)^1.06 — the usual endurance prediction, which
 * charges for the extra distance rather than scaling linearly. Short races
 * are stored converted so every result sits on the one 5K trend line.
 * Rounded to tenths: an estimate should not look like a hand-timed hundredth.
 */
function xcTo5k(int $ms, int $distance_m): int {
    return (int)(round($ms * pow(5000 / $distance_m, 1.06) / 100) * 100);
}

/** Drop athletes no result points at any more, after a meet is rewritten or deleted. */
function xcPruneAthletes(PDO $pdo): void {
    $pdo->exec("DELETE a FROM xc_athletes a LEFT JOIN xc_results r ON r.athlete_id = a.id WHERE r.id IS NULL");
}

/**
 * Line freshly read or pasted rows up against the stored athletes. A school
 * that normalises to a stored one takes the stored spelling; an exact name +
 * school match is marked existing and takes the stored name; a new name close
 * to a stored teammate's carries that name as `similar`, for the coach to
 * accept or ignore. Unusable times are blanked so the row shows as needing one.
 * Returns ['rows' => [...], 'warnings' => [...]].
 */
function xcMatchRows(PDO $pdo, array $rows): array {
    $by_key = []; $by_school = []; $school_spelling = [];
    foreach ($pdo->query("SELECT name, school, match_key FROM xc_athletes")->fetchAll() as $a) {
        $by_key[$a['match_key']] = $a;
        $sn = xcSchoolNorm($a['school']);
        $by_school[$sn][] = $a;
        $school_spelling[$sn] = $a['school'];
    }
    $keys_in_batch = [];
    foreach ($rows as $r) $keys_in_batch[xcKey($r['name'], $r['school'])] = true;

    $warnings = []; $no_time = 0;
    foreach ($rows as &$r) {
        $sn = xcSchoolNorm($r['school']);
        if (isset($school_spelling[$sn])) $r['school'] = $school_spelling[$sn];
        $key = xcKey($r['name'], $r['school']);
        $r['status']  = 'new';
        $r['similar'] = null;
        if (isset($by_key[$key])) {
            $r['status'] = 'existing';
            $r['name']   = $by_key[$key]['name'];
        } else {
            // Suggest, never merge: a near miss is offered only when the
            // existing athlete is not also in this batch under their own name.
            $n = xcNorm($r['name']);
            foreach ($by_school[$sn] ?? [] as $a) {
                if (isset($keys_in_batch[$a['match_key']])) continue;
                $an = xcNorm($a['name']);
                if (strlen($n) >= 5 && $n[0] === ($an[0] ?? '') && levenshtein($n, $an) <= 2) { $r['similar'] = $a['name']; break; }
            }
        }
        if ($r['time'] !== '' && xcParseTime($r['time']) === null) {
            $warnings[] = $r['name'] . ': could not make sense of the time "' . $r['time'] . '".';
            $r['time'] = '';
        }
        if ($r['time'] === '') $no_time++;
    }
    unset($r);
    if ($no_time) $warnings[] = $no_time . ' runner(s) need a time entered.';
    return ['rows' => $rows, 'warnings' => $warnings];
}

/**
 * Gate for every WildcatsXC endpoint: the X-XC-PIN header must match XC_PIN
 * from .env. Unset, the app stays locked rather than open.
 *
 * Ten wrong guesses from one address in an hour locks that address out for
 * the rest of the hour, checked before the PIN is compared, so a locked-out
 * client learns nothing from further tries. At that rate, walking all 10,000
 * PINs from one address takes about six weeks.
 */
function xcRequirePin(PDO $pdo): void {
    $pin = $_ENV['XC_PIN'] ?? '';
    if ($pin === '') { http_response_code(503); echo json_encode(['error' => 'WildcatsXC is not set up on the server yet.']); exit; }

    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $pdo->exec("DELETE FROM xc_pin_attempts WHERE created_at < NOW() - INTERVAL 1 DAY");
    $st = $pdo->prepare("SELECT COUNT(*) FROM xc_pin_attempts WHERE ip = ? AND created_at > NOW() - INTERVAL 1 HOUR");
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= 10) {
        http_response_code(429); echo json_encode(['error' => 'Too many wrong PINs. Try again in an hour.']); exit;
    }
    if (!hash_equals($pin, (string)($_SERVER['HTTP_X_XC_PIN'] ?? ''))) {
        $pdo->prepare("INSERT INTO xc_pin_attempts (ip) VALUES (?)")->execute([$ip]);
        http_response_code(401); echo json_encode(['error' => 'Wrong PIN.']); exit;
    }
}

/**
 * Ask Claude to read a results PDF. $docs is a list of [bytes, 'application/pdf'].
 * Returns ['result' => array] or ['error' => string].
 *
 * Streamed, unlike the pick-sheet reader: a big invitational is hundreds of
 * rows, which is minutes of output, and a non-streamed request that long sits
 * silent on the wire where any proxy along the way can drop it.
 *
 * $page > 0 reads only that page of a single PDF. A whole meet in one request
 * ran past what the host allows a PHP request (a 318-runner PDF died at 97s),
 * so the app reads a PDF a page per request; every reply carries page_count
 * so the app learns how many pages to ask for after the first. The PDF is
 * marked for prompt caching, so the pages after the first re-read it from the
 * cache rather than paying for it again.
 */
function xcReadResults(array $docs, string $schools, string $api_key, int $page = 0): array {
    $prompt = 'These are the results of a high school cross country meet, as a PDF from the meet or its timing company. There may be several pages and several races.

Report:
- meet_name, as printed.
- meet_date as YYYY-MM-DD, or "" if no date is printed. If the date has no year, it is ' . date('Y') . '.
- location: the course or host, or "" if not printed.
- races: one entry per race (for example "Varsity Girls" or "JV Boys"), each with its name as printed, distance_m (5000 for 5K, 3219 for 2 miles, 0 if not shown), and its individual finishers in finishing order.

For each finisher:
- place: the overall place in that race, or 0 if not printed.
- name: in First Last order. If the sheet prints "Last, First", reorder it.
- grade: 9 to 12, converting FR/SO/JR/SR to 9/10/11/12, or 0 if not printed.
- school: the full school name. When the sheet abbreviates schools and has a key or team score table naming them, use the full name from it; otherwise write it as printed.
- time: exactly as printed, for example "17:23.4".

Only individual results: skip team score tables. Leave out runners with no finishing time (DNF, DNS, DQ) and say in note how many were left out.

These times are used to track each runner across a season, so a misread digit does real harm. If a time is not clearly legible, give "" for it rather than a guess and say so in note. Set readable to false only if this is not a cross country results sheet or is too unclear to read at all.';

    if ($schools !== '') {
        $prompt .= "\n\nOnly include runners from these schools: " . $schools . '. Sheets often abbreviate school names, so include a runner when the abbreviation plainly means one of these schools. Leave everyone else out, but keep their place numbers as printed.';
    }
    $prompt .= "\n\nAlso report page_count: how many pages this PDF has.";
    if ($page > 0) {
        $prompt .= "\n\nRead ONLY page " . $page . ' of this PDF; the other pages are read separately. Take the meet name, date and location from wherever they appear in the document. If a race on this page continues from an earlier page without repeating its heading, use that race\'s name and distance from the earlier page. If this page has no individual results (a cover page or only team scores), return an empty races list with readable true.';
    }

    $schema = [
        'type'       => 'object',
        'properties' => [
            'readable'   => ['type' => 'boolean'],
            'page_count' => ['type' => 'integer'],
            'meet_name' => ['type' => 'string'],
            'meet_date' => ['type' => 'string'],
            'location'  => ['type' => 'string'],
            'note'      => ['type' => 'string', 'description' => 'Anything unclear or left out, or "" if the read was clean.'],
            'races'     => [
                'type'  => 'array',
                'items' => [
                    'type'       => 'object',
                    'properties' => [
                        'name'       => ['type' => 'string'],
                        'distance_m' => ['type' => 'integer'],
                        'results'    => [
                            'type'  => 'array',
                            'items' => [
                                'type'       => 'object',
                                'properties' => [
                                    'place'  => ['type' => 'integer'],
                                    'name'   => ['type' => 'string'],
                                    'grade'  => ['type' => 'integer'],
                                    'school' => ['type' => 'string'],
                                    'time'   => ['type' => 'string'],
                                ],
                                'required'             => ['place', 'name', 'grade', 'school', 'time'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'required'             => ['name', 'distance_m', 'results'],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required'             => ['readable', 'page_count', 'meet_name', 'meet_date', 'location', 'note', 'races'],
        'additionalProperties' => false,
    ];

    $content = [];
    foreach ($docs as [$bytes, $media_type]) {
        $content[] = [
            'type'   => 'document',
            'source' => ['type' => 'base64', 'media_type' => $media_type, 'data' => base64_encode($bytes)],
        ];
    }
    // The document is the cache prefix; the page-specific prompt comes after
    // it, so every page request after the first is a cache read.
    if ($page > 0) $content[count($content) - 1]['cache_control'] = ['type' => 'ephemeral'];
    $content[] = ['type' => 'text', 'text' => $prompt];

    $payload = json_encode([
        'model'         => 'claude-opus-5-5',
        'max_tokens'    => 64000,
        'stream'        => true,
        // A declined request is retried server-side on the model Anthropic
        // recommends for that refusal category, instead of failing outright.
        'fallbacks'     => 'default',
        'output_config' => [
            'effort' => 'medium',
            'format' => ['type' => 'json_schema', 'schema' => $schema],
        ],
        'messages'      => [['role' => 'user', 'content' => $content]],
    ]);

    // Server-sent events, parsed as they arrive. Text is kept per content
    // block and only the last text block is used: if a fallback takes over
    // mid-stream, the declined model's partial text stays in the stream ahead
    // of the fallback's complete answer.
    $buf = ''; $raw = ''; $blocks = []; $last_text = null; $stop = null; $stream_err = null;
    // Token use arrives in two halves: message_start carries the model and the
    // input side, message_delta the running output count (and, after a
    // fallback, the per-attempt iterations). Later values win.
    $usage = []; $served_by = 'claude-opus-5-5';
    $on_chunk = function ($ch, string $chunk) use (&$buf, &$raw, &$blocks, &$last_text, &$stop, &$stream_err, &$usage, &$served_by): int {
        if (strlen($raw) < 4096) $raw .= $chunk;
        $buf .= $chunk;
        while (($nl = strpos($buf, "\n")) !== false) {
            $line = rtrim(substr($buf, 0, $nl), "\r");
            $buf  = substr($buf, $nl + 1);
            if (strncmp($line, 'data:', 5) !== 0) continue;
            $ev = json_decode(trim(substr($line, 5)), true);
            if (!is_array($ev)) continue;
            $type = $ev['type'] ?? '';
            if ($type === 'message_start') {
                $served_by = (string)($ev['message']['model'] ?? $served_by);
                $usage = array_merge($usage, (array)($ev['message']['usage'] ?? []));
            } elseif ($type === 'content_block_start') {
                $blocks[$ev['index']] = '';
                if (($ev['content_block']['type'] ?? '') === 'text') $last_text = $ev['index'];
            } elseif ($type === 'content_block_delta' && ($ev['delta']['type'] ?? '') === 'text_delta') {
                $blocks[$ev['index']] = ($blocks[$ev['index']] ?? '') . $ev['delta']['text'];
            } elseif ($type === 'message_delta') {
                $stop = $ev['delta']['stop_reason'] ?? $stop;
                $usage = array_merge($usage, (array)($ev['usage'] ?? []));
            } elseif ($type === 'error') {
                $stream_err = $ev['error']['message'] ?? 'The reader stopped partway.';
            }
        }
        return strlen($chunk);
    };

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'x-api-key: ' . $api_key,
            'anthropic-version: 2023-06-01',
            'anthropic-beta: server-side-fallback-2026-07-01',
            'content-type: application/json',
        ],
        CURLOPT_WRITEFUNCTION  => $on_chunk,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT        => 600,
    ]);
    $ok        = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    // Billed even when the answer is unusable (a mid-stream refusal, max_tokens).
    if ($usage) anLogAi($served_by, $usage);

    if (!$ok || $http_code !== 200) {
        $body = json_decode($raw, true);
        return ['error' => 'Could not read the results' . (isset($body['error']['message']) ? ': ' . $body['error']['message'] : '.')];
    }
    if ($stream_err)          return ['error' => 'Could not read the results: ' . $stream_err];
    if ($stop === 'refusal')  return ['error' => 'The reader declined this file.'];
    if ($stop === 'max_tokens') {
        return ['error' => 'Too many results to read in one go. Fill in "Only these schools", or upload fewer pages at a time.'];
    }
    $result = json_decode($last_text === null ? '' : trim($blocks[$last_text]), true);
    return is_array($result) ? ['result' => $result] : ['error' => 'Could not read the results.'];
}

// POST ?action=xc_scan  (multipart: files[] — PDFs; optional schools, page)
// Reads a results PDF. PDFs only, by the owner's choice: results come in as a
// PDF, a results link (xc_milesplit) or pasted text (xc_match), never a
// photo. Saves nothing — the app shows every row for checking
// first. Rows come back flat, each carrying its race, and already lined up
// against the stored athletes: an exact name + school match takes the stored
// spelling, and a new name close to an existing teammate's carries that name
// as `similar` for the coach to accept or ignore. The files are never written
// to disk. With `page` (and a single PDF), reads just that page — how the app
// reads a PDF, a page per request, so no request runs long enough for the
// host to kill it. Every reply carries page_count.
if ($method === 'POST' && $action === 'xc_scan') {
    // A PHP fatal here (a host time limit, a lost connection) otherwise ends
    // the request as a bare 500 with no body, which tells nobody anything.
    register_shutdown_function(function () {
        $e = error_get_last();
        if ($e && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            echo json_encode(['error' => 'Server error while reading: ' . $e['message']]);
        }
    });
    xcRequirePin($pdo);
    $api_key = $_ENV['ANTHROPIC_API_KEY'] ?? '';
    if (!$api_key) { http_response_code(500); echo json_encode(['error' => 'Results reading is not configured on the server.']); exit; }

    // Over post_max_size PHP drops the whole body, which would otherwise look
    // like nothing was sent at all.
    if (empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413); echo json_encode(['error' => 'Those files are larger than the server accepts. Try fewer pages at a time.']); exit;
    }
    $f = $_FILES['files'] ?? null;
    if (!$f || empty($f['tmp_name'])) { http_response_code(400); echo json_encode(['error' => 'No file provided.']); exit; }
    $count = is_array($f['tmp_name']) ? count($f['tmp_name']) : 1;
    if ($count > 10) { http_response_code(400); echo json_encode(['error' => 'Upload at most 10 pages at a time.']); exit; }

    $docs = []; $total = 0;
    for ($i = 0; $i < $count; $i++) {
        $name = is_array($f['name'])     ? $f['name'][$i]     : $f['name'];
        $tmp  = is_array($f['tmp_name']) ? $f['tmp_name'][$i] : $f['tmp_name'];
        $err  = is_array($f['error'])    ? $f['error'][$i]    : $f['error'];
        $size = is_array($f['size'])     ? $f['size'][$i]     : $f['size'];
        if ($err !== UPLOAD_ERR_OK || !$tmp) {
            http_response_code(400); echo json_encode(['error' => $name . ' did not upload. It may be too large.']); exit;
        }
        // The extension is a hint; the bytes are the check, so a renamed
        // photo is turned away too.
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf' || file_get_contents($tmp, false, null, 0, 5) !== '%PDF-') {
            http_response_code(400); echo json_encode(['error' => 'Only PDFs can be uploaded. For anything else, paste the results or a results link.']); exit;
        }
        $total += $size;
        if ($total > 20 * 1024 * 1024) { http_response_code(400); echo json_encode(['error' => 'Keep each upload under 20 MB in total.']); exit; }
        $docs[] = [file_get_contents($tmp), 'application/pdf'];
    }

    $page = max(0, min(200, (int)($_POST['page'] ?? 0)));
    if ($page && count($docs) !== 1) {
        http_response_code(400); echo json_encode(['error' => 'A page number only applies to a single PDF.']); exit;
    }

    @set_time_limit(600);
    $schools = mb_substr(trim((string)($_POST['schools'] ?? '')), 0, 300);
    $read = xcReadResults($docs, $schools, $api_key, $page);
    if (isset($read['error'])) { http_response_code(502); echo json_encode(['error' => $read['error']]); exit; }
    $result = $read['result'];

    $rows = [];
    foreach ($result['races'] ?? [] as $race) {
        foreach ($race['results'] ?? [] as $r) {
            $rows[] = [
                'race'       => trim((string)($race['name'] ?? '')) ?: 'Race',
                'distance_m' => max(0, (int)($race['distance_m'] ?? 0)),
                'place'      => max(0, (int)($r['place'] ?? 0)),
                'name'       => trim((string)($r['name'] ?? '')),
                'grade'      => (int)($r['grade'] ?? 0),
                'school'     => trim((string)($r['school'] ?? '')),
                'time'       => trim((string)($r['time'] ?? '')),
            ];
        }
    }
    $page_count = max(1, min(200, (int)($result['page_count'] ?? 1)));
    // One page of a PDF can legitimately hold no results (a cover, team
    // scores); only a whole read with nothing in it is unreadable.
    if (empty($result['readable']) || (!$rows && !$page)) {
        echo json_encode([
            'success'    => true,
            'readable'   => false,
            'page_count' => $page_count,
            'note'       => (string)($result['note'] ?? '') ?: 'No results could be read from that file.',
        ]); exit;
    }

    // The read can outlast MySQL's idle timeout on the connection opened at
    // the start of the request; reconnect rather than die on the first query.
    try { $pdo->query('SELECT 1'); } catch (PDOException $e) {
        $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    $matched = $rows ? xcMatchRows($pdo, $rows) : ['rows' => [], 'warnings' => []];

    echo json_encode([
        'success'    => true,
        'readable'   => true,
        'page_count' => $page_count,
        'meet'       => [
            'name'     => trim((string)($result['meet_name'] ?? '')),
            'date'     => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($result['meet_date'] ?? '')) ? $result['meet_date'] : '',
            'location' => trim((string)($result['location'] ?? '')),
        ],
        'note'     => (string)($result['note'] ?? ''),
        'rows'     => $matched['rows'],
        'warnings' => $matched['warnings'],
    ]);
    exit;
}

// POST ?action=xc_match  {rows:[{race, distance_m, place, name, grade, school, time}]}
// Lines rows the app parsed itself — results pasted from a site such as
// MileSplit — up against the stored athletes, exactly as xc_scan does for a
// read sheet, so a paste gets the same known / new / "same as" tags. Saves
// nothing. The parsing stays in the browser: pasted text is regular enough
// that a model read would only add cost and minutes.
if ($method === 'POST' && $action === 'xc_match') {
    xcRequirePin($pdo);
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $in   = is_array($body['rows'] ?? null) ? $body['rows'] : [];
    if (count($in) < 1 || count($in) > 3000) { http_response_code(400); echo json_encode(['error' => 'Paste between 1 and 3000 results.']); exit; }

    $rows = [];
    foreach ($in as $r) {
        $rows[] = [
            'race'       => mb_substr(trim((string)($r['race'] ?? '')), 0, 80) ?: 'Race',
            'distance_m' => min(20000, max(0, (int)($r['distance_m'] ?? 0))),
            'place'      => min(5000, max(0, (int)($r['place'] ?? 0))),
            'name'       => mb_substr(trim((string)($r['name'] ?? '')), 0, 80),
            'grade'      => (int)($r['grade'] ?? 0),
            'school'     => mb_substr(trim((string)($r['school'] ?? '')), 0, 120),
            'time'       => mb_substr(trim((string)($r['time'] ?? '')), 0, 16),
        ];
    }
    $matched = xcMatchRows($pdo, $rows);
    echo json_encode(['success' => true, 'rows' => $matched['rows'], 'warnings' => $matched['warnings']]);
    exit;
}

/**
 * One GET to MileSplit. Returns [body, httpCode], or [null, 0] if the request
 * failed or a redirect tried to leave milesplit.com. Identifies itself as this
 * site rather than as a browser: if MileSplit chooses to refuse that, the
 * import fails and says so — nothing here works around it.
 */
function xcMilesplitGet(string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER  => true,
        CURLOPT_FOLLOWLOCATION  => true,
        CURLOPT_MAXREDIRS       => 3,
        CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT  => 10,
        CURLOPT_TIMEOUT         => 30,
        CURLOPT_USERAGENT       => 'davenn.com WildcatsXC results import (+https://davenn.com)',
        CURLOPT_HTTPHEADER      => ['Accept: application/json, text/html'],
    ]);
    $body  = curl_exec($ch);
    $code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    if ($body === false || !preg_match('#^https://([a-z0-9-]+\.)?milesplit\.com/#', $final)) return [null, 0];
    return [$body, $code];
}

// POST ?action=xc_milesplit  {url}
// Imports one MileSplit meet's results from a link a coach pasted. Only ever
// runs because a person pasted a link and pressed Import — never on a
// schedule, never following links to other meets. Two requests: the results
// page (meet name, date, which results files exist) and the performances data
// that page itself loads. Files MileSplit marks as PRO-only are skipped, not
// fetched. The link's own event / gender / division filters choose the race;
// a link without them imports every race. Saves nothing — the rows come back
// in xc_scan's shape for checking.
if ($method === 'POST' && $action === 'xc_milesplit') {
    xcRequirePin($pdo);
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $u    = parse_url(trim((string)($body['url'] ?? '')));
    $host = strtolower($u['host'] ?? '');
    // The fetch URLs are rebuilt from the meet id, so a pasted link can only
    // ever choose which MileSplit meet is read — never an arbitrary address.
    if (!preg_match('/^([a-z]{2}\.|www\.)?milesplit\.com$/', $host)
        || !preg_match('#^/meets/(\d+)(-[a-z0-9-]*)?(/|$)#i', $u['path'] ?? '', $pm)) {
        http_response_code(400); echo json_encode(['error' => 'Paste a MileSplit meet results link, like https://wi.milesplit.com/meets/…/results']); exit;
    }
    $meet_id = $pm[1];
    $base    = 'https://' . $host;
    parse_str($u['query'] ?? '', $q);
    $want_event    = strtolower(trim((string)($q['event'] ?? '')));
    $want_division = strtolower(trim((string)($q['division'] ?? '')));
    $want_gender   = ['boys' => 'M', 'm' => 'M', 'men' => 'M', 'girls' => 'F', 'f' => 'F', 'women' => 'F'][strtolower(trim((string)($q['gender'] ?? '')))] ?? '';

    [$page, $code] = xcMilesplitGet($base . '/meets/' . $meet_id . ($pm[2] ?? '') . '/results');
    if ($page === null || $code !== 200) {
        http_response_code(502); echo json_encode(['error' => 'MileSplit did not return that meet' . ($code ? ' (HTTP ' . $code . ').' : '.')]); exit;
    }
    $date = preg_match("/startDate:\s*'(\d{4}-\d{2}-\d{2})'/", $page, $m) ? $m[1] : '';
    $files = preg_match('/meetResultFiles\s*=\s*(\[.*?\]);/', $page, $m) ? (json_decode($m[1], true) ?: []) : [];
    $location = preg_match('/<meta name="description" content="[^"]* in ([^".]+)\.\s*"/', $page, $m) ? html_entity_decode(trim($m[1])) : '';
    $title = preg_match('/<meta property="og:title"[^>]*content="([^"]+)"/', $page, $m) ? html_entity_decode(preg_replace('/\s*-\s*Results\s*$/', '', $m[1])) : '';
    if (!$files) { http_response_code(404); echo json_encode(['error' => 'That meet has no results posted on MileSplit yet.']); exit; }
    $free = array_values(array_filter($files, fn($f) => empty($f['isMeetPro'])));
    if (!$free) { http_response_code(403); echo json_encode(['error' => 'Those results are MileSplit PRO only, so they cannot be imported. Upload the official results file instead.']); exit; }

    $fields = 'meetName,firstName,lastName,teamName,gender,divisionName,eventCode,eventDistance,mark,place,gradYear,statusCode';
    $raw = [];
    foreach (array_slice($free, 0, 4) as $f) {
        [$json, $code] = xcMilesplitGet($base . '/api/v1/meets/' . $meet_id . '/performances?'
            . http_build_query(['isMeetPro' => 0, 'resultsId' => (int)$f['id'], 'fields' => $fields, 'teamScores' => 'team']));
        $data = $json !== null && $code === 200 ? json_decode($json, true) : null;
        if (!is_array($data['data'] ?? null)) {
            http_response_code(502); echo json_encode(['error' => 'MileSplit did not return the results data' . ($code ? ' (HTTP ' . $code . ').' : '.')]); exit;
        }
        array_push($raw, ...$data['data']);
    }

    // Grade from graduation year: a fall meet is in the school year that ends
    // the following June, so a 2029 graduate racing in September 2026 is a
    // sophomore.
    $year_end = $date ? (int)substr($date, 0, 4) + ((int)substr($date, 5, 2) >= 7 ? 1 : 0) : 0;
    $picked = []; $dropped = 0; $events = [];
    foreach ($raw as $r) {
        if ($want_event    !== '' && strtolower((string)($r['eventCode'] ?? '')) !== $want_event) continue;
        if ($want_division !== '' && strtolower(trim((string)($r['divisionName'] ?? ''))) !== $want_division) continue;
        if ($want_gender   !== '' && ($r['gender'] ?? '') !== $want_gender) continue;
        if (!empty($r['statusCode']) || xcParseTime((string)($r['mark'] ?? '')) === null) { $dropped++; continue; }
        $events[(string)($r['eventCode'] ?? '')] = true;
        $picked[] = $r;
    }
    if (!$picked) {
        http_response_code(404); echo json_encode(['error' => 'No finishers matched that link. Open the race on MileSplit and copy the link again.']); exit;
    }
    if (count($picked) > 3000) { http_response_code(400); echo json_encode(['error' => 'That is more than 3000 runners. Copy the link for one race instead of the whole meet.']); exit; }

    $rows = [];
    foreach ($picked as $r) {
        $sex   = ($r['gender'] ?? '') === 'F' ? 'Girls' : (($r['gender'] ?? '') === 'M' ? 'Boys' : '');
        $race  = trim(trim((string)($r['divisionName'] ?? '')) . ' ' . $sex);
        if (count($events) > 1) $race .= ' ' . $r['eventCode'];
        $grade = ($year_end && (int)($r['gradYear'] ?? 0)) ? 12 - ((int)$r['gradYear'] - $year_end) : 0;
        $rows[] = [
            'race'       => mb_substr($race ?: 'Race', 0, 80),
            'distance_m' => min(20000, max(0, (int)($r['eventDistance'] ?? 0))),
            'place'      => max(0, (int)($r['place'] ?? 0)),
            'name'       => mb_substr(trim(trim((string)($r['firstName'] ?? '')) . ' ' . trim((string)($r['lastName'] ?? ''))), 0, 80),
            'grade'      => ($grade >= 6 && $grade <= 12) ? $grade : 0,
            'school'     => mb_substr(trim((string)($r['teamName'] ?? '')), 0, 120),
            'time'       => trim((string)$r['mark']),
        ];
    }
    $matched = xcMatchRows($pdo, $rows);
    $note = 'Imported ' . count($rows) . ' finishers from MileSplit.';
    if ($dropped) $note .= ' ' . $dropped . ' with no finishing time (DNF, DNS, DQ) were left out.';

    echo json_encode([
        'success'  => true,
        'readable' => true,
        'meet'     => [
            'name'     => trim((string)($picked[0]['meetName'] ?? '')) ?: $title,
            'date'     => $date,
            'location' => $location,
        ],
        'note'     => $note,
        'rows'     => $matched['rows'],
        'warnings' => $matched['warnings'],
    ]);
    exit;
}

// POST ?action=xc_save_meet  {meet_id?, name, date, location, rows:[{race, distance_m, place, name, grade, school, time}]}
// With meet_id, the rows replace that meet's results — the edit path, where a
// renamed runner must not leave their old row behind. Without one, a meet with
// the same name and date is added to rather than duplicated, so a sheet's
// second page can be scanned later; a runner already in it is updated.
// A race under 5000 m is saved as 5K: each time becomes its xcTo5k() equivalent
// and the distance 5000, so a 3K or 2-mile meet lands on the same trend line.
// The original distance and times are not kept. Under 1000 m is refused as a
// typo (3 for 3000) rather than turned into an absurd 5K time.
if ($method === 'POST' && $action === 'xc_save_meet') {
    xcRequirePin($pdo);
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $name     = trim((string)($body['name'] ?? ''));
    $date     = (string)($body['date'] ?? '');
    $location = trim((string)($body['location'] ?? '')) ?: null;
    $rows     = is_array($body['rows'] ?? null) ? $body['rows'] : [];

    if ($name === '' || mb_strlen($name) > 160) { http_response_code(400); echo json_encode(['error' => 'The meet needs a name.']); exit; }
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) { http_response_code(400); echo json_encode(['error' => 'The meet needs a date.']); exit; }
    if ($location !== null && mb_strlen($location) > 160) $location = mb_substr($location, 0, 160);
    if (count($rows) < 1 || count($rows) > 3000) { http_response_code(400); echo json_encode(['error' => 'A meet needs between 1 and 3000 results.']); exit; }

    $clean = []; $seen = []; $converted = 0;
    foreach ($rows as $i => $r) {
        $rn = trim((string)($r['name'] ?? ''));
        $rs = trim((string)($r['school'] ?? ''));
        $label = $rn !== '' ? $rn : 'Row ' . ($i + 1);
        if ($rn === '' || mb_strlen($rn) > 80)  { http_response_code(400); echo json_encode(['error' => $label . ' needs a name.']); exit; }
        if ($rs === '' || mb_strlen($rs) > 120) { http_response_code(400); echo json_encode(['error' => $label . ' needs a school.']); exit; }
        $ms = xcParseTime((string)($r['time'] ?? ''));
        if ($ms === null) { http_response_code(400); echo json_encode(['error' => $label . ' needs a time like 17:23.4.']); exit; }
        $key = xcKey($rn, $rs);
        if (isset($seen[$key])) { http_response_code(400); echo json_encode(['error' => $rn . ' (' . $rs . ') is listed twice.']); exit; }
        $seen[$key] = true;
        $grade = (int)($r['grade'] ?? 0);
        $race  = mb_substr(trim((string)($r['race'] ?? '')) ?: 'Race', 0, 80);
        $dist  = min(20000, max(0, (int)($r['distance_m'] ?? 0)));
        if ($dist > 0 && $dist < 1000) { http_response_code(400); echo json_encode(['error' => $race . ' is ' . $dist . ' m. Enter the distance in meters, like 3000 for 3K.']); exit; }
        if ($dist > 0 && $dist < 5000) { $ms = xcTo5k($ms, $dist); $dist = 5000; $converted++; }
        $clean[] = [
            'name'       => $rn,
            'school'     => $rs,
            'key'        => $key,
            'race'       => $race,
            'distance_m' => $dist ?: null,
            'place'      => min(5000, max(0, (int)($r['place'] ?? 0))) ?: null,
            'grade'      => ($grade >= 6 && $grade <= 12) ? $grade : null,
            'time_ms'    => $ms,
        ];
    }

    $pdo->beginTransaction();
    try {
        $meet_id = intval($body['meet_id'] ?? 0);
        if ($meet_id) {
            $found = $pdo->prepare("SELECT id FROM xc_meets WHERE id = ?");
            $found->execute([$meet_id]);
            if (!$found->fetch()) { $pdo->rollBack(); http_response_code(404); echo json_encode(['error' => 'No such meet.']); exit; }
            $pdo->prepare("UPDATE xc_meets SET name = ?, meet_date = ?, location = ? WHERE id = ?")
                ->execute([$name, $date, $location, $meet_id]);
            $pdo->prepare("DELETE FROM xc_results WHERE meet_id = ?")->execute([$meet_id]);
        } else {
            $st = $pdo->prepare("SELECT id FROM xc_meets WHERE name = ? AND meet_date = ?");
            $st->execute([$name, $date]);
            $meet_id = (int)($st->fetchColumn() ?: 0);
            if (!$meet_id) {
                $pdo->prepare("INSERT INTO xc_meets (name, meet_date, location) VALUES (?,?,?)")
                    ->execute([$name, $date, $location]);
                $meet_id = (int)$pdo->lastInsertId();
            } elseif ($location !== null) {
                $pdo->prepare("UPDATE xc_meets SET location = ? WHERE id = ?")->execute([$location, $meet_id]);
            }
        }

        // The latest spelling saved wins, so correcting a name once fixes it
        // on every meet that runner appears in.
        $ath = $pdo->prepare("INSERT INTO xc_athletes (name, school, match_key) VALUES (?,?,?)
                              ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), name = VALUES(name), school = VALUES(school)");
        $res = $pdo->prepare("INSERT INTO xc_results (meet_id, athlete_id, race, distance_m, place, grade, time_ms) VALUES (?,?,?,?,?,?,?)
                              ON DUPLICATE KEY UPDATE race = VALUES(race), distance_m = VALUES(distance_m), place = VALUES(place),
                                                      grade = VALUES(grade), time_ms = VALUES(time_ms)");
        foreach ($clean as $c) {
            $ath->execute([$c['name'], $c['school'], $c['key']]);
            $athlete_id = (int)$pdo->lastInsertId();
            $res->execute([$meet_id, $athlete_id, $c['race'], $c['distance_m'], $c['place'], $c['grade'], $c['time_ms']]);
        }
        xcPruneAthletes($pdo);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        http_response_code(500); echo json_encode(['error' => 'Could not save the meet.']); exit;
    }
    echo json_encode(['success' => true, 'meet_id' => $meet_id, 'saved' => count($clean), 'converted' => $converted]);
    exit;
}

// GET ?action=xc_meets — every meet, newest first, with how many runners each
// holds and how many came from each school (`schools`: name → count), so the
// app can show just the meets the coach's own school ran. Also what the app
// calls to check a PIN when it is first entered.
if ($method === 'GET' && $action === 'xc_meets') {
    xcRequirePin($pdo);
    $st = $pdo->query("SELECT m.id, m.name, m.meet_date, m.location,
                              COUNT(r.id) AS runners, COUNT(DISTINCT r.race) AS races
                       FROM xc_meets m LEFT JOIN xc_results r ON r.meet_id = m.id
                       GROUP BY m.id ORDER BY m.meet_date DESC, m.id DESC");
    $meets = $st->fetchAll();
    // A second, grouped query rather than GROUP_CONCAT, whose default 1 KB
    // cap would silently truncate a big invitational's school list.
    $by_meet = [];
    foreach ($pdo->query("SELECT r.meet_id, a.school, COUNT(*) AS n
                          FROM xc_results r JOIN xc_athletes a ON a.id = r.athlete_id
                          GROUP BY r.meet_id, a.school")->fetchAll() as $row) {
        $by_meet[(int)$row['meet_id']][$row['school']] = (int)$row['n'];
    }
    echo json_encode(['success' => true, 'meets' => array_map(fn($m) => [
        'id'       => (int)$m['id'],
        'name'     => $m['name'],
        'date'     => $m['meet_date'],
        'location' => $m['location'] ?? '',
        'runners'  => (int)$m['runners'],
        'races'    => (int)$m['races'],
        'schools'  => (object)($by_meet[(int)$m['id']] ?? []),
    ], $meets)]);
    exit;
}

// GET ?action=xc_schools — every school on record with its runner and result
// counts, most results first. Feeds the team picker on the Team tab.
if ($method === 'GET' && $action === 'xc_schools') {
    xcRequirePin($pdo);
    $st = $pdo->query("SELECT a.school, COUNT(DISTINCT a.id) AS athletes, COUNT(r.id) AS results
                       FROM xc_athletes a JOIN xc_results r ON r.athlete_id = a.id
                       GROUP BY a.school ORDER BY results DESC, a.school");
    echo json_encode(['success' => true, 'schools' => array_map(fn($s) => [
        'school'   => $s['school'],
        'athletes' => (int)$s['athletes'],
        'results'  => (int)$s['results'],
    ], $st->fetchAll())]);
    exit;
}

// GET ?action=xc_results&school=X — every result for one school, flat and in
// date order, for the Team tab to arrange. `school[]=A&school[]=B` (up to 40)
// returns several at once, each row carrying its school — what the
// Conference and Section tabs ask for. Flat rather than pre-arranged: how
// rows are grouped (boys and girls, which distance, top ten per school) is a
// view choice that belongs in the browser.
if ($method === 'GET' && $action === 'xc_results') {
    xcRequirePin($pdo);
    $schools = array_values(array_unique(array_filter(array_map(
        fn($s) => trim((string)$s), (array)($_GET['school'] ?? [])), fn($s) => $s !== '')));
    if (!$schools) { http_response_code(400); echo json_encode(['error' => 'Choose a school.']); exit; }
    if (count($schools) > 40) { http_response_code(400); echo json_encode(['error' => 'Ask for at most 40 schools at once.']); exit; }
    $in = implode(',', array_fill(0, count($schools), '?'));
    $st = $pdo->prepare("SELECT r.athlete_id, a.name, a.school, r.meet_id, m.name AS meet, m.meet_date,
                                r.race, r.distance_m, r.place, r.grade, r.time_ms
                         FROM xc_results r
                         JOIN xc_athletes a ON a.id = r.athlete_id
                         JOIN xc_meets m    ON m.id = r.meet_id
                         WHERE a.school IN ($in)
                         ORDER BY m.meet_date, m.id, r.time_ms");
    $st->execute($schools);
    echo json_encode(['success' => true, 'results' => array_map(fn($r) => [
        'athlete_id' => (int)$r['athlete_id'],
        'name'       => $r['name'],
        'school'     => $r['school'],
        'meet_id'    => (int)$r['meet_id'],
        'meet'       => $r['meet'],
        'date'       => $r['meet_date'],
        'race'       => $r['race'],
        'distance_m' => (int)$r['distance_m'],
        'place'      => (int)$r['place'],
        'grade'      => (int)$r['grade'],
        'time_ms'    => (int)$r['time_ms'],
    ], $st->fetchAll())]);
    exit;
}

// GET ?action=xc_meet&id=X — one meet with every result, in the same row shape
// xc_scan returns, so the app edits a saved meet with the grid it checks a scan in.
if ($method === 'GET' && $action === 'xc_meet') {
    xcRequirePin($pdo);
    $st = $pdo->prepare("SELECT * FROM xc_meets WHERE id = ?");
    $st->execute([intval($_GET['id'] ?? 0)]);
    $meet = $st->fetch();
    if (!$meet) { http_response_code(404); echo json_encode(['error' => 'No such meet.']); exit; }

    $st = $pdo->prepare("SELECT r.*, a.name, a.school FROM xc_results r JOIN xc_athletes a ON a.id = r.athlete_id
                         WHERE r.meet_id = ? ORDER BY r.race, r.place IS NULL, r.place, r.time_ms");
    $st->execute([$meet['id']]);
    echo json_encode([
        'success' => true,
        'meet'    => ['id' => (int)$meet['id'], 'name' => $meet['name'], 'date' => $meet['meet_date'], 'location' => $meet['location'] ?? ''],
        'rows'    => array_map(fn($r) => [
            'race'       => $r['race'],
            'distance_m' => (int)$r['distance_m'],
            'place'      => (int)$r['place'],
            'name'       => $r['name'],
            'grade'      => (int)$r['grade'],
            'school'     => $r['school'],
            'time'       => xcFormatTime((int)$r['time_ms']),
            'status'     => 'existing',
            'similar'    => null,
        ], $st->fetchAll()),
    ]);
    exit;
}

// DELETE ?action=xc_meet&id=X — the meet and its results; runners left with no
// results anywhere go with it.
if ($method === 'DELETE' && $action === 'xc_meet') {
    xcRequirePin($pdo);
    $st = $pdo->prepare("DELETE FROM xc_meets WHERE id = ?");
    $st->execute([intval($_GET['id'] ?? 0)]);
    if ($st->rowCount() === 0) { http_response_code(404); echo json_encode(['error' => 'No such meet.']); exit; }
    xcPruneAthletes($pdo);
    echo json_encode(['success' => true]);
    exit;
}

// ══════════════════════════════════════════════════════════════
// JOIN CODES (Cribbage, Sheepshead, Settlers of Silicon, Buddy Brawl, Bowl Buddy)
// ══════════════════════════════════════════════════════════════
// Every game on the site that others join by code gets a four-digit one,
// 1000-9999, unique across all five games' tables, so one code names one
// game and davenn.com/join?1234 (join/index.html, through join_find) can send
// a phone to the right one. Codes made before this (letters and digits, five
// or six long) still work in their own game.
// A code held by a game nobody has touched for 14 days is taken back: that
// game is deleted when its code comes up again. Buddy Brawl's rooms and Bowl
// Buddy's games are already gone after a day.
function siteCodeTaken(PDO $pdo, string $code): bool {
    foreach ([['cr_games', 'cr_push'], ['sh_games', 'sh_push'], ['st_games', 'st_push']] as [$t, $push]) {
        $st = $pdo->prepare("SELECT id, updated_at < NOW() - INTERVAL 14 DAY AS stale FROM $t WHERE code = ?");
        $st->execute([$code]);
        $r = $st->fetch();
        if (!$r) continue;
        if (!$r['stale']) return true;
        $pdo->prepare("DELETE FROM $push WHERE game_id = ?")->execute([$r['id']]);
        $pdo->prepare("DELETE FROM $t WHERE id = ?")->execute([$r['id']]);
    }
    $st = $pdo->prepare("SELECT 1 FROM bk_rooms WHERE code = ? UNION SELECT 1 FROM bw_games WHERE code = ?");
    $st->execute([$code, $code]);
    return (bool)$st->fetchColumn();
}

// A free code, or answer 503 when (most unlikely) none turns up.
function siteCode(PDO $pdo): string {
    for ($try = 0; $try < 40; $try++) {
        $code = (string)random_int(1000, 9999);
        if (!siteCodeTaken($pdo, $code)) return $code;
    }
    http_response_code(503); echo json_encode(['error' => 'Every game code is in use. Try again in a minute.']); exit;
}

// GET ?action=join_find&code=1234
// Which game a code belongs to, for davenn.com/join: answers { app, url },
// the game's own join link, or 404. It says only which game, never anything
// in it; joining is still each game's own call, with its own cap. Capped at
// 60 lookups per address per hour (logged in cr_log as kind 'find'), so live
// codes cannot be listed at speed.
if ($method === 'GET' && $action === 'join_find') {
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_GET['code'] ?? '')));
    if ($code === '' || strlen($code) > 6) { http_response_code(400); echo json_encode(['error' => 'A game code is four digits.']); exit; }
    crLimit($pdo, 'find', 60);
    foreach ([['cr_games', 'cribbage'], ['sh_games', 'sheepshead'], ['st_games', 'settlers'], ['bk_rooms', 'buddybrawl'], ['bw_games', 'bowlbuddy']] as [$t, $app]) {
        $st = $pdo->prepare("SELECT 1 FROM $t WHERE code = ?");
        $st->execute([$code]);
        if ($st->fetchColumn()) { echo json_encode(['app' => $app, 'url' => "/$app.html?join=$code"]); exit; }
    }
    http_response_code(404); echo json_encode(['error' => 'No game has that code. Check it on the screen of whoever started it.']);
    exit;
}

// ══════════════════════════════════════════════════════════════
// CRIBBAGE (online, two or three players)
// ══════════════════════════════════════════════════════════════
// The server runs the game: it shuffles, deals, checks every move and scores
// it, and sends each player only their own cards. A game is for two or three
// ($S['n']), fixed when it is made. Seats 0 and 1 keep their token hashes and
// names in cr_games' columns; a third seat keeps them in the game document
// (tok2, name2), which crView never sends, so the table needed no new column.
// With three, play passes from each seat to the next (0, 1, 2), each is dealt
// five, one card from the deck starts the crib and each player adds one. The rules below are a port
// of the ENGINE block in cribbage.html, kept function for function so the two
// can be compared; tools/test-cribbage.mjs plays random hands through both and
// fails if they ever disagree. A card is a number 0..51: rank = c % 13 + 1,
// suit = floor(c / 13).

// CR-ENGINE:START
function crRank(int $c): int { return $c % 13 + 1; }
function crSuit(int $c): int { return intdiv($c, 13); }
function crVal(int $c): int { return min(10, $c % 13 + 1); }
function crSum(array $cards): int { $t = 0; foreach ($cards as $c) $t += crVal($c); return $t; }
function crPairLabel(int $n): string {
    return [1 => 'Pair', 2 => 'Two pairs', 3 => 'Three of a kind', 4 => 'Three of a kind and a pair', 6 => 'Four of a kind'][$n] ?? "$n pairs";
}
function crTotal(array $items): array {
    return ['items' => $items, 'total' => array_sum(array_column($items, 'pts'))];
}

// A counted hand: four cards plus the starter. The crib only scores a flush
// when the starter matches too.
function crScoreHand(array $hand, ?int $starter, bool $isCrib): array {
    $all = $hand;
    if ($starter !== null) $all[] = $starter;
    $n = count($all);
    $items = [];

    $fifteens = 0;
    for ($m = 1; $m < (1 << $n); $m++) {
        $s = 0;
        for ($i = 0; $i < $n; $i++) if ($m & (1 << $i)) $s += crVal($all[$i]);
        if ($s === 15) $fifteens++;
    }
    if ($fifteens) $items[] = ['label' => $fifteens === 1 ? 'Fifteen' : "$fifteens fifteens", 'pts' => 2 * $fifteens];

    $pairs = 0;
    for ($i = 0; $i < $n; $i++) for ($j = $i + 1; $j < $n; $j++) if (crRank($all[$i]) === crRank($all[$j])) $pairs++;
    if ($pairs) $items[] = ['label' => crPairLabel($pairs), 'pts' => 2 * $pairs];

    $counts = array_fill(0, 15, 0);
    foreach ($all as $c) $counts[crRank($c)]++;
    for ($i = 1; $i <= 13;) {
        if (!$counts[$i]) { $i++; continue; }
        $j = $i;
        while ($j < 13 && $counts[$j + 1]) $j++;
        $len = $j - $i + 1;
        if ($len >= 3) {
            $mult = 1;
            for ($k = $i; $k <= $j; $k++) $mult *= $counts[$k];
            $pre = [1 => '', 2 => 'Double ', 3 => 'Triple ', 4 => 'Double double '][$mult] ?? '';
            $items[] = ['label' => ucfirst($pre . "run of $len"), 'pts' => $len * $mult];
        }
        $i = $j + 1;
    }

    if (count($hand) === 4 && count(array_unique(array_map('crSuit', $hand))) === 1) {
        if ($starter !== null && crSuit($starter) === crSuit($hand[0])) $items[] = ['label' => 'Flush of five', 'pts' => 5];
        elseif (!$isCrib) $items[] = ['label' => 'Flush', 'pts' => 4];
    }

    if ($starter !== null) {
        foreach ($hand as $c) {
            if (crRank($c) === 11 && crSuit($c) === crSuit($starter)) { $items[] = ['label' => 'Nobs', 'pts' => 1]; break; }
        }
    }
    return crTotal($items);
}

// Points for the card just played onto the pegging sequence.
function crPegScore(array $seq): array {
    $items = [];
    $count = crSum($seq);
    if ($count === 15) $items[] = ['label' => 'Fifteen', 'pts' => 2];
    if ($count === 31) $items[] = ['label' => 'Thirty-one', 'pts' => 2];

    $n = count($seq);
    $last = $seq[$n - 1];
    $same = 1;
    while ($same < $n && crRank($seq[$n - 1 - $same]) === crRank($last)) $same++;
    if ($same >= 2) $items[] = ['label' => crPairLabel(intdiv($same * ($same - 1), 2)), 'pts' => $same * ($same - 1)];

    for ($len = $n; $len >= 3; $len--) {
        $r = array_map('crRank', array_slice($seq, -$len));
        sort($r);
        $ok = true;
        for ($i = 1; $i < $len && $ok; $i++) if ($r[$i] !== $r[$i - 1] + 1) $ok = false;
        if ($ok) { $items[] = ['label' => "Run of $len", 'pts' => $len]; break; }
    }
    return crTotal($items);
}

function crCanPlay(array $hand, int $count): bool {
    foreach ($hand as $c) if (crVal($c) + $count <= 31) return true;
    return false;
}

// Pegging, the same state machine as the page's, for two players or three:
// crPegNeeds says what has to happen next, and the caller does it. Turns pass
// to the next seat. With three, whoever cannot play says go and the others
// play on while any of them can; the count resets only when nobody can.
function crPegStart(array $hands, int $pone): array {
    return ['left' => array_map('array_values', array_values($hands)), 'seq' => [], 'count' => 0,
            'turn' => $pone, 'last' => null, 'go' => array_fill(0, count($hands), false), 'played' => []];
}
function crPegNeeds(array $P): array {
    $any = false;
    foreach ($P['left'] as $h) if ($h) $any = true;
    if (!$any) return ['kind' => 'end'];
    $p = $P['turn'];
    if (crCanPlay($P['left'][$p], $P['count'])) return ['kind' => 'play', 'p' => $p];
    foreach ($P['left'] as $o => $h) {
        if ($o !== $p && crCanPlay($h, $P['count'])) return ['kind' => $P['left'][$p] && !$P['go'][$p] ? 'go' : 'pass', 'p' => $p];
    }
    return ['kind' => 'reset', 'p' => $p];
}
function crPegPlay(array &$P, int $p, int $c): array {
    $P['left'][$p] = array_values(array_filter($P['left'][$p], fn($x) => $x !== $c));
    $P['seq'][] = $c;
    $P['played'][] = $c;
    $P['count'] += crVal($c);
    $P['last'] = $p;
    $P['turn'] = ($p + 1) % count($P['left']);
    return crPegScore($P['seq']);
}
function crPegGo(array &$P, int $p): void { $P['go'][$p] = true; $P['turn'] = ($p + 1) % count($P['left']); }
function crPegResetAward(array $P): ?array {
    return $P['count'] > 0 && $P['count'] < 31 && $P['last'] !== null ? ['p' => $P['last'], 'pts' => 1] : null;
}
function crPegClear(array &$P): void {
    $P['seq'] = []; $P['count'] = 0; $P['go'] = array_fill(0, count($P['left']), false);
    $P['turn'] = ($P['last'] + 1) % count($P['left']);
}
// CR-ENGINE:END

// ── The game ──
// $S is the game document. phase: waiting (seats still empty) → discard →
// peg → count → discard … until someone reaches 121 → over. events lists
// what the last move did, in order, for the page to put into words.
function crSort(array $cards): array {
    usort($cards, fn($a, $b) => (crRank($a) - crRank($b)) ?: (crSuit($a) - crSuit($b)));
    return $cards;
}

function crN(array $S): int { return ($S['n'] ?? 2) === 3 ? 3 : 2; }

function crDeal(array &$S): void {
    $n = crN($S);
    $size = $n === 3 ? 5 : 6;
    $d = range(0, 51);
    for ($i = 51; $i > 0; $i--) { $j = random_int(0, $i); [$d[$i], $d[$j]] = [$d[$j], $d[$i]]; }
    $S['hands'] = [];
    for ($p = 0; $p < $n; $p++) $S['hands'][] = crSort(array_slice($d, $p * $size, $size));
    $rest = array_slice($d, $n * $size);
    $S['crib']    = $n === 3 ? [array_shift($rest)] : [];   // three players: the crib's fourth card is off the deck
    $S['starter'] = $rest[0];                     // secret until everyone has discarded
    $S['cut']     = false;
    $S['tossed']  = array_fill(0, $n, false);
    $S['peg']     = null;
    $S['counts']  = [];
    $S['base']    = null;
    $S['ready']   = array_fill(0, $n, false);
    $S['phase']   = 'discard';
    $S['hand']++;
    $S['events']  = [['e' => 'deal']];
}

function crNewState(int $n = 2): array {
    $z = array_fill(0, $n, 0);
    $S = ['n' => $n, 'phase' => 'waiting', 'game' => 1, 'hand' => 0, 'scores' => $z, 'dealer' => random_int(0, $n - 1),
          'wins' => $z, 'winner' => null, 'loser' => 0, 'left' => array_fill(0, $n, false), 'events' => []];
    if ($n === 3) { $S['tok2'] = null; $S['name2'] = ''; }
    return $S;
}

function crAward(array &$S, int $p, int $pts): void {
    if (!$pts || $S['phase'] === 'over') return;
    $S['scores'][$p] = min(121, $S['scores'][$p] + $pts);
    if ($S['scores'][$p] < 121) return;
    $S['phase']  = 'over';
    $S['winner'] = $p;
    $others = $S['scores'];
    unset($others[$p]);
    $S['loser']  = min($others);                  // the lowest of the others, for the skunk
    $S['wins'][$p]++;
    $S['ready']  = array_fill(0, crN($S), false);
}

// Count the hands once pegging is over: from the dealer's left round to the
// dealer, then the crib, stopping the moment someone reaches 121.
function crCount(array &$S): void {
    $S['base'] = $S['scores'];
    $n = crN($S);
    for ($step = 0; $step <= $n; $step++) {
        $crib  = $step === $n;
        $p     = $crib ? $S['dealer'] : ($S['dealer'] + 1 + $step) % $n;
        $cards = $crib ? $S['crib'] : $S['hands'][$p];
        $sc    = crScoreHand($cards, $S['starter'], $crib);
        $S['counts'][] = ['p' => $p, 'crib' => $crib, 'cards' => crSort($cards), 'items' => $sc['items'], 'total' => $sc['total']];
        crAward($S, $p, $sc['total']);
        if ($S['phase'] === 'over') return;
    }
    $S['phase'] = 'count';
    $S['ready'] = array_fill(0, $n, false);
}

// Run pegging forward through everything nobody has to choose: silent passes,
// the go point when nobody can play (the cleared pile is kept as `pile` so
// the page can still show it), and the last card. Stops at a play or a go.
function crAdvance(array &$S): void {
    while ($S['phase'] === 'peg') {
        $P =& $S['peg'];
        $need = crPegNeeds($P);
        if ($need['kind'] === 'play' || $need['kind'] === 'go') return;
        if ($need['kind'] === 'pass') { crPegGo($P, $need['p']); continue; }
        $a = crPegResetAward($P);
        if ($a) $S['events'][] = ['e' => $need['kind'] === 'end' ? 'last' : 'gopt', 'p' => $a['p']];
        if ($need['kind'] === 'end') {
            if ($a) crAward($S, $a['p'], 1);
            if ($S['phase'] === 'peg') crCount($S);
            return;
        }
        $P['pile'] = $P['seq'];
        $P['pileCount'] = $P['count'];
        crPegClear($P);
        if ($a) crAward($S, $a['p'], 1);
    }
}

// Apply one player's move, or answer the reason it cannot be made.
function crMove(array &$S, int $me, array $b): ?string {
    $kind = (string)($b['move'] ?? '');
    $n    = crN($S);
    if ($kind === 'leave') {
        $S['left'][$me] = true;
        $S['events'] = [['e' => 'left', 'p' => $me]];
        return null;
    }
    if (in_array(true, $S['left'], true)) return $n === 3 ? 'A player has left this game.' : 'Your opponent has left this game.';
    if ($S['phase'] === 'waiting') return $n === 3 ? 'Not everyone has joined yet.' : 'Nobody has joined yet.';

    if ($kind === 'discard') {
        $cards = array_values(array_unique(array_map('intval', (array)($b['cards'] ?? []))));
        $want  = $n === 3 ? 1 : 2;
        if ($S['phase'] !== 'discard' || $S['tossed'][$me]) return 'It is not time to discard.';
        if (count($cards) !== $want || count(array_diff($cards, $S['hands'][$me]))
            || count((array)($b['cards'] ?? [])) !== $want) return $want === 1 ? 'Pick one of your cards.' : 'Pick two of your cards.';
        $S['hands'][$me] = array_values(array_diff($S['hands'][$me], $cards));
        array_push($S['crib'], ...$cards);
        $S['tossed'][$me] = true;
        $S['events'] = [['e' => 'toss', 'p' => $me]];
        if (in_array(false, $S['tossed'], true)) return null;
        $S['cut'] = true;
        $S['events'][] = ['e' => 'cut', 'c' => $S['starter']];
        if (crRank($S['starter']) === 11) {
            $S['events'][] = ['e' => 'heels', 'p' => $S['dealer']];
            crAward($S, $S['dealer'], 2);
        }
        if ($S['phase'] === 'over') return null;
        $S['peg'] = crPegStart($S['hands'], ($S['dealer'] + 1) % $n) + ['pile' => [], 'pileCount' => 0];
        $S['phase'] = 'peg';
        crAdvance($S);
        return null;
    }

    if ($kind === 'play' || $kind === 'go') {
        if ($S['phase'] !== 'peg') return 'It is not time to peg.';
        $P =& $S['peg'];
        $need = crPegNeeds($P);
        if (($need['p'] ?? -1) !== $me) return 'It is not your turn.';
        if ($kind === 'go') {
            if ($need['kind'] !== 'go') return 'You have a card you can play.';
            crPegGo($P, $me);
            $S['events'] = [['e' => 'go', 'p' => $me]];
        } else {
            $c = (int)($b['card'] ?? -1);
            if ($need['kind'] !== 'play' || !in_array($c, $P['left'][$me], true) || crVal($c) + $P['count'] > 31) return 'That card cannot be played.';
            $P['pile'] = []; $P['pileCount'] = 0;
            $sc = crPegPlay($P, $me, $c);
            $S['events'] = [['e' => 'play', 'p' => $me, 'c' => $c, 'items' => $sc['items']]];
            crAward($S, $me, $sc['total']);
        }
        unset($P);
        crAdvance($S);
        return null;
    }

    // Ready for the next hand once the counts are seen, or for a rematch once
    // the game is over. Everyone has to be ready. The deal passes to the
    // left; the next game's first deal goes to the winner's left (with two,
    // the loser).
    if ($kind === 'ready') {
        if ($S['phase'] !== 'count' && $S['phase'] !== 'over') return 'Nothing to be ready for.';
        $S['ready'][$me] = true;
        if (in_array(false, $S['ready'], true)) { $S['events'] = [['e' => 'ready', 'p' => $me]]; return null; }
        if ($S['phase'] === 'over') {
            $S['dealer'] = ($S['winner'] + 1) % $n;
            $S['scores'] = array_fill(0, $n, 0);
            $S['winner'] = null;
            $S['loser']  = 0;
            $S['game']++;
        } else {
            $S['dealer'] = ($S['dealer'] + 1) % $n;
        }
        crDeal($S);
        return null;
    }
    return 'Unknown move.';
}

// The game as one seat may see it: their own cards, how many each other
// seat holds (held), and the others' hands only once pegging is over and
// they are counted (shown, with null for your own). oppLeft and oppHand say
// the same for the seat after yours, as two-player pages read them.
function crView(array $row, int $me): array {
    $S = json_decode($row['state'], true);
    $n = crN($S);
    $opp = ($me + 1) % $n;
    $ph = $S['phase'];
    $names = [$row['name0'], $row['name1']];
    if ($n === 3) $names[] = (string)($S['name2'] ?? '');
    $v = [
        'code' => $row['code'], 'v' => (int)$row['version'], 'me' => $me, 'n' => $n,
        'names' => $names,
        'seated' => $n === 3 ? [true, $row['tok1'] !== null, !empty($S['tok2'])] : [true, $row['tok1'] !== null],
        'phase' => $ph, 'game' => $S['game'], 'hand' => $S['hand'],
        'scores' => $S['scores'], 'dealer' => $S['dealer'], 'wins' => $S['wins'],
        'winner' => $S['winner'], 'loser' => $S['loser'], 'left' => $S['left'],
        'events' => $S['events'],
    ];
    if ($ph === 'waiting') return $v;
    $P = $S['peg'];
    $pegging = $P && ($ph === 'peg' || ($ph === 'over' && !$S['counts']));
    $held = []; $shown = [];
    for ($p = 0; $p < $n; $p++) {
        $held[]  = $pegging ? count($P['left'][$p]) : ($S['peg'] ? 0 : count($S['hands'][$p]));
        $shown[] = $S['counts'] && $p !== $me ? $S['hands'][$p] : null;
    }
    $v += [
        'held'    => $held,
        'shown'   => $shown,
        'ready'   => $S['ready'],
        'tossed'  => $S['tossed'],
        'mine'    => $pegging ? $P['left'][$me] : $S['hands'][$me],
        'oppLeft' => $pegging ? count($P['left'][$opp]) : ($S['peg'] ? 0 : count($S['hands'][$opp])),
        'oppHand' => $S['counts'] ? $S['hands'][$opp] : null,
        'starter' => $S['cut'] ? $S['starter'] : null,
        'counts'  => $S['counts'],
        'base'    => $S['base'],
        'peg'     => $P ? ['seq' => $P['seq'], 'count' => $P['count'], 'turn' => $P['turn'],
                           'pile' => $P['pile'], 'pileCount' => $P['pileCount']] : null,
        'need'    => $ph === 'peg' ? crPegNeeds($P) : null,
    ];
    return $v;
}

// A name as typed, made safe to store: no control characters, at most 16.
function crName($s): string {
    return mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F<>]/u', '', (string)$s)), 0, 16);
}

// Which seat the X-CR-Token header holds in this game, or answer 401.
function crSeat(array $row): int {
    $h = hash('sha256', (string)($_SERVER['HTTP_X_CR_TOKEN'] ?? ''));
    if (hash_equals($row['tok0'], $h)) return 0;
    if ($row['tok1'] !== null && hash_equals($row['tok1'], $h)) return 1;
    $tok2 = json_decode($row['state'], true)['tok2'] ?? null;
    if (is_string($tok2) && hash_equals($tok2, $h)) return 2;
    http_response_code(401); echo json_encode(['error' => 'This device is not playing in that game.']); exit;
}

// Caps making and joining games per address per hour; joins are capped too
// so codes cannot be guessed at speed.
function crLimit(PDO $pdo, string $kind, int $max): void {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $pdo->exec("DELETE FROM cr_log WHERE created_at < NOW() - INTERVAL 1 DAY");
    $st = $pdo->prepare("SELECT COUNT(*) FROM cr_log WHERE ip = ? AND kind = ? AND created_at > NOW() - INTERVAL 1 HOUR");
    $st->execute([$ip, $kind]);
    if ((int)$st->fetchColumn() >= $max) {
        http_response_code(429); echo json_encode(['error' => 'Too many games from here this hour. Try again later.']); exit;
    }
    $pdo->prepare("INSERT INTO cr_log (ip, kind) VALUES (?, ?)")->execute([$ip, $kind]);
}

function crCode($s): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$s)); }

// POST ?action=cr_new  body: { name, players? }
// Starts an online cribbage game for two players, or three with players: 3,
// and takes the first seat. Answers the game's four-digit code (siteCode),
// which the player sends to their friends, and a seat token the page keeps and sends as
// X-CR-Token from then on. No account: losing the token means losing the
// seat. Capped at 20 games per address per hour.
if ($method === 'POST' && $action === 'cr_new') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $n = (int)($b['players'] ?? 2) === 3 ? 3 : 2;
    crLimit($pdo, 'new', 20);
    $pdo->exec("DELETE FROM cr_games WHERE updated_at < NOW() - INTERVAL 60 DAY");
    $pdo->exec("DELETE FROM cr_push WHERE game_id NOT IN (SELECT id FROM cr_games)");
    $token = bin2hex(random_bytes(16));
    for ($try = 0; ; $try++) {
        $code = siteCode($pdo);
        try {
            $pdo->prepare("INSERT INTO cr_games (code, tok0, name0, state) VALUES (?, ?, ?, ?)")
                ->execute([$code, hash('sha256', $token), crName($b['name'] ?? ''), json_encode(crNewState($n))]);
            break;
        } catch (PDOException $e) {
            if ($try >= 4) throw $e;                 // a duplicate code, five times running
        }
    }
    $st = $pdo->prepare("SELECT * FROM cr_games WHERE code = ?");
    $st->execute([$code]);
    echo json_encode(['token' => $token, 'state' => crView($st->fetch(), 0)]);
    exit;
}

// POST ?action=cr_join  body: { code, name }
// Takes the next empty seat of a game from its code, and deals the first
// hand once every seat is taken. A full game answers 409. Capped at 30 tries
// per address per hour, so codes cannot be guessed at speed.
if ($method === 'POST' && $action === 'cr_join') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    crLimit($pdo, 'join', 30);
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT * FROM cr_games WHERE code = ? FOR UPDATE");
    $st->execute([crCode($b['code'] ?? '')]);
    $row = $st->fetch();
    if (!$row) { $pdo->rollBack(); http_response_code(404); echo json_encode(['error' => 'No game with that code.']); exit; }
    $S = json_decode($row['state'], true);
    $before = $S;
    $n = crN($S);
    if ($row['tok1'] !== null && ($n === 2 || !empty($S['tok2']))) {
        $pdo->rollBack(); http_response_code(409);
        echo json_encode(['error' => $n === 3 ? 'That game already has three players.' : 'That game already has two players.']); exit;
    }
    $token = bin2hex(random_bytes(16));
    $name = crName($b['name'] ?? '');
    $seat = $row['tok1'] === null ? 1 : 2;
    if ($seat === 2) { $S['tok2'] = hash('sha256', $token); $S['name2'] = $name; }
    if ($seat === $n - 1) crDeal($S);
    else $S['events'] = [['e' => 'joined', 'p' => $seat]];
    if ($seat === 1) {
        $pdo->prepare("UPDATE cr_games SET tok1 = ?, name1 = ?, state = ?, version = version + 1 WHERE id = ?")
            ->execute([hash('sha256', $token), $name, json_encode($S), $row['id']]);
        $row = array_merge($row, ['tok1' => '', 'name1' => $name]);
    } else {
        $pdo->prepare("UPDATE cr_games SET state = ?, version = version + 1 WHERE id = ?")->execute([json_encode($S), $row['id']]);
    }
    $pdo->commit();
    $row = array_merge($row, ['state' => json_encode($S), 'version' => $row['version'] + 1]);
    echo json_encode(['token' => $token, 'state' => crView($row, $seat)]);
    crNotify($pdo, $row, $before, $S, $seat);
    exit;
}

// GET ?action=cr_state&code=X&v=N  header: X-CR-Token
// The game as this seat sees it. The page polls this while it waits on the
// other player; if the game is still at version N it answers only
// {v, same: true}, and that poll is left out of the an_api request counts,
// which polling would otherwise swamp.
if ($method === 'GET' && $action === 'cr_state') {
    $st = $pdo->prepare("SELECT * FROM cr_games WHERE code = ?");
    $st->execute([crCode($_GET['code'] ?? '')]);
    $row = $st->fetch();
    if (!$row) { http_response_code(404); echo json_encode(['error' => 'That game no longer exists.']); exit; }
    $me = crSeat($row);
    if ((int)($_GET['v'] ?? -1) === (int)$row['version']) {
        $an_skip = true;
        echo json_encode(['v' => (int)$row['version'], 'same' => true]);
        exit;
    }
    echo json_encode(crView($row, $me));
    exit;
}

// POST ?action=cr_move  body: { code, move, cards?, card? }  header: X-CR-Token
// One move: discard (cards: the two for the crib, or one with three players), play (card), go, ready
// (for the next hand, or a rematch once the game is over) or leave. The
// server checks it is this seat's move and legal, then runs on through
// anything automatic. Answers the new state, or 409 with the reason and the
// current state, so the page can catch up. Then, if the move hands another
// player something to do, sends them a turn notification (crNotify).
if ($method === 'POST' && $action === 'cr_move') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT * FROM cr_games WHERE code = ? FOR UPDATE");
    $st->execute([crCode($b['code'] ?? '')]);
    $row = $st->fetch();
    if (!$row) { $pdo->rollBack(); http_response_code(404); echo json_encode(['error' => 'That game no longer exists.']); exit; }
    $me = crSeat($row);
    $S = json_decode($row['state'], true);
    $before = $S;
    $err = crMove($S, $me, $b);
    if ($err !== null) {
        $pdo->rollBack();
        http_response_code(409); echo json_encode(['error' => $err, 'state' => crView($row, $me)]); exit;
    }
    $row['state'] = json_encode($S);
    $row['version'] = (int)$row['version'] + 1;
    $pdo->prepare("UPDATE cr_games SET state = ?, version = ? WHERE id = ?")->execute([$row['state'], $row['version'], $row['id']]);
    $pdo->commit();
    if (($b['move'] ?? '') === 'leave') $pdo->prepare("DELETE FROM cr_push WHERE game_id = ? AND seat = ?")->execute([$row['id'], $me]);
    echo json_encode(crView($row, $me));
    crNotify($pdo, $row, $before, $S, $me);
    exit;
}

// ── Turn notifications (Web Push) ──
// A player can ask to be told when it is their move while the app is closed.
// The page subscribes through the browser's push service and hands the
// subscription to cr_push; after each move the server sends the other player
// a short encrypted message (RFC 8291), signed with this site's VAPID key
// (RFC 8292). Both are done here with openssl, since there is no library to
// install. The VAPID key pair is made on first use and kept in cr_vapid.
// Messages only ever go to the known push services (crPushHostOk), never to
// an address a page could choose.

// CR-PUSH:START
function crB64u(string $bin): string { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }
function crB64uDec(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }

// An uncompressed P-256 point (65 bytes) as an OpenSSL public key.
function crP256Public(string $raw) {
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw;
    return openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n");
}
// A P-256 key's public half as the 65-byte uncompressed point.
function crP256Raw($key): string {
    $ec = openssl_pkey_get_details($key)['ec'];
    return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
}
function crP256New() {
    return openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
}

// The VAPID JWT for one push service origin, signed ES256 with $pem.
function crVapidJwt(string $pem, string $aud, string $sub, int $now): string {
    $seg = crB64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . crB64u(json_encode(['aud' => $aud, 'exp' => $now + 12 * 3600, 'sub' => $sub]));
    openssl_sign($seg, $der, $pem, OPENSSL_ALGO_SHA256);
    // DER (SEQUENCE of two INTEGERs) to the raw r||s that JWS wants.
    $o = 3 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7f : 0);
    $rl = ord($der[$o]); $r = substr($der, $o + 1, $rl);
    $o += 1 + $rl + 1;
    $sl = ord($der[$o]); $s = substr($der, $o + 1, $sl);
    $fix = fn($n) => str_pad(ltrim($n, "\0"), 32, "\0", STR_PAD_LEFT);
    return $seg . '.' . crB64u($fix($r) . $fix($s));
}

// Encrypt a payload for one subscription (aes128gcm, RFC 8291). $p256dh and
// $auth are the subscription's keys, base64url as the browser gives them.
function crPushEncrypt(string $payload, string $p256dh, string $auth): ?string {
    $ua = crB64uDec($p256dh); $secret = crB64uDec($auth);
    if (strlen($ua) !== 65 || strlen($secret) !== 16) return null;
    $as = crP256New(); $uaKey = crP256Public($ua);
    if (!$as || !$uaKey) return null;
    $shared = openssl_pkey_derive($uaKey, $as, 32);
    if ($shared === false) return null;
    $asRaw = crP256Raw($as);
    $ikm   = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $ua . $asRaw, $secret);
    $salt  = random_bytes(16);
    $cek   = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $ct = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    if ($ct === false) return null;
    return $salt . pack('N', 4096) . chr(65) . $asRaw . $ct . $tag;
}

// Only the browsers' own push services: Google (Chrome, Android), Mozilla,
// Apple and Microsoft. Anything else is refused, so the server can never be
// made to post to an address of a page's choosing.
function crPushHostOk(string $url): bool {
    $p = parse_url($url);
    if (($p['scheme'] ?? '') !== 'https' || isset($p['port']) || isset($p['user'])) return false;
    return (bool)preg_match('/^(fcm\.googleapis\.com|android\.googleapis\.com|updates\.push\.services\.mozilla\.com|[a-z0-9.-]*\.push\.apple\.com|[a-z0-9.-]*\.notify\.windows\.com)$/i', $p['host'] ?? '');
}
// CR-PUSH:END

// This site's VAPID key pair, made the first time it is needed. Null if the
// host's openssl cannot make EC keys.
function crVapid(PDO $pdo): ?array {
    static $v = null;
    if ($v) return $v;
    $pem = $pdo->query("SELECT pem FROM cr_vapid WHERE id = 1")->fetchColumn();
    if (!$pem) {
        $k = crP256New();
        if (!$k || !openssl_pkey_export($k, $out)) return null;
        $pdo->prepare("INSERT IGNORE INTO cr_vapid (id, pem) VALUES (1, ?)")->execute([$out]);
        $pem = $pdo->query("SELECT pem FROM cr_vapid WHERE id = 1")->fetchColumn();
    }
    $key = openssl_pkey_get_private($pem);
    if (!$key) return null;
    return $v = ['pem' => $pem, 'public' => crB64u(crP256Raw($key))];
}

// Send one notification to a seat, if it has a subscription. A subscription
// the push service says is gone (404, 410) is deleted.
function crPushSeat(PDO $pdo, int $gameId, int $seat, array $msg): void {
    $st = $pdo->prepare("SELECT * FROM cr_push WHERE game_id = ? AND seat = ?");
    $st->execute([$gameId, $seat]);
    $sub = $st->fetch();
    if (!$sub) return;
    $code = crPushSend($pdo, $sub, $msg);
    if ($code === 404 || $code === 410) {
        $pdo->prepare("DELETE FROM cr_push WHERE game_id = ? AND seat = ?")->execute([$gameId, $seat]);
    }
}

// Send one encrypted message to one subscription (a row with endpoint,
// p256dh and auth). Returns the push service's HTTP status, or 0 when
// nothing was sent. Shared by Cribbage and Secret Santa.
function crPushSend(PDO $pdo, array $sub, array $msg): int {
    if (!crPushHostOk($sub['endpoint'])) return 0;
    $vapid = crVapid($pdo);
    if (!$vapid) return 0;
    $body = crPushEncrypt(json_encode($msg, JSON_UNESCAPED_UNICODE), $sub['p256dh'], $sub['auth']);
    if ($body === null) return 0;
    $p = parse_url($sub['endpoint']);
    $jwt = crVapidJwt($vapid['pem'], 'https://' . $p['host'], 'https://davenn.com', time());
    $ch = curl_init($sub['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 6,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => [
            'Authorization: vapid t=' . $jwt . ', k=' . $vapid['public'],
            'Content-Encoding: aes128gcm', 'Content-Type: application/octet-stream',
            'TTL: 86400', 'Urgency: high', 'Topic: ' . preg_replace('/[^A-Za-z0-9_-]/', '', $msg['tag'] ?? 'cr'),
        ],
    ]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code;
}

// Does this seat have something to do? (Its move, its discard, or the counts
// and the next hand or rematch to agree to.)
function crNeeds(array $S, int $t): bool {
    if (in_array(true, $S['left'] ?? [], true)) return false;
    $ph = $S['phase'];
    if ($ph === 'discard') return !$S['tossed'][$t];
    if ($ph === 'peg') return (crPegNeeds($S['peg'])['p'] ?? -1) === $t;
    if ($ph === 'count' || $ph === 'over') return !$S['ready'][$t];
    return false;
}

function crCardName(int $c): string {
    return ['A', '2', '3', '4', '5', '6', '7', '8', '9', '10', 'J', 'Q', 'K'][$c % 13] . ['♠', '♥', '♦', '♣'][intdiv($c, 13)];
}

// After seat $mover's move, the words to tell seat $t, or null when there
// is nothing new for it to do. $before is the game before the move.
function crTurnMessage(?array $before, array $S, int $mover, array $names, int $t): ?string {
    $three = crN($S) === 3;
    $nameOf = fn($p) => ($names[$p] ?? '') !== '' ? $names[$p] : ($three ? 'A player' : 'Your opponent');
    $who = $nameOf($mover);
    $toss = $three ? 'a card' : 'two cards';
    $events = $S['events'] ?? [];
    $kinds = array_column($events, 'e');
    if (in_array('left', $kinds, true)) return "$who left the game.";
    if (in_array('joined', $kinds, true)) return "$who joined your game. Waiting for one more player.";
    if ($before && $before['phase'] === 'waiting') return "$who joined your game. Pick $toss for the crib.";
    if ($S['phase'] === 'over' && in_array('ready', $kinds, true)) return "$who wants a rematch.";
    if (!crNeeds($S, $t)) return null;
    $newHand = $before && $before['hand'] !== $S['hand'];
    if ($before && crNeeds($before, $t) && !$newHand && $before['phase'] === $S['phase']) return null;

    if ($S['phase'] === 'over') {
        $w = $S['winner'];
        return ($w === $t ? 'You won ' : $nameOf($w) . ' won ') . $S['scores'][$w] . ' to ' . $S['loser'] . '.';
    }
    if ($S['phase'] === 'discard') return "New hand. Pick $toss for the crib.";
    $parts = [];
    foreach ($events as $e) {
        if ($e['e'] === 'play' && $e['p'] === $mover) {
            $pts = implode(', ', array_map(fn($i) => strtolower($i['label']) . ' for ' . $i['pts'], $e['items']));
            $parts[] = "$who played " . crCardName($e['c']) . ($pts ? ": $pts." : '.');
        } elseif ($e['e'] === 'go' && $e['p'] === $mover) $parts[] = "$who says go.";
        elseif ($e['e'] === 'cut') $parts[] = 'Cut: ' . crCardName($e['c']) . '.';
    }
    if ($S['phase'] === 'count') $parts[] = 'Pegging is over. Count the hands.';
    else $parts[] = crPegNeeds($S['peg'])['kind'] === 'go' ? 'You can’t play: say go.' : 'Your turn.';
    return implode(' ', $parts);
}

// Tell each other seat what the move means for it, if anything. Runs after
// the answer has gone to the mover where PHP-FPM allows, so a slow push
// service never holds up the move.
function crNotify(PDO $pdo, array $row, ?array $before, array $S, int $mover): void {
    $names = [$row['name0'], $row['name1'], (string)($S['name2'] ?? '')];
    $texts = [];
    for ($t = 0; $t < crN($S); $t++) {
        if ($t === $mover) continue;
        $text = crTurnMessage($before, $S, $mover, $names, $t);
        if ($text !== null) $texts[$t] = $text;
    }
    if (!$texts) return;
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    foreach ($texts as $t => $text) {
        try {
            crPushSeat($pdo, (int)$row['id'], $t, ['title' => 'Cribbage', 'body' => $text, 'tag' => 'cr' . $row['code'], 'url' => '/cribbage.html?go=online']);
        } catch (Throwable $e) {}
    }
}

// GET ?action=cr_push_key
// The site's VAPID public key, which the page passes to the browser when it
// subscribes to turn notifications. Public by design. 503 if this host
// cannot make the key.
if ($method === 'GET' && $action === 'cr_push_key') {
    $v = crVapid($pdo);
    if (!$v) { http_response_code(503); echo json_encode(['error' => 'Notifications are not available.']); exit; }
    echo json_encode(['key' => $v['public']]);
    exit;
}

// POST ?action=cr_push  body: { code, sub: { endpoint, keys: { p256dh, auth } } } or { code, off: true }
// header: X-CR-Token
// Turns turn notifications on or off for this seat of a game. The
// subscription must point at a known push service. One per seat; a new one
// replaces the old.
if ($method === 'POST' && $action === 'cr_push') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $st = $pdo->prepare("SELECT * FROM cr_games WHERE code = ?");
    $st->execute([crCode($b['code'] ?? '')]);
    $row = $st->fetch();
    if (!$row) { http_response_code(404); echo json_encode(['error' => 'That game no longer exists.']); exit; }
    $me = crSeat($row);
    if (!empty($b['off'])) {
        $pdo->prepare("DELETE FROM cr_push WHERE game_id = ? AND seat = ?")->execute([$row['id'], $me]);
        echo json_encode(['on' => false]); exit;
    }
    $endpoint = (string)($b['sub']['endpoint'] ?? '');
    $p256dh = (string)($b['sub']['keys']['p256dh'] ?? '');
    $auth = (string)($b['sub']['keys']['auth'] ?? '');
    if (strlen($endpoint) > 1000 || !crPushHostOk($endpoint)
        || !preg_match('/^[A-Za-z0-9_-]{80,100}$/', $p256dh) || !preg_match('/^[A-Za-z0-9_-]{16,30}$/', $auth)) {
        http_response_code(400); echo json_encode(['error' => 'That is not a push subscription this site can use.']); exit;
    }
    $pdo->prepare("REPLACE INTO cr_push (game_id, seat, endpoint, p256dh, auth) VALUES (?, ?, ?, ?, ?)")
        ->execute([$row['id'], $me, $endpoint, $p256dh, $auth]);
    echo json_encode(['on' => true]);
    exit;
}

// ══════════════════════════════════════════════════════════════
// SHEEPSHEAD (online, four to six players, house rules)
// ══════════════════════════════════════════════════════════════
// The server runs the game: it shuffles, deals, checks every move, plays the
// bots and keeps the money, and sends each phone only its own cards. The
// house rules (the owner's, settled when the app was made) are:
//   4 players: 8 cards each, no blind, no picker. The players of the first
//     two jacks played are partners against the other two; one player who
//     plays both of them is alone against three. 60-60 is a push.
//   5 players: 6 each, 2 in the blind. Pick or pass from the dealer's left;
//     if everyone passes the dealer must pick. The partner is whoever holds
//     the jack of diamonds, kept secret until it is played. A picker who
//     holds it is alone, unless the dealer was forced to pick: then they may
//     go alone or call the next jack they do not hold (hearts, spades, clubs).
//   6 players: the joker is added as the top trump, 5 each, 3 in the blind.
//     The picker takes 2 of the 3 and the player on their left gets the
//     third; the picker buries 2 and that player buries 1. The picker rolls a
//     die for a partner: 1-5 count seats left from the picker, and 6 counts
//     as 1, so the picker's left is twice as likely. It never lands on the
//     picker; it can land on the dealer.
// The picker's side needs 61 of the 120 points. Buried cards count for the
// burier's side only if that side takes a trick. A losing side under 30
// points pays double (schneider), with none it pays triple (reinert). One
// payout is 25 cents, and each defender pays or gets one: with a partner,
// the partner's share is one and the picker's the rest; alone, the picker
// has them all. In 4-handed each loser pays one to the other side, and a
// lone player pays or gets one with each of the three. Everyone starts with
// $3 and can buy back in for $3 at any time.
// A card is two characters, rank (7 8 9 T J Q K A) and suit (C S H D), or
// 'ZZ' for the joker. tools/test-sheepshead.mjs plays thousands of bot hands
// through this block and checks the rules and the money.

// SH-ENGINE:START
const SH_UNIT = 25;     // cents per payout
const SH_STAKE = 300;   // cents to start with, and to buy back in
const SH_BOTS = ['Otto', 'Gus', 'Elsie', 'Marge', 'Lars', 'Hank', 'Dot', 'Vern'];

function shTrump(string $c): bool { return $c === 'ZZ' || $c[0] === 'Q' || $c[0] === 'J' || $c[1] === 'D'; }
function shSuit(string $c): string { return shTrump($c) ? 'T' : $c[1]; }
function shPts(string $c): int { return ['A' => 11, 'T' => 10, 'K' => 4, 'Q' => 3, 'J' => 2][$c[0]] ?? 0; }
// Rank within trump (65 and up) or within a fail suit (1-6). Higher wins.
function shPower(string $c): int {
    if ($c === 'ZZ') return 100;
    $so = ['C' => 3, 'S' => 2, 'H' => 1, 'D' => 0][$c[1]];
    if ($c[0] === 'Q') return 87 + $so;
    if ($c[0] === 'J') return 77 + $so;
    $ro = strpos('789KTA', $c[0]);
    return $c[1] === 'D' ? 65 + $ro : 1 + $ro;
}
function shCardName(string $c): string {
    if ($c === 'ZZ') return 'Joker';
    return ($c[0] === 'T' ? '10' : $c[0]) . ['C' => '♣', 'S' => '♠', 'H' => '♥', 'D' => '♦'][$c[1]];
}

function shDeck(int $n): array {
    $d = [];
    foreach (['C', 'S', 'H', 'D'] as $s) foreach (str_split('789TJQKA') as $r) $d[] = $r . $s;
    if ($n === 6) $d[] = 'ZZ';
    for ($i = count($d) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$d[$i], $d[$j]] = [$d[$j], $d[$i]]; }
    return $d;
}

// Hand order: trump high to low, then clubs, hearts, spades (so the colours
// alternate), each high to low.
function shSort(array $h): array {
    $k = fn($c) => shTrump($c) ? 1000 + shPower($c) : ['C' => 300, 'H' => 200, 'S' => 100][$c[1]] + shPower($c);
    usort($h, fn($a, $b) => $k($b) <=> $k($a));
    return $h;
}

// Must follow the suit led (trump is one suit); otherwise anything.
function shLegal(array $hand, array $trick): array {
    if (!$trick) return $hand;
    $led = shSuit($trick[0][1]);
    $same = array_values(array_filter($hand, fn($c) => shSuit($c) === $led));
    return $same ?: $hand;
}
function shBeats(string $a, string $b): bool {
    if (shTrump($a) !== shTrump($b)) return shTrump($a);
    return shSuit($a) === shSuit($b) && shPower($a) > shPower($b);
}
// The [seat, card] winning a trick so far.
function shTrickBest(array $trick): array {
    $best = $trick[0];
    foreach ($trick as $p) if (shBeats($p[1], $best[1])) $best = $p;
    return $best;
}
function shHandPts(array $cards): int { return array_sum(array_map('shPts', $cards)); }

function shNewState(string $name, string $tokHash, int $n): array {
    return [
        'n' => max(4, min(6, $n)), 'phase' => 'lobby', 'host' => 0, 'hn' => 0, 'dealer' => 0,
        'seats' => [shNewSeat($name, $tokHash)],
        'log' => [], 'ev' => null, 't' => microtime(true),
    ];
}
function shNewSeat(string $name, ?string $tokHash): array {
    return ['name' => $name, 'bot' => $tokHash === null, 'tok' => $tokHash, 'bal' => SH_STAKE, 'buy' => 0];
}

// Fill the empty seats with bots and deal the first hand.
function shStart(array &$S): void {
    $used = array_column($S['seats'], 'name');
    $pool = array_values(array_filter(SH_BOTS, fn($b) => !in_array($b, $used, true)));
    while (count($S['seats']) < $S['n']) $S['seats'][] = shNewSeat(array_shift($pool) ?? 'Bot', null);
    $S['dealer'] = random_int(0, $S['n'] - 1);
    $S['hn'] = 1;
    shDeal($S);
}

function shDeal(array &$S): void {
    $n = $S['n'];
    $d = shDeck($n);
    $each = [4 => 8, 5 => 6, 6 => 5][$n];
    $S['hands'] = [];
    for ($i = 0; $i < $n; $i++) $S['hands'][] = array_slice($d, $i * $each, $each);
    $S['blind'] = array_slice($d, $n * $each);
    foreach (['picker', 'pickTurn', 'pcard', 'partner', 'next', 'dice', 'last', 'res'] as $k) $S[$k] = null;
    $S['forced'] = false; $S['alone'] = false; $S['pknown'] = false;
    $S['buried'] = array_fill(0, $n, null);
    $S['trick'] = []; $S['jacks'] = [];
    $S['won'] = array_fill(0, $n, 0); $S['tk'] = array_fill(0, $n, 0);
    $S['ready'] = array_fill(0, $n, false);
    $first = ($S['dealer'] + 1) % $n;
    if ($n === 4) { $S['phase'] = 'play'; $S['turn'] = $first; }
    else { $S['phase'] = 'pick'; $S['pickTurn'] = $first; $S['turn'] = null; }
}

function shHolder(array $S, string $c): ?int {
    foreach ($S['hands'] as $i => $h) if (in_array($c, $h, true)) return $i;
    return null;
}
// The jack a forced picker holding the jack of diamonds may call instead.
function shCallJack(array $hand): ?string {
    foreach (['JH', 'JS', 'JC'] as $j) if (!in_array($j, $hand, true)) return $j;
    return null;
}
function shBuryCount(array $S, int $seat): int {
    if ($S['phase'] !== 'bury') return 0;
    if ($seat === $S['picker'] && $S['buried'][$seat] === null) return 2;
    if ($S['n'] === 6 && $seat === $S['next'] && $S['buried'][$seat] === null) return 1;
    return 0;
}

// Whose move it is: the seats the table is waiting on, with what each must do.
function shDue(array $S): array {
    switch ($S['phase']) {
        case 'lobby': return [$S['host'] => 'start'];
        case 'pick':  return [$S['pickTurn'] => 'pick'];
        case 'call':  return [$S['picker'] => 'call'];
        case 'take':  return [$S['picker'] => 'take'];
        case 'roll':  return [$S['picker'] => 'roll'];
        case 'bury':
            $o = [];
            foreach ($S['buried'] as $i => $b) if (shBuryCount($S, $i)) $o[$i] = 'bury';
            return $o;
        case 'play':  return [$S['turn'] => 'play'];
        case 'done':
            $o = [];
            foreach ($S['seats'] as $i => $p) if (!$p['bot'] && !$S['ready'][$i]) $o[$i] = 'next';
            return $o;
    }
    return [];
}

function shRemove(array &$hand, array $cards): void {
    foreach ($cards as $c) array_splice($hand, array_search($c, $hand, true), 1);
}

// One move by one seat. Returns null, or the reason it is refused.
function shMove(array &$S, int $me, array $b): ?string {
    $m = (string)($b['move'] ?? '');
    $n = $S['n'];
    $ph = $S['phase'];
    $isHost = $me === $S['host'];

    if ($m === 'buyin') {
        if ($ph === 'lobby' || $ph === 'ended') return 'Buy back in once the game is going.';
        $S['seats'][$me]['bal'] += SH_STAKE; $S['seats'][$me]['buy']++;
        $S['ev'] = ['e' => 'buyin', 'p' => $me];
        return null;
    }
    if ($m === 'end') {
        if (!$isHost) return 'Only the host can end the game.';
        $S['phase'] = 'ended'; $S['ev'] = ['e' => 'end'];
        return null;
    }
    if ($m === 'players') {
        if ($ph !== 'lobby' || !$isHost) return 'Only the host can change that, before the game starts.';
        $k = (int)($b['n'] ?? 0);
        if ($k < 4 || $k > 6) return 'Sheepshead here is for 4, 5 or 6 players.';
        if ($k < count($S['seats'])) return count($S['seats']) . ' people have already joined.';
        $S['n'] = $k;
        return null;
    }
    if ($m === 'start') {
        if ($ph !== 'lobby' || !$isHost) return 'Only the host can start the game.';
        shStart($S); $S['ev'] = ['e' => 'deal'];
        return null;
    }
    if ($m === 'bot') {
        // The host hands a seat whose player has wandered off to a bot.
        $t = (int)($b['seat'] ?? -1);
        if (!$isHost || $ph === 'lobby' || $t === $me || !isset($S['seats'][$t]) || $S['seats'][$t]['bot']) return 'Only the host can hand someone else’s seat to a bot.';
        $S['seats'][$t]['bot'] = true; $S['seats'][$t]['tok'] = null;
        if ($ph === 'done') $S['ready'][$t] = true;
        $S['ev'] = ['e' => 'bot', 'p' => $t];
        shMaybeNext($S);
        return null;
    }
    if ($m === 'leave') {
        shLeave($S, $me);
        return null;
    }
    if ($m === 'deal') {
        if ($ph !== 'done' || !$isHost) return 'Only the host can deal before everyone is ready.';
        shNextHand($S);
        return null;
    }

    $due = shDue($S);
    if (($due[$me] ?? null) === null) return 'It isn’t your move.';
    $kind = $due[$me];

    if ($kind === 'pick') {
        if ($m === 'pass') {
            if ($me === $S['dealer']) return 'Everyone passed, so the dealer has to pick.';
            $S['pickTurn'] = ($me + 1) % $n;
            $S['ev'] = ['e' => 'pass', 'p' => $me];
            return null;
        }
        if ($m !== 'pick') return 'Pick or pass.';
        $S['picker'] = $me; $S['pickTurn'] = null;
        $S['forced'] = $me === $S['dealer'];
        $S['ev'] = ['e' => 'pick', 'p' => $me, 'forced' => $S['forced']];
        if ($n === 6) { $S['phase'] = 'take'; return null; }
        $S['hands'][$me] = array_merge($S['hands'][$me], $S['blind']);
        $S['blind'] = [];
        $S['pcard'] = 'JD';
        if (in_array('JD', $S['hands'][$me], true)) {
            if ($S['forced'] && shCallJack($S['hands'][$me]) !== null) { $S['phase'] = 'call'; return null; }
            $S['alone'] = true;                 // secret until the jack of diamonds turns up
        } else {
            $S['partner'] = shHolder($S, 'JD');
        }
        $S['phase'] = 'bury';
        return null;
    }
    if ($kind === 'call') {
        if ($m !== 'call') return 'Go alone or call a jack.';
        if (!empty($b['alone'])) {
            $S['alone'] = true; $S['pknown'] = true; $S['pcard'] = null;
            $S['ev'] = ['e' => 'alone', 'p' => $me];
        } else {
            $j = shCallJack($S['hands'][$me]);
            $S['pcard'] = $j; $S['partner'] = shHolder($S, $j);
            $S['ev'] = ['e' => 'call', 'p' => $me, 'c' => $j];
        }
        $S['phase'] = 'bury';
        return null;
    }
    // The picker takes two of the three face-down blind cards without seeing
    // them, by position (at: two of 0, 1, 2); the third goes to the next seat.
    if ($kind === 'take') {
        $at = array_values(array_unique(array_map('intval', (array)($b['at'] ?? []))));
        if ($m !== 'take' || count($at) !== 2 || array_diff($at, array_keys($S['blind']))) return 'Take two cards from the blind.';
        $cards = [$S['blind'][$at[0]], $S['blind'][$at[1]]];
        $rest = array_values(array_diff($S['blind'], $cards));
        $S['next'] = ($me + 1) % $n;
        $S['hands'][$me] = array_merge($S['hands'][$me], $cards);
        $S['hands'][$S['next']] = array_merge($S['hands'][$S['next']], $rest);
        $S['blind'] = [];
        $S['phase'] = 'roll';
        $S['ev'] = ['e' => 'take', 'p' => $me, 'to' => $S['next']];
        return null;
    }
    if ($kind === 'roll') {
        if ($m !== 'roll') return 'Roll for your partner.';
        $r = random_int(1, 6);
        $p = ($me + ($r === 6 ? 1 : $r)) % $n;   // counted left from the picker
        $S['dice'] = $r; $S['partner'] = $p; $S['pknown'] = true;
        $S['phase'] = 'bury';
        $S['ev'] = ['e' => 'roll', 'p' => $me, 'r' => $r, 'to' => $p];
        return null;
    }
    if ($kind === 'bury') {
        $k = shBuryCount($S, $me);
        $cards = array_values(array_unique(array_map('strval', (array)($b['cards'] ?? []))));
        if ($m !== 'bury' || count($cards) !== $k || array_diff($cards, $S['hands'][$me])) return "Bury $k card" . ($k > 1 ? 's' : '') . '.';
        shRemove($S['hands'][$me], $cards);
        $S['buried'][$me] = $cards;
        $S['ev'] = ['e' => 'bury', 'p' => $me];
        if (!shDue($S)) { $S['phase'] = 'play'; $S['turn'] = ($S['dealer'] + 1) % $n; }
        return null;
    }
    if ($kind === 'play') {
        $c = (string)($b['card'] ?? '');
        if ($m !== 'play' || !in_array($c, $S['hands'][$me], true)) return 'Play a card from your hand.';
        if (!in_array($c, shLegal($S['hands'][$me], $S['trick']), true)) return 'You have to follow suit.';
        shRemove($S['hands'][$me], [$c]);
        $S['trick'][] = [$me, $c];
        if ($n === 4 && $c[0] === 'J') $S['jacks'][] = $me;
        if ($c === $S['pcard']) $S['pknown'] = true;
        $S['ev'] = ['e' => 'play', 'p' => $me, 'c' => $c];
        if (count($S['trick']) < $n) { $S['turn'] = ($me + 1) % $n; return null; }
        $w = shTrickBest($S['trick'])[0];
        $pts = shHandPts(array_column($S['trick'], 1));
        $S['won'][$w] += $pts; $S['tk'][$w]++;
        $S['last'] = ['cards' => $S['trick'], 'win' => $w, 'pts' => $pts];
        $S['trick'] = [];
        $S['turn'] = $w;
        $S['ev'] = ['e' => 'trick', 'p' => $me, 'c' => $c, 'w' => $w, 'pts' => $pts];
        if (!$S['hands'][$w]) shScore($S);
        return null;
    }
    if ($kind === 'next') {
        if ($m !== 'next') return 'Tap Next hand when you’re ready.';
        $S['ready'][$me] = true;
        shMaybeNext($S);
        return null;
    }
    return 'Unknown move.';
}

// Deal the next hand once every person at the table is ready (or the host
// says so: move 'deal').
function shMaybeNext(array &$S): void {
    if ($S['phase'] !== 'done' || shDue($S)) return;
    shNextHand($S);
}
function shNextHand(array &$S): void {
    foreach ($S['seats'] as &$p) if ($p['bot'] && $p['bal'] <= 0) { $p['bal'] += SH_STAKE; $p['buy']++; }
    unset($p);
    $S['dealer'] = ($S['dealer'] + 1) % $S['n'];
    $S['hn']++;
    shDeal($S);
    $S['ev'] = ['e' => 'deal'];
}

// A player leaves: in the lobby their seat goes; in a game a bot takes it
// over, keeping its money, and anyone can take it back by joining. When the
// host goes, the next person becomes host; when the last person goes, the
// game is over.
function shLeave(array &$S, int $me): void {
    if ($S['phase'] === 'lobby') {
        array_splice($S['seats'], $me, 1);
        $S['host'] = 0;
    } else {
        $S['seats'][$me]['bot'] = true; $S['seats'][$me]['tok'] = null;
        if ($S['phase'] === 'done') $S['ready'][$me] = true;
        if ($me === $S['host']) foreach ($S['seats'] as $i => $p) if (!$p['bot']) { $S['host'] = $i; break; }
    }
    $S['ev'] = ['e' => 'left', 'p' => $me];
    $humans = array_filter($S['seats'], fn($p) => !$p['bot']);
    if (!$humans) { $S['phase'] = 'ended'; return; }
    shMaybeNext($S);
}

// Count the hand, settle the money and log it.
function shScore(array &$S): void {
    $n = $S['n'];
    $res = ['push' => false, 'buried' => $S['buried']];
    $won = $S['won'];
    if ($n === 4) {
        $side = array_values(array_unique([$S['jacks'][0], $S['jacks'][1]]));
    } else {
        $side = [$S['picker']];
        if ($S['partner'] !== null) $side[] = $S['partner'];
    }
    $sideTricks = array_sum(array_map(fn($i) => $S['tk'][$i], $side));
    $pts = array_sum(array_map(fn($i) => $won[$i], $side));
    // Buried points go to the burier's side if it took a trick, else to the other.
    foreach ($S['buried'] as $i => $cards) {
        if (!$cards) continue;
        $onSide = in_array($i, $side, true);
        $tookTrick = $onSide ? $sideTricks > 0 : array_sum($S['tk']) - $sideTricks > 0;
        if ($onSide === $tookTrick) $pts += shHandPts($cards);
    }
    $other = 120 - $pts;
    $win = $pts >= 61;
    if ($n === 4 && $pts === 60) { $res['push'] = true; $mult = 0; }
    else { $lose = $win ? $other : $pts; $mult = $lose === 0 ? 3 : ($lose < 30 ? 2 : 1); }
    $sign = $win ? 1 : -1;
    $delta = array_fill(0, $n, 0);
    $u = SH_UNIT * $mult;
    if ($n === 4) {
        $lone = count($side) === 1;
        foreach (range(0, 3) as $i) {
            $mine = in_array($i, $side, true);
            $delta[$i] = ($mine ? $sign : -$sign) * $u * ($lone && $mine ? 3 : 1);
        }
    } else {
        $def = $n - count($side);
        foreach (range(0, $n - 1) as $i) if (!in_array($i, $side, true)) $delta[$i] = -$sign * $u;
        if ($S['partner'] !== null) { $delta[$S['partner']] = $sign * $u; $delta[$S['picker']] = $sign * $u * ($def - 1); }
        else $delta[$S['picker']] = $sign * $u * $def;
    }
    foreach ($delta as $i => $d) $S['seats'][$i]['bal'] += $d;
    $res += ['side' => $side, 'pts' => $pts, 'win' => $win, 'mult' => $mult, 'delta' => $delta,
             'picker' => $S['picker'], 'partner' => $S['partner'], 'alone' => $S['picker'] !== null && $S['partner'] === null,
             'forced' => $S['forced'], 'won' => $won, 'tk' => $S['tk']];
    $S['res'] = $res;
    $S['pknown'] = true;
    $S['phase'] = 'done';
    foreach ($S['seats'] as $i => $p) $S['ready'][$i] = $p['bot'];
    $S['log'][] = [
        'hn' => $S['hn'], 'dealer' => $S['dealer'], 'picker' => $S['picker'], 'partner' => $S['partner'],
        'alone' => $res['alone'], 'forced' => $S['forced'], 'side' => $side, 'pts' => $pts, 'win' => $win,
        'mult' => $mult, 'push' => $res['push'], 'delta' => $delta,
        'bal' => array_column($S['seats'], 'bal'), 'buy' => array_column($S['seats'], 'buy'),
    ];
}

// ── Bots ──
// Simple, honest players: they see only their own cards and what has been
// played, and know their partner only when a real player would.

function shStrength(array $hand): array {
    $s = 0; $t = 0;
    foreach ($hand as $c) {
        if (shTrump($c)) { $t++; $s += $c === 'ZZ' ? 4 : ($c[0] === 'Q' ? 3 : ($c[0] === 'J' ? 2 : 1)); }
        elseif ($c[0] === 'A') $s += 1;
    }
    return [$s, $t];
}

// Is $other on $me's side, as far as $me can know?
function shKnownFriend(array $S, int $me, int $other): bool {
    if ($me === $other) return true;
    if ($S['n'] === 4) {
        if (count($S['jacks']) < 2) return false;
        $side = array_unique([$S['jacks'][0], $S['jacks'][1]]);
        return in_array($me, $side, true) === in_array($other, $side, true);
    }
    $pk = $S['picker'];
    $iAmPartner = $me === $S['partner'];
    if ($me === $pk) return $S['pknown'] && $other === $S['partner'];
    if ($iAmPartner) return $other === $pk;
    // A defender: everyone but the picker and the partner, once known.
    return $other !== $pk && $S['pknown'] && $other !== $S['partner'];
}
function shOnPickerSide(array $S, int $me): bool {
    if ($S['n'] === 4) {
        $jacks = count(array_filter($S['hands'][$me], fn($c) => $c[0] === 'J'));
        return $jacks >= 1 || in_array($me, array_slice($S['jacks'], 0, 2), true);
    }
    return $me === $S['picker'] || $me === $S['partner'];
}

function shBotBury(array $hand, int $k): array {
    $count = [];
    foreach ($hand as $c) if (!shTrump($c)) $count[$c[1]] = ($count[$c[1]] ?? 0) + 1;
    $score = [];
    foreach ($hand as $c) {
        if (shTrump($c)) { $score[$c] = -200 + shPower($c); continue; }  // only if nothing else
        $v = $c[0] === 'A' ? -20 : shPts($c) * 2;
        if ($count[$c[1]] === 1) $v += 6;                                 // leaves a void
        $score[$c] = $v - shPower($c) / 10;
    }
    arsort($score);
    return array_slice(array_keys($score), 0, $k);
}

function shBotPlay(array $S, int $me): string {
    $hand = $S['hands'][$me];
    $legal = shLegal($hand, $S['trick']);
    if (count($legal) === 1) return $legal[0];
    $byPower = fn($a, $b) => shPower($a) <=> shPower($b);
    $low = function ($cards) use ($byPower) {   // least points, then weakest; trump last
        usort($cards, fn($a, $b) => [shTrump($a), shPts($a), shPower($a)] <=> [shTrump($b), shPts($b), shPower($b)]);
        return $cards[0];
    };
    if (!$S['trick']) {
        $trumps = array_values(array_filter($legal, 'shTrump'));
        $fail = array_values(array_filter($legal, fn($c) => !shTrump($c)));
        if (shOnPickerSide($S, $me) && count($trumps) >= 2) { usort($trumps, $byPower); return end($trumps); }
        foreach ($fail as $c) if ($c[0] === 'A') return $c;
        return $fail ? $low($fail) : $low($trumps);
    }
    [$ws, $wc] = shTrickBest($S['trick']);
    $last = count($S['trick']) === $S['n'] - 1;
    if (shKnownFriend($S, $me, $ws) && ($last || shPower($wc) >= 87)) {
        // Partner has it: give them points, but not a high trump.
        usort($legal, fn($a, $b) => [shPts($b) - (shTrump($b) && shPower($b) >= 77 ? 30 : 0), -shPower($b)]
                                  <=> [shPts($a) - (shTrump($a) && shPower($a) >= 77 ? 30 : 0), -shPower($a)]);
        return $legal[0];
    }
    $beat = array_values(array_filter($legal, fn($c) => shBeats($c, $wc)));
    $trickPts = shHandPts(array_column($S['trick'], 1));
    if ($beat && !shKnownFriend($S, $me, $ws) && ($last || $trickPts > 0 || shOnPickerSide($S, $me))) {
        usort($beat, $byPower);
        return $last ? $beat[0] : end($beat);
    }
    return $low($legal);
}

// The one move a bot at seat $me makes now.
function shBotMove(array $S, int $me, string $kind): array {
    $hand = $S['hands'][$me];
    switch ($kind) {
        case 'pick':
            if ($me === $S['dealer']) return ['move' => 'pick'];
            [$s, $t] = shStrength($hand);
            $h = count($hand);
            $go = ($S['n'] === 5 ? ($t >= 4 && $s >= 8) : ($t >= 3 && $s >= 7)) || $t >= $h - 1;
            return ['move' => $go ? 'pick' : 'pass'];
        case 'call':
            return ['move' => 'call', 'alone' => shStrength($hand)[0] >= 16];
        case 'take':   // blind, like a person: two positions at random
            $k = array_keys($S['blind']); shuffle($k);
            return ['move' => 'take', 'at' => array_slice($k, 0, 2)];
        case 'roll':
            return ['move' => 'roll'];
        case 'bury':
            return ['move' => 'bury', 'cards' => shBotBury($hand, shBuryCount($S, $me))];
        case 'play':
            return ['move' => 'play', 'card' => shBotPlay($S, $me)];
    }
    return ['move' => 'next'];
}

// The bot that is due to move, if any, and what it must do.
function shBotDue(array $S): ?array {
    if (in_array($S['phase'], ['lobby', 'done', 'ended'], true)) return null;
    foreach (shDue($S) as $seat => $kind) if ($S['seats'][$seat]['bot']) return [$seat, $kind];
    return null;
}
// How long a bot waits before moving, so people can follow the play: longer
// after a trick is taken, so everyone sees who took it.
function shBotDelay(array $S): float {
    $e = $S['ev']['e'] ?? '';
    if ($e === 'trick') return 2.2;
    if ($e === 'deal') return 1.5;
    return 1.0;
}
// SH-ENGINE:END

// The game as one seat may see it, or as the TV sees it ($me null): no one
// else's cards, the blind only to the picker choosing from it, and who the
// hidden partner is only once a real player would know.
function shView(array $row, array $S, ?int $me): array {
    $ph = $S['phase'];
    $seats = [];
    foreach ($S['seats'] as $i => $p) {
        $seats[] = ['name' => $p['name'], 'bot' => $p['bot'], 'bal' => $p['bal'], 'buy' => $p['buy'],
                    'cards' => isset($S['hands'][$i]) ? count($S['hands'][$i]) : 0, 'tk' => $S['tk'][$i] ?? 0];
    }
    $due = shDue($S);
    $v = [
        'code' => $row['code'], 'v' => (int)$row['version'], 'me' => $me, 'n' => $S['n'], 'phase' => $ph,
        'host' => $S['host'], 'hn' => $S['hn'], 'dealer' => $S['dealer'], 'seats' => $seats,
        'due' => (object)$due, 'ev' => $S['ev'], 'log' => $S['log'],
        'bot' => shBotDue($S) !== null,
    ];
    if ($ph === 'lobby' || !isset($S['hands'])) return $v;
    $knowsPartner = $S['pknown'] || ($me !== null && $me === $S['partner']);
    $v += [
        'picker' => $S['picker'], 'forced' => $S['forced'], 'pickTurn' => $S['pickTurn'],
        'pcard' => $S['pcard'], 'partner' => $knowsPartner ? $S['partner'] : null,
        'alone' => $S['pknown'] ? $S['alone'] : false, 'pknown' => $S['pknown'],
        'next' => $S['next'], 'dice' => $S['dice'], 'turn' => $S['turn'],
        'trick' => $S['trick'], 'last' => $S['last'], 'jacks' => $S['jacks'],
        'blindCount' => count($S['blind']), 'res' => $ph === 'done' || $ph === 'ended' ? $S['res'] : null,
        'ready' => $S['ready'],
    ];
    if ($me === null || !isset($S['hands'][$me])) return $v;
    $hand = $S['hands'][$me];
    $v['mine'] = shSort($hand);
    $v['need'] = $due[$me] ?? null;
    $v['legal'] = ($due[$me] ?? null) === 'play' ? shLegal($hand, $S['trick']) : [];
    $v['buried'] = $S['buried'][$me];
    $v['buryCount'] = shBuryCount($S, $me);
    if ($ph === 'call' && $me === $S['picker']) $v['callJack'] = shCallJack($hand);
    return $v;
}

function shName($s): string {
    return mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F<>]/u', '', (string)$s)), 0, 16);
}
function shCode($s): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)$s)); }
function shErr(int $code, string $msg, array $extra = []): void {
    http_response_code($code); echo json_encode(['error' => $msg] + $extra); exit;
}

// Which seat the X-SH-Token header holds in this game, or answer 401.
function shSeat(array $S): int {
    $h = hash('sha256', (string)($_SERVER['HTTP_X_SH_TOKEN'] ?? ''));
    foreach ($S['seats'] as $i => $p) if ($p['tok'] !== null && hash_equals($p['tok'], $h)) return $i;
    shErr(401, 'This device is not playing in that game.');
}

// Caps making and joining games per address per hour; joins are capped too
// so codes cannot be guessed at speed.
function shLimit(PDO $pdo, string $kind, int $max): void {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $pdo->exec("DELETE FROM sh_log WHERE created_at < NOW() - INTERVAL 1 DAY");
    $st = $pdo->prepare("SELECT COUNT(*) FROM sh_log WHERE ip = ? AND kind = ? AND created_at > NOW() - INTERVAL 1 HOUR");
    $st->execute([$ip, $kind]);
    if ((int)$st->fetchColumn() >= $max) shErr(429, 'Too many tries from here this hour. Try again later.');
    $pdo->prepare("INSERT INTO sh_log (ip, kind) VALUES (?, ?)")->execute([$ip, $kind]);
}

// Lets a due bot make its move, if it has waited long enough. Bots move only
// when somebody looks (a phone's poll or the TV's), one move per look, which
// paces them without anything running on the server between requests. The
// first check is a plain read, so a poll with no bot to move takes no lock.
function shTick(PDO $pdo, string $code): void {
    $st = $pdo->prepare("SELECT state FROM sh_games WHERE code = ?");
    $st->execute([$code]);
    $raw = $st->fetchColumn();
    if (!$raw) return;
    $S = json_decode($raw, true);
    if (!shBotDue($S) || microtime(true) - $S['t'] < shBotDelay($S)) return;
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT * FROM sh_games WHERE code = ? FOR UPDATE");
    $st->execute([$code]);
    $row = $st->fetch();
    $S = json_decode($row['state'], true);
    $due = shBotDue($S);
    if (!$due || microtime(true) - $S['t'] < shBotDelay($S)) { $pdo->rollBack(); return; }
    $before = $S;
    if (shMove($S, $due[0], shBotMove($S, $due[0], $due[1])) !== null) { $pdo->rollBack(); return; }
    shSave($pdo, $row, $S);
    $pdo->commit();
    $GLOBALS['sh_after'] = [$row, $before, $S];
}

function shSave(PDO $pdo, array &$row, array &$S): void {
    $S['t'] = microtime(true);
    $row['state'] = json_encode($S, JSON_UNESCAPED_UNICODE);
    $row['version'] = (int)$row['version'] + 1;
    $pdo->prepare("UPDATE sh_games SET state = ?, version = ? WHERE id = ?")->execute([$row['state'], $row['version'], $row['id']]);
}

// What to tell a person who has just been handed something to do.
function shTurnText(array $S, string $kind): ?string {
    switch ($kind) {
        case 'pick': return $S['pickTurn'] === $S['dealer'] && $S['n'] > 4 ? 'Everyone passed. You have to pick.' : 'Your call: pick or pass.';
        case 'call': return 'You were forced to pick and hold the J♦. Go alone or call a jack.';
        case 'take': return 'You picked. Take two blind cards, unseen.';
        case 'roll': return 'Roll for your partner.';
        case 'play': return 'Your turn to play.';
    }
    return null;
}

// After a change, tell each person who now has a move to make, and did not
// before, through their push subscription if they have one. Runs after the
// answer has gone where PHP-FPM allows, so a slow push service never holds
// up the game.
function shNotify(PDO $pdo, array $row, array $before, array $S): void {
    $was = shDue($before);
    $send = [];
    foreach (shDue($S) as $seat => $kind) {
        if ($S['seats'][$seat]['bot'] || $kind === 'next' || $kind === 'start') continue;
        if (($was[$seat] ?? null) === $kind && $before['hn'] === $S['hn']) continue;
        $k = shBuryCount($S, $seat);
        $text = $kind === 'bury' ? "Bury $k card" . ($k > 1 ? 's.' : '.') : shTurnText($S, $kind);
        if ($text !== null) $send[$seat] = $text;
    }
    if (!$send) return;
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    foreach ($send as $seat => $text) {
        try {
            $st = $pdo->prepare("SELECT * FROM sh_push WHERE game_id = ? AND seat = ?");
            $st->execute([$row['id'], $seat]);
            $sub = $st->fetch();
            if (!$sub) continue;
            $code = crPushSend($pdo, $sub, ['title' => 'Sheepshead', 'body' => $text, 'tag' => 'sh' . $row['code'],
                                            'url' => '/sheepshead.html', 'icon' => '/icons/sheepshead-192.png']);
            if ($code === 404 || $code === 410) $pdo->prepare("DELETE FROM sh_push WHERE game_id = ? AND seat = ?")->execute([$row['id'], $seat]);
        } catch (Throwable $e) {}
    }
}

// POST ?action=sh_new  body: { name, n }
// Starts a Sheepshead game for n players (4-6) and takes the first seat, as
// host. Answers the game's four-digit code (siteCode), which others join with, and
// a seat token the page keeps and sends as X-SH-Token from then on. No
// account: losing the token means losing the seat (a bot keeps it warm, and
// joining again takes it back). Capped at 20 games per address per hour.
if ($method === 'POST' && $action === 'sh_new') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $name = shName($b['name'] ?? '');
    if ($name === '') shErr(400, 'Pick a name first.');
    shLimit($pdo, 'new', 20);
    $pdo->exec("DELETE FROM sh_games WHERE updated_at < NOW() - INTERVAL 60 DAY");
    $pdo->exec("DELETE FROM sh_push WHERE game_id NOT IN (SELECT id FROM sh_games)");
    $token = bin2hex(random_bytes(16));
    $S = shNewState($name, hash('sha256', $token), (int)($b['n'] ?? 5));
    for ($try = 0; ; $try++) {
        $code = siteCode($pdo);
        try {
            $pdo->prepare("INSERT INTO sh_games (code, state) VALUES (?, ?)")->execute([$code, json_encode($S, JSON_UNESCAPED_UNICODE)]);
            break;
        } catch (PDOException $e) {
            if ($try >= 4) throw $e;                 // a duplicate code, five times running
        }
    }
    $st = $pdo->prepare("SELECT * FROM sh_games WHERE code = ?");
    $st->execute([$code]);
    $row = $st->fetch();
    echo json_encode(['token' => $token, 'state' => shView($row, $S, 0)]);
    exit;
}

// POST ?action=sh_join  body: { code, name }
// Takes a seat in a game from its code (or the link in the TV's QR code).
// Before the game starts it is a new seat; once it has started, it is a seat
// a bot is playing, whose cards and money the newcomer takes over. A game
// with every seat held by a person answers 409. Capped at 30 tries per
// address per hour, so codes cannot be guessed at speed.
if ($method === 'POST' && $action === 'sh_join') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $name = shName($b['name'] ?? '');
    if ($name === '') shErr(400, 'Pick a name first.');
    shLimit($pdo, 'join', 30);
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT * FROM sh_games WHERE code = ? FOR UPDATE");
    $st->execute([shCode($b['code'] ?? '')]);
    $row = $st->fetch();
    if (!$row) { $pdo->rollBack(); shErr(404, 'No game with that code.'); }
    $S = json_decode($row['state'], true);
    if ($S['phase'] === 'ended') { $pdo->rollBack(); shErr(409, 'That game is over.'); }
    $token = bin2hex(random_bytes(16));
    $before = $S;
    if ($S['phase'] === 'lobby') {
        if (count($S['seats']) >= $S['n']) { $pdo->rollBack(); shErr(409, 'That game is full. The host can make room for up to 6.'); }
        $S['seats'][] = shNewSeat($name, hash('sha256', $token));
        $me = count($S['seats']) - 1;
    } else {
        $me = null;
        foreach ($S['seats'] as $i => $p) if ($p['bot']) { $me = $i; break; }
        if ($me === null) { $pdo->rollBack(); shErr(409, 'Every seat in that game is taken.'); }
        $S['seats'][$me]['bot'] = false;
        $S['seats'][$me]['name'] = $name;
        $S['seats'][$me]['tok'] = hash('sha256', $token);
        if ($S['phase'] === 'done') $S['ready'][$me] = false;
    }
    $S['ev'] = ['e' => 'join', 'p' => $me];
    shSave($pdo, $row, $S);
    $pdo->commit();
    echo json_encode(['token' => $token, 'state' => shView($row, $S, $me)]);
    shNotify($pdo, $row, $before, $S);
    exit;
}

// GET ?action=sh_state&code=X&v=N  header: X-SH-Token
// The game as this seat sees it. Phones poll this; each poll may let a due
// bot move first (shTick). If the game is still at version N it answers only
// {v, same: true}, and that poll is left out of the an_api request counts,
// which polling would otherwise swamp.
if ($method === 'GET' && $action === 'sh_state') {
    $code = shCode($_GET['code'] ?? '');
    shTick($pdo, $code);
    $st = $pdo->prepare("SELECT * FROM sh_games WHERE code = ?");
    $st->execute([$code]);
    $row = $st->fetch();
    if (!$row) shErr(404, 'That game no longer exists.');
    $S = json_decode($row['state'], true);
    $me = shSeat($S);
    if ((int)($_GET['v'] ?? -1) === (int)$row['version']) {
        $an_skip = true;
        echo json_encode(['v' => (int)$row['version'], 'same' => true]);
    } else {
        echo json_encode(shView($row, $S, $me));
    }
    if (!empty($GLOBALS['sh_after'])) shNotify($pdo, ...$GLOBALS['sh_after']);
    exit;
}

// GET ?action=sh_watch&code=X&v=N
// The table as the TV shows it: everything everyone can see, and no one's
// cards. Open to anyone with the code, which is the same code that joins
// the game. Polls like sh_state, and lets a due bot move the same way.
if ($method === 'GET' && $action === 'sh_watch') {
    $code = shCode($_GET['code'] ?? '');
    shTick($pdo, $code);
    $st = $pdo->prepare("SELECT * FROM sh_games WHERE code = ?");
    $st->execute([$code]);
    $row = $st->fetch();
    if (!$row) shErr(404, 'That game no longer exists.');
    if ((int)($_GET['v'] ?? -1) === (int)$row['version']) {
        $an_skip = true;
        echo json_encode(['v' => (int)$row['version'], 'same' => true]);
    } else {
        echo json_encode(shView($row, json_decode($row['state'], true), null));
    }
    if (!empty($GLOBALS['sh_after'])) shNotify($pdo, ...$GLOBALS['sh_after']);
    exit;
}

// POST ?action=sh_move  body: { code, move, card?, cards?, at?, alone?, n?, seat? }  header: X-SH-Token
// One move: pick, pass, call (alone or the next jack), take (at: two of the
// three face-down blind cards, 6-handed), roll, bury (cards), play (card), next (ready for the
// next hand), buyin, leave; and for the host: players (n, in the lobby),
// start, deal (without waiting for everyone), bot (hand a seat to a bot)
// and end. The server checks it is this seat's move and legal. Answers the
// new state, or 409 with the reason and the current state, so the page can
// catch up. Then tells anyone it hands a move to (shNotify).
if ($method === 'POST' && $action === 'sh_move') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT * FROM sh_games WHERE code = ? FOR UPDATE");
    $st->execute([shCode($b['code'] ?? '')]);
    $row = $st->fetch();
    if (!$row) { $pdo->rollBack(); shErr(404, 'That game no longer exists.'); }
    $S = json_decode($row['state'], true);
    $me = shSeat($S);
    $before = $S;
    $err = shMove($S, $me, $b);
    if ($err !== null) { $pdo->rollBack(); shErr(409, $err, ['state' => shView($row, $before, $me)]); }
    shSave($pdo, $row, $S);
    $pdo->commit();
    if (($b['move'] ?? '') === 'leave') {
        $pdo->prepare("DELETE FROM sh_push WHERE game_id = ? AND seat = ?")->execute([$row['id'], $me]);
        echo json_encode(['left' => true]);
    } else {
        echo json_encode(shView($row, $S, $me));
    }
    shNotify($pdo, $row, $before, $S);
    exit;
}

// POST ?action=sh_push  body: { code, sub: { endpoint, keys: { p256dh, auth } } } or { code, off: true }
// header: X-SH-Token
// Turns turn notifications on or off for this seat of a game. The page gets
// the key to subscribe with from cr_push_key, which Cribbage shares. The
// subscription must point at a known push service. One per seat.
if ($method === 'POST' && $action === 'sh_push') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $st = $pdo->prepare("SELECT * FROM sh_games WHERE code = ?");
    $st->execute([shCode($b['code'] ?? '')]);
    $row = $st->fetch();
    if (!$row) shErr(404, 'That game no longer exists.');
    $me = shSeat(json_decode($row['state'], true));
    if (!empty($b['off'])) {
        $pdo->prepare("DELETE FROM sh_push WHERE game_id = ? AND seat = ?")->execute([$row['id'], $me]);
        echo json_encode(['on' => false]); exit;
    }
    $endpoint = (string)($b['sub']['endpoint'] ?? '');
    $p256dh = (string)($b['sub']['keys']['p256dh'] ?? '');
    $auth = (string)($b['sub']['keys']['auth'] ?? '');
    if (strlen($endpoint) > 1000 || !crPushHostOk($endpoint)
        || !preg_match('/^[A-Za-z0-9_-]{80,100}$/', $p256dh) || !preg_match('/^[A-Za-z0-9_-]{16,30}$/', $auth)) {
        shErr(400, 'That is not a push subscription this site can use.');
    }
    $pdo->prepare("REPLACE INTO sh_push (game_id, seat, endpoint, p256dh, auth) VALUES (?, ?, ?, ?, ?)")
        ->execute([$row['id'], $me, $endpoint, $p256dh, $auth]);
    echo json_encode(['on' => true]);
    exit;
}

// ══════════════════════════════════════════════════════════════
// SETTLERS OF SILICON (online, three or four players)
// ══════════════════════════════════════════════════════════════
// The server runs online games: it lays out the board, rolls, holds every
// hand, checks every move and sends each player only their own cards. Empty
// seats are played by bots, which move when somebody looks (stTick), as in
// Sheepshead. The rules are a port of the ENGINE block in settlers.html, kept
// function for function; tools/test-settlers.mjs plays whole games through
// both and fails if they ever disagree.
// The game document ($D) holds the seats and, once started, G: the engine's
// own state, in the same shape the page uses. Resources are numbered
// 0 land, 1 power, 2 water, 3 influence, 4 chips.

// ST-ENGINE:START
const ST_COST = ['pipe' => [1,1,0,0,0], 'dc' => [1,1,1,1,0], 'campus' => [0,0,0,2,3], 'card' => [0,0,1,1,1]];
const ST_RES = ['land', 'power', 'water', 'influence', 'chips'];
const ST_WIN = 10;

// Every random choice goes through here, so a test can replay another game's.
function stRand(): float {
    if (isset($GLOBALS['st_seq'])) return array_shift($GLOBALS['st_seq']) ?? throw new RuntimeException('out of random numbers');
    return random_int(0, 999999999) / 1000000000;
}
function stRnd(int $n): int { return (int)floor(stRand() * $n); }
function stShuffle(array $a): array {
    for ($i = count($a) - 1; $i > 0; $i--) { $j = stRnd($i + 1); [$a[$i], $a[$j]] = [$a[$j], $a[$i]]; }
    return $a;
}
function stPips(int $n): int { return $n ? 6 - abs(7 - $n) : 0; }

// The board's shape: 19 tiles, 54 corners, 72 sides, and the sides with docks.
function stBoard(): array {
    static $B = null;
    if ($B) return $B;
    $H = $V = $E = $vk = $ek = [];
    for ($r = -2; $r <= 2; $r++) for ($q = max(-2, -2 - $r); $q <= min(2, 2 - $r); $q++) $H[] = ['x' => sqrt(3) * ($q + $r / 2), 'y' => 1.5 * $r, 'v' => [], 'e' => []];
    foreach ($H as $hi => $h) {
        for ($i = 0; $i < 6; $i++) {
            $a = M_PI / 180 * (60 * $i - 90); $x = $h['x'] + cos($a); $y = $h['y'] + sin($a);
            $k = (int)round($x * 50) . ',' . (int)round($y * 50);
            if (!isset($vk[$k])) { $vk[$k] = count($V); $V[] = ['x' => $x, 'y' => $y, 'h' => [], 'e' => [], 'n' => []]; }
            $H[$hi]['v'][] = $vk[$k]; $V[$vk[$k]]['h'][] = $hi;
        }
        for ($i = 0; $i < 6; $i++) {
            $a = $H[$hi]['v'][$i]; $b = $H[$hi]['v'][($i + 1) % 6]; $k = min($a, $b) . '-' . max($a, $b);
            if (!isset($ek[$k])) { $ek[$k] = $n = count($E); $E[] = ['a' => $a, 'b' => $b, 'h' => []]; $V[$a]['e'][] = $n; $V[$b]['e'][] = $n; $V[$a]['n'][] = $b; $V[$b]['n'][] = $a; }
            $H[$hi]['e'][] = $ek[$k]; $E[$ek[$k]]['h'][] = $hi;
        }
    }
    $coast = [];
    foreach ($E as $i => $e) if (count($e['h']) === 1) $coast[] = ['i' => $i, 'a' => atan2(($V[$e['a']]['y'] + $V[$e['b']]['y']) / 2, ($V[$e['a']]['x'] + $V[$e['b']]['x']) / 2)];
    usort($coast, fn($p, $q) => $p['a'] <=> $q['a']);
    return $B = ['hexes' => $H, 'verts' => $V, 'edges' => $E, 'docks' => array_map(fn($i) => $coast[$i]['i'], [0, 3, 7, 10, 13, 17, 20, 23, 27])];
}
function stNear(int $a, int $b): bool { $H = stBoard()['hexes']; return $a !== $b && (bool)array_intersect($H[$a]['v'], $H[$b]['v']); }

// $players: [{ name, bot }]
function stNewGame(array $players): array {
    $n = count($players); $first = stRnd($n);
    $tiles = stShuffle([0,0,0, 1,1,1,1, 2,2,2,2, 3,3,3,3, 4,4,4, -1]);
    do { // no two of the busiest numbers, 6 and 8, side by side
        $pool = stShuffle([2,3,3,4,4,5,5,6,6,8,8,9,9,10,10,11,11,12]);
        $nums = array_map(function ($t) use (&$pool) { return $t < 0 ? 0 : array_pop($pool); }, $tiles);
        $hot = array_keys(array_filter($nums, fn($x) => $x === 6 || $x === 8)); $bad = false;
        foreach ($hot as $i) foreach ($hot as $j) if (stNear($i, $j)) $bad = true;
    } while ($bad);
    $kinds = stShuffle([0,1,2,3,4,-1,-1,-1,-1]);
    $deck = stShuffle(array_merge(array_fill(0, 14, 'lobby'), ['permit', 'permit', 'bailout', 'bailout', 'corner', 'corner'], array_fill(0, 5, 'press')));
    $order = array_map(fn($i) => ($first + $i) % $n, range(0, $n - 1));
    return ['v' => 1, 'tiles' => $tiles, 'nums' => $nums, 'docks' => array_map(fn($e, $k) => ['e' => $e, 'k' => $k], stBoard()['docks'], $kinds),
        'protest' => array_search(-1, $tiles, true), 'bank' => [19,19,19,19,19], 'deck' => $deck,
        'P' => array_map(fn($p) => $p + ['res' => [0,0,0,0,0], 'cards' => [], 'fresh' => [], 'lobby' => 0, 'pipes' => [], 'dcs' => [], 'campuses' => []], $players),
        'order' => array_merge($order, array_reverse($order)), 'step' => 0, 'last' => null, 'turn' => $order[0], 'phase' => 'setup', 'dice' => null, 'owe' => [],
        'back' => null, 'free' => 0, 'used' => false, 'offers' => 0, 'longest' => null, 'biggest' => null, 'turns' => 0, 'winner' => null, 'ln' => 0, 'log' => []];
}
function stSay(array &$S, int $p, string $k, array $d = []): void {
    $S['log'][] = ['i' => ++$S['ln'], 'p' => $p, 'k' => $k] + $d;
    if (count($S['log']) > 60) array_shift($S['log']);
}
function stOwner(array $S, int $v): int { foreach ($S['P'] as $i => $p) if (in_array($v, $p['dcs'], true) || in_array($v, $p['campuses'], true)) return $i; return -1; }
function stPipeOwner(array $S, int $e): int { foreach ($S['P'] as $i => $p) if (in_array($e, $p['pipes'], true)) return $i; return -1; }
function stHas(array $p, array $c): bool { foreach ($c as $i => $n) if ($p['res'][$i] < $n) return false; return true; }
function stPay(array &$S, int $pi, array $c): void { foreach ($c as $i => $n) { $S['P'][$pi]['res'][$i] -= $n; $S['bank'][$i] += $n; } }
function stOpen(array $S, int $v): bool {
    if (stOwner($S, $v) >= 0) return false;
    foreach (stBoard()['verts'][$v]['n'] as $u) if (stOwner($S, $u) >= 0) return false;
    return true;
}
function stSpots(array $S, int $pi): array {
    $out = [];
    foreach (stBoard()['verts'] as $v => $x) if (($S['phase'] === 'setup' || array_intersect($x['e'], $S['P'][$pi]['pipes'])) && stOpen($S, $v)) $out[] = $v;
    return $out;
}
function stPipeSpots(array $S, int $pi): array {
    $B = stBoard(); $out = []; $mine = $S['P'][$pi]['pipes'];
    foreach ($B['edges'] as $e => $x) {
        if (stPipeOwner($S, $e) >= 0) continue;
        if ($S['phase'] === 'setup') { if ($x['a'] === $S['last'] || $x['b'] === $S['last']) $out[] = $e; continue; }
        foreach ([$x['a'], $x['b']] as $v) { $o = stOwner($S, $v); if ($o === $pi || ($o < 0 && array_intersect($B['verts'][$v]['e'], $mine))) { $out[] = $e; break; } }
    }
    return $out;
}
function stRate(array $S, int $pi, int $r): int {
    $E = stBoard()['edges']; $k = 4;
    foreach ($S['docks'] as $d) if (stOwner($S, $E[$d['e']]['a']) === $pi || stOwner($S, $E[$d['e']]['b']) === $pi) $k = min($k, $d['k'] === $r ? 2 : ($d['k'] === -1 ? 3 : 4));
    return $k;
}
function stPoints(array $S, int $pi, bool $hidden = true): int {
    $p = $S['P'][$pi];
    return count($p['dcs']) + 2 * count($p['campuses']) + ($S['longest'] === $pi ? 2 : 0) + ($S['biggest'] === $pi ? 2 : 0)
        + ($hidden ? count(array_keys(array_merge($p['cards'], $p['fresh']), 'press', true)) : 0);
}
function stRun(array $S, int $pi): int { // longest unbroken pipeline; another player's building cuts it
    $B = stBoard(); $mine = array_flip($S['P'][$pi]['pipes']); $own = []; $best = 0; $seen = []; $from = [];
    foreach ($S['P'][$pi]['pipes'] as $e) foreach (['a', 'b'] as $k) { $v = $B['edges'][$e][$k]; $from[$v] = true; $own[$v] ??= stOwner($S, $v); }
    $go = function (int $v, int $n) use (&$go, &$best, &$seen, $B, $mine, $own, $pi) {
        $best = max($best, $n);
        if ($n && $own[$v] >= 0 && $own[$v] !== $pi) return;
        foreach ($B['verts'][$v]['e'] as $e) if (isset($mine[$e]) && !isset($seen[$e])) { $seen[$e] = 1; $x = $B['edges'][$e]; $go($x['a'] === $v ? $x['b'] : $x['a'], $n + 1); unset($seen[$e]); }
    };
    foreach (array_keys($from) as $v) $go($v, 0);
    return $best;
}
function stAwards(array &$S): void {
    $len = []; foreach ($S['P'] as $i => $_) $len[] = stRun($S, $i);
    $top = max($len); $was = $S['longest'];
    if ($was === null || $len[$was] < $top || $top < 5) { $w = array_keys($len, $top, true); $S['longest'] = $top >= 5 && count($w) === 1 ? $w[0] : null; }
    if ($S['longest'] !== $was && $S['longest'] !== null) stSay($S, $S['longest'], 'longest', ['n' => $top]);
    $arm = array_column($S['P'], 'lobby'); $most = max($arm); $had = $S['biggest'];
    if ($most >= 3 && ($had === null || $arm[$had] < $most)) $S['biggest'] = array_search($most, $arm, true);
    if ($S['biggest'] !== $had) stSay($S, $S['biggest'], 'biggest');
}
function stCheckWin(array &$S): void {
    if ($S['phase'] !== 'setup' && $S['winner'] === null && stPoints($S, $S['turn']) >= ST_WIN) { $S['winner'] = $S['turn']; $S['phase'] = 'over'; stSay($S, $S['turn'], 'win'); }
}
function stVictims(array $S, int $pi, int $h): array {
    $out = [];
    foreach (stBoard()['hexes'][$h]['v'] as $v) { $o = stOwner($S, $v); if ($o >= 0 && $o !== $pi && !in_array($o, $out, true) && array_sum($S['P'][$o]['res']) > 0) $out[] = $o; }
    return $out;
}
// Who has to do something now.
function stWaiting(array $S): array {
    if ($S['phase'] === 'over') return [];
    if ($S['phase'] === 'discard') return array_keys($S['owe']);
    return [$S['phase'] === 'setup' ? $S['order'][$S['step']] : $S['turn']];
}
function stProduce(array &$S, int $n): array {
    $want = array_fill(0, count($S['P']), [0,0,0,0,0]); $H = stBoard()['hexes'];
    foreach ($S['tiles'] as $h => $t) if ($t >= 0 && $S['nums'][$h] === $n && $h !== $S['protest'])
        foreach ($H[$h]['v'] as $v) { $o = stOwner($S, $v); if ($o >= 0) $want[$o][$t] += in_array($v, $S['P'][$o]['campuses'], true) ? 2 : 1; }
    for ($r = 0; $r < 5; $r++) {
        if (array_sum(array_column($want, $r)) <= $S['bank'][$r]) continue;
        $who = array_keys(array_filter($want, fn($w) => $w[$r] > 0));
        foreach ($who as $i) $want[$i][$r] = count($who) === 1 ? $S['bank'][$r] : 0;
    }
    foreach ($want as $i => $w) foreach ($w as $r => $k) { $S['P'][$i]['res'][$r] += $k; $S['bank'][$r] -= $k; }
    return $want;
}
function stVec($a): bool {
    if (!is_array($a) || !array_is_list($a) || count($a) !== 5) return false;
    foreach ($a as $n) if (!is_int($n) || $n < 0) return false;
    return true;
}

// One move by player $pi. Changes $S and answers null, or answers why not.
function stAct(array &$S, int $pi, array $a): ?string {
    $t = $a['t'] ?? ''; $p = $S['P'][$pi];
    $int = fn(string $k): int => is_int($a[$k] ?? null) ? $a[$k] : -99;
    if (!in_array($pi, stWaiting($S), true)) return 'It’s not your turn.';
    $main = $S['phase'] === 'main';
    if ($S['phase'] === 'setup') {
        if ($S['last'] === null) {
            $v = $int('v');
            if ($t !== 'dc' || !in_array($v, stSpots($S, $pi), true)) return 'Pick an open corner at least two sides from any other building.';
            $S['P'][$pi]['dcs'][] = $v; $S['last'] = $v; stSay($S, $pi, 'dc');
            if ($S['step'] >= count($S['P'])) foreach (stBoard()['verts'][$v]['h'] as $h) { $r = $S['tiles'][$h]; if ($r >= 0) { $S['P'][$pi]['res'][$r]++; $S['bank'][$r]--; } }
            return null;
        }
        if ($t !== 'pipe' || !in_array($int('e'), stPipeSpots($S, $pi), true)) return 'Run the pipeline from the data center you just placed.';
        $S['P'][$pi]['pipes'][] = $int('e'); $S['last'] = null; $S['step']++;
        if ($S['step'] >= count($S['order'])) { $S['phase'] = 'roll'; $S['turn'] = $S['order'][0]; $S['turns'] = 1; }
        return null;
    }
    if ($S['phase'] === 'discard') {
        $c = $a['c'] ?? null;
        if ($t !== 'discard' || !stVec($c) || array_sum($c) !== $S['owe'][$pi] || !stHas($p, $c)) return "Pick {$S['owe'][$pi]} to give up.";
        stPay($S, $pi, $c); stSay($S, $pi, 'discard', ['n' => $S['owe'][$pi]]); unset($S['owe'][$pi]);
        if (!$S['owe']) $S['phase'] = 'protest';
        return null;
    }
    if ($S['phase'] === 'protest') {
        $h = $int('h');
        if ($t !== 'protest' || $h < 0 || $h > 18 || $h === $S['protest']) return 'Move the protest to a different tile.';
        $v = stVictims($S, $pi, $h); $from = $int('from');
        if ($v && !in_array($from, $v, true)) return 'Choose who to take a card from.';
        $S['protest'] = $h; stSay($S, $pi, 'protest', ['h' => $h]);
        if ($v) {
            $bag = []; foreach ($S['P'][$from]['res'] as $r => $n) for ($k = 0; $k < $n; $k++) $bag[] = $r;
            $r = $bag[stRnd(count($bag))]; $S['P'][$from]['res'][$r]--; $S['P'][$pi]['res'][$r]++; stSay($S, $pi, 'steal', ['q' => $from, 'r' => $r]);
        }
        $S['phase'] = $S['back'] ?: 'main'; $S['back'] = null; stCheckWin($S);
        return null;
    }
    if ($t === 'play') {
        $c = $a['c'] ?? ''; $r = $int('r'); $get = $a['get'] ?? null;
        if ($S['used']) return 'One card a turn.';
        $i = is_string($c) ? array_search($c, $p['cards'], true) : false; if ($i === false || $c === 'press') return 'You can’t play that now.';
        if (!$main && $c !== 'lobby') return 'Roll first.';
        if ($c === 'bailout') { $ok = stVec($get) && array_sum($get) === min(2, array_sum($S['bank'])); if ($ok) foreach ($get as $x => $n) if ($n > $S['bank'][$x]) $ok = false; if (!$ok) return 'Pick two resources the bank still has.'; }
        if ($c === 'corner' && ($r < 0 || $r > 4)) return 'Pick a resource.';
        if ($c === 'permit' && (count($p['pipes']) >= 15 || !stPipeSpots($S, $pi))) return 'There’s nowhere to run a pipeline.';
        array_splice($S['P'][$pi]['cards'], $i, 1); $S['used'] = true; stSay($S, $pi, $c, $c === 'corner' ? ['r' => $r] : []);
        if ($c === 'lobby') { $S['P'][$pi]['lobby']++; $S['back'] = $S['phase']; $S['phase'] = 'protest'; stAwards($S); stCheckWin($S); }
        if ($c === 'bailout') foreach ($get as $x => $n) { $S['P'][$pi]['res'][$x] += $n; $S['bank'][$x] -= $n; }
        if ($c === 'corner') foreach ($S['P'] as $j => $q) if ($j !== $pi) { $S['P'][$pi]['res'][$r] += $q['res'][$r]; $S['P'][$j]['res'][$r] = 0; }
        if ($c === 'permit') $S['free'] = min(2, 15 - count($p['pipes']));
        return null;
    }
    if ($S['phase'] === 'roll') {
        if ($t !== 'roll') return 'Roll first.';
        $S['dice'] = [1 + stRnd(6), 1 + stRnd(6)]; $n = array_sum($S['dice']);
        if ($n === 7) {
            stSay($S, $pi, 'roll', ['n' => $n]); $S['owe'] = [];
            foreach ($S['P'] as $j => $q) { $k = array_sum($q['res']); if ($k > 7) $S['owe'][$j] = intdiv($k, 2); }
            $S['phase'] = $S['owe'] ? 'discard' : 'protest'; $S['back'] = 'main';
        } else { $S['phase'] = 'main'; $got = stProduce($S, $n); stSay($S, $pi, 'roll', ['n' => $n, 'got' => $got]); }
        return null;
    }
    if (!$main) return 'Not now.';
    if ($t === 'pipe') {
        if (count($p['pipes']) >= 15) return 'You’ve used all 15 pipelines.';
        if (!$S['free'] && !stHas($p, ST_COST['pipe'])) return 'A pipeline costs land and power.';
        if (!in_array($int('e'), stPipeSpots($S, $pi), true)) return 'Pipelines must connect to your own.';
        if ($S['free']) $S['free']--; else stPay($S, $pi, ST_COST['pipe']);
        $S['P'][$pi]['pipes'][] = $int('e'); stSay($S, $pi, 'pipe'); if ($S['free'] && !stPipeSpots($S, $pi)) $S['free'] = 0;
    } elseif ($t === 'dc') {
        if (count($p['dcs']) >= 5) return 'All 5 data centers are in use. Upgrade one to get it back.';
        if (!stHas($p, ST_COST['dc'])) return 'A data center costs land, power, water and influence.';
        if (!in_array($int('v'), stSpots($S, $pi), true)) return 'Build on your own pipeline, two sides from any other building.';
        stPay($S, $pi, ST_COST['dc']); $S['P'][$pi]['dcs'][] = $int('v'); stSay($S, $pi, 'dc');
    } elseif ($t === 'campus') {
        if (count($p['campuses']) >= 4) return 'You’ve built all 4 campuses.';
        if (!stHas($p, ST_COST['campus'])) return 'A campus costs 2 influence and 3 chips.';
        $i = array_search($int('v'), $p['dcs'], true); if ($i === false) return 'Upgrade one of your data centers.';
        stPay($S, $pi, ST_COST['campus']); array_splice($S['P'][$pi]['dcs'], $i, 1); $S['P'][$pi]['campuses'][] = $int('v'); stSay($S, $pi, 'campus');
    } elseif ($t === 'card') {
        if (!$S['deck']) return 'The cards have run out.';
        if (!stHas($p, ST_COST['card'])) return 'A card costs water, influence and chips.';
        stPay($S, $pi, ST_COST['card']); $S['P'][$pi]['fresh'][] = array_pop($S['deck']); stSay($S, $pi, 'card');
    } elseif ($t === 'bank') {
        $give = $int('give'); $get = $int('get');
        if ($give < 0 || $give > 4 || $get < 0 || $get > 4 || $give === $get) return 'Pick two different resources.';
        $k = stRate($S, $pi, $give);
        if ($p['res'][$give] < $k) return "You need $k " . ST_RES[$give] . ' to swap.';
        if (!$S['bank'][$get]) return 'The bank is out of ' . ST_RES[$get] . '.';
        $S['P'][$pi]['res'][$give] -= $k; $S['bank'][$give] += $k; $S['P'][$pi]['res'][$get]++; $S['bank'][$get]--;
        stSay($S, $pi, 'bank', ['give' => $give, 'get' => $get, 'n' => $k]);
    } elseif ($t === 'swap') {
        // The other player has to have said yes before this is sent.
        $with = $int('with'); $give = $a['give'] ?? null; $get = $a['get'] ?? null;
        if (!isset($S['P'][$with]) || $with === $pi || !stFair($give, $get)) return 'That isn’t a fair swap.';
        if (!stHas($p, $give) || !stHas($S['P'][$with], $get)) return 'Someone doesn’t have those cards.';
        for ($r = 0; $r < 5; $r++) { $d = $get[$r] - $give[$r]; $S['P'][$pi]['res'][$r] += $d; $S['P'][$with]['res'][$r] -= $d; }
        stSay($S, $pi, 'swap', ['q' => $with, 'give' => $give, 'get' => $get]);
    } elseif ($t === 'skip') { $S['free'] = 0; return null;
    } elseif ($t === 'offered') { $S['offers']++; return null;
    } elseif ($t === 'end') {
        array_push($S['P'][$pi]['cards'], ...$p['fresh']); $S['P'][$pi]['fresh'] = [];
        $S['used'] = false; $S['free'] = 0; $S['offers'] = 0; $S['dice'] = null;
        $S['turn'] = ($S['turn'] + 1) % count($S['P']); $S['turns']++; $S['phase'] = 'roll'; stCheckWin($S);
        return null;
    } else return 'Unknown move.';
    stAwards($S); stCheckWin($S);
    return null;
}
// Something for something, and not the same thing both ways.
function stFair($give, $get): bool {
    if (!stVec($give) || !stVec($get) || !array_sum($give) || !array_sum($get)) return false;
    foreach ($give as $r => $n) if ($n && $get[$r]) return false;
    return true;
}

// ── Bots. They see only what a person at the table would, apart from counting cards. ──
function stWorth(array $S, int $pi, int $v): float {
    $B = stBoard(); $mine = []; $n = 0.0; $here = [];
    foreach (array_merge($S['P'][$pi]['dcs'], $S['P'][$pi]['campuses']) as $u) foreach ($B['verts'][$u]['h'] as $h) $mine[$S['tiles'][$h]] = 1;
    foreach ($B['verts'][$v]['h'] as $h) { $t = $S['tiles'][$h]; if ($t < 0) continue; $n += stPips($S['nums'][$h]) + (isset($mine[$t]) || isset($here[$t]) ? 0 : 1.6); $here[$t] = 1; }
    foreach ($S['docks'] as $d) if ($B['edges'][$d['e']]['a'] === $v || $B['edges'][$d['e']]['b'] === $v) { $n += $d['k'] < 0 ? 1 : (isset($here[$d['k']]) || isset($mine[$d['k']]) ? 2 : .6); break; }
    return $n;
}
// The best of a list by $f, ties broken at random: ['x' => it, 's' => its score].
function stBest(array $l, callable $f): array {
    $m = ['x' => null, 's' => -INF];
    foreach ($l as $x) { $s = $f($x) + stRand() * .01; if ($s > $m['s']) $m = ['x' => $x, 's' => $s]; }
    return $m;
}
function stPipeGoal(array $S, int $pi): array { // the free pipeline that leads soonest to the best open corner
    $B = stBoard(); $mine = $S['P'][$pi]['pipes'];
    return stBest(stPipeSpots($S, $pi), function ($e) use ($S, $pi, $B, $mine) {
        $top = 0; $seen = []; $q = [[$B['edges'][$e]['a'], 0], [$B['edges'][$e]['b'], 0]];
        while ($q) {
            [$v, $d] = array_shift($q); if (isset($seen[$v]) || $d > 2) continue; $seen[$v] = 1; $o = stOwner($S, $v);
            if ($d === 0 && array_intersect($B['verts'][$v]['e'], $mine)) { if (stOpen($S, $v)) $top = max($top, stWorth($S, $pi, $v) * .3); continue; }
            if (stOpen($S, $v)) $top = max($top, stWorth($S, $pi, $v) / (1 + $d * .7));
            if ($o >= 0 && $o !== $pi) continue;
            foreach ($B['verts'][$v]['e'] as $x) if (stPipeOwner($S, $x) < 0) $q[] = [$B['edges'][$x]['a'] === $v ? $B['edges'][$x]['b'] : $B['edges'][$x]['a'], $d + 1];
        }
        return $top;
    });
}
function stGap(array $p, array $c): array { return array_map(fn($n, $h) => max(0, $n - $h), $c, $p['res']); }
function stGoals(array $S, int $pi): array {
    $p = $S['P'][$pi]; $g = []; $open = count($p['dcs']) < 5 ? stSpots($S, $pi) : [];
    if ($open) $g[] = ['dc', ST_COST['dc']];
    if ($p['dcs'] && count($p['campuses']) < 4) $g[] = ['campus', ST_COST['campus']];
    if (!$open && count($p['pipes']) < 15 && count($p['dcs']) < 5 && stPipeGoal($S, $pi)['s'] > 2) $g[] = ['pipe', ST_COST['pipe']];
    if ($S['deck']) $g[] = ['card', ST_COST['card']];
    return $g;
}
function stBot(array $S, int $pi): array {
    $B = stBoard(); $p = $S['P'][$pi];
    if ($S['phase'] === 'setup') {
        if ($S['last'] === null) return ['t' => 'dc', 'v' => stBest(stSpots($S, $pi), fn($v) => stWorth($S, $pi, $v))['x']];
        return ['t' => 'pipe', 'e' => stBest(stPipeSpots($S, $pi), function ($e) use ($S, $pi, $B) {
            $far = $B['edges'][$e]['a'] === $S['last'] ? $B['edges'][$e]['b'] : $B['edges'][$e]['a']; $m = 0;
            foreach ($B['verts'][$far]['n'] as $u) if ($u !== $S['last'] && stOpen($S, $u)) $m = max($m, stWorth($S, $pi, $u));
            return $m;
        })['x']];
    }
    if ($S['phase'] === 'discard') {
        $c = [0,0,0,0,0]; $left = $p['res']; $g = stGoals($S, $pi)[0][1] ?? ST_COST['card'];
        for ($k = $S['owe'][$pi]; $k; $k--) { $r = stBest(array_keys(array_filter($left)), fn($i) => $left[$i] - $g[$i] * 1.5)['x']; $left[$r]--; $c[$r]++; }
        return ['t' => 'discard', 'c' => $c];
    }
    if ($S['phase'] === 'protest') {
        $h = stBest(array_values(array_diff(range(0, 18), [$S['protest']])), function ($i) use ($S, $pi, $B) {
            $n = 0;
            foreach ($B['hexes'][$i]['v'] as $v) { $o = stOwner($S, $v); if ($o < 0) continue; $k = (in_array($v, $S['P'][$o]['campuses'], true) ? 2 : 1) * stPips($S['nums'][$i]); $n += $o === $pi ? -3 * $k : $k * (1 + stPoints($S, $o, false) / 5); }
            return $n;
        })['x'];
        return ['t' => 'protest', 'h' => $h, 'from' => stBest(stVictims($S, $pi, $h), fn($o) => stPoints($S, $o, false) + array_sum($S['P'][$o]['res']) / 4)['x']];
    }
    $blocked = false; foreach ($B['hexes'][$S['protest']]['v'] as $v) if (stOwner($S, $v) === $pi) $blocked = true;
    if (!$S['used'] && in_array('lobby', $p['cards'], true) && ($blocked || ($S['phase'] === 'main' && $S['biggest'] !== $pi && $p['lobby'] + 1 >= max(3, $S['biggest'] === null ? 2 : $S['P'][$S['biggest']]['lobby'])))) return ['t' => 'play', 'c' => 'lobby'];
    if ($S['phase'] === 'roll') return ['t' => 'roll'];
    if ($S['free']) { $e = stPipeGoal($S, $pi)['x']; if ($e !== null) return ['t' => 'pipe', 'e' => $e]; }
    $G = stGoals($S, $pi);
    foreach ($G as [$k, $c]) if (stHas($p, $c)) {
        if ($k === 'dc') return ['t' => 'dc', 'v' => stBest(stSpots($S, $pi), fn($v) => stWorth($S, $pi, $v))['x']];
        if ($k === 'campus') return ['t' => 'campus', 'v' => stBest($p['dcs'], fn($v) => array_sum(array_map(fn($h) => stPips($S['nums'][$h]), $B['verts'][$v]['h'])))['x']];
        if ($k === 'pipe') return ['t' => 'pipe', 'e' => stPipeGoal($S, $pi)['x']];
        // Don't spend on a card what the next building is one short of, unless the hand is getting big.
        $near = false; foreach ($G as [$j, $d]) if ($j !== 'card' && array_sum(stGap($p, $d)) <= 1) $near = true;
        if (!$near || array_sum($p['res']) > 7) return ['t' => 'card'];
    }
    if (!$S['used'] && $G) {
        $m = stGap($p, $G[0][1]);
        if (in_array('bailout', $p['cards'], true) && array_sum($m) && array_sum($m) <= 2) {
            $get = $m; for ($r = 0; array_sum($get) < 2 && $r < 9; $r++) { $i = ($r + 3) % 5; if ($S['bank'][$i] > $get[$i]) $get[$i]++; }
            $ok = array_sum($get) === 2; foreach ($get as $r => $n) if ($n > $S['bank'][$r]) $ok = false;
            if ($ok) return ['t' => 'play', 'c' => 'bailout', 'get' => $get];
        }
        $others = 0; foreach ($S['P'] as $j => $q) if ($j !== $pi) $others += array_sum($q['res']);
        if (in_array('corner', $p['cards'], true) && max($m) > 0 && $others >= 8) return ['t' => 'play', 'c' => 'corner', 'r' => array_search(max($m), $m, true)];
        if (in_array('permit', $p['cards'], true) && !stSpots($S, $pi) && count($p['pipes']) < 14 && stPipeSpots($S, $pi)) return ['t' => 'play', 'c' => 'permit'];
    }
    foreach ($G as [$k, $c]) {
        $m = stGap($p, $c); if (!array_sum($m)) continue;
        $spare = array_map(fn($n, $x) => $n - $x, $p['res'], $c); $swaps = [];
        foreach ($spare as $i => $n) $swaps[] = $n > 0 ? intdiv($n, stRate($S, $pi, $i)) : 0;
        if (array_sum($swaps) >= array_sum($m)) {
            $get = -1; foreach ($m as $r => $n) if ($n && $S['bank'][$r]) { $get = $r; break; }
            if ($get >= 0) return ['t' => 'bank', 'give' => stBest(array_keys(array_filter($swaps)), fn($i) => $spare[$i])['x'], 'get' => $get];
        }
        if ($S['offers'] < 1 && array_sum($m) === 1 && max($spare) > 0) { $give = [0,0,0,0,0]; $give[array_search(max($spare), $spare, true)] = 1; return ['t' => 'offer', 'give' => $give, 'get' => $m]; }
    }
    return ['t' => 'end'];
}
// Would this bot hand over $want and take $get from player $from?
function stAgrees(array $S, int $pi, int $from, array $get, array $want): bool {
    $p = $S['P'][$pi]; if (!stHas($p, $want) || stPoints($S, $from, false) >= ST_WIN - 2) return false;
    $after = ['res' => array_map(fn($n, $w, $g) => $n - $w + $g, $p['res'], $want, $get)];
    $need = function (array $q) use ($S, $pi) { $m = INF; foreach (stGoals($S, $pi) as [$k, $c]) $m = min($m, array_sum(stGap($q, $c)) + ($k === 'card' ? .7 : 0)); return $m; };
    $a = $need($p); $b = $need($after); if ($a === INF) return false;
    return $a > $b ? array_sum($want) - array_sum($get) <= 1 : $a == $b && array_sum($get) > array_sum($want);
}

// ── The table around the game: seats, offers, and who is asked for what. ──
// $D: phase lobby | play | ended, host, n, seats [{name, bot, tok}], G, offer, t.
const ST_BOTS = ['Cloudzilla', 'Hyperbole', 'Synergex', 'Omnivolt'];
const ST_ANSWER = 20; // seconds a bot waits for people to answer its offer

function stStart(array &$D): void {
    $free = stShuffle(array_values(array_diff(ST_BOTS, array_column($D['seats'], 'name'))));
    while (count($D['seats']) < $D['n']) $D['seats'][] = ['name' => array_pop($free), 'bot' => true, 'tok' => null];
    $D['G'] = stNewGame(array_map(fn($s) => ['name' => $s['name'], 'bot' => $s['bot']], $D['seats']));
    $D['phase'] = 'play'; $D['offer'] = null;
}
// Puts an offer on the table. Bots answer at once. A person who can't pay is
// not asked, and nobody is told that is why.
function stOffer(array &$D, array $give, array $get): void {
    $G = &$D['G']; $pi = $G['turn'];
    $D['offer'] = ['p' => $pi, 'give' => $give, 'get' => $get, 'yes' => [], 'ask' => [], 'at' => microtime(true)];
    foreach ($G['P'] as $j => $q) {
        if ($j === $pi || !stHas($q, $get)) continue;
        if (!$q['bot']) $D['offer']['ask'][] = $j;
        elseif (stAgrees($G, $j, $pi, $give, $get)) $D['offer']['yes'][] = $j;
    }
}
// The seat a bot should act for now, or null. A bot with an offer out waits
// for the people it asked, up to ST_ANSWER seconds.
function stBotDue(array $D): ?int {
    if ($D['phase'] !== 'play') return null;
    foreach (stWaiting($D['G']) as $i) if ($D['G']['P'][$i]['bot']) {
        $o = $D['offer'];
        return $o && $o['p'] === $i && $o['ask'] && !array_filter($o['yes'], fn($j) => !$D['G']['P'][$j]['bot']) && microtime(true) - $o['at'] < ST_ANSWER ? null : $i;
    }
    return null;
}
function stBotStep(array &$D, int $i): ?string {
    $o = $D['offer'];
    if ($o && $o['p'] === $i) { // a person's yes beats a bot's
        $D['offer'] = null; $y = $o['yes']; usort($y, fn($a, $b) => $D['G']['P'][$a]['bot'] <=> $D['G']['P'][$b]['bot']);
        return $y && stHas($D['G']['P'][$y[0]], $o['get']) ? stAct($D['G'], $i, ['t' => 'swap', 'with' => $y[0], 'give' => $o['give'], 'get' => $o['get']]) : null;
    }
    $a = stBot($D['G'], $i);
    if ($a['t'] !== 'offer') return stAct($D['G'], $i, $a);
    stAct($D['G'], $i, ['t' => 'offered']); stOffer($D, $a['give'], $a['get']);
    return null;
}
function stLeave(array &$D, int $me): void {
    if ($D['phase'] === 'lobby') { array_splice($D['seats'], $me, 1); $D['host'] = 0; if (!$D['seats']) $D['phase'] = 'ended'; return; }
    stToBot($D, $me);
    $people = array_keys(array_filter($D['seats'], fn($s) => !$s['bot']));
    if (!$people) $D['phase'] = 'ended'; elseif ($D['host'] === $me) $D['host'] = $people[0];
}
function stToBot(array &$D, int $i): void {
    $D['seats'][$i]['bot'] = true; $D['seats'][$i]['tok'] = null; if (isset($D['G'])) $D['G']['P'][$i]['bot'] = true;
    if (!empty($D['offer'])) { foreach (['ask', 'yes'] as $k) $D['offer'][$k] = array_values(array_diff($D['offer'][$k], [$i])); }
}
// One request from a seat. Answers why not, or null when it is done.
function stMove(array &$D, int $me, array $b): ?string {
    $m = $b['move'] ?? ''; $host = $me === $D['host'];
    if ($m === 'leave') { stLeave($D, $me); return null; }
    if ($D['phase'] === 'ended') return 'That game is over.';
    if (in_array($m, ['players', 'start', 'again', 'bot', 'end'], true) && !$host) return 'Only the host can do that.';
    if ($m === 'end') { $D['phase'] = 'ended'; $D['offer'] = null; return null; }
    if ($m === 'bot') { $i = $b['seat'] ?? null; if (!is_int($i) || !isset($D['seats'][$i]) || $i === $me || $D['phase'] !== 'play') return 'Pick another player.'; stToBot($D, $i); return null; }
    if ($D['phase'] === 'lobby') {
        if ($m === 'players') { $n = (int)($b['n'] ?? 0); if ($n < 3 || $n > 4 || $n < count($D['seats'])) return 'Three or four can play.'; $D['n'] = $n; return null; }
        if ($m === 'start') { stStart($D); return null; }
        return 'The game hasn’t started yet.';
    }
    $G = &$D['G'];
    if ($m === 'again') { if ($G['phase'] !== 'over') return 'Finish this game first.'; stStart($D); return null; }
    $o = $D['offer']; $mine = $G['phase'] === 'main' && $G['turn'] === $me;
    if ($m === 'answer') {
        if (!$o || !in_array($me, $o['ask'], true) || ($b['at'] ?? null) != $o['at']) return 'That offer is gone.';
        $D['offer']['ask'] = array_values(array_diff($o['ask'], [$me])); if (!empty($b['yes'])) $D['offer']['yes'][] = $me;
        return null;
    }
    if ($m === 'offer') {
        if (!$mine) return 'You can trade on your own turn, after rolling.';
        $give = $b['give'] ?? null; $get = $b['get'] ?? null;
        if (!stFair($give, $get) || !stHas($G['P'][$me], $give)) return 'That isn’t a fair swap.';
        if ($G['offers'] >= 12) return 'That’s enough offers for one turn.';
        stAct($G, $me, ['t' => 'offered']); stOffer($D, $give, $get);
        return null;
    }
    if ($m === 'cancel') { if ($o && $o['p'] === $me) $D['offer'] = null; return null; }
    if ($m === 'deal') {
        $w = $b['with'] ?? null;
        if (!$mine || !$o || $o['p'] !== $me || !in_array($w, $o['yes'], true)) return 'They haven’t agreed to that.';
        $e = stAct($G, $me, ['t' => 'swap', 'with' => $w, 'give' => $o['give'], 'get' => $o['get']]); $D['offer'] = null;
        return $e;
    }
    if ($m !== 'act') return 'Unknown move.';
    $a = is_array($b['a'] ?? null) ? $b['a'] : [];
    if (in_array($a['t'] ?? '', ['swap', 'offered'], true)) return 'Make an offer instead.'; // only 'deal' may swap
    $e = stAct($G, $me, $a);
    if ($e === null && $o && $o['p'] === $me) $D['offer'] = null; // the offer was for the hand as it stood
    return $e;
}
// What each person is being asked to do, by seat.
function stDue(array $D): array {
    if ($D['phase'] !== 'play') return [];
    $G = $D['G']; $out = [];
    foreach (stWaiting($G) as $i) if (!$G['P'][$i]['bot']) $out[$i] = $G['phase'] === 'setup' ? ($G['last'] === null ? 'place' : 'pipe') : $G['phase'];
    foreach ($D['offer']['ask'] ?? [] as $i) $out[$i] = 'offer' . $D['offer']['at'];
    return $out;
}
// ST-ENGINE:END

// The game as one seat may see it. Other players' resources and cards are
// sent only as counts, the deck as how many are left, and a stolen card's
// name only to the two it passed between. Puff pieces stay hidden until the end.
function stView(array $row, array $D, int $me): array {
    $v = ['code' => $row['code'], 'v' => (int)$row['version'], 'me' => $me, 'phase' => $D['phase'], 'host' => $D['host'], 'n' => $D['n'],
          'seats' => array_map(fn($s) => ['name' => $s['name'], 'bot' => $s['bot']], $D['seats']), 'bot' => stBotDue($D) !== null, 'G' => null, 'offer' => null];
    if (empty($D['G'])) return $v;
    $G = $D['G']; $over = $G['phase'] === 'over';
    $G['deck'] = count($G['deck']); $G['owe'] = (object)$G['owe'];
    foreach ($G['P'] as $i => &$p) {
        $p['name'] = $D['seats'][$i]['name'];
        if ($i === $me) continue;
        $p['res'] = [array_sum($p['res']), 0, 0, 0, 0];
        if (!$over) { $p['cards'] = array_fill(0, count($p['cards']), 'x'); $p['fresh'] = array_fill(0, count($p['fresh']), 'x'); }
    }
    unset($p);
    foreach ($G['log'] as &$l) if ($l['k'] === 'steal' && $l['p'] !== $me && $l['q'] !== $me) unset($l['r']);
    unset($l);
    $v['G'] = $G; $o = $D['offer'];
    // Who was asked and hasn't answered would show who can pay, so only yeses are sent.
    if ($o) $v['offer'] = ['p' => $o['p'], 'give' => $o['give'], 'get' => $o['get'], 'yes' => $o['p'] === $me ? $o['yes'] : [], 'ask' => in_array($me, $o['ask'], true), 'at' => $o['at'],
                           'open' => $o['p'] === $me && microtime(true) - $o['at'] < ST_ANSWER && (bool)array_filter($G['P'], fn($p, $i) => $i !== $me && !$p['bot'], ARRAY_FILTER_USE_BOTH)];
    return $v;
}

// Which seat the X-ST-Token header holds in this game, or answer 401.
function stSeat(array $D): int {
    $h = hash('sha256', (string)($_SERVER['HTTP_X_ST_TOKEN'] ?? ''));
    foreach ($D['seats'] as $i => $s) if ($s['tok'] !== null && hash_equals($s['tok'], $h)) return $i;
    shErr(401, 'This device is not playing in that game.');
}

// Caps making and joining games per address per hour, as shLimit does.
function stLimit(PDO $pdo, string $kind, int $max): void {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $pdo->exec("DELETE FROM st_log WHERE created_at < NOW() - INTERVAL 1 DAY");
    $st = $pdo->prepare("SELECT COUNT(*) FROM st_log WHERE ip = ? AND kind = ? AND created_at > NOW() - INTERVAL 1 HOUR");
    $st->execute([$ip, $kind]);
    if ((int)$st->fetchColumn() >= $max) shErr(429, 'Too many tries from here this hour. Try again later.');
    $pdo->prepare("INSERT INTO st_log (ip, kind) VALUES (?, ?)")->execute([$ip, $kind]);
}
function stRow(PDO $pdo, string $code, bool $lock = false): array {
    $st = $pdo->prepare("SELECT * FROM st_games WHERE code = ?" . ($lock ? ' FOR UPDATE' : ''));
    $st->execute([$code]);
    $row = $st->fetch();
    if (!$row) { if ($lock) $pdo->rollBack(); shErr(404, 'That game no longer exists.'); }
    return $row;
}
function stSave(PDO $pdo, array &$row, array &$D): void {
    $D['t'] = microtime(true);
    $row['state'] = json_encode($D, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    $row['version'] = (int)$row['version'] + 1;
    $pdo->prepare("UPDATE st_games SET state = ?, version = ? WHERE id = ?")->execute([$row['state'], $row['version'], $row['id']]);
}
// How long a bot waits before moving, so people can follow.
function stBotDelay(array $D): float { return $D['G']['phase'] === 'setup' ? .7 : ($D['G']['phase'] === 'roll' ? 1.3 : 1.0); }

// Lets a due bot make one move, if it has waited long enough. Like shTick,
// the first check is a plain read, so a poll with no bot to move takes no lock.
// Answers what stNotify needs, or null when nothing moved.
function stTick(PDO $pdo, string $code): ?array {
    $st = $pdo->prepare("SELECT state FROM st_games WHERE code = ?");
    $st->execute([$code]);
    $raw = $st->fetchColumn();
    if (!$raw) return null;
    $ready = function (string $s) { $D = json_decode($s, true); return stBotDue($D) !== null && microtime(true) - $D['t'] >= stBotDelay($D) ? $D : null; };
    if (!$ready($raw)) return null;
    $pdo->beginTransaction();
    $row = stRow($pdo, $code, true);
    $D = $ready($row['state']);
    if (!$D) { $pdo->rollBack(); return null; }
    $before = $D; $i = stBotDue($D);
    // A bot that somehow picks a bad move ends its turn instead of stalling the table.
    if (stBotStep($D, $i) !== null && stAct($D['G'], $i, ['t' => 'end']) !== null) { $pdo->rollBack(); return null; }
    stSave($pdo, $row, $D);
    $pdo->commit();
    return [$row, $before, $D];
}

// After a change, tell each person who now has something to do and did not
// before, through their push subscription, as shNotify does.
function stNotify(PDO $pdo, array $row, array $before, array $D): void {
    $was = stDue($before); $send = [];
    foreach (stDue($D) as $seat => $kind) {
        if (($was[$seat] ?? null) === $kind) continue;
        $send[$seat] = match (true) {
            $kind === 'roll' => 'Your turn. Roll the dice.',
            $kind === 'place' => 'Place a data center.',
            $kind === 'discard' => 'A protest. Choose what to give up.',
            str_starts_with($kind, 'offer') => $D['seats'][$D['offer']['p']]['name'] . ' has an offer for you.',
            default => null,
        };
    }
    if ($before['phase'] === 'play' && $before['G']['phase'] !== 'over' && $D['phase'] === 'play' && $D['G']['phase'] === 'over')
        foreach ($D['seats'] as $i => $s) if (!$s['bot'] && $i !== $D['G']['winner']) $send[$i] = $D['seats'][$D['G']['winner']]['name'] . ' wins the county.';
    if (!($send = array_filter($send))) return;
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    foreach ($send as $seat => $text) {
        try {
            $st = $pdo->prepare("SELECT * FROM st_push WHERE game_id = ? AND seat = ?");
            $st->execute([$row['id'], $seat]);
            $sub = $st->fetch();
            if (!$sub) continue;
            $code = crPushSend($pdo, $sub, ['title' => 'Settlers of Silicon', 'body' => $text, 'tag' => 'st' . $row['code'],
                                            'url' => '/settlers.html', 'icon' => '/icons/settlers-192.png']);
            if ($code === 404 || $code === 410) $pdo->prepare("DELETE FROM st_push WHERE game_id = ? AND seat = ?")->execute([$row['id'], $seat]);
        } catch (Throwable $e) {}
    }
}

// POST ?action=st_new  body: { name, n }
// Starts an online game of Settlers of Silicon for n players (3 or 4) and
// takes the first seat, as host. Answers the game's four-digit code
// (siteCode), which others join with, and a seat token the page keeps and
// sends as X-ST-Token from then on. No account: losing the token means losing
// the seat, though joining again takes back a seat a bot is keeping warm.
// Capped at 20 games per address per hour.
if ($method === 'POST' && $action === 'st_new') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $name = shName($b['name'] ?? '');
    if ($name === '') shErr(400, 'Pick a name first.');
    stLimit($pdo, 'new', 20);
    $pdo->exec("DELETE FROM st_games WHERE updated_at < NOW() - INTERVAL 60 DAY");
    $pdo->exec("DELETE FROM st_push WHERE game_id NOT IN (SELECT id FROM st_games)");
    $token = bin2hex(random_bytes(16));
    $D = ['phase' => 'lobby', 'host' => 0, 'n' => (int)($b['n'] ?? 4) === 3 ? 3 : 4, 'seats' => [['name' => $name, 'bot' => false, 'tok' => hash('sha256', $token)]], 'G' => null, 'offer' => null, 't' => microtime(true)];
    for ($try = 0; ; $try++) {
        $code = siteCode($pdo);
        try {
            $pdo->prepare("INSERT INTO st_games (code, state) VALUES (?, ?)")->execute([$code, json_encode($D, JSON_UNESCAPED_UNICODE)]);
            break;
        } catch (PDOException $e) {
            if ($try >= 4) throw $e;                 // a duplicate code, five times running
        }
    }
    echo json_encode(['token' => $token, 'state' => stView(stRow($pdo, $code), $D, 0)]);
    exit;
}

// POST ?action=st_join  body: { code, name }
// Takes a seat in a game from its code. Before the game starts it is a new
// seat; after, it is a seat a bot is playing, with everything that bot has
// built: one the same name left, if there is one. A game with a person in
// every seat answers 409. Capped at 30 tries per address per hour, so codes
// cannot be guessed at speed.
if ($method === 'POST' && $action === 'st_join') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $name = shName($b['name'] ?? '');
    if ($name === '') shErr(400, 'Pick a name first.');
    stLimit($pdo, 'join', 30);
    $pdo->beginTransaction();
    $row = stRow($pdo, shCode($b['code'] ?? ''), true);
    $D = json_decode($row['state'], true); $before = $D;
    if ($D['phase'] === 'ended') { $pdo->rollBack(); shErr(409, 'That game is over.'); }
    $token = bin2hex(random_bytes(16)); $tok = hash('sha256', $token); $me = null;
    if ($D['phase'] === 'lobby') {
        if (count($D['seats']) >= $D['n']) { $pdo->rollBack(); shErr(409, $D['n'] < 4 ? 'That game is full. The host can make room for one more.' : 'That game is full.'); }
        $D['seats'][] = ['name' => $name, 'bot' => false, 'tok' => $tok]; $me = count($D['seats']) - 1;
    } else {
        foreach ($D['seats'] as $i => $s) if ($s['bot'] && ($me === null || $s['name'] === $name)) $me = $i;
        if ($me === null) { $pdo->rollBack(); shErr(409, 'Every seat in that game is taken.'); }
        $D['seats'][$me] = ['name' => $name, 'bot' => false, 'tok' => $tok]; $D['G']['P'][$me]['bot'] = false; $D['G']['P'][$me]['name'] = $name;
        if (($D['offer']['p'] ?? null) === $me) $D['offer'] = null;
    }
    stSave($pdo, $row, $D);
    $pdo->commit();
    echo json_encode(['token' => $token, 'state' => stView($row, $D, $me)]);
    stNotify($pdo, $row, $before, $D);
    exit;
}

// GET ?action=st_state&code=X&v=N  header: X-ST-Token
// The game as this seat sees it. Phones poll this; each poll may let a due
// bot move first (stTick). If the game is still at version N it answers only
// {v, same: true, bot}, and that poll is left out of the an_api request counts,
// which polling would otherwise swamp.
if ($method === 'GET' && $action === 'st_state') {
    $code = shCode($_GET['code'] ?? '');
    $moved = stTick($pdo, $code);
    $row = stRow($pdo, $code);
    $D = json_decode($row['state'], true);
    $me = stSeat($D);
    if ((int)($_GET['v'] ?? -1) === (int)$row['version']) {
        $an_skip = true;
        echo json_encode(['v' => (int)$row['version'], 'same' => true, 'bot' => stBotDue($D) !== null]);
    } else {
        echo json_encode(stView($row, $D, $me));
    }
    if ($moved) stNotify($pdo, ...$moved);
    exit;
}

// POST ?action=st_move  body: { code, move, a?, give?, get?, with?, yes?, at?, n?, seat? }  header: X-ST-Token
// One request from a seat. act plays a move in the game (a: roll, pipe, dc,
// campus, card, play, bank, protest, discard, skip, end). Trading between
// players is offer (give, get), answer (yes, and the offer's at), deal (with)
// and cancel. leave gives the seat to a bot. For the host: players (n, in the
// lobby), start, bot (hand a seat to a bot), again (a new game at the same
// table) and end. The server checks it is this seat's move and legal. Answers
// the new state, or 409 with the reason and the current state, so the page
// can catch up. Then tells anyone it hands a move to (stNotify).
if ($method === 'POST' && $action === 'st_move') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $pdo->beginTransaction();
    $row = stRow($pdo, shCode($b['code'] ?? ''), true);
    $D = json_decode($row['state'], true); $before = $D;
    $me = stSeat($D);
    $err = stMove($D, $me, $b);
    if ($err !== null) { $pdo->rollBack(); shErr(409, $err, ['state' => stView($row, $before, $me)]); }
    stSave($pdo, $row, $D);
    $pdo->commit();
    if (($b['move'] ?? '') === 'leave') {
        $pdo->prepare("DELETE FROM st_push WHERE game_id = ? AND seat = ?")->execute([$row['id'], $me]);
        echo json_encode(['left' => true]);
    } else {
        if (($b['move'] ?? '') === 'bot') $pdo->prepare("DELETE FROM st_push WHERE game_id = ? AND seat = ?")->execute([$row['id'], (int)$b['seat']]);
        echo json_encode(stView($row, $D, $me));
    }
    stNotify($pdo, $row, $before, $D);
    exit;
}

// POST ?action=st_push  body: { code, sub: { endpoint, keys: { p256dh, auth } } } or { code, off: true }
// header: X-ST-Token
// Turns turn notifications on or off for this seat of a game, exactly as
// sh_push does for Sheepshead.
if ($method === 'POST' && $action === 'st_push') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $row = stRow($pdo, shCode($b['code'] ?? ''));
    $me = stSeat(json_decode($row['state'], true));
    if (!empty($b['off'])) {
        $pdo->prepare("DELETE FROM st_push WHERE game_id = ? AND seat = ?")->execute([$row['id'], $me]);
        echo json_encode(['on' => false]); exit;
    }
    $endpoint = (string)($b['sub']['endpoint'] ?? '');
    $p256dh = (string)($b['sub']['keys']['p256dh'] ?? '');
    $auth = (string)($b['sub']['keys']['auth'] ?? '');
    if (strlen($endpoint) > 1000 || !crPushHostOk($endpoint)
        || !preg_match('/^[A-Za-z0-9_-]{80,100}$/', $p256dh) || !preg_match('/^[A-Za-z0-9_-]{16,30}$/', $auth)) {
        shErr(400, 'That is not a push subscription this site can use.');
    }
    $pdo->prepare("REPLACE INTO st_push (game_id, seat, endpoint, p256dh, auth) VALUES (?, ?, ?, ?, ?)")
        ->execute([$row['id'], $me, $endpoint, $p256dh, $auth]);
    echo json_encode(['on' => true]);
    exit;
}

// ══════════════════════════════════════════════════════════════
// MOVIE LIST
// ══════════════════════════════════════════════════════════════

/**
 * Cap on Movie List drafts: 30 per address per hour. Anyone can add a movie
 * and each draft is a paid Claude call, so this is what bounds the bill. Far
 * more than one person adding films to a watch list will ever reach.
 */
function mlDraftLimit(PDO $pdo): void {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $pdo->exec("DELETE FROM ml_draft_log WHERE created_at < NOW() - INTERVAL 1 DAY");
    $st = $pdo->prepare("SELECT COUNT(*) FROM ml_draft_log WHERE ip = ? AND created_at > NOW() - INTERVAL 1 HOUR");
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= 30) {
        http_response_code(429); echo json_encode(['error' => 'That is a lot of movies for one hour. Try again later.']); exit;
    }
    $pdo->prepare("INSERT INTO ml_draft_log (ip) VALUES (?)")->execute([$ip]);
}

// An ml_movies row in the shape the page uses for its built-in list.
function mlRow(array $r): array {
    return [
        'id'       => (int)$r['id'],
        'title'    => $r['title'],
        'year'     => (int)$r['year'],
        'emoji'    => $r['emoji'],
        'tissues'  => (int)$r['tissues'],
        'vibe'     => $r['vibe'],
        'tags'     => $r['tags'] === '' ? [] : explode(',', $r['tags']),
        'critics'  => $r['critics'] === null ? null : (int)$r['critics'],
        'audience' => $r['audience'] === null ? null : (int)$r['audience'],
        'rt'       => $r['rt'],
        'poster'   => $r['poster'],
    ];
}

/**
 * The poster for a film, from TMDB's search API: the bare file name the page
 * expands (e.g. "abc123.jpg"), "" when TMDB has no poster for it, or null when
 * the lookup could not run (no TMDB_API_KEY, or TMDB did not answer), so a
 * later lookup can try again. The year narrows the search and is dropped if
 * nothing matches with it; among the results an exact title match wins. The
 * key may be a v3 API key or a v4 read access token.
 */
function mlTmdbPoster(string $title, int $year): ?string {
    $key = trim((string)($_ENV['TMDB_API_KEY'] ?? ''));
    if ($key === '' || $title === '') return null;
    $bearer = strlen($key) > 40;

    $search = function (bool $with_year) use ($key, $bearer, $title, $year): ?array {
        $q = ['query' => $title, 'include_adult' => 'false', 'language' => 'en-US', 'page' => 1];
        if ($with_year && $year > 1880) $q['primary_release_year'] = $year;
        if (!$bearer) $q['api_key'] = $key;
        $ch = curl_init('https://api.themoviedb.org/3/search/movie?' . http_build_query($q));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => array_merge(['accept: application/json'], $bearer ? ['Authorization: Bearer ' . $key] : []),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 8,
        ]);
        $res  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!$res || $code !== 200) return null;
        $d = json_decode($res, true);
        return is_array($d['results'] ?? null) ? $d['results'] : null;
    };

    $results = $search(true);
    if ($results === null) return null;
    if (!$results && $year > 1880) {
        $results = $search(false);
        if ($results === null) return null;
    }
    $want = mb_strtolower($title);
    $pick = null;
    foreach ($results as $r) {
        if (empty($r['poster_path'])) continue;
        $names = [mb_strtolower((string)($r['title'] ?? '')), mb_strtolower((string)($r['original_title'] ?? ''))];
        if (in_array($want, $names, true)) { $pick = $r; break; }
        if ($pick === null) $pick = $r;
    }
    $file = $pick ? ltrim((string)$pick['poster_path'], '/') : '';
    return preg_match('/^[A-Za-z0-9]{10,60}\.(jpg|png)$/', $file) ? $file : '';
}

/**
 * The poster for a film from English Wikipedia, for when TMDB cannot supply
 * one (no TMDB_API_KEY, or TMDB has none). Returns an https link to the image
 * on upload.wikimedia.org, "" when no film article with an image matches, or
 * null when Wikipedia did not answer, so a later lookup can try again.
 *
 * A full-text search for "<title> <year> film" returns candidate articles with
 * their lead image (pageimages, pilicense=any, since film posters are
 * non-free) and their short description, which for a film reads like
 * "2005 film by James McTeigue". The first result whose description says film
 * and the year wins; failing that, one that says film and whose title starts
 * with the movie's title.
 */
function mlWikiPoster(string $title, int $year): ?string {
    if ($title === '') return null;
    $q = [
        'action' => 'query', 'format' => 'json', 'formatversion' => 2,
        'generator' => 'search', 'gsrsearch' => trim($title . ' ' . ($year > 1880 ? $year : '') . ' film'),
        'gsrlimit' => 6, 'gsrnamespace' => 0,
        'prop' => 'pageimages|description', 'piprop' => 'thumbnail',
        'pithumbsize' => 500, 'pilicense' => 'any', 'redirects' => 1,
    ];
    $ch = curl_init('https://en.wikipedia.org/w/api.php?' . http_build_query($q));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['accept: application/json'],
        // Wikimedia asks API clients to identify themselves.
        CURLOPT_USERAGENT      => 'davenn.com-movielist/1.0 (https://davenn.com/movielist.html)',
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 8,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!$res || $code !== 200) return null;
    $d = json_decode($res, true);
    if (!is_array($d)) return null;
    $pages = $d['query']['pages'] ?? [];
    if (!is_array($pages)) return '';
    usort($pages, function ($a, $b) { return ($a['index'] ?? 99) <=> ($b['index'] ?? 99); });

    $want = mb_strtolower($title);
    $byYear = null; $byTitle = null;
    foreach ($pages as $p) {
        $img  = (string)($p['thumbnail']['source'] ?? '');
        $desc = mb_strtolower((string)($p['description'] ?? ''));
        if (!preg_match('#^https://upload\.wikimedia\.org/[^\s"\'<>]{1,260}$#', $img)) continue;
        if (strpos($desc, 'film') === false) continue;
        if ($byYear === null && $year > 1880 && strpos($desc, (string)$year) !== false) $byYear = $img;
        if ($byTitle === null && strpos(mb_strtolower((string)($p['title'] ?? '')), $want) === 0) $byTitle = $img;
    }
    return $byYear ?? $byTitle ?? '';
}

/**
 * The poster for an added movie: TMDB's when it has one, else Wikipedia's.
 * Same contract as the two lookups: a file name or link, "" for none found,
 * null when neither lookup could run.
 */
function mlFindPoster(string $title, int $year): ?string {
    $tmdb = mlTmdbPoster($title, $year);
    if ($tmdb !== null && $tmdb !== '') return $tmdb;
    $wiki = mlWikiPoster($title, $year);
    if ($wiki !== null && $wiki !== '') return $wiki;
    return ($tmdb === null && $wiki === null) ? null : '';
}

/**
 * Ask Claude to draft a list entry from a movie title.
 * Returns ['draft' => array] or ['error' => string].
 *
 * Only the parts that are matters of taste or common knowledge are drafted.
 * Rotten Tomatoes scores and the poster are left to the person adding the
 * movie: a remembered score is often a few points off, and an image URL from
 * memory is usually invented.
 */
function mlDraft(string $title, string $api_key): array {
    $prompt = 'Cali keeps a watch list of emotional movies: tearjerkers and feel-good favorites. Draft a list entry for the movie below, in the same voice as the example entries.

Movie: ' . $title . '

Report:
- found: true only if you are confident which real, released film this is. If not (you do not know it, the title is ambiguous, or it is not a film), set found to false, say why in note, and leave the other fields empty or 0.
- title: the film\'s usual English title, correctly capitalized.
- year: its original release year.
- emoji: one emoji for something specific in the film. It stands in for a poster.
- tissues: 1 to 5, how hard it makes people cry. 1 is dry eyes, 2 misty, 3 a few tears, 4 bring tissues, 5 the full box.
- vibe: one or two sentences, 20 to 35 words, warm and playful, saying what it is about and how it feels. No spoilers: never reveal how it ends or who dies. Hinting that the ending hurts is fine.
- tags: one to three short lowercase tags. Reuse these where they fit: teacher, coming of age, romance, teen, friendship, family, feel-good, comfort, inspiring, true story, drama, dark comedy, fantasy, road trip, grief, quirky.
- note: anything uncertain, such as two films sharing the title, or "".

Example entries:
Dead Poets Society (1989). Emoji 📜. 4 tissues. Tags: teacher, coming of age. Vibe: "Carpe diem, cardigans and poetry in a cave. A boarding-school story that ends with a salute you will feel in your chest."
Silver Linings Playbook (2012). Emoji 💃. 1 tissue. Tags: romance, feel-good. Vibe: "Two gloriously messy people, a dance competition and some serious Eagles superstition. Chaotic, warm and hopeful."
Big Fish (2003). Emoji 🐟. 4 tissues. Tags: fantasy, family. Vibe: "A son sorts the truth from his dad\'s tall tales of giants, witches and a field of daffodils. Whimsical, then the river ending gets you."';

    $schema = [
        'type'       => 'object',
        'properties' => [
            'found'   => ['type' => 'boolean'],
            'title'   => ['type' => 'string'],
            'year'    => ['type' => 'integer'],
            'emoji'   => ['type' => 'string'],
            'tissues' => ['type' => 'integer'],
            'vibe'    => ['type' => 'string'],
            'tags'    => ['type' => 'array', 'items' => ['type' => 'string']],
            'note'    => ['type' => 'string'],
        ],
        'required'             => ['found', 'title', 'year', 'emoji', 'tissues', 'vibe', 'tags', 'note'],
        'additionalProperties' => false,
    ];

    $payload = json_encode([
        'model'         => 'claude-opus-5-5',
        'max_tokens'    => 16000,
        // A declined request is retried server-side on the model Anthropic
        // recommends for that refusal category, instead of failing outright.
        'fallbacks'     => 'default',
        'output_config' => [
            'effort' => 'low',
            'format' => ['type' => 'json_schema', 'schema' => $schema],
        ],
        'messages'      => [['role' => 'user', 'content' => $prompt]],
    ]);

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'x-api-key: ' . $api_key,
            'anthropic-version: 2023-06-01',
            'anthropic-beta: server-side-fallback-2026-07-01',
            'content-type: application/json',
        ],
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT        => 90,
    ]);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = json_decode((string)$response, true);
    if (!$response || $http_code !== 200) {
        return ['error' => 'Could not draft that movie' . (isset($data['error']['message']) ? ': ' . $data['error']['message'] : '.')];
    }
    anLogAi((string)($data['model'] ?? 'claude-opus-5-5'), (array)($data['usage'] ?? []));
    if (($data['stop_reason'] ?? '') === 'refusal') return ['error' => 'Claude declined to draft that one. Fill it in by hand.'];

    // The last text block is the answer; if a fallback took over, the
    // declined model's text comes before it.
    $text = '';
    foreach ($data['content'] ?? [] as $blk) {
        if (($blk['type'] ?? '') === 'text') $text = trim($blk['text']);
    }
    $result = json_decode($text, true);
    return is_array($result) ? ['draft' => $result] : ['error' => 'Could not draft that movie.'];
}

// Tags as the page sends them (an array, or one comma-separated string),
// cleaned to at most three short lowercase words with no commas inside.
function mlTags($tags): array {
    if (!is_array($tags)) $tags = explode(',', (string)$tags);
    $out = [];
    foreach ($tags as $t) {
        $t = mb_substr(trim(mb_strtolower(str_replace(',', ' ', (string)$t))), 0, 30);
        if ($t !== '' && !in_array($t, $out, true)) $out[] = $t;
    }
    return array_slice($out, 0, 3);
}

// GET ?action=ml_movies
// Everything the page keeps on the server, in one request: every movie added
// from the page, oldest first, so the page can append them after its built-in
// list in the order they were added; and watched, keyed by the page's movie
// id, as {at: epoch ms, tissues: 0-5}.
if ($method === 'GET' && $action === 'ml_movies') {
    $rows = $pdo->query("SELECT * FROM ml_movies ORDER BY id")->fetchAll();
    $watched = [];
    foreach ($pdo->query("SELECT movie_id, tissues, UNIX_TIMESTAMP(watched_at) AS ts FROM ml_watched") as $w) {
        $watched[$w['movie_id']] = ['at' => (int)$w['ts'] * 1000, 'tissues' => (int)$w['tissues']];
    }
    echo json_encode(['success' => true, 'movies' => array_map('mlRow', $rows), 'watched' => (object)$watched]);
    exit;
}

// POST ?action=ml_watch  {id, watched, tissues}
// Checks a movie off (watched true) or un-checks it (false, which also drops
// its tissue count). tissues, 0-5, is how many it took; 0 means not rated.
// Re-sending watched true for a checked movie only updates tissues and keeps
// the original watched time. id is not checked against the built-in list,
// which only the page knows, so it is held to the shape of a page id.
if ($method === 'POST' && $action === 'ml_watch') {
    $b  = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = (string)($b['id'] ?? '');
    if (!preg_match('/^[A-Za-z0-9]{1,20}$/', $id)) { http_response_code(400); echo json_encode(['error' => 'Unknown movie.']); exit; }
    if (empty($b['watched'])) {
        $pdo->prepare("DELETE FROM ml_watched WHERE movie_id = ?")->execute([$id]);
    } else {
        $pdo->prepare("INSERT INTO ml_watched (movie_id, tissues) VALUES (?, ?) ON DUPLICATE KEY UPDATE tissues = VALUES(tissues)")
            ->execute([$id, max(0, min(5, (int)($b['tissues'] ?? 0)))]);
    }
    echo json_encode(['success' => true]);
    exit;
}

// POST ?action=ml_draft  {title}
// Claude drafts the year, emoji, tissue rating, vibe and tags from a title.
// Saves nothing itself: the page passes the draft straight on to ml_add.
// found is false when Claude does not recognize the title, with note saying
// why, and nothing is added. Rotten Tomatoes scores and the poster are never
// drafted. Open to anyone, so it is rate-limited per address (mlDraftLimit).
if ($method === 'POST' && $action === 'ml_draft') {
    $api_key = $_ENV['ANTHROPIC_API_KEY'] ?? '';
    if (!$api_key) { http_response_code(500); echo json_encode(['error' => 'Drafting is not configured on the server.']); exit; }

    $body  = json_decode(file_get_contents('php://input'), true);
    $title = mb_substr(trim((string)($body['title'] ?? '')), 0, 200);
    if ($title === '') { http_response_code(400); echo json_encode(['error' => 'Type a movie title first.']); exit; }
    mlDraftLimit($pdo);

    @set_time_limit(120);
    $d = mlDraft($title, $api_key);
    if (isset($d['error'])) { http_response_code(502); echo json_encode(['error' => $d['error']]); exit; }
    $r = $d['draft'];

    if (empty($r['found'])) {
        echo json_encode(['success' => true, 'found' => false, 'note' => trim((string)($r['note'] ?? '')) ?: 'Claude did not recognize that title.']);
        exit;
    }
    echo json_encode(['success' => true, 'found' => true, 'draft' => [
        'title'   => mb_substr(trim((string)($r['title'] ?? '')), 0, 200) ?: $title,
        'year'    => max(0, min(2100, (int)($r['year'] ?? 0))),
        'emoji'   => mb_substr(trim((string)($r['emoji'] ?? '')), 0, 8),
        'tissues' => max(1, min(5, (int)($r['tissues'] ?? 3))),
        'vibe'    => mb_substr(trim((string)($r['vibe'] ?? '')), 0, 400),
        'tags'    => mlTags($r['tags'] ?? []),
        'note'    => trim((string)($r['note'] ?? '')),
    ]]);
    exit;
}

// POST ?action=ml_add  {title, year, emoji, tissues, vibe, tags, critics, audience, rt, poster}
// Saves a movie and returns it in the ml_movies shape. rt takes a full Rotten
// Tomatoes link or a bare slug and keeps only the slug. poster is an https
// image link, or a bare TMDB file name that the page expands. critics,
// audience, rt and poster may all be left empty; an empty poster is looked up
// by title and year on TMDB, then Wikipedia (mlFindPoster), and stored as ""
// when neither has one, or left NULL for ml_poster to retry when no lookup
// could run.
if ($method === 'POST' && $action === 'ml_add') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];

    $title = mb_substr(trim((string)($b['title'] ?? '')), 0, 200);
    if ($title === '') { http_response_code(400); echo json_encode(['error' => 'A movie needs a title.']); exit; }

    $pct = function ($v): ?int {
        if ($v === null || trim((string)$v) === '') return null;
        return max(0, min(100, (int)$v));
    };

    $rt = trim((string)($b['rt'] ?? ''));
    if (preg_match('#rottentomatoes\.com/m/([A-Za-z0-9_\-]+)#', $rt, $m)) $rt = $m[1];
    if ($rt !== '' && !preg_match('/^[A-Za-z0-9_\-]{1,120}$/', $rt)) {
        http_response_code(400); echo json_encode(['error' => 'That Rotten Tomatoes link does not look right. Paste the movie page link, or leave it empty.']); exit;
    }

    $poster = trim((string)($b['poster'] ?? ''));
    if ($poster !== '' && !preg_match('#^https://[^\s"\'<>]{1,290}$#', $poster) && !preg_match('/^[A-Za-z0-9]{10,60}\.(jpg|png)$/', $poster)) {
        http_response_code(400); echo json_encode(['error' => 'The poster has to be an https image link, or left empty.']); exit;
    }
    $year = max(0, min(2100, (int)($b['year'] ?? 0)));
    $found = $poster === '' ? mlFindPoster($title, $year) : $poster;

    $pdo->prepare("INSERT INTO ml_movies (title, year, emoji, tissues, vibe, tags, critics, audience, rt, poster)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([
            $title,
            $year,
            mb_substr(trim((string)($b['emoji'] ?? '')), 0, 8),
            max(1, min(5, (int)($b['tissues'] ?? 3))),
            mb_substr(trim((string)($b['vibe'] ?? '')), 0, 400),
            implode(',', mlTags($b['tags'] ?? [])),
            $pct($b['critics'] ?? null),
            $pct($b['audience'] ?? null),
            $rt !== '' ? $rt : null,
            $found,
        ]);
    $st = $pdo->prepare("SELECT * FROM ml_movies WHERE id = ?");
    $st->execute([(int)$pdo->lastInsertId()]);
    echo json_encode(['success' => true, 'movie' => mlRow($st->fetch())]);
    exit;
}

// POST ?action=ml_poster  {id}
// Looks up the poster (TMDB, then Wikipedia) for an added movie that has never had one looked
// up (poster NULL), stores it, and returns the movie. The page calls it for
// such movies after loading the list, which fills in movies added before
// lookups existed, or while neither source answered. A movie whose poster is
// already set, or already known to have none (""), is returned unchanged, so
// each movie costs at most one successful lookup however often this is called.
if ($method === 'POST' && $action === 'ml_poster') {
    $b  = json_decode(file_get_contents('php://input'), true) ?: [];
    $st = $pdo->prepare("SELECT * FROM ml_movies WHERE id = ?");
    $st->execute([(int)($b['id'] ?? 0)]);
    $row = $st->fetch();
    if (!$row) { http_response_code(404); echo json_encode(['error' => 'Unknown movie.']); exit; }
    if ($row['poster'] === null) {
        $found = mlFindPoster((string)$row['title'], (int)$row['year']);
        if ($found !== null) {
            $pdo->prepare("UPDATE ml_movies SET poster = ? WHERE id = ? AND poster IS NULL")->execute([$found, $row['id']]);
            $row['poster'] = $found;
        }
    }
    echo json_encode(['success' => true, 'movie' => mlRow($row)]);
    exit;
}

// POST ?action=ml_delete  {id}
// Removes a movie that was added from the page, and its watched row. The
// built-in list in movielist.html is not in this table; it changes by editing
// the file.
if ($method === 'POST' && $action === 'ml_delete') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = (int)($b['id'] ?? 0);
    $st = $pdo->prepare("DELETE FROM ml_movies WHERE id = ?");
    $st->execute([$id]);
    if (!$st->rowCount()) { http_response_code(404); echo json_encode(['error' => 'That movie is not on the list.']); exit; }
    $pdo->prepare("DELETE FROM ml_watched WHERE movie_id = ?")->execute(['ml' . $id]);
    echo json_encode(['success' => true]);
    exit;
}

// ══════════════════════════════════════════════════════════════
// FINANCE
// ══════════════════════════════════════════════════════════════

// GET ?action=fn_vault
// The encrypted vault and its version. blob is null until the first save.
// Unlocked with the admin secret, the same one Stats uses. The page also
// derives its AES key from that secret (PBKDF2, in the browser), so the
// database only ever holds and returns ciphertext.
if ($method === 'GET' && $action === 'fn_vault') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '')) {
        http_response_code(401); echo json_encode(['error' => 'That secret was not accepted.']); exit;
    }
    $row = $pdo->query("SELECT ciphertext, version, UNIX_TIMESTAMP(updated_at) AS ts FROM fn_vault WHERE id = 1")->fetch();
    echo json_encode([
        'success'    => true,
        'blob'       => $row ? $row['ciphertext'] : null,
        'version'    => $row ? (int)$row['version'] : 0,
        'updated_at' => $row ? (int)$row['ts'] * 1000 : null,
    ]);
    exit;
}

// POST ?action=fn_save  {blob, version}
// Replaces the vault. version is the one the page last loaded; if another
// device has saved since, nothing is written and the reply is 409 with the
// current version, so the page reloads instead of overwriting newer data.
// blob is opaque ciphertext, held to a plain-text shape and 1 MB.
if ($method === 'POST' && $action === 'fn_save') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '')) {
        http_response_code(401); echo json_encode(['error' => 'That secret was not accepted.']); exit;
    }
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $blob = (string)($b['blob'] ?? '');
    $base = (int)($b['version'] ?? -1);
    if ($blob === '' || strlen($blob) > 1048576 || !preg_match('/^[A-Za-z0-9+\/=.]+$/', $blob)) {
        http_response_code(400); echo json_encode(['error' => 'That is not a vault.']); exit;
    }
    $pdo->beginTransaction();
    $cur = $pdo->query("SELECT version FROM fn_vault WHERE id = 1 FOR UPDATE")->fetchColumn();
    $cur = $cur === false ? 0 : (int)$cur;
    if ($base !== $cur) {
        $pdo->rollBack();
        http_response_code(409); echo json_encode(['error' => 'Changed on another device.', 'version' => $cur]); exit;
    }
    $pdo->prepare("INSERT INTO fn_vault (id, ciphertext, version) VALUES (1, ?, ?) ON DUPLICATE KEY UPDATE ciphertext = VALUES(ciphertext), version = VALUES(version)")
        ->execute([$blob, $cur + 1]);
    $pdo->commit();
    echo json_encode(['success' => true, 'version' => $cur + 1, 'updated_at' => time() * 1000]);
    exit;
}

// ══════════════════════════════════════════════════════════════
// GIFTS (unlisted; one shared list, open to anyone with the link)
// ══════════════════════════════════════════════════════════════

// The shapes the page works with. Ids and prices come back as numbers, and a
// timestamp as epoch ms, so the page never has to parse MySQL's formats.
function gfPerson(array $r): array {
    return [
        'id'       => (int)$r['id'],
        'name'     => $r['name'],
        'note'     => $r['note'],
        'birthday' => $r['birthday'],
    ];
}
function gfIdea(array $r): array {
    return [
        'id'        => (int)$r['id'],
        'person_id' => (int)$r['person_id'],
        'title'     => $r['title'],
        'link'      => $r['link'],
        'price'     => $r['price'] === null ? null : (float)$r['price'],
        'note'      => $r['note'],
        'status'    => $r['status'],
        'status_at' => (int)$r['status_ts'] * 1000,
    ];
}
const GF_IDEA_COLS = "id, person_id, title, link, price, note, status, UNIX_TIMESTAMP(status_at) AS status_ts";

// The person with this id if it is on the owner's list, else a 404 that ends
// the request. Every write that names a person goes through here, so a page
// can never reach a list another account kept from before Gifts went open.
function gfOwnedPerson(PDO $pdo, int $uid, int $id): array {
    $st = $pdo->prepare("SELECT * FROM gf_people WHERE id = ? AND user_id = ?");
    $st->execute([$id, $uid]);
    $p = $st->fetch();
    if (!$p) { http_response_code(404); echo json_encode(['error' => 'That person is not on your list.']); exit; }
    return $p;
}

/**
 * The account that owns the one shared Gifts list, as ['id' => int]. Gifts
 * used to sign in with a Toolshare account and keep a list per account; by
 * the owner's choice it now has no sign-in, and every request works on the
 * owner's list. The owner is GIFTS_USER_ID from .env, or, when that is unset
 * and exactly one account has ever used Gifts, that account, so the existing
 * list carries over with no setup. Anything else (a fresh install, or two
 * accounts with Gifts data) is a 503 until GIFTS_USER_ID is set. Lists other
 * accounts may have kept stay in the tables, unreachable from the page.
 */
function gfOwner(PDO $pdo): array {
    static $owner = null;
    if ($owner !== null) return $owner;
    $id = (int)($_ENV['GIFTS_USER_ID'] ?? 0);
    if (!$id) {
        $ids = $pdo->query("SELECT user_id FROM gf_people UNION SELECT user_id FROM gf_ideas LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) === 1) $id = (int)$ids[0];
    }
    if ($id) {
        $st = $pdo->prepare("SELECT id FROM tb_users WHERE id = ?");
        $st->execute([$id]);
        if (!$st->fetch()) $id = 0;
    }
    if (!$id) { http_response_code(503); echo json_encode(['error' => 'Gifts is not set up on the server yet.']); exit; }
    return $owner = ['id' => $id];
}

// GET ?action=gf_list
// The whole shared list in one request: people by name, and ideas oldest
// first. The page groups ideas under people itself. Open, like every Gifts
// endpoint: the list belongs to the owner's account (gfOwner).
if ($method === 'GET' && $action === 'gf_list') {
    $me = gfOwner($pdo);
    $st = $pdo->prepare("SELECT * FROM gf_people WHERE user_id = ? ORDER BY name");
    $st->execute([$me['id']]);
    $people = array_map('gfPerson', $st->fetchAll());
    $st = $pdo->prepare("SELECT " . GF_IDEA_COLS . " FROM gf_ideas WHERE user_id = ? ORDER BY id");
    $st->execute([$me['id']]);
    echo json_encode(['success' => true, 'people' => $people, 'ideas' => array_map('gfIdea', $st->fetchAll())]);
    exit;
}

// POST ?action=gf_person_save  {id?, name, note, birthday}
// Adds a person (no id) or replaces one's details (id). birthday is 'MM-DD',
// or empty to leave it unknown; Feb 29 is allowed.
if ($method === 'POST' && $action === 'gf_person_save') {
    $me = gfOwner($pdo);
    $b  = json_decode(file_get_contents('php://input'), true) ?: [];
    $name = mb_substr(trim((string)($b['name'] ?? '')), 0, 80);
    if ($name === '') { http_response_code(400); echo json_encode(['error' => 'A person needs a name.']); exit; }
    $note = mb_substr(trim((string)($b['note'] ?? '')), 0, 600);
    $bday = trim((string)($b['birthday'] ?? ''));
    if ($bday !== '' && (!preg_match('/^(\d\d)-(\d\d)$/', $bday, $m) || !checkdate((int)$m[1], (int)$m[2], 2000))) {
        http_response_code(400); echo json_encode(['error' => 'That birthday is not a real date.']); exit;
    }
    $bday = $bday !== '' ? $bday : null;

    $id = (int)($b['id'] ?? 0);
    if ($id) {
        gfOwnedPerson($pdo, (int)$me['id'], $id);
        $pdo->prepare("UPDATE gf_people SET name = ?, note = ?, birthday = ? WHERE id = ?")->execute([$name, $note, $bday, $id]);
    } else {
        $pdo->prepare("INSERT INTO gf_people (user_id, name, note, birthday) VALUES (?, ?, ?, ?)")->execute([$me['id'], $name, $note, $bday]);
        $id = (int)$pdo->lastInsertId();
    }
    echo json_encode(['success' => true, 'person' => gfPerson(gfOwnedPerson($pdo, (int)$me['id'], $id))]);
    exit;
}

// POST ?action=gf_person_delete  {id}
// Removes a person and, through the foreign key, every idea filed under them.
if ($method === 'POST' && $action === 'gf_person_delete') {
    $me = gfOwner($pdo);
    $b  = json_decode(file_get_contents('php://input'), true) ?: [];
    $st = $pdo->prepare("DELETE FROM gf_people WHERE id = ? AND user_id = ?");
    $st->execute([(int)($b['id'] ?? 0), $me['id']]);
    if (!$st->rowCount()) { http_response_code(404); echo json_encode(['error' => 'That person is not on your list.']); exit; }
    echo json_encode(['success' => true]);
    exit;
}

// POST ?action=gf_idea_save  {id?, person_id, title, link, price, note, status}
// Adds an idea (no id) or replaces one (id), which can also move it to another
// person. link must be http(s) so it is safe to render as a link; price is
// optional. status_at moves only when status actually changes, so re-saving a
// given gift's note keeps the date it was given.
if ($method === 'POST' && $action === 'gf_idea_save') {
    $me  = gfOwner($pdo);
    $uid = (int)$me['id'];
    $b   = json_decode(file_get_contents('php://input'), true) ?: [];
    $pid = (int)gfOwnedPerson($pdo, $uid, (int)($b['person_id'] ?? 0))['id'];

    $title = mb_substr(trim((string)($b['title'] ?? '')), 0, 200);
    if ($title === '') { http_response_code(400); echo json_encode(['error' => 'An idea needs a name.']); exit; }
    $link = trim((string)($b['link'] ?? ''));
    if ($link !== '' && !preg_match('#^https?://[^\s"<>]{1,590}$#i', $link)) {
        http_response_code(400); echo json_encode(['error' => 'The link has to start with http:// or https://, or be left empty.']); exit;
    }
    $price = trim(str_replace(['$', ','], '', (string)($b['price'] ?? '')));
    if ($price !== '' && (!is_numeric($price) || (float)$price < 0 || (float)$price >= 10000000)) {
        http_response_code(400); echo json_encode(['error' => 'The price has to be a number, or left empty.']); exit;
    }
    $price  = $price !== '' ? round((float)$price, 2) : null;
    $note   = mb_substr(trim((string)($b['note'] ?? '')), 0, 600);
    $status = in_array($b['status'] ?? '', ['idea', 'bought', 'given'], true) ? $b['status'] : 'idea';

    $id = (int)($b['id'] ?? 0);
    if ($id) {
        // status_at is assigned before status, so the comparison sees the old value.
        $st = $pdo->prepare("UPDATE gf_ideas SET person_id = ?, title = ?, link = ?, price = ?, note = ?,
                                 status_at = IF(status = ?, status_at, NOW()), status = ?
                             WHERE id = ? AND user_id = ?");
        $st->execute([$pid, $title, $link, $price, $note, $status, $status, $id, $uid]);
        $chk = $pdo->prepare("SELECT 1 FROM gf_ideas WHERE id = ? AND user_id = ?");
        $chk->execute([$id, $uid]);
        if (!$chk->fetch()) { http_response_code(404); echo json_encode(['error' => 'That idea is not on your list.']); exit; }
    } else {
        $pdo->prepare("INSERT INTO gf_ideas (user_id, person_id, title, link, price, note, status) VALUES (?, ?, ?, ?, ?, ?, ?)")
            ->execute([$uid, $pid, $title, $link, $price, $note, $status]);
        $id = (int)$pdo->lastInsertId();
    }
    $st = $pdo->prepare("SELECT " . GF_IDEA_COLS . " FROM gf_ideas WHERE id = ?");
    $st->execute([$id]);
    echo json_encode(['success' => true, 'idea' => gfIdea($st->fetch())]);
    exit;
}

// POST ?action=gf_idea_delete  {id}
if ($method === 'POST' && $action === 'gf_idea_delete') {
    $me = gfOwner($pdo);
    $b  = json_decode(file_get_contents('php://input'), true) ?: [];
    $st = $pdo->prepare("DELETE FROM gf_ideas WHERE id = ? AND user_id = ?");
    $st->execute([(int)($b['id'] ?? 0), $me['id']]);
    if (!$st->rowCount()) { http_response_code(404); echo json_encode(['error' => 'That idea is not on your list.']); exit; }
    echo json_encode(['success' => true]);
    exit;
}

/**
 * Cap on list photos: 30 an hour for the whole list. Gifts is open to anyone
 * with the link and each scan is a paid Claude call, so this is what bounds
 * the bill. One cap for everyone, not per address, so it cannot be dodged by
 * changing address; the cost is that a burst from someone else can make the
 * owner wait out the hour.
 */
function gfScanLimit(PDO $pdo, int $uid): void {
    $pdo->exec("DELETE FROM gf_scan_log WHERE created_at < NOW() - INTERVAL 1 DAY");
    $st = $pdo->prepare("SELECT COUNT(*) FROM gf_scan_log WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR");
    $st->execute([$uid]);
    if ((int)$st->fetchColumn() >= 30) {
        http_response_code(429); echo json_encode(['error' => 'That is a lot of photos for one hour. Try again later.']); exit;
    }
    $pdo->prepare("INSERT INTO gf_scan_log (user_id) VALUES (?)")->execute([$uid]);
}

/**
 * Ask Claude to read a photo or screenshot of a list of gift ideas. Returns
 * ['result' => decoded object] or ['error' => message]. Same shape of call as
 * cpReadSheet (one image, structured output), with server-side fallbacks so a
 * declined read is retried instead of failing.
 */
function gfReadList(string $bytes, string $media_type, string $api_key): array {
    $prompt = 'This is a photo or screenshot of a list of gift ideas. It might be handwritten, printed, a note on a phone, a wish list, a shopping cart or a store page.

List every separate thing someone could buy as a gift, in the order they appear. For each one:
- title: a short name for it as written, keeping useful detail such as brand, size or colour. Fix obvious misspellings, but do not invent detail that is not there.
- price: the price shown beside it as a plain number such as "24.99", or "" if none is shown.
- link: a web address only if one is written out in full beside it, starting with http:// or https://, or "".

Leave out headings, crossed-out items, totals, shipping lines, and anything that is not a thing to buy. Do not merge separate items or split one item into several. If a word is unreadable, give your best reading and mention it in note. Set readable to false only if the image has no list of things to buy at all.';

    $schema = [
        'type'       => 'object',
        'properties' => [
            'readable' => ['type' => 'boolean'],
            'note'     => ['type' => 'string', 'description' => 'Anything unclear, or "" if the read was clean.'],
            'items'    => [
                'type'  => 'array',
                'items' => [
                    'type'       => 'object',
                    'properties' => [
                        'title' => ['type' => 'string'],
                        'price' => ['type' => 'string'],
                        'link'  => ['type' => 'string'],
                    ],
                    'required'             => ['title', 'price', 'link'],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required'             => ['readable', 'note', 'items'],
        'additionalProperties' => false,
    ];

    $payload = json_encode([
        'model'         => 'claude-opus-5-5',
        'max_tokens'    => 16000,
        // A declined request is retried server-side on the model Anthropic
        // recommends for that refusal category, instead of failing outright.
        'fallbacks'     => 'default',
        'output_config' => [
            'effort' => 'medium',
            'format' => ['type' => 'json_schema', 'schema' => $schema],
        ],
        'messages'      => [[
            'role'    => 'user',
            'content' => [
                ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $media_type, 'data' => base64_encode($bytes)]],
                ['type' => 'text',  'text'   => $prompt],
            ],
        ]],
    ]);

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'x-api-key: ' . $api_key,
            'anthropic-version: 2023-06-01',
            'anthropic-beta: server-side-fallback-2026-07-01',
            'content-type: application/json',
        ],
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT        => 150,
    ]);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = json_decode((string)$response, true);
    if (!$response || $http_code !== 200) {
        return ['error' => 'Could not read that photo' . (isset($data['error']['message']) ? ': ' . $data['error']['message'] : '.')];
    }
    anLogAi((string)($data['model'] ?? 'claude-opus-5-5'), (array)($data['usage'] ?? []));
    if (($data['stop_reason'] ?? '') === 'refusal') return ['error' => 'Claude declined to read that photo. Type the list instead.'];

    // The last text block is the answer; if a fallback took over, the
    // declined model's text comes before it.
    $text = '';
    foreach ($data['content'] ?? [] as $blk) {
        if (($blk['type'] ?? '') === 'text') $text = trim($blk['text']);
    }
    $result = json_decode($text, true);
    return is_array($result) ? ['result' => $result] : ['error' => 'Could not read that photo.'];
}

// POST ?action=gf_scan  (multipart: photo)
// Reads a photo or screenshot of a gift list into items {title, price, link}.
// Saves nothing: the page puts the items in the Add a list box as lines for
// the person to check and edit, and only Add saves them, through
// gf_idea_save. The photo is never written to disk, and is shrunk with
// cpPrepareImage first. Rate-limited for the whole list (gfScanLimit).
if ($method === 'POST' && $action === 'gf_scan') {
    $me = gfOwner($pdo);
    $api_key = $_ENV['ANTHROPIC_API_KEY'] ?? '';
    if (!$api_key) { http_response_code(500); echo json_encode(['error' => 'Photo reading is not configured on the server.']); exit; }

    if (empty($_FILES['photo']['tmp_name'])) {
        http_response_code(400); echo json_encode(['error' => 'No image provided.']); exit;
    }
    $ext      = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
    $mime_map = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
    if (!isset($mime_map[$ext])) { http_response_code(400); echo json_encode(['error' => 'Use a JPG, PNG, WebP or GIF image.']); exit; }
    if ($_FILES['photo']['size'] > 10 * 1024 * 1024) { http_response_code(400); echo json_encode(['error' => 'The image must be under 10 MB.']); exit; }
    gfScanLimit($pdo, (int)$me['id']);

    @set_time_limit(180);
    [$bytes, $media_type] = cpPrepareImage(file_get_contents($_FILES['photo']['tmp_name']), $mime_map[$ext]);
    $r = gfReadList($bytes, $media_type, $api_key);
    if (isset($r['error'])) { http_response_code(502); echo json_encode(['error' => $r['error']]); exit; }
    $res = $r['result'];

    $items = [];
    foreach ((array)($res['items'] ?? []) as $it) {
        if (!is_array($it)) continue;
        $title = mb_substr(trim((string)($it['title'] ?? '')), 0, 200);
        if ($title === '') continue;
        $price = trim(str_replace(['$', ','], '', (string)($it['price'] ?? '')));
        $link  = trim((string)($it['link'] ?? ''));
        $items[] = [
            'title' => $title,
            'price' => is_numeric($price) && (float)$price >= 0 && (float)$price < 10000000 ? $price : '',
            'link'  => preg_match('#^https?://[^\s"<>]{1,590}$#i', $link) ? $link : '',
        ];
        if (count($items) >= 100) break;
    }
    echo json_encode([
        'success'  => true,
        'readable' => !empty($res['readable']) && count($items) > 0,
        'note'     => trim((string)($res['note'] ?? '')),
        'items'    => $items,
    ]);
    exit;
}

// ══════════════════════════════════════════════════════════════
// SECRET SANTA (unlisted; the family exchange, name + 4-digit PIN)
// ══════════════════════════════════════════════════════════════

// The organizer's account (Davenn) is made on first use from SS_ADMIN_PIN in
// the server .env, so the PIN never sits in this public repo. Unset, there is
// no organizer and the admin endpoints answer 403. The ss_state row is made
// here too.
// If someone already signed up as "davenn" before the organizer existed (the
// owner signing up before SS_ADMIN_PIN was set), that row becomes the
// organizer: its PIN is set to SS_ADMIN_PIN and its token replaced, so only
// someone who knows the .env PIN can use it from then on. Its interests stay.
function ssSetup(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    // The tables were made in the database's default character set, which
    // cannot hold a four-byte emoji, so an emoji in a chat, a notice or the
    // interests box was stored as "?". Convert each once, as ml_movies was;
    // on later requests this is one cheap metadata read.
    try {
        $old = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME IN ('ss_people', 'ss_state', 'ss_msgs') AND TABLE_COLLATION NOT LIKE 'utf8mb4%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($old as $t) $pdo->exec("ALTER TABLE `$t` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
    $pdo->exec("INSERT IGNORE INTO ss_state (id) VALUES (1)");
    $pin = (string)($_ENV['SS_ADMIN_PIN'] ?? '');
    if (!preg_match('/^\d{4}$/', $pin)) return;
    if ($pdo->query("SELECT COUNT(*) FROM ss_people WHERE is_admin = 1")->fetchColumn()) return;
    $st = $pdo->prepare("UPDATE ss_people SET is_admin = 1, pin = ?, token = ? WHERE name_key = 'davenn'");
    $st->execute([$pin, bin2hex(random_bytes(24))]);
    if ($st->rowCount()) return;
    $pdo->prepare("INSERT IGNORE INTO ss_people (name, name_key, pin, token, is_admin) VALUES ('Davenn', 'davenn', ?, ?, 1)")
        ->execute([$pin, bin2hex(random_bytes(24))]);
}

function ssState(PDO $pdo): array {
    ssSetup($pdo);
    return $pdo->query("SELECT * FROM ss_state WHERE id = 1")->fetch() ?: [];
}

// A name as shown: trimmed, inner spaces collapsed, at most 40 characters.
// Its lowercase form is the key, so "mary" and "Mary " are the same person.
function ssName($s): string {
    return trim(preg_replace('/\s+/u', ' ', (string)$s));
}
function ssKey(string $name): string { return mb_strtolower($name); }

// The signed-in person (X-SS-Token), or 401.
function ssMe(PDO $pdo): array {
    ssSetup($pdo);
    $t = (string)($_SERVER['HTTP_X_SS_TOKEN'] ?? '');
    if (strlen($t) === 48) {
        $st = $pdo->prepare("SELECT * FROM ss_people WHERE token = ?");
        $st->execute([$t]);
        if ($row = $st->fetch()) return $row;
    }
    http_response_code(401); echo json_encode(['error' => 'Please log in again.']); exit;
}
function ssAdmin(PDO $pdo): array {
    $me = ssMe($pdo);
    if (!(int)$me['is_admin']) { http_response_code(403); echo json_encode(['error' => 'Only the organizer can do that.']); exit; }
    return $me;
}

// Wrong PINs: 10 per address in 15 minutes, then a wait. Names are listed on
// the page, so the PIN is the only secret; this keeps it from being guessed.
function ssTryLimit(PDO $pdo, bool $failed): void {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    if ($failed) { $pdo->prepare("INSERT INTO ss_tries (ip) VALUES (?)")->execute([$ip]); return; }
    $pdo->exec("DELETE FROM ss_tries WHERE created_at < NOW() - INTERVAL 1 DAY");
    $st = $pdo->prepare("SELECT COUNT(*) FROM ss_tries WHERE ip = ? AND created_at > NOW() - INTERVAL 15 MINUTE");
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= 10) {
        http_response_code(429); echo json_encode(['error' => 'Too many tries. Wait 15 minutes, or ask Davenn for your PIN.']); exit;
    }
}

// Push a message to some people (ids), or to everyone when $ids is null.
// Runs after the answer has gone back where PHP-FPM allows, so a slow push
// service never holds up the page. Gone subscriptions are deleted.
function ssPush(PDO $pdo, ?array $ids, string $body, string $tag): void {
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    try {
        if ($ids === null) $subs = $pdo->query("SELECT * FROM ss_push")->fetchAll();
        else {
            $ids = array_values(array_filter(array_map('intval', $ids)));
            if (!$ids) return;
            $st = $pdo->prepare("SELECT * FROM ss_push WHERE person_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
            $st->execute($ids);
            $subs = $st->fetchAll();
        }
        foreach ($subs as $sub) {
            $code = crPushSend($pdo, $sub, ['title' => 'Secret Santa', 'body' => $body, 'tag' => $tag, 'url' => '/secretsanta.html', 'icon' => '/icons/secretsanta-192.png']);
            if ($code === 404 || $code === 410) $pdo->prepare("DELETE FROM ss_push WHERE person_id = ?")->execute([$sub['person_id']]);
        }
    } catch (Throwable $e) {}
}

function ssNotice(array $S): ?array {
    return $S['notice'] ? ['text' => $S['notice'], 'at' => $S['notice_at']] : null;
}

function ssMsgs(PDO $pdo, int $santa, int $giftee, bool $iAmSanta): array {
    $st = $pdo->prepare("SELECT id, from_santa, body, created_at FROM ss_msgs WHERE santa_id = ? AND giftee_id = ? ORDER BY id");
    $st->execute([$santa, $giftee]);
    return array_map(fn($m) => [
        'id' => (int)$m['id'], 'mine' => (bool)$m['from_santa'] === $iAmSanta, 'body' => $m['body'], 'at' => $m['created_at'],
    ], $st->fetchAll());
}

// GET ?action=ss_home
// The front page: whether the names have been drawn, everyone who has
// signed up (names only, in sign-up order), and the organizer's notice.
if ($method === 'GET' && $action === 'ss_home') {
    $S = ssState($pdo);
    $names = $pdo->query("SELECT name FROM ss_people ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    echo json_encode(['started' => !empty($S['drawn_at']), 'names' => $names, 'notice' => ssNotice($S)]);
    exit;
}

// POST ?action=ss_signup  body: { name, pin }
// Joins the exchange with a name and a 4-digit PIN, and signs this device
// in. Closed once the names are drawn. A name already taken (ignoring case)
// is refused, since the name is how people log in.
if ($method === 'POST' && $action === 'ss_signup') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $S = ssState($pdo);
    if (!empty($S['drawn_at'])) { http_response_code(409); echo json_encode(['error' => 'Names have already been drawn, so sign up is closed. Ask Davenn.']); exit; }
    $name = ssName($b['name'] ?? '');
    $pin = (string)($b['pin'] ?? '');
    if ($name === '' || mb_strlen($name) > 40) { http_response_code(400); echo json_encode(['error' => 'Type your name.']); exit; }
    if (!preg_match('/^\d{4}$/', $pin)) { http_response_code(400); echo json_encode(['error' => 'Your PIN needs to be 4 numbers.']); exit; }
    $st = $pdo->prepare("SELECT COUNT(*) FROM ss_people WHERE name_key = ?");
    $st->execute([ssKey($name)]);
    if ($st->fetchColumn()) { http_response_code(409); echo json_encode(['error' => 'Someone has already signed up as ' . $name . '. If that is you, tap Log in. Otherwise add your last initial.']); exit; }
    $token = bin2hex(random_bytes(24));
    $pdo->prepare("INSERT INTO ss_people (name, name_key, pin, token) VALUES (?, ?, ?, ?)")->execute([$name, ssKey($name), $pin, $token]);
    echo json_encode(['token' => $token]);
    exit;
}

// POST ?action=ss_login  body: { name, pin }
// Signs a device in. Every device of one person shares the same token, so
// signing in on a new phone does not sign out the old one. Wrong PINs are
// limited by ssTryLimit().
if ($method === 'POST' && $action === 'ss_login') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    ssSetup($pdo);
    ssTryLimit($pdo, false);
    $st = $pdo->prepare("SELECT token, pin FROM ss_people WHERE name_key = ?");
    $st->execute([ssKey(ssName($b['name'] ?? ''))]);
    $row = $st->fetch();
    if (!$row || !hash_equals($row['pin'], (string)($b['pin'] ?? ''))) {
        ssTryLimit($pdo, true);
        http_response_code(401); echo json_encode(['error' => 'That name and PIN do not match. Ask Davenn if you forgot.']); exit;
    }
    echo json_encode(['token' => $row['token']]);
    exit;
}

// GET ?action=ss_me  header: X-SS-Token  (&poll=1 for the page's background refresh)
// Everything on a person's own page: their name and interests, and once the
// names are drawn, who they buy for (with that person's interests) and both
// anonymous chats. Their own Secret Santa's name is never sent.
if ($method === 'GET' && $action === 'ss_me') {
    if (!empty($_GET['poll'])) $an_skip = true;
    $me = ssMe($pdo);
    $S = ssState($pdo);
    $out = [
        'me' => ['name' => $me['name'], 'interests' => (string)$me['interests'], 'admin' => (bool)$me['is_admin']],
        'started' => !empty($S['drawn_at']), 'notice' => ssNotice($S),
        'giftee' => null, 'ask' => [], 'santa' => [], 'has_santa' => false,
    ];
    if ($out['started'] && $me['giftee_id']) {
        $st = $pdo->prepare("SELECT id, name, interests FROM ss_people WHERE id = ?");
        $st->execute([$me['giftee_id']]);
        if ($g = $st->fetch()) {
            $out['giftee'] = ['name' => $g['name'], 'interests' => (string)$g['interests']];
            $out['ask'] = ssMsgs($pdo, (int)$me['id'], (int)$g['id'], true);
        }
    }
    if ($out['started']) {
        $st = $pdo->prepare("SELECT id FROM ss_people WHERE giftee_id = ?");
        $st->execute([$me['id']]);
        if ($santa = $st->fetchColumn()) {
            $out['has_santa'] = true;
            $out['santa'] = ssMsgs($pdo, (int)$santa, (int)$me['id'], false);
        }
    }
    echo json_encode($out);
    exit;
}

// POST ?action=ss_interests  body: { text }  header: X-SS-Token
// Saves "My current interests and gift ideas", which their Secret Santa sees.
if ($method === 'POST' && $action === 'ss_interests') {
    $me = ssMe($pdo);
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $text = trim((string)($b['text'] ?? ''));
    if (mb_strlen($text) > 3000) { http_response_code(400); echo json_encode(['error' => 'That is a bit long. Please shorten it.']); exit; }
    $pdo->prepare("UPDATE ss_people SET interests = ? WHERE id = ?")->execute([$text, $me['id']]);
    echo json_encode(['success' => true]);
    exit;
}

// POST ?action=ss_send  body: { to: 'giftee' | 'santa', body }  header: X-SS-Token
// Sends an anonymous message: to the person they buy for ("giftee"), or back
// to their own Secret Santa ("santa"). The other side gets a push if they
// turned notifications on. Neither message names who is buying.
if ($method === 'POST' && $action === 'ss_send') {
    $me = ssMe($pdo);
    $S = ssState($pdo);
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $text = trim((string)($b['body'] ?? ''));
    if ($text === '' || mb_strlen($text) > 1000) { http_response_code(400); echo json_encode(['error' => 'Type a message first (up to 1000 letters).']); exit; }
    if (empty($S['drawn_at'])) { http_response_code(409); echo json_encode(['error' => 'Names have not been drawn yet.']); exit; }
    if (($b['to'] ?? '') === 'giftee') {
        if (!$me['giftee_id']) { http_response_code(409); echo json_encode(['error' => 'You do not have a person yet.']); exit; }
        $pdo->prepare("INSERT INTO ss_msgs (santa_id, giftee_id, from_santa, body) VALUES (?, ?, 1, ?)")->execute([$me['id'], $me['giftee_id'], $text]);
        echo json_encode(['success' => true]);
        ssPush($pdo, [(int)$me['giftee_id']], 'Your Secret Santa sent you a message.', 'ss-santa');
        exit;
    }
    $st = $pdo->prepare("SELECT id FROM ss_people WHERE giftee_id = ?");
    $st->execute([$me['id']]);
    $santa = (int)$st->fetchColumn();
    if (!$santa) { http_response_code(409); echo json_encode(['error' => 'Nobody has you yet.']); exit; }
    $pdo->prepare("INSERT INTO ss_msgs (santa_id, giftee_id, from_santa, body) VALUES (?, ?, 0, ?)")->execute([$santa, $me['id'], $text]);
    echo json_encode(['success' => true]);
    ssPush($pdo, [$santa], $me['name'] . ' answered your question.', 'ss-ask');
    exit;
}

// POST ?action=ss_push  body: { sub: { endpoint, keys: { p256dh, auth } } } or { off: true }  header: X-SS-Token
// Turns notifications on or off for this person: the organizer's notices
// and new chat messages. One device per person; a new one replaces the old.
// The page gets the public key from cr_push_key.
if ($method === 'POST' && $action === 'ss_push') {
    $me = ssMe($pdo);
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    if (!empty($b['off'])) {
        $pdo->prepare("DELETE FROM ss_push WHERE person_id = ?")->execute([$me['id']]);
        echo json_encode(['on' => false]); exit;
    }
    $endpoint = (string)($b['sub']['endpoint'] ?? '');
    $p256dh = (string)($b['sub']['keys']['p256dh'] ?? '');
    $auth = (string)($b['sub']['keys']['auth'] ?? '');
    if (strlen($endpoint) > 1000 || !crPushHostOk($endpoint)
        || !preg_match('/^[A-Za-z0-9_-]{80,100}$/', $p256dh) || !preg_match('/^[A-Za-z0-9_-]{16,30}$/', $auth)) {
        http_response_code(400); echo json_encode(['error' => 'This phone cannot get notifications from this page.']); exit;
    }
    $pdo->prepare("REPLACE INTO ss_push (person_id, endpoint, p256dh, auth) VALUES (?, ?, ?, ?)")->execute([$me['id'], $endpoint, $p256dh, $auth]);
    echo json_encode(['on' => true]);
    exit;
}

// GET ?action=ss_admin  header: X-SS-Token (the organizer's)
// Everyone's name and PIN, so the organizer can help anyone who forgets,
// and whether each has notifications on. Once the names are drawn, also who
// each person buys for (giftee). Only the organizer can see the whole list.
if ($method === 'GET' && $action === 'ss_admin') {
    ssAdmin($pdo);
    $rows = $pdo->query("SELECT p.id, p.name, p.pin, p.is_admin, (s.person_id IS NOT NULL) AS push, g.name AS giftee
        FROM ss_people p LEFT JOIN ss_push s ON s.person_id = p.id LEFT JOIN ss_people g ON g.id = p.giftee_id ORDER BY p.name")->fetchAll();
    echo json_encode(['people' => array_map(fn($r) => [
        'id' => (int)$r['id'], 'name' => $r['name'], 'pin' => $r['pin'], 'admin' => (bool)$r['is_admin'], 'push' => (bool)$r['push'], 'giftee' => $r['giftee'],
    ], $rows)]);
    exit;
}

// POST ?action=ss_draw  header: X-SS-Token (the organizer's)
// Starts the Secret Santa: shuffles everyone into one circle and gives each
// person the next one round it. Nobody gets themselves, and with three or
// more nobody is paired both ways. Closes sign up and tells everyone with
// notifications on.
if ($method === 'POST' && $action === 'ss_draw') {
    ssAdmin($pdo);
    $pdo->beginTransaction();
    $S = $pdo->query("SELECT * FROM ss_state WHERE id = 1 FOR UPDATE")->fetch();
    if (!empty($S['drawn_at'])) { $pdo->rollBack(); http_response_code(409); echo json_encode(['error' => 'Names were already drawn.']); exit; }
    $ids = array_map('intval', $pdo->query("SELECT id FROM ss_people")->fetchAll(PDO::FETCH_COLUMN));
    if (count($ids) < 3) { $pdo->rollBack(); http_response_code(400); echo json_encode(['error' => 'At least 3 people need to sign up first.']); exit; }
    for ($i = count($ids) - 1; $i > 0; $i--) { $j = random_int(0, $i); [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]]; }
    $up = $pdo->prepare("UPDATE ss_people SET giftee_id = ? WHERE id = ?");
    foreach ($ids as $i => $id) $up->execute([$ids[($i + 1) % count($ids)], $id]);
    $pdo->exec("UPDATE ss_state SET drawn_at = NOW() WHERE id = 1");
    $pdo->commit();
    echo json_encode(['success' => true, 'count' => count($ids)]);
    ssPush($pdo, null, 'Names are drawn! Open the page to see who you are buying for.', 'ss-draw');
    exit;
}

// POST ?action=ss_undraw  header: X-SS-Token (the organizer's)
// Undoes the draw so someone late can still sign up: clears everyone's
// person and every chat message, and reopens sign up. Interests are kept.
if ($method === 'POST' && $action === 'ss_undraw') {
    ssAdmin($pdo);
    $pdo->exec("UPDATE ss_people SET giftee_id = NULL");
    $pdo->exec("DELETE FROM ss_msgs");
    $pdo->exec("UPDATE ss_state SET drawn_at = NULL WHERE id = 1");
    echo json_encode(['success' => true]);
    exit;
}

// POST ?action=ss_remove  body: { id }  header: X-SS-Token (the organizer's)
// Takes someone off the list (a duplicate, or someone not coming). Only
// before the draw, and never the organizer.
if ($method === 'POST' && $action === 'ss_remove') {
    ssAdmin($pdo);
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    if (!empty(ssState($pdo)['drawn_at'])) { http_response_code(409); echo json_encode(['error' => 'Undo the draw first.']); exit; }
    $pdo->prepare("DELETE FROM ss_push WHERE person_id = ?")->execute([(int)($b['id'] ?? 0)]);
    $pdo->prepare("DELETE FROM ss_people WHERE id = ? AND is_admin = 0")->execute([(int)($b['id'] ?? 0)]);
    echo json_encode(['success' => true]);
    exit;
}

// POST ?action=ss_notice  body: { text }  header: X-SS-Token (the organizer's)
// The notification blast: the text shows at the top of everyone's page
// until replaced, and goes out as a push to everyone who turned
// notifications on. Empty text clears the notice without sending anything.
if ($method === 'POST' && $action === 'ss_notice') {
    ssAdmin($pdo);
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $text = trim((string)($b['text'] ?? ''));
    if (mb_strlen($text) > 500) { http_response_code(400); echo json_encode(['error' => 'Keep it under 500 letters.']); exit; }
    if ($text === '') {
        $pdo->exec("UPDATE ss_state SET notice = NULL, notice_at = NULL WHERE id = 1");
        echo json_encode(['success' => true, 'sent' => 0]); exit;
    }
    $pdo->prepare("UPDATE ss_state SET notice = ?, notice_at = NOW() WHERE id = 1")->execute([$text]);
    $sent = (int)$pdo->query("SELECT COUNT(*) FROM ss_push")->fetchColumn();
    echo json_encode(['success' => true, 'sent' => $sent]);
    ssPush($pdo, null, $text, 'ss-notice');
    exit;
}

// ══════════════════════════════════════════════════════════════
// BUDDY BRAWL (rooms for a TV and up to eight phones)
// ══════════════════════════════════════════════════════════════

// The game (buddybrawl.html) runs on the host: the TV, or one phone when there is
// no TV. The phones connect to it directly with WebRTC, which on one Wi-Fi network or hotspot needs no server at all
// once connected, so these endpoints are only the introductions (bk_new,
// bk_join, and offers and answers through bk_send / bk_poll / bk_host) and a
// slow fallback: a phone that cannot connect directly sends its controls with
// bk_relay a few times a second and gets back the host's latest snapshot,
// which the host writes through bk_host. No STUN or TURN server is used, so
// no third party learns anyone's address; a direct connection only forms
// between phones that can reach each other on their own network.
// The bk_ prefix is from Bonk Arena, the game that became Party Brawl. Offers
// and snapshots carry g: 'rumpus', Buddy Brawl's first name.

function bkName($s): string {
    $n = mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F<>]/u', '', (string)$s)), 0, 12);
    return $n === '' ? 'Goober' : $n;
}

// The phone the X-BK-Token header names, with its room's code, or answer 401.
// What every phone in a room is pressing, as one short code. The first 18
// characters of a phone's input are its message number, which always changes,
// so they are left out.
function bkSig(PDO $pdo, int $room): string {
    $st = $pdo->prepare("SELECT pid, SUBSTRING(input, 19) FROM bk_players WHERE room_id = ? AND pid > 0 ORDER BY pid");
    $st->execute([$room]);
    return md5(json_encode($st->fetchAll(PDO::FETCH_NUM)));
}

function bkMe(PDO $pdo): array {
    $st = $pdo->prepare("SELECT p.*, r.code FROM bk_players p JOIN bk_rooms r ON r.id = p.room_id WHERE p.tok = ?");
    $st->execute([hash('sha256', (string)($_SERVER['HTTP_X_BK_TOKEN'] ?? ''))]);
    $me = $st->fetch();
    if (!$me) { http_response_code(401); echo json_encode(['error' => 'That room has closed.']); exit; }
    return $me;
}

// Caps making and joining rooms per address per hour. A family on one
// hotspot shares an address, so the caps are generous.
function bkLimit(PDO $pdo, string $kind, int $max): void {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $pdo->exec("DELETE FROM bk_log WHERE created_at < NOW() - INTERVAL 1 DAY");
    $st = $pdo->prepare("SELECT COUNT(*) FROM bk_log WHERE ip = ? AND kind = ? AND created_at > NOW() - INTERVAL 1 HOUR");
    $st->execute([$ip, $kind]);
    if ((int)$st->fetchColumn() >= $max) {
        http_response_code(429); echo json_encode(['error' => 'Too many rooms from here this hour. Try again later.']); exit;
    }
    $pdo->prepare("INSERT INTO bk_log (ip, kind) VALUES (?, ?)")->execute([$ip, $kind]);
}

// Adds a phone to a room as the next pid and answers its token.
function bkAddPlayer(PDO $pdo, int $roomId, int $pid, array $b): string {
    $token = bin2hex(random_bytes(16));
    $pdo->prepare("INSERT INTO bk_players (room_id, pid, tok, name, critter) VALUES (?, ?, ?, ?, ?)")
        ->execute([$roomId, $pid, hash('sha256', $token), bkName($b['name'] ?? ''), max(0, min(5, (int)($b['critter'] ?? 0)))]);
    return $token;
}

// POST ?action=bk_new  body: { name, critter }
// Opens a room with this phone as its host (pid 0). Answers the four-digit
// code (siteCode) the others type to join, and the token this phone sends as
// X-BK-Token from then on. Capped at 30 rooms per address per hour.
if ($method === 'POST' && $action === 'bk_new') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    bkLimit($pdo, 'new', 30);
    $pdo->exec("DELETE FROM bk_rooms WHERE updated_at < NOW() - INTERVAL 1 DAY");
    $pdo->exec("DELETE FROM bk_players WHERE room_id NOT IN (SELECT id FROM bk_rooms)");
    $pdo->exec("DELETE FROM bk_msgs WHERE room_id NOT IN (SELECT id FROM bk_rooms)");
    for ($try = 0; ; $try++) {
        $code = siteCode($pdo);
        try {
            $pdo->prepare("INSERT INTO bk_rooms (code) VALUES (?)")->execute([$code]);
            break;
        } catch (PDOException $e) {
            if ($try >= 6) throw $e;                 // a duplicate code, seven times running
        }
    }
    $token = bkAddPlayer($pdo, (int)$pdo->lastInsertId(), 0, $b);
    echo json_encode(['code' => $code, 'pid' => 0, 'token' => $token]);
    exit;
}

// POST ?action=bk_join  body: { code, name, critter }
// Joins a room from its code, as the next pid. Answers the pid and a token
// for X-BK-Token; the phone then sends the host a WebRTC offer with bk_send.
// A full room, eight phones and the host, answers 409. Capped at 60 tries per address per
// hour, so codes cannot be guessed at speed.
if ($method === 'POST' && $action === 'bk_join') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    bkLimit($pdo, 'join', 60);
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT * FROM bk_rooms WHERE code = ? FOR UPDATE");
    $st->execute([strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($b['code'] ?? '')))]);
    $room = $st->fetch();
    if (!$room) { $pdo->rollBack(); http_response_code(404); echo json_encode(['error' => 'No room with that code.']); exit; }
    $n = $pdo->prepare("SELECT COUNT(*) FROM bk_players WHERE room_id = ?");
    $n->execute([$room['id']]);
    if ((int)$n->fetchColumn() >= 9) { $pdo->rollBack(); http_response_code(409); echo json_encode(['error' => 'That room is full (eight is plenty of chaos).']); exit; }
    $pid = (int)$room['next_pid'];
    $pdo->prepare("UPDATE bk_rooms SET next_pid = next_pid + 1 WHERE id = ?")->execute([$room['id']]);
    $token = bkAddPlayer($pdo, (int)$room['id'], $pid, $b);
    $pdo->commit();
    echo json_encode(['code' => $room['code'], 'pid' => $pid, 'token' => $token]);
    exit;
}

// POST ?action=bk_send  body: { to, body }  header: X-BK-Token
// Leaves one handshake message (a WebRTC offer or answer, as JSON text) for
// another phone in the same room, which picks it up with bk_poll or bk_host.
// At most 30 a minute per phone; messages are kept ten minutes.
if ($method === 'POST' && $action === 'bk_send') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $me = bkMe($pdo);
    $body = (string)($b['body'] ?? '');
    if ($body === '' || strlen($body) > 20000) { http_response_code(400); echo json_encode(['error' => 'Bad message.']); exit; }
    $pdo->exec("DELETE FROM bk_msgs WHERE created_at < NOW() - INTERVAL 10 MINUTE");
    $st = $pdo->prepare("SELECT COUNT(*) FROM bk_msgs WHERE room_id = ? AND from_pid = ? AND created_at > NOW() - INTERVAL 1 MINUTE");
    $st->execute([$me['room_id'], $me['pid']]);
    if ((int)$st->fetchColumn() >= 30) { http_response_code(429); echo json_encode(['error' => 'Slow down.']); exit; }
    $pdo->prepare("INSERT INTO bk_msgs (room_id, to_pid, from_pid, body) VALUES (?, ?, ?, ?)")
        ->execute([$me['room_id'], (int)($b['to'] ?? 0), $me['pid'], $body]);
    echo json_encode(['ok' => true]);
    exit;
}

// GET ?action=bk_poll&after=N  header: X-BK-Token
// Handshake messages for this phone with an id above N. A joining phone polls
// this until the host answers its offer, then stops. An empty poll is left
// out of the an_api request counts.
if ($method === 'GET' && $action === 'bk_poll') {
    $me = bkMe($pdo);
    $st = $pdo->prepare("SELECT id, from_pid AS `from`, body FROM bk_msgs WHERE room_id = ? AND to_pid = ? AND id > ? ORDER BY id LIMIT 20");
    $st->execute([$me['room_id'], $me['pid'], (int)($_GET['after'] ?? 0)]);
    $msgs = $st->fetchAll();
    if (!$msgs) $an_skip = true;
    echo json_encode(['msgs' => $msgs]);
    exit;
}

// POST ?action=bk_host  body: { after, snap? }  header: X-BK-Token (host only)
// The host's heartbeat, every second, or four times a second while any phone
// is relayed. Stores snap, the latest game snapshot, for relayed phones to
// read, and answers the handshake messages for the host above `after` and
// every phone in the room: pid, name, critter, its latest controls, and
// whether it is relayed (sent controls through bk_relay in the last ten
// seconds). Beats with no messages are left out of the an_api counts.
if ($method === 'POST' && $action === 'bk_host') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $me = bkMe($pdo);
    if ((int)$me['pid'] !== 0) { http_response_code(403); echo json_encode(['error' => 'Only the host does that.']); exit; }
    if (isset($b['snap']) && is_string($b['snap']) && strlen($b['snap']) <= 30000) {
        $pdo->prepare("UPDATE bk_rooms SET snap = ? WHERE id = ?")->execute([$b['snap'], $me['room_id']]);
    } else {
        $pdo->prepare("UPDATE bk_rooms SET updated_at = NOW() WHERE id = ?")->execute([$me['room_id']]);
    }
    // hold: wait here, up to 0.4 s, until some phone's controls differ from the
    // ones the host already has (sig), so a press goes on to it at once.
    $sig = bkSig($pdo, (int)$me['room_id']);
    if (!empty($b['hold']) && is_string($b['sig'] ?? null)) {
        $until = microtime(true) + 0.4;
        while ($sig === $b['sig'] && microtime(true) < $until) { usleep(12000); $sig = bkSig($pdo, (int)$me['room_id']); }
    }
    $st = $pdo->prepare("SELECT id, from_pid AS `from`, body FROM bk_msgs WHERE room_id = ? AND to_pid = 0 AND id > ? ORDER BY id LIMIT 20");
    $st->execute([$me['room_id'], (int)($b['after'] ?? 0)]);
    $msgs = $st->fetchAll();
    $st = $pdo->prepare("SELECT pid, name, critter, input, (relay_at > NOW() - INTERVAL 10 SECOND) AS relay FROM bk_players WHERE room_id = ? ORDER BY pid");
    $st->execute([$me['room_id']]);
    $players = array_map(fn($p) => [
        'pid' => (int)$p['pid'], 'name' => $p['name'], 'critter' => (int)$p['critter'],
        'input' => $p['input'], 'relay' => (bool)$p['relay'],
    ], $st->fetchAll());
    if (!$msgs) $an_skip = true;
    echo json_encode(['msgs' => $msgs, 'players' => $players, 'sig' => $sig]);
    exit;
}

// POST ?action=bk_relay  body: { input }  header: X-BK-Token
// For a phone that could not connect to the host directly: stores its
// controls (a short JSON string) and answers the host's latest snapshot.
// Sent a few times a second, so it is left out of the an_api counts.
if ($method === 'POST' && $action === 'bk_relay') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $me = bkMe($pdo);
    $an_skip = true;
    // Presses are sent as they happen, so two can arrive in the wrong order. Each
    // starts {"n":<13 digits>, which only grows, and an older one is not kept.
    $in = substr((string)($b['input'] ?? ''), 0, 255);
    $pdo->prepare("UPDATE bk_players SET input = ?, relay_at = NOW() WHERE room_id = ? AND pid = ? AND LEFT(input, 18) <= ?")
        ->execute([$in, $me['room_id'], $me['pid'], substr($in, 0, 18)]);
    $st = $pdo->prepare("SELECT snap FROM bk_rooms WHERE id = ?");
    $st->execute([$me['room_id']]);
    echo json_encode(['snap' => $st->fetchColumn() ?: null]);
    exit;
}

// POST ?action=bk_leave  header: X-BK-Token
// Leaves the room. When the host leaves, the room closes for everyone.
if ($method === 'POST' && $action === 'bk_leave') {
    $me = bkMe($pdo);
    if ((int)$me['pid'] === 0) {
        foreach (['bk_msgs', 'bk_players'] as $t) $pdo->prepare("DELETE FROM $t WHERE room_id = ?")->execute([$me['room_id']]);
        $pdo->prepare("DELETE FROM bk_rooms WHERE id = ?")->execute([$me['room_id']]);
    } else {
        $pdo->prepare("DELETE FROM bk_players WHERE room_id = ? AND pid = ?")->execute([$me['room_id'], $me['pid']]);
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ══════════════════════════════════════════════════════════════
// BOWL BUDDY (two phones on one Wi-Fi network)
// ══════════════════════════════════════════════════════════════
// The football game (bowlbuddy.html) runs on the phone that started it. The two
// phones connect directly with WebRTC, and these endpoints introduce them. A
// pair that cannot connect directly plays through bw_sync instead, more slowly.
// As in Buddy Brawl, no STUN or TURN server is used, so no third party learns
// anyone's address.

// The game and seat (0 or 1) the X-BW-Token header names, or answer 401.
function bwMe(PDO $pdo): array {
    $h = hash('sha256', (string)($_SERVER['HTTP_X_BW_TOKEN'] ?? ''));
    $st = $pdo->prepare("SELECT id, IF(tok0 = ?, 0, 1) AS seat FROM bw_games WHERE tok0 = ? OR tok1 = ?");
    $st->execute([$h, $h, $h]);
    $me = $st->fetch();
    if (!$me) { http_response_code(401); echo json_encode(['error' => 'That game has closed.']); exit; }
    return [(int)$me['id'], (int)$me['seat']];
}

// POST ?action=bw_new
// Starts a two-phone game with this phone as its host. Answers the four-digit
// code (siteCode) the other types or scans to join, and the token this phone
// sends as X-BW-Token from then on. Capped at 30 per address per hour.
if ($method === 'POST' && $action === 'bw_new') {
    crLimit($pdo, 'bwnew', 30);
    $pdo->exec("DELETE FROM bw_games WHERE updated_at < NOW() - INTERVAL 1 DAY");
    $code = siteCode($pdo);
    $token = bin2hex(random_bytes(16));
    $pdo->prepare("INSERT INTO bw_games (code, tok0, seen0) VALUES (?, ?, NOW())")->execute([$code, hash('sha256', $token)]);
    echo json_encode(['code' => $code, 'token' => $token]);
    exit;
}

// POST ?action=bw_join  body: { code }
// Takes the other side of a game from its code. Answers a token for X-BW-Token.
// A game with both phones already in it answers 409. Capped at 60 tries per
// address per hour, so codes cannot be guessed at speed.
if ($method === 'POST' && $action === 'bw_join') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    crLimit($pdo, 'bwjoin', 60);
    $code = crCode($b['code'] ?? '');
    $token = bin2hex(random_bytes(16));
    // One statement, so two phones cannot both take the seat.
    $st = $pdo->prepare("UPDATE bw_games SET tok1 = ?, seen1 = NOW() WHERE code = ? AND tok1 IS NULL");
    $st->execute([hash('sha256', $token), $code]);
    if ($st->rowCount() === 0) {
        $st = $pdo->prepare("SELECT 1 FROM bw_games WHERE code = ?");
        $st->execute([$code]);
        $full = (bool)$st->fetchColumn();
        http_response_code($full ? 409 : 404);
        echo json_encode(['error' => $full ? 'That game already has two players.' : 'No game has that code. Check it on the other phone.']);
        exit;
    }
    echo json_encode(['token' => $token]);
    exit;
}

// POST ?action=bw_sync  body: { sig?, msg? }  header: X-BW-Token
// The heartbeat of both phones. Stores this phone's handshake (sig, a WebRTC
// offer or answer as JSON text) and, with no direct link, its latest game
// message (msg), and answers the other phone's { sig, msg }, and on: whether it
// has called in the last eight seconds. Sent many times a second without a
// direct link, so it is left out of the an_api request counts.
if ($method === 'POST' && $action === 'bw_sync') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    [$id, $seat] = bwMe($pdo);
    $an_skip = true;
    $set = ["seen$seat = NOW()"]; $vals = [];
    foreach (['sig' => 20000, 'msg' => 16000] as $k => $max) {
        if (isset($b[$k]) && is_string($b[$k]) && strlen($b[$k]) <= $max) { $set[] = "$k$seat = ?"; $vals[] = $b[$k]; }
    }
    $vals[] = $id;
    $pdo->prepare("UPDATE bw_games SET " . implode(', ', $set) . " WHERE id = ?")->execute($vals);
    $o = 1 - $seat;
    $st = $pdo->prepare("SELECT sig$o AS sig, msg$o AS msg, seen$o > NOW() - INTERVAL 8 SECOND AS seen FROM bw_games WHERE id = ?");
    $st->execute([$id]);
    $r = $st->fetch() ?: ['sig' => null, 'msg' => null, 'seen' => 0];
    echo json_encode(['sig' => $r['sig'], 'msg' => $r['msg'], 'on' => (bool)$r['seen']]);
    exit;
}

// POST ?action=bw_leave  header: X-BW-Token
// Ends the game for both phones and deletes it.
if ($method === 'POST' && $action === 'bw_leave') {
    [$id] = bwMe($pdo);
    $pdo->prepare("DELETE FROM bw_games WHERE id = ?")->execute([$id]);
    echo json_encode(['ok' => true]);
    exit;
}

// ══════════════════════════════════════════════════════════════
// TRAINING COACH (one person's training log, behind a 6-digit PIN)
// ══════════════════════════════════════════════════════════════
// It holds health notes, so nothing is readable without signing in, and
// nothing personal belongs in this file or the page: this repo is public.
// The PIN is chosen on the page (tc_setup) and kept only as a hash. A daily
// scheduled Claude task reads tc_sync, then posts new activities and the
// coach's reply back to it with its own key.

// The signed-in device (X-TC-Token), or 401.
function tcRequire(PDO $pdo): void {
    $t = (string)($_SERVER['HTTP_X_TC_TOKEN'] ?? '');
    if (strlen($t) === 64) {
        $st = $pdo->prepare("SELECT 1 FROM tc_sessions WHERE token_hash = ? AND created_at > NOW() - INTERVAL 1 YEAR");
        $st->execute([hash('sha256', $t)]);
        if ($st->fetchColumn()) return;
    }
    http_response_code(401); echo json_encode(['error' => 'Enter your PIN.']); exit;
}

// The daily update (X-TC-Sync-Token), or 401.
function tcRequireSync(PDO $pdo): void {
    $h = (string)$pdo->query("SELECT sync_hash FROM tc_auth WHERE id = 1")->fetchColumn();
    if ($h === '' || !hash_equals($h, hash('sha256', (string)($_SERVER['HTTP_X_TC_SYNC_TOKEN'] ?? '')))) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }
}

function tcSession(PDO $pdo): string {
    $t = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO tc_sessions (token_hash) VALUES (?)")->execute([hash('sha256', $t)]);
    return $t;
}

// Every document by id, decoded as objects so an empty {} stays {}.
function tcDocs(PDO $pdo): array {
    $o = [];
    foreach ($pdo->query("SELECT id, body FROM tc_docs ORDER BY id") as $r) $o[$r['id']] = json_decode($r['body']);
    return $o;
}

function tcPut(PDO $pdo, string $id, $data): void {
    $pdo->prepare("INSERT INTO tc_docs (id, body) VALUES (?, ?) ON DUPLICATE KEY UPDATE body = VALUES(body)")
        ->execute([$id, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
}

function tcIdOk(string $id): bool {
    return (bool)preg_match('/^(profile|tags|draft|(goal|checkin|bench|msg)-\d{1,16}|plan-\d{4}-\d\d-\d\d)$/', $id);
}

// What the latest check-in allows, by the same rules as gate() in
// buildbuddy.html: change both together. Kept here too so the daily update
// cannot draft a session the pain scores rule out. [name, banned types]
function tcGate(array $docs): array {
    $c = null;
    foreach ($docs as $id => $d) if (strpos($id, 'checkin-') === 0 && (!$c || $d->at > $c->at)) $c = $d;
    if (!$c) return ['new', []];
    if (!empty($c->flags)) return ['stop', ['run', 'jump', 'play']];
    if (microtime(true) * 1000 - $c->at > 10 * 864e5) return ['old', []];
    $p = max((int)$c->during, (int)$c->after);
    if ($p >= 5) return ['back', ['jump', 'play']];
    if ($p >= 3 || ($docs['profile']->exam ?? '') !== 'clear') return ['hold', []];
    return ['go', []];
}

// POST ?action=tc_setup  header: X-Admin-Secret  body: { pin, new_key? }
// Sets or changes the PIN (6 digits), signs every other device out and signs
// this one in. The daily update's key is made the first time, or again when
// new_key is true, and is returned only then: it is stored as a hash.
if ($method === 'POST' && $action === 'tc_setup') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '')) {
        http_response_code(401); echo json_encode(['error' => 'That is not the admin secret.']); exit;
    }
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $pin = (string)($b['pin'] ?? '');
    if (!preg_match('/^\d{6}$/', $pin)) { http_response_code(400); echo json_encode(['error' => 'Your PIN needs to be 6 numbers.']); exit; }
    $old = $pdo->query("SELECT sync_hash FROM tc_auth WHERE id = 1")->fetchColumn();
    $key = !$old || !empty($b['new_key']) ? bin2hex(random_bytes(32)) : null;
    $pdo->prepare("REPLACE INTO tc_auth (id, pin_hash, sync_hash) VALUES (1, ?, ?)")
        ->execute([password_hash($pin, PASSWORD_DEFAULT), $key ? hash('sha256', $key) : $old]);
    $pdo->exec("DELETE FROM tc_sessions");
    $pdo->exec("DELETE FROM tc_tries");
    echo json_encode(['token' => tcSession($pdo), 'sync_key' => $key]);
    exit;
}

// POST ?action=tc_login  body: { pin }
// Signs a device in for a year. Wrong PINs are limited to 10 an hour from one
// address and 60 an hour from everywhere together, so a guesser with many
// addresses still needs about a year for the million PINs. Devices already
// signed in are not affected by the limit.
if ($method === 'POST' && $action === 'tc_login') {
    $b = json_decode(file_get_contents('php://input'), true) ?: [];
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $hash = $pdo->query("SELECT pin_hash FROM tc_auth WHERE id = 1")->fetchColumn();
    if (!$hash) { http_response_code(503); echo json_encode(['error' => 'No PIN has been set yet.', 'setup' => true]); exit; }
    $pdo->exec("DELETE FROM tc_tries WHERE created_at < NOW() - INTERVAL 1 DAY");
    // Counted before the PIN is checked, so parallel guesses cannot slip past.
    $pdo->prepare("INSERT INTO tc_tries (ip) VALUES (?)")->execute([$ip]);
    $try = (int)$pdo->lastInsertId();
    $st = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(ip = ?), 0) AS mine FROM tc_tries WHERE created_at > NOW() - INTERVAL 1 HOUR");
    $st->execute([$ip]);
    $n = $st->fetch();
    if ($n['mine'] > 10 || $n['n'] > 60) {
        $pdo->prepare("DELETE FROM tc_tries WHERE id = ?")->execute([$try]);
        http_response_code(429); echo json_encode(['error' => 'Too many wrong PINs. Try again in an hour.']); exit;
    }
    if (!password_verify((string)($b['pin'] ?? ''), $hash)) { http_response_code(401); echo json_encode(['error' => 'Wrong PIN.']); exit; }
    $pdo->prepare("DELETE FROM tc_tries WHERE id = ?")->execute([$try]);
    echo json_encode(['token' => tcSession($pdo)]);
    exit;
}

// POST ?action=tc_logout  header: X-TC-Token
// Signs this device out.
if ($method === 'POST' && $action === 'tc_logout') {
    tcRequire($pdo);
    $pdo->prepare("DELETE FROM tc_sessions WHERE token_hash = ?")->execute([hash('sha256', (string)$_SERVER['HTTP_X_TC_TOKEN'])]);
    echo json_encode(['success' => true]);
    exit;
}

// GET ?action=tc_home  header: X-TC-Token
// Everything the page shows, as { docs: { id: document } }.
if ($method === 'GET' && $action === 'tc_home') {
    tcRequire($pdo);
    header('Cache-Control: no-store');
    echo json_encode(['docs' => (object)tcDocs($pdo)], JSON_UNESCAPED_UNICODE);
    exit;
}

// POST ?action=tc_save  header: X-TC-Token  body: { id, data }
// Saves one document, or deletes it when data is null. The sync-*, note and
// advice documents belong to the daily update and cannot be written here.
if ($method === 'POST' && $action === 'tc_save') {
    tcRequire($pdo);
    $raw = file_get_contents('php://input');
    $b = json_decode($raw);
    $id = (string)($b->id ?? '');
    if (!tcIdOk($id) || strlen($raw) > 100000 || !property_exists($b, 'data') || !($b->data === null || is_object($b->data))) {
        http_response_code(400); echo json_encode(['error' => 'That could not be saved.']); exit;
    }
    if ($b->data === null) $pdo->prepare("DELETE FROM tc_docs WHERE id = ?")->execute([$id]);
    else tcPut($pdo, $id, $b->data);
    echo json_encode(['success' => true]);
    exit;
}

// GET ?action=tc_sync  header: X-TC-Sync-Token
// What the daily update needs before it writes: the gate and the session
// types it bans, when the last update ran, messages and check-ins waiting for
// a reply, the last 60 days of activities, recent lifts, and every document
// the person wrote.
if ($method === 'GET' && $action === 'tc_sync') {
    tcRequireSync($pdo);
    header('Cache-Control: no-store');
    $docs = tcDocs($pdo);
    $gate = tcGate($docs);
    $msgs = array_values(array_filter($docs, fn($k) => strpos($k, 'msg-') === 0, ARRAY_FILTER_USE_KEY));
    usort($msgs, fn($a, $b) => $a->at <=> $b->at);
    $wait = [];
    foreach ($msgs as $m) { if ($m->role === 'assistant') $wait = []; else $wait[] = $m; }
    $cut = gmdate('Y-m-d', time() - 60 * 86400);
    $acts = array_values(array_filter((array)($docs['sync-strava']->activities ?? []), fn($a) => $a->d >= $cut));
    usort($acts, fn($a, $b) => strcmp($b->at, $a->at));
    $lifts = array_values((array)($docs['sync-hevy']->workouts ?? []));
    usort($lifts, fn($a, $b) => strcmp($b->start_time, $a->start_time));
    $mine = array_filter($docs, fn($k) => !preg_match('/^(sync-|msg-)/', $k), ARRAY_FILTER_USE_KEY);
    echo json_encode([
        'gate' => $gate[0], 'banned_types' => $gate[1], 'last_run' => $docs['sync-run'] ?? null,
        'unanswered' => $wait, 'recent_messages' => array_slice($msgs, -12),
        'activities' => $acts, 'workouts' => array_slice($lifts, 0, 10), 'docs' => (object)$mine,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// POST ?action=tc_sync  header: X-TC-Sync-Token
//   body: { activities?, workouts?, miles?, note?, advice?, goals?, remove_goals?, reply?, reply_to?, draft?, import? }
// The daily update's write. activities and workouts are merged by id, so
// sending an overlapping window is safe; anything older than 400 days is
// dropped. note replaces the note on the Week tab, reply is added to the chat
// (reply_to is the "at" of the last message it answers), draft is a week for the person to accept (refused if it holds a session type
// the gate bans), miles is { Monday: miles } for weeks before the activities
// start, and import adds documents that do not exist yet, never replacing one.
// advice replaces the check-in advice on the Coach tab. goals adds goals, or
// changes only the fields sent when an entry has the id of a goal; a new one
// with the title of a goal still open changes that goal, so a resend is safe.
// remove_goals is a list of goal ids to delete.
// All of it is saved, or none.
if ($method === 'POST' && $action === 'tc_sync') {
    tcRequireSync($pdo);
    $b = json_decode(file_get_contents('php://input'));
    $bad = function (string $m) { http_response_code(400); echo json_encode(['error' => $m]); exit; };
    if (!is_object($b)) $bad('Send a JSON object.');
    $docs = tcDocs($pdo);
    $put = [];
    $cut = gmdate('Y-m-d', time() - 400 * 86400);
    if (isset($b->activities)) {
        $all = (array)($docs['sync-strava']->activities ?? []);
        foreach ((array)$b->activities as $a) {
            if (!preg_match('/^\d+$/', (string)($a->id ?? '')) || !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d/', (string)($a->at ?? ''))) $bad('Each activity needs a numeric id and a local start time in "at".');
            $all[(string)$a->id] = ['id' => (string)$a->id, 'at' => substr($a->at, 0, 19), 'd' => substr($a->at, 0, 10), 't' => mb_substr((string)($a->t ?? ''), 0, 40),
                'n' => mb_substr((string)($a->n ?? ''), 0, 200), 'desc' => mb_substr((string)($a->desc ?? ''), 0, 1000), 'mi' => (float)($a->mi ?? 0), 'min' => (float)($a->min ?? 0),
                're' => isset($a->re) ? (float)$a->re : null];
        }
        $put['sync-strava'] = ['activities' => (object)array_filter($all, fn($a) => ((array)$a)['d'] >= $cut)];
    }
    if (isset($b->workouts)) {
        $all = (array)($docs['sync-hevy']->workouts ?? []);
        foreach ((array)$b->workouts as $w) {
            $id = (string)($w->id ?? '');
            if (!preg_match('/^[\w-]{1,64}$/', $id) || !strtotime((string)($w->start_time ?? '')) || !strtotime((string)($w->end_time ?? '')) || !is_array($w->exercises ?? null)) $bad('Each workout needs id, start_time, end_time and exercises.');
            $all['w' . $id] = ['id' => $id, 'title' => mb_substr((string)($w->title ?? ''), 0, 200), 'description' => mb_substr((string)($w->description ?? ''), 0, 1000),
                'start_time' => $w->start_time, 'end_time' => $w->end_time,
                'exercises' => array_map(fn($x) => ['title' => mb_substr((string)($x->title ?? ''), 0, 120), 'sets' => array_map(fn($q) => ['type' => (string)($q->type ?? 'normal'),
                    'weight_kg' => isset($q->weight_kg) ? (float)$q->weight_kg : null, 'reps' => isset($q->reps) ? (int)$q->reps : null], (array)($x->sets ?? []))], $w->exercises)];
        }
        $put['sync-hevy'] = ['workouts' => (object)array_filter($all, fn($w) => ((array)$w)['start_time'] >= $cut)];
    }
    if (isset($b->miles)) {
        $m = [];
        foreach ((array)$b->miles as $k => $v) { if (!preg_match('/^\d{4}-\d\d-\d\d$/', (string)$k)) $bad('miles is keyed by Monday, YYYY-MM-DD.'); $m[$k] = (float)$v; }
        $put['sync-miles'] = ['weeks' => (object)$m];
    }
    $now = (int)(microtime(true) * 1000);
    if (isset($b->note)) $put['note'] = ['text' => mb_substr((string)$b->note, 0, 2000), 'at' => $now];
    if (isset($b->advice)) $put['advice'] = ['text' => mb_substr((string)$b->advice, 0, 3000), 'at' => $now];
    $gone = [];
    foreach ((array)($b->remove_goals ?? []) as $id) {
        if (!is_string($id) || !preg_match('/^goal-\d{1,16}$/', $id) || !isset($docs[$id])) $bad('remove_goals has an id that is not a goal.');
        $gone[] = $id;
    }
    $n = 0;
    foreach ((array)($b->goals ?? []) as $g) {
        if (!is_object($g)) $bad('Each goal must be an object.');
        $id = $g->id ?? null;
        if ($id !== null && (!is_string($id) || strpos($id, 'goal-') !== 0 || !isset($docs[$id]))) $bad('A goal has an id that does not exist. Leave id out for a new goal.');
        if ($id === null) foreach ($docs as $k => $d) if (strpos($k, 'goal-') === 0 && empty($d->done) && is_string($g->title ?? null) && mb_strtolower($d->title) === mb_strtolower(trim($g->title))) $id = $k;
        if ($id !== null && in_array($id, $gone, true)) $bad('A goal cannot be changed and removed at once.');
        $new = array_merge(['kind' => 'goal', 'done' => false, 'title' => '', 'by' => '', 'why' => '', 'acts' => [], 'parts' => [], 'm' => (object)['type' => 'none']], $id ? (array)$docs[$id] : [], array_intersect_key((array)$g, array_flip(['title', 'by', 'why', 'acts', 'parts', 'm', 'done'])));
        foreach (['title' => 120, 'by' => 10, 'why' => 300] as $k => $len) { if (!is_string($new[$k])) $bad("goal.$k must be text."); $new[$k] = mb_substr(trim($new[$k]), 0, $len); }
        if ($new['title'] === '') $bad('Each goal needs a title.');
        if ($new['by'] !== '' && !(($t = DateTime::createFromFormat('!Y-m-d', $new['by'])) && $t->format('Y-m-d') === $new['by'])) $bad('goal.by must be YYYY-MM-DD.');
        foreach (['acts', 'parts'] as $k) if (!is_array($new[$k]) || count($new[$k]) > 20 || array_filter($new[$k], fn($x) => !is_string($x) || $x === '' || strlen($x) > 60)) $bad("goal.$k must be a list of names.");
        if (array_diff($new['parts'], ['calves', 'quads', 'glutes', 'groin', 'core', 'push', 'back'])) $bad('goal.parts can hold calves, quads, glutes, groin, core, push and back.');
        if (!$new['acts'] && !$new['parts']) $bad('Each goal needs at least one activity or muscle.');
        $m = $new['m'];
        $type = is_object($m) ? ($m->type ?? '') : '';
        if (!in_array($type, ['none', 'miles', 'hours', 'days', 'sets', 'lift', 'result'], true)) $bad('goal.m.type must be none, miles, hours, days, sets, lift or result.');
        if (isset($m->target) && (!(is_int($m->target) || is_float($m->target)) || $m->target <= 0)) $bad('goal.m.target must be a number above 0. Times are in seconds.');
        $has = fn($k) => is_string($m->$k ?? null) && trim($m->$k) !== '' && strlen($m->$k) <= 120;
        if ($type === 'lift' && !$has('lift')) $bad('goal.m.lift must name the Hevy exercise.');
        if ($type === 'result' && (!$has('test') || !in_array($m->unit ?? null, ['time', 'lb', 'in', 'ft', 'mi', 'reps', 'sec', '/10', ''], true))) $bad('goal.m needs a test name and a unit: time, lb, in, ft, mi, reps, sec, /10 or "".');
        if ($type === 'sets' && !$new['parts']) $bad('A goal measured in sets needs muscles in goal.parts.');
        $new['m'] = array_intersect_key((array)$m, array_flip(array_merge(['type', 'target'], $type === 'lift' ? ['lift'] : ($type === 'result' ? ['test', 'unit'] : []))));
        $new['done'] = (bool)$new['done'];
        $put[$id ?? 'goal-' . ($now + $n++)] = $new;
    }
    // Dated just after the last message it answers, so one sent while the
    // update was running still counts as unanswered.
    $said = isset($b->reply_to) && $b->reply_to > 0 ? min($now, (int)$b->reply_to + 1) : $now;
    if (isset($b->reply) && trim((string)$b->reply) !== '') $put['msg-' . $said] = ['kind' => 'msg', 'role' => 'assistant', 'text' => mb_substr((string)$b->reply, 0, 8000), 'at' => $said];
    if (isset($b->draft)) {
        $d = $b->draft;
        $types = ['run', 'lift', 'jump', 'rehab', 'cross', 'play', 'rest'];
        $banned = tcGate($docs)[1];
        $wk = DateTime::createFromFormat('!Y-m-d', (string)($d->week ?? ''));
        if (!$wk || $wk->format('Y-m-d') !== $d->week || $wk->format('N') !== '1') $bad('draft.week must be a Monday, YYYY-MM-DD.');
        if (!is_array($d->sessions ?? null) || !$d->sessions || count($d->sessions) > 24) $bad('A draft needs 1 to 24 sessions.');
        $S = [];
        foreach ($d->sessions as $x) {
            if (!in_array($x->type ?? '', $types, true) || !is_int($x->day ?? null) || $x->day < 0 || $x->day > 6 || trim((string)($x->title ?? '')) === '') $bad('Each session needs day 0 (Monday) to 6, a type and a title.');
            if (in_array($x->type, $banned, true)) $bad('The pain gate does not allow ' . $x->type . ' sessions.');
            $S[] = ['day' => $x->day, 'type' => $x->type, 'title' => mb_substr($x->title, 0, 80), 'detail' => mb_substr((string)($x->detail ?? ''), 0, 400), 'done' => false];
        }
        usort($S, fn($a, $c) => $a['day'] <=> $c['day']);
        $put['draft'] = ['kind' => 'draft', 'week' => $d->week, 'focus' => mb_substr((string)($d->focus ?? ''), 0, 300), 'sessions' => $S];
    }
    foreach ((array)($b->import ?? []) as $id => $d) {
        if (!tcIdOk((string)$id) || !is_object($d)) $bad('import has a bad document id.');
        if (!isset($docs[$id]) && !isset($put[$id])) $put[$id] = $d;
    }
    $put['sync-run'] = ['at' => $now];
    $pdo->beginTransaction();
    foreach ($put as $id => $d) tcPut($pdo, $id, $d);
    foreach ($gone as $id) $pdo->prepare("DELETE FROM tc_docs WHERE id = ?")->execute([$id]);
    $pdo->commit();
    echo json_encode(['success' => true, 'saved' => array_keys($put)]);
    exit;
}

// ══════════════════════════════════════════════════════════════
// ANALYTICS
// ══════════════════════════════════════════════════════════════

// The page a beacon names, as a file stem ('cribbage', 'docs/index'), or null
// if there is no such page. Checking the file keeps junk paths out of the
// table, and stats.html is never counted.
function anPage(string $path): ?string {
    $p = strtolower(trim($path, '/'));
    if ($p === '' || str_ends_with($path, '/')) $p = ltrim($p . '/index', '/');
    $p = preg_replace('/\.html$/', '', $p);
    if (!preg_match('/^[a-z0-9-]+(\/[a-z0-9-]+)?$/', $p) || $p === 'stats') return null;
    return is_file(__DIR__ . "/$p.html") ? $p : null;
}

// Referrer reduced to its host. A full URL can carry a search query or a
// token, so only the domain is kept. Navigation within the site is 'internal'.
function anReferrer(string $ref): ?string {
    $host = strtolower((string)parse_url($ref, PHP_URL_HOST));
    if ($host === '') return null;
    $host = preg_replace('/^www\./', '', $host);
    $self = preg_replace('/^www\./', '', strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? ''))[0]));
    return $host === $self ? 'internal' : substr($host, 0, 100);
}

function anIsBot(string $ua): bool {
    return (bool)preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|headless|lighthouse|pingdom|monitor|curl|wget|python|java\/|httpclient|okhttp|scrapy|phantom|selenium|puppeteer|playwright/i', $ua);
}

// Family names only. The full user agent string is close to a fingerprint.
function anBrowser(string $ua): string {
    if (preg_match('/FBAN|FBAV|Instagram|Line\//', $ua)) return 'In-app';
    if (str_contains($ua, 'Edg/'))           return 'Edge';
    if (preg_match('/OPR\/|Opera/', $ua))   return 'Opera';
    if (str_contains($ua, 'SamsungBrowser')) return 'Samsung';
    if (preg_match('/Firefox\/|FxiOS/', $ua)) return 'Firefox';
    if (preg_match('/Chrome\/|CriOS/', $ua)) return 'Chrome';
    if (str_contains($ua, 'Safari/'))        return 'Safari';
    return 'Other';
}

function anOs(string $ua): string {
    if (preg_match('/iPhone|iPad|iPod/', $ua)) return 'iOS';
    if (str_contains($ua, 'Android'))  return 'Android';
    if (str_contains($ua, 'Windows'))  return 'Windows';
    if (str_contains($ua, 'CrOS'))     return 'ChromeOS';
    if (str_contains($ua, 'Mac OS X')) return 'macOS';
    if (str_contains($ua, 'Linux'))    return 'Linux';
    return 'Other';
}

// Today's salt, created on the first hit of the UTC day. Creating it deletes
// yesterday's, which is what makes yesterday's visitor hashes irreversible.
function anSalt(PDO $pdo): string {
    $day = gmdate('Y-m-d');
    $st  = $pdo->prepare("SELECT salt FROM an_salt WHERE day = ?");
    $st->execute([$day]);
    $salt = $st->fetchColumn();
    if ($salt) return $salt;
    $pdo->prepare("INSERT IGNORE INTO an_salt (day, salt) VALUES (?, ?)")->execute([$day, bin2hex(random_bytes(32))]);
    $pdo->prepare("DELETE FROM an_salt WHERE day <> ?")->execute([$day]);
    $st->execute([$day]);
    return (string)$st->fetchColumn();
}

// Fold page views older than 90 days into an_daily, then delete them. Whole
// UTC days only, so a day is never half rolled up.
function anRollup(PDO $pdo): void {
    $cut = gmdate('Y-m-d', time() - 90 * 86400);
    $pdo->prepare("INSERT IGNORE INTO an_daily (day, page, views, visitors)
                   SELECT DATE(ts), page, COUNT(*), COUNT(DISTINCT vid) FROM an_hits
                   WHERE ts < ? GROUP BY DATE(ts), page")->execute([$cut]);
    $pdo->prepare("INSERT IGNORE INTO an_daily (day, page, views, visitors)
                   SELECT DATE(ts), '*', COUNT(*), COUNT(DISTINCT vid) FROM an_hits
                   WHERE ts < ? GROUP BY DATE(ts)")->execute([$cut]);
    $pdo->prepare("DELETE FROM an_hits WHERE ts < ?")->execute([$cut]);
}

// Path to the GeoLite2 City database. It is not in the repo — MaxMind's licence
// forbids redistributing it, and the repo is public — so it is uploaded by hand.
// The default is one level above the web root, where it cannot be downloaded.
function anGeoDbPath(): string {
    return $_ENV['GEOIP_DB'] ?? dirname(__DIR__) . '/GeoLite2-City.mmdb';
}

// IP → { city, region, country, lat, lon }, or null. A minimal reader for
// MaxMind's .mmdb format, written out here rather than pulled in as a library
// because the site has no package manager. It seeks through the file instead
// of loading it: the City database is ~60 MB and one lookup touches a few KB.
// Spec: https://maxmind.github.io/MaxMind-DB/
function anGeoLookup(string $ip): ?array {
    $packed = @inet_pton($ip);
    $path   = anGeoDbPath();
    if ($packed === false || !is_file($path)) return null;
    $fh = @fopen($path, 'rb');
    if (!$fh) return null;
    try {
        // Metadata sits after a marker near the end of the file.
        $size = fstat($fh)['size'];
        $tail = min($size, 128 * 1024);
        fseek($fh, $size - $tail);
        $buf  = fread($fh, $tail);
        $at   = strrpos($buf, "\xAB\xCD\xEFMaxMind.com");
        if ($at === false) return null;
        $metaStart = $size - $tail + $at + 14;
        [$meta] = anMmdbDecode($fh, $metaStart, $metaStart);
        $nodes = (int)$meta['node_count'];
        $rec   = (int)$meta['record_size'];
        if (!in_array($rec, [24, 28, 32], true)) return null;
        $dataStart = $nodes * ($rec / 4) + 16;

        // An IPv4 address in an IPv6 tree lives under ::/96.
        $bits = strlen($packed) * 8;
        $node = 0;
        if ($bits === 32 && (int)$meta['ip_version'] === 6) {
            for ($i = 0; $i < 96 && $node < $nodes; $i++) $node = anMmdbRecord($fh, $node, 0, $rec);
        }
        for ($i = 0; $i < $bits && $node < $nodes; $i++) {
            $bit  = (ord($packed[$i >> 3]) >> (7 - ($i & 7))) & 1;
            $node = anMmdbRecord($fh, $node, $bit, $rec);
        }
        if ($node <= $nodes) return null; // == node_count means "no data"
        [$r] = anMmdbDecode($fh, $dataStart + ($node - $nodes - 16), $dataStart);
        if (!is_array($r)) return null;

        $lat = $r['location']['latitude']  ?? null;
        $lon = $r['location']['longitude'] ?? null;
        return [
            'city'    => $r['city']['names']['en'] ?? null,
            'region'  => $r['subdivisions'][0]['names']['en'] ?? null,
            'country' => $r['country']['iso_code'] ?? ($r['registered_country']['iso_code'] ?? null),
            'lat'     => $lat === null ? null : round((float)$lat, 2),
            'lon'     => $lon === null ? null : round((float)$lon, 2),
        ];
    } catch (Throwable $e) {
        return null;
    } finally {
        fclose($fh);
    }
}

// One record (left = 0, right = 1) of a search-tree node.
function anMmdbRecord($fh, int $node, int $bit, int $rec): int {
    fseek($fh, $node * ($rec / 4));
    $b = fread($fh, $rec / 4);
    if ($rec === 24) {
        $o = $bit * 3;
        return (ord($b[$o]) << 16) | (ord($b[$o + 1]) << 8) | ord($b[$o + 2]);
    }
    if ($rec === 32) return unpack('N', substr($b, $bit * 4, 4))[1];
    // 28-bit: the middle byte's two nibbles extend the left and right records.
    if ($bit === 0) return ((ord($b[3]) & 0xF0) << 20) | (ord($b[0]) << 16) | (ord($b[1]) << 8) | ord($b[2]);
    return ((ord($b[3]) & 0x0F) << 24) | (ord($b[4]) << 16) | (ord($b[5]) << 8) | ord($b[6]);
}

// Decode the value at $off; returns [value, offset after it]. Pointers are
// relative to $base: the data section, or the metadata for the metadata map.
function anMmdbDecode($fh, int $off, int $base): array {
    fseek($fh, $off);
    $ctrl = ord(fread($fh, 1)); $off++;
    $type = $ctrl >> 5;
    if ($type === 1) { // pointer
        $ss = ($ctrl >> 3) & 3;
        $v  = 0;
        foreach (str_split(fread($fh, $ss + 1)) as $c) $v = ($v << 8) | ord($c);
        $p  = match ($ss) {
            0 => (($ctrl & 7) << 8) | $v,
            1 => ((($ctrl & 7) << 16) | $v) + 2048,
            2 => ((($ctrl & 7) << 24) | $v) + 526336,
            3 => $v,
        };
        [$val] = anMmdbDecode($fh, $base + $p, $base);
        return [$val, $off + $ss + 1];
    }
    if ($type === 0) { $type = 7 + ord(fread($fh, 1)); $off++; }
    $len = $ctrl & 0x1F;
    if ($len >= 29) {
        $n = $len - 28;
        $v = 0;
        foreach (str_split(fread($fh, $n)) as $c) $v = ($v << 8) | ord($c);
        $off += $n;
        $len  = [29 => 29, 30 => 285, 31 => 65821][$len] + $v;
    }
    switch ($type) {
        case 2:  // utf-8 string
        case 4:  // bytes
            return [$len ? fread($fh, $len) : '', $off + $len];
        case 3:  // double
            return [unpack('E', fread($fh, 8))[1], $off + 8];
        case 15: // float
            return [unpack('G', fread($fh, 4))[1], $off + 4];
        case 5: case 6: case 9: case 10: // unsigned; 64/128-bit may overflow, and nothing read here uses them
        case 8:  // int32
            $v = 0;
            if ($len) foreach (str_split(fread($fh, $len)) as $c) $v = ($v << 8) | ord($c);
            if ($type === 8 && $len === 4 && $v >= 0x80000000) $v -= 0x100000000;
            return [$v, $off + $len];
        case 14: // boolean — the value is the size field
            return [$len !== 0, $off];
        case 7:  // map
            $m = [];
            for ($i = 0; $i < $len; $i++) {
                [$k, $off] = anMmdbDecode($fh, $off, $base);
                [$v, $off] = anMmdbDecode($fh, $off, $base);
                $m[$k] = $v;
            }
            return [$m, $off];
        case 11: // array
            $a = [];
            for ($i = 0; $i < $len; $i++) [$a[], $off] = anMmdbDecode($fh, $off, $base);
            return [$a, $off];
    }
    throw new RuntimeException("mmdb: unsupported type $type");
}

// List prices per million tokens: [input, output, cache write (5-minute), cache
// read], from Anthropic's pricing page as of October 2026. Matched by prefix so
// dated IDs (claude-haiku-4-5-20251001) resolve. A model missing here shows its
// tokens with no price on the stats page — add a row rather than guessing.
// These are estimates: the bill itself is only readable with an Admin API key.
function anAiPrice(string $model): ?array {
    $prices = [
        'claude-fable-5-1'  => [10.00, 50.00, 12.50, 0.25],
        'claude-fable-5'    => [10.00, 50.00, 12.50, 1.00],
        'claude-opus-5-5'   => [4.00,  20.00, 5.00,  0.20],
        'claude-opus-5'     => [5.00,  25.00, 6.25,  0.50],
        'claude-opus-4-8'   => [5.00,  25.00, 6.25,  0.50],
        'claude-opus-4-7'   => [5.00,  25.00, 6.25,  0.50],
        'claude-sonnet-5-5' => [2.00,  10.00, 2.50,  0.20],
        'claude-sonnet-5'   => [2.00,  10.00, 2.50,  0.20],
        'claude-haiku-5-5'  => [0.10,  0.50,  0.125, 0.01],
        'claude-haiku-4-5'  => [1.00,  5.00,  1.25,  0.10],
    ];
    // Longest prefix first, so claude-opus-5-5 is not priced as claude-opus-5.
    uksort($prices, fn($a, $b) => strlen($b) - strlen($a));
    foreach ($prices as $prefix => $p) if (str_starts_with($model, $prefix)) return $p;
    return null;
}

// The apps stats.html can narrow to, in home-grid order: the pages each one
// serves (as an_hits stores them), the API actions it calls (a name ending in
// '_' is a prefix), and a few numbers from its own tables. One list, so the
// dashboard's dropdown, page filter and API filter cannot disagree. A page in
// no app still counts under "All apps".
//
// Numbers are counts and sums only, never names or content: several of these
// tables hold other people's data (minors' race times, health notes, a private
// vault). Three kinds:
//   c()     rows in a table, all time, plus how many are newer than the range
//           when a timestamp column is named
//   now()   rows matching a condition right now (games being played)
//   calls() successful API calls in the range, from an_api, for tables that
//           are pruned (game rooms are deleted after a day or 60 days)
// Every table, column and condition here is a literal, never request input.
function anApps(): array {
    $c     = fn(string $label, string $table, ?string $since = 'created_at', string $where = '', string $expr = 'COUNT(*)', string $fmt = 'n')
           => compact('label', 'table', 'since', 'where', 'expr', 'fmt');
    $now   = fn(string $label, string $table, string $where)
           => ['label' => $label, 'table' => $table, 'where' => $where, 'now' => true];
    $calls = fn(string $label, string ...$actions) => ['label' => $label, 'calls' => $actions];
    $live  = "updated_at >= NOW() - INTERVAL 15 MINUTE";
    $game  = fn(string $p, string $noun) => [
        $calls(ucfirst($noun) . 's started', "{$p}_new"),
        $calls('Players joined', "{$p}_join"),
        $now(ucfirst($noun) . 's live now', "{$p}_games", $live),
    ];
    return [
        // Games
        'bowlbuddy'    => ['name' => 'Bowl Buddy', 'group' => 'Games', 'pages' => ['bowlbuddy'], 'actions' => ['bw_'],
                           'stats' => $game('bw', 'game')],
        'skipatrol'    => ['name' => 'Erik: Ski Patrol', 'group' => 'Games', 'pages' => ['merrychristmaserik', 'skipatrol'], 'actions' => ['sk_'],
                           'stats' => [$c('Runs on the board', 'sk_scores')]],
        'buddybrawl'   => ['name' => 'Buddy Brawl', 'group' => 'Games', 'pages' => ['buddybrawl', 'rumpus', 'bonk'], 'actions' => ['bk_'],
                           'stats' => [$calls('Rooms opened', 'bk_new'), $calls('Players joined', 'bk_join'),
                                       $now('Rooms live now', 'bk_rooms', $live)]],
        'cribbage'     => ['name' => 'Cribbage', 'group' => 'Games', 'pages' => ['cribbage', 'cribbage-cast'], 'actions' => ['cr_'],
                           'stats' => array_merge($game('cr', 'online game'), [$c('Push subscriptions', 'cr_push')])],
        'sheepshead'   => ['name' => 'Sheepshead', 'group' => 'Games', 'pages' => ['sheepshead', 'sheepshead-cast'], 'actions' => ['sh_'],
                           'stats' => $game('sh', 'game')],
        'settlers'     => ['name' => 'Settlers of Silicon', 'group' => 'Games', 'pages' => ['settlers'], 'actions' => ['st_'],
                           'stats' => $game('st', 'online game')],
        'solitaire'    => ['name' => 'Solitaire', 'group' => 'Games', 'pages' => ['solitaire'], 'actions' => ['so_'],
                           'stats' => [$c('Scores posted', 'so_scores')]],
        'videopoker'   => ['name' => 'Video Poker', 'group' => 'Games', 'pages' => ['videopoker'], 'actions' => [], 'stats' => []],
        'facebreaker'  => ['name' => 'Face Breaker', 'group' => 'Games', 'pages' => ['facebreaker'], 'actions' => ['fb_'],
                           'stats' => [$c('Scores posted', 'fb_scores')]],
        'crumple'      => ['name' => 'Crumple', 'group' => 'Games', 'pages' => ['crumple'], 'actions' => [], 'stats' => []],
        'reactiontest' => ['name' => 'Reaction Test', 'group' => 'Games', 'pages' => ['reactiontest'],
                           'actions' => ['reaction_week', 'save_reaction', 'clear_reaction_week'],
                           'stats' => [$c('Scores posted', 'reaction_scores')]],
        // Friends & Family
        'glucose'      => ['name' => 'Glucose', 'group' => 'Friends & Family', 'pages' => ['glucose', 'bgcast', 'glucose-report'], 'actions' => ['bg_'],
                           'stats' => [$c('Readings', 'bg_readings'), $c('Events logged', 'bg_events'), $c('Pump records', 'bg_pump', null)]],
        'wifichat'     => ['name' => 'Wi-Fi Chat', 'group' => 'Friends & Family', 'pages' => ['wifichat'], 'actions' => [], 'stats' => []],
        'movielist'    => ['name' => "Cali's Movie List", 'group' => 'Friends & Family', 'pages' => ['movielist'], 'actions' => ['ml_'],
                           'stats' => [$c('Movies added', 'ml_movies'), $c('Marked watched', 'ml_watched', 'watched_at'),
                                       $calls('Claude drafts', 'ml_draft')]],
        'secretsanta'  => ['name' => 'Secret Santa', 'group' => 'Friends & Family', 'pages' => ['secretsanta'], 'actions' => ['ss_'],
                           'stats' => [$c('People signed up', 'ss_people'), $c('Chat messages', 'ss_msgs')]],
        'gifts'        => ['name' => 'Gifts (unlisted)', 'group' => 'Friends & Family', 'pages' => ['gifts'], 'actions' => ['gf_'],
                           'stats' => [$c('People', 'gf_people'), $c('Gift ideas', 'gf_ideas'), $calls('Photo scans', 'gf_scan')]],
        // Sports
        'nflpool'      => ['name' => 'Confidence Pool', 'group' => 'Sports', 'pages' => ['nflpool'], 'actions' => ['cp_'],
                           'stats' => [$c('Weeks', 'cp_weeks'), $c('Entries', 'cp_entries'), $c('Players by text', 'cp_players'),
                                       $calls('Sheets scanned', 'cp_scan')]],
        'wildcatsxc'   => ['name' => 'WildcatsXC', 'group' => 'Sports', 'pages' => ['wildcatsxc'], 'actions' => ['xc_'],
                           'stats' => [$c('Meets', 'xc_meets'), $c('Athletes', 'xc_athletes'), $c('Results', 'xc_results', null),
                                       $calls('MileSplit imports', 'xc_milesplit'), $calls('Result files read', 'xc_scan')]],
        'buildbuddy'   => ['name' => 'Build Buddy', 'group' => 'Sports', 'pages' => ['buildbuddy', 'training'], 'actions' => ['tc_'],
                           'stats' => [$calls('Saves', 'tc_save'), $calls('Daily syncs', 'tc_sync')]],
        'tracktimer'   => ['name' => 'Track Timer', 'group' => 'Sports', 'pages' => ['tracktimer'],
                           'actions' => ['track_sessions', 'save_track_session', 'delete_track_session', 'clear_track_sessions'],
                           'stats' => [$c('Sessions saved', 'track_sessions')]],
        // Everyday Tools
        'dailytasks'   => ['name' => 'Daily Tasks', 'group' => 'Everyday Tools', 'pages' => ['dailytasks'], 'actions' => ['dt_'],
                           'stats' => [$c('Leaderboard entries', 'dt_scores'), $c('Days synced', 'dt_tasks', 'updated_at')]],
        'signbuddy'    => ['name' => 'Sign Buddy', 'group' => 'Everyday Tools', 'pages' => ['signbuddy'], 'actions' => [], 'stats' => []],
        'pomodoro'     => ['name' => 'Pomodoro', 'group' => 'Everyday Tools', 'pages' => ['pomodoro', 'pomodoro-cast'], 'actions' => [], 'stats' => []],
        'meetingtimer' => ['name' => 'Meeting Cost Timer', 'group' => 'Everyday Tools', 'pages' => ['meetingtimer'],
                           'actions' => ['week', 'save', 'clear_week'],
                           'stats' => [$c('Meetings timed', 'meetings'), $c('Cost tracked', 'meetings', 'created_at', '', 'SUM(cost)', 'money')]],
        'diyprojects'  => ['name' => 'DIY Projects', 'group' => 'Everyday Tools', 'pages' => ['diyprojects'], 'actions' => ['diy_'],
                           'stats' => [$c('Projects', 'diy_projects'), $now('Finished', 'diy_projects', "status = 'done'"), $c('Photos', 'diy_photos')]],
        'travelbuddy'  => ['name' => 'Travel Buddy', 'group' => 'Everyday Tools', 'pages' => ['travelbuddy', 'flighttracker'], 'actions' => ['ft_'],
                           'stats' => [$c('Users', 'ft_users'), $c('Flights', 'ft_flights'), $c('Trips', 'ft_trips'), $c('Drives', 'ft_drives', null)]],
        'toolshare'    => ['name' => 'Toolshare', 'group' => 'Everyday Tools', 'pages' => ['toolshare'], 'actions' => ['tb_'],
                           'stats' => [$c('Users', 'tb_users'), $c('Tools listed', 'tb_tools'), $now('On loan now', 'tb_tools', "status = 'borrowed'"),
                                       $c('Borrow requests', 'tb_requests'), $c('Friendships', 'tb_friendships'),
                                       $calls('Photos identified', 'tb_identify_tool')]],
        'signspotter'  => ['name' => 'SignSpotter', 'group' => 'Everyday Tools', 'pages' => ['signspotter'], 'actions' => [], 'stats' => []],
        'workapprover' => ['name' => 'Work Approver', 'group' => 'Everyday Tools', 'pages' => ['workapprover'], 'actions' => [], 'stats' => []],
        // The rest of the site
        'home'         => ['name' => 'Home & updates', 'group' => 'Site', 'pages' => ['index', 'notify', 'join/index'],
                           'actions' => ['subscribe', 'unsubscribe', 'notify_subscribers', 'sms_diag', 'delete_subscriber', 'resetTestPhone', 'join_find'],
                           'stats' => [$c('Subscribers', 'subscribers'), $now('By text', 'subscribers', "contact_type = 'phone'"),
                                       $now('By email', 'subscribers', "contact_type = 'email'"), $calls('Updates sent', 'notify_subscribers')]],
        'docs'         => ['name' => 'Docs', 'group' => 'Site', 'pages' => ['docs/index', 'docs/api', 'docs/architecture', 'docs/glucose-api'],
                           'actions' => [], 'stats' => []],
        'legal'        => ['name' => 'Privacy & terms', 'group' => 'Site', 'pages' => ['privacy', 'terms'], 'actions' => [], 'stats' => []],
        'finance'      => ['name' => 'Finance (unlisted)', 'group' => 'Site', 'pages' => ['finance'], 'actions' => ['fn_'],
                           'stats' => [$calls('Saves', 'fn_save')]],
        'tapelab'      => ['name' => 'Tape Lab (unlisted)', 'group' => 'Site', 'pages' => ['tapelab'], 'actions' => [], 'stats' => []],
    ];
}

// A SQL condition matching an app's actions in a table with an `action`
// column, or one that matches nothing for an app with no API.
function anActionSql(PDO $pdo, array $actions): string {
    if (!$actions) return '0';
    $or = [];
    foreach ($actions as $a) {
        $or[] = str_ends_with($a, '_')
            ? 'action LIKE ' . $pdo->quote(str_replace('_', '\\_', $a) . '%')
            : 'action = ' . $pdo->quote($a);
    }
    return '(' . implode(' OR ', $or) . ')';
}

// One app's own numbers for stats.html (see anApps). $since is the range's
// start as seconds ago, measured against the database's own NOW() because
// these tables are stamped by CURRENT_TIMESTAMP in the server's timezone, not
// UTC. A number that cannot be read (a table not made yet) comes back null.
function anAppStats(PDO $pdo, array $stats, int $since, string $fromDay): array {
    $out = [];
    foreach ($stats as $m) {
        $row = ['label' => $m['label'], 'fmt' => $m['fmt'] ?? 'n', 'value' => null, 'recent' => null,
                'scope' => isset($m['calls']) ? 'range' : (!empty($m['now']) ? 'now' : 'all')];
        try {
            if (isset($m['calls'])) {
                $in = implode(',', array_map([$pdo, 'quote'], $m['calls']));
                $st = $pdo->prepare("SELECT COALESCE(SUM(calls - errors), 0) FROM an_api WHERE day >= ? AND action IN ($in)");
                $st->execute([$fromDay]);
                $row['value'] = (float)$st->fetchColumn();
            } else {
                $expr  = $m['expr'] ?? 'COUNT(*)';
                $where = ($m['where'] ?? '') === '' ? '1' : $m['where'];
                $row['value'] = (float)$pdo->query("SELECT COALESCE($expr, 0) FROM {$m['table']} WHERE $where")->fetchColumn();
                if (!empty($m['since'])) {
                    $row['recent'] = (float)$pdo->query("SELECT COALESCE($expr, 0) FROM {$m['table']}
                        WHERE ($where) AND {$m['since']} >= NOW() - INTERVAL $since SECOND")->fetchColumn();
                }
            }
        } catch (Throwable $e) {
            $row['value'] = $row['recent'] = null;
        }
        $out[] = $row;
    }
    return $out;
}

// What Twilio actually billed between two dates (inclusive), from its Usage
// Records API, cached for an hour. Twilio's categories nest (sms contains
// sms-outbound, totalprice contains everything), so only leaf categories are
// itemised and whatever they do not cover is reported as "Other"; `all` keeps
// every non-zero category for anyone checking the arithmetic.
function anTwilioUsage(PDO $pdo, string $from, string $to): array {
    $sid   = $_ENV['TWILIO_ACCOUNT_SID'] ?? '';
    $token = $_ENV['TWILIO_AUTH_TOKEN']  ?? '';
    if (!$sid || !$token) return ['error' => 'Twilio is not configured on the server.'];

    $key = "twilio:$from:$to";
    $st  = $pdo->prepare("SELECT v FROM an_cache WHERE k = ? AND fetched_at > UTC_TIMESTAMP() - INTERVAL 1 HOUR");
    $st->execute([$key]);
    if ($hit = $st->fetchColumn()) return json_decode($hit, true);

    $ch = curl_init("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Usage/Records.json?"
                    . http_build_query(['StartDate' => $from, 'EndDate' => $to, 'PageSize' => 1000]));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERPWD => "{$sid}:{$token}", CURLOPT_TIMEOUT => 15]);
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $j = is_string($res) ? json_decode($res, true) : null;
    if ($code !== 200 || !isset($j['usage_records'])) {
        return ['error' => 'Twilio usage lookup failed (HTTP ' . $code . ')' . (isset($j['message']) ? ': ' . $j['message'] : '.')];
    }

    $leaves = [
        'sms-outbound'             => 'Texts sent',
        'sms-inbound'              => 'Texts received',
        'mms-outbound'             => 'Picture messages sent',
        'mms-inbound'              => 'Picture messages received',
        'sms-messages-carrierfees' => 'Carrier fees, texts',
        'mms-messages-carrierfees' => 'Carrier fees, picture messages',
        'phonenumbers'             => 'Phone number',
        'a2p-registration-fees'    => 'A2P 10DLC registration',
    ];
    $total = 0.0; $items = []; $all = [];
    foreach ($j['usage_records'] as $r) {
        $price = (float)($r['price'] ?? 0);
        $cat   = (string)($r['category'] ?? '');
        if ($cat === 'totalprice') $total = $price;
        if ($price != 0.0) $all[] = ['category' => $cat, 'description' => (string)($r['description'] ?? ''), 'price' => $price];
        if (isset($leaves[$cat]) && $price != 0.0) {
            $items[] = ['label' => $leaves[$cat], 'count' => (int)($r['count'] ?? 0), 'unit' => (string)($r['count_unit'] ?? ''), 'cost' => $price];
        }
    }
    $other = round($total - array_sum(array_column($items, 'cost')), 4);
    if ($other > 0.005) $items[] = ['label' => 'Other', 'count' => null, 'unit' => '', 'cost' => $other];
    usort($items, fn($a, $b) => $b['cost'] <=> $a['cost']);
    usort($all, fn($a, $b) => $b['price'] <=> $a['price']);
    $out = ['total' => round($total, 4), 'items' => $items, 'all' => $all];

    $pdo->prepare("REPLACE INTO an_cache (k, v, fetched_at) VALUES (?, ?, UTC_TIMESTAMP())")->execute([$key, json_encode($out)]);
    $pdo->exec("DELETE FROM an_cache WHERE fetched_at < UTC_TIMESTAMP() - INTERVAL 1 DAY");
    return $out;
}

// POST ?action=an_hit  body: { p, r, d, i, t, l }
// The page-view beacon every page sends on load: path, referrer, device class,
// installed-as-app, theme and language. Open by necessity, and it always
// answers 204 so a caller cannot tell whether a hit was kept. The server adds
// browser and OS families and the city, which is looked up from the IP; the IP
// itself is never stored.
if ($method === 'POST' && $action === 'an_hit') {
    // Kept only from a browser user agent, for a page that exists, and under
    // 120 views an hour from one visitor and 5,000 from everyone — enough for
    // real use, and a ceiling on how fast a script can grow the table.
    http_response_code(204);
    $b  = json_decode((string)file_get_contents('php://input', false, null, 0, 2048), true);
    $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 512);
    if (!is_array($b) || $ua === '' || anIsBot($ua)) exit;
    $page = anPage((string)($b['p'] ?? ''));
    if ($page === null) exit;

    $ip   = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $vid  = substr(hash('sha256', anSalt($pdo) . "|$ip|$ua"), 0, 16);
    $hour = gmdate('Y-m-d H:00:00');
    $st = $pdo->prepare("SELECT COUNT(*) FROM an_hits WHERE vid = ? AND ts = ?");
    $st->execute([$vid, $hour]);
    if ((int)$st->fetchColumn() >= 120) exit;
    $st = $pdo->prepare("SELECT COUNT(*) FROM an_hits WHERE ts = ?");
    $st->execute([$hour]);
    if ((int)$st->fetchColumn() >= 5000) exit;

    $device = in_array($b['d'] ?? '', ['mobile', 'tablet', 'desktop'], true) ? $b['d'] : null;
    $os     = anOs($ua);
    // iPadOS asks for desktop sites with a Mac user agent; a touch-first "Mac" is an iPad.
    if ($os === 'macOS' && ($device === 'mobile' || $device === 'tablet')) $os = 'iOS';
    $theme  = in_array($b['t'] ?? '', ['light', 'dark'], true) ? $b['t'] : null;
    $lang   = is_string($b['l'] ?? null) && preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8}){0,2}$/', $b['l']) ? substr($b['l'], 0, 15) : null;
    $geo    = anGeoLookup($ip) ?? [];

    $pdo->prepare("INSERT INTO an_hits (ts, page, vid, referrer, device, browser, os, installed, theme, lang,
                                        city, region, country, lat, lon)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$hour, $page, $vid, anReferrer((string)($b['r'] ?? '')), $device, anBrowser($ua), $os,
                   empty($b['i']) ? 0 : 1, $theme, $lang,
                   isset($geo['city'])   ? mb_substr($geo['city'], 0, 80)   : null,
                   isset($geo['region']) ? mb_substr($geo['region'], 0, 80) : null,
                   $geo['country'] ?? null, $geo['lat'] ?? null, $geo['lon'] ?? null]);

    if (mt_rand(1, 200) === 1) anRollup($pdo);
    exit;
}

// GET ?action=an_stats&days=30&tz=-300&app=toolshare  header: X-Admin-Secret
// Everything stats.html shows, for the last `days` days (1–90, today included)
// in the caller's timezone, given as minutes east of UTC. "Visitors" counts
// each visitor once per day, because the hash that identifies them changes
// daily — so over a range it is visitor-days, not people. `history` is the
// daily series for all time, in UTC days, including days already rolled up
// out of an_hits. `app` (a key from anApps, listed in `apps`) narrows every
// number to that app's pages and API actions, and adds `app` with its own
// table counts. Twilio and fixed costs are site-wide, so they are left out for
// one app; `app_views` (views grouped by app) only comes for the whole site.
if ($method === 'GET' && $action === 'an_stats') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '')) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }
    $days = max(1, min(90, intval($_GET['days'] ?? 30)));
    $tz   = max(-840, min(840, intval($_GET['tz'] ?? 0)));
    $firstDay = gmdate('Y-m-d', time() + $tz * 60 - ($days - 1) * 86400);
    $from     = gmdate('Y-m-d H:i:s', strtotime("$firstDay 00:00:00 UTC") - $tz * 60);
    $local    = "DATE(ts + INTERVAL $tz MINUTE)";
    $visitors = "COUNT(DISTINCT vid, $local)";

    $apps   = anApps();
    $appKey = (string)($_GET['app'] ?? '');
    $app    = $apps[$appKey] ?? null;
    // Page and action filters: empty for the whole site. Both are built from
    // anApps() literals, quoted anyway.
    $pageIn = $app ? 'page IN (' . implode(',', array_map([$pdo, 'quote'], $app['pages'])) . ')' : '';
    $hw     = $app ? " AND $pageIn" : '';
    $aw     = $app ? ' AND ' . anActionSql($pdo, $app['actions']) : '';

    $q = function (string $sql) use ($pdo, $from) {
        $st = $pdo->prepare($sql);
        $st->execute([$from]);
        return $st->fetchAll();
    };
    $ints = fn(array $rows) => array_map(fn($r) => array_map(
        fn($v) => is_string($v) && preg_match('/^-?\d+$/', $v) ? (int)$v : $v, $r), $rows);
    $top = fn(string $col, int $limit) => $ints($q(
        "SELECT $col AS name, COUNT(*) AS views, $visitors AS visitors FROM an_hits
         WHERE ts >= ?$hw GROUP BY $col ORDER BY views DESC LIMIT $limit"));

    $totals = $q("SELECT COUNT(*) AS views, $visitors AS visitors FROM an_hits WHERE ts >= ?$hw")[0];
    $cities = $q("SELECT city, region, country, lat, lon, COUNT(*) AS views, $visitors AS visitors FROM an_hits
                  WHERE ts >= ?$hw AND country IS NOT NULL
                  GROUP BY city, region, country, lat, lon ORDER BY views DESC LIMIT 300");
    $st = $pdo->prepare("SELECT method, action, SUM(calls) AS calls, SUM(errors) AS errors,
                                ROUND(SUM(total_ms) / SUM(calls)) AS avg_ms, MAX(max_ms) AS max_ms
                         FROM an_api WHERE day >= ?$aw GROUP BY method, action ORDER BY calls DESC");
    $st->execute([substr($from, 0, 10)]);
    $api = $st->fetchAll();
    // For one app, summing its pages' rolled-up visitors counts someone who
    // opened two of its pages twice; only views are charted, so that is fine.
    $history = $pdo->query("SELECT day, SUM(views) AS views, SUM(visitors) AS visitors FROM (
                                SELECT day, views, visitors FROM an_daily WHERE " . ($app ? $pageIn : "page = '*'") . "
                                UNION ALL
                                SELECT DATE(ts) AS day, COUNT(*), COUNT(DISTINCT vid) FROM an_hits
                                WHERE " . ($app ? $pageIn : '1') . " GROUP BY DATE(ts)
                            ) h GROUP BY day ORDER BY day")->fetchAll();
    $geo = anGeoDbPath();

    // Costs over the same range. Claude API is estimated from logged tokens at
    // list price; Twilio is what Twilio reports billing; fixed costs are
    // prorated by days. An unknown model leaves its cost null, not zero.
    $st = $pdo->prepare("SELECT action, model, SUM(calls) AS calls, SUM(input) AS input, SUM(output) AS output,
                                SUM(cache_write) AS cache_write, SUM(cache_read) AS cache_read
                         FROM an_ai WHERE day >= ?$aw GROUP BY action, model ORDER BY action, model");
    $st->execute([substr($from, 0, 10)]);
    $ai = array_map(function ($r) {
        $p = anAiPrice($r['model']);
        $t = [(int)$r['input'], (int)$r['output'], (int)$r['cache_write'], (int)$r['cache_read']];
        return [
            'action' => $r['action'], 'model' => $r['model'], 'calls' => (int)$r['calls'],
            'input' => $t[0], 'output' => $t[1], 'cache_write' => $t[2], 'cache_read' => $t[3],
            'cost' => $p === null ? null : round(($t[0] * $p[0] + $t[1] * $p[1] + $t[2] * $p[2] + $t[3] * $p[3]) / 1e6, 4),
        ];
    }, $st->fetchAll());
    $fixed = $app ? [] : array_map(fn($r) => [
        'id' => (int)$r['id'], 'label' => $r['label'], 'amount' => (float)$r['amount'], 'period' => $r['period'],
        'cost' => round((float)$r['amount'] * $days / ($r['period'] === 'year' ? 365.25 : 30.4375), 2),
    ], $pdo->query("SELECT id, label, amount, period FROM an_fixed_costs ORDER BY amount / IF(period = 'year', 12, 1) DESC, id")->fetchAll());
    $twilio = $app ? null : anTwilioUsage($pdo, $firstDay, gmdate('Y-m-d', time() + $tz * 60));

    // Views per app across the whole site, grouped by anApps() so an app's
    // second page (a Cast receiver, an old address) counts toward it. Pages in
    // no app keep their own name.
    $appViews = null;
    if (!$app) {
        $case = 'CASE';
        foreach ($apps as $k => $a) {
            $case .= ' WHEN page IN (' . implode(',', array_map([$pdo, 'quote'], $a['pages'])) . ') THEN ' . $pdo->quote($k);
        }
        $case .= " ELSE CONCAT('page:', page) END";
        $appViews = $ints($q("SELECT $case AS name, COUNT(*) AS views, $visitors AS visitors FROM an_hits
                              WHERE ts >= ? GROUP BY name ORDER BY views DESC"));
    }

    echo json_encode([
        'success'   => true,
        'days'      => $days,
        'from'      => $firstDay,
        'geoip'     => is_file($geo) ? gmdate('Y-m-d', filemtime($geo)) : null,
        'apps'      => array_map(fn($k, $a) => ['key' => $k, 'name' => $a['name'], 'group' => $a['group']],
                                 array_keys($apps), $apps),
        'app'       => $app ? [
            'key'     => $appKey,
            'name'    => $app['name'],
            'pages'   => $app['pages'],
            'actions' => array_map(fn($a) => str_ends_with($a, '_') ? "$a*" : $a, $app['actions']),
            'stats'   => anAppStats($pdo, $app['stats'], max(0, time() - strtotime("$from UTC")), substr($from, 0, 10)),
        ] : null,
        'app_views' => $appViews,
        'totals'    => ['views' => (int)$totals['views'], 'visitors' => (int)$totals['visitors']],
        'daily'     => $ints($q("SELECT $local AS day, COUNT(*) AS views, COUNT(DISTINCT vid) AS visitors
                                 FROM an_hits WHERE ts >= ?$hw GROUP BY day ORDER BY day")),
        'hours'     => $ints($q("SELECT HOUR(ts + INTERVAL $tz MINUTE) AS hour, COUNT(*) AS views
                                 FROM an_hits WHERE ts >= ?$hw GROUP BY hour ORDER BY hour")),
        'pages'     => $top('page', 100),
        'referrers' => $top('referrer', 25),
        'devices'   => $top('device', 5),
        'browsers'  => $top('browser', 10),
        'os'        => $top('os', 10),
        'installed' => $top('installed', 2),
        'themes'    => $top('theme', 3),
        'langs'     => $top('lang', 15),
        'countries' => $top('country', 50),
        'cities'    => array_map(fn($r) => [
            'city'     => $r['city'],
            'region'   => $r['region'],
            'country'  => $r['country'],
            'lat'      => $r['lat'] === null ? null : (float)$r['lat'],
            'lon'      => $r['lon'] === null ? null : (float)$r['lon'],
            'views'    => (int)$r['views'],
            'visitors' => (int)$r['visitors'],
        ], $cities),
        'api'       => $ints($api),
        'history'   => $ints($history),
        'costs'     => ['ai' => $ai, 'twilio' => $twilio, 'fixed' => $fixed],
    ]);
    exit;
}

// POST ?action=an_fixed_cost  header: X-Admin-Secret  body: { id?, label, amount, period }
// Add a recurring cost for stats.html, or update one when id is given. period
// is 'month' or 'year'.
if ($method === 'POST' && $action === 'an_fixed_cost') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '')) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }
    $b      = json_decode(file_get_contents('php://input'), true) ?: [];
    $label  = trim((string)($b['label'] ?? ''));
    $amount = round((float)($b['amount'] ?? 0), 2);
    $period = ($b['period'] ?? '') === 'year' ? 'year' : 'month';
    if ($label === '' || mb_strlen($label) > 80 || $amount <= 0 || $amount > 100000) {
        http_response_code(400); echo json_encode(['error' => 'Give a label and an amount above zero.']); exit;
    }
    if (!empty($b['id'])) {
        $pdo->prepare("UPDATE an_fixed_costs SET label = ?, amount = ?, period = ? WHERE id = ?")
            ->execute([$label, $amount, $period, (int)$b['id']]);
    } else {
        $pdo->prepare("INSERT INTO an_fixed_costs (label, amount, period) VALUES (?, ?, ?)")->execute([$label, $amount, $period]);
    }
    echo json_encode(['success' => true]);
    exit;
}

// DELETE ?action=an_fixed_cost&id=X  header: X-Admin-Secret
if ($method === 'DELETE' && $action === 'an_fixed_cost') {
    $admin_secret = $_ENV['ADMIN_SECRET'] ?? '';
    if (!$admin_secret || !hash_equals($admin_secret, $_SERVER['HTTP_X_ADMIN_SECRET'] ?? '')) {
        http_response_code(401); echo json_encode(['error' => 'Unauthorized']); exit;
    }
    $pdo->prepare("DELETE FROM an_fixed_costs WHERE id = ?")->execute([intval($_GET['id'] ?? 0)]);
    echo json_encode(['success' => true]);
    exit;
}

// =============================================================
$an_unknown = true;
http_response_code(404);
echo json_encode(['error' => 'Unknown action.']);
