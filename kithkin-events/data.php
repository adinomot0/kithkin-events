<?php
/*
 * ALL SQL LIVES HERE.
 * Pages call these functions and never touch the database directly.
 *
 * The database follows the Detailed Design Report (tables: organizers,
 * categories, gatherings, registrations, notifications). The queries
 * below rename columns (for example event_date AS [date]) so the pages
 * keep receiving the same array keys as before.
 *
 * The tables are created by database/migrate.sql, not by this file.
 */


/* ------------------------------------------------------------------
 * Connection
 * ------------------------------------------------------------------ */

// Returns the shared PDO connection (created on first use).
function db()
{
    static $db;

    if ($db) {
        return $db;
    }

    $c = require __DIR__ . '/config.php';

    try {
        $db = new PDO(
            "sqlsrv:Server={$c['host']};Database={$c['name']};TrustServerCertificate=1",
            $c['user'],
            $c['pass']
        );
    } catch (PDOException $x) {
        error_log($x->getMessage());
        http_response_code(500);
        die('Cannot connect to the database. Check config.php and the pdo_sqlsrv driver.');
    }

    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    install($db);

    return $db;
}

// Runs a prepared query and returns the statement.
function q($sql, $a = [])
{
    $s = db()->prepare($sql);
    $s->execute($a);
    return $s;
}


/* ------------------------------------------------------------------
 * Startup check and first-run sample data
 * ------------------------------------------------------------------ */

function install($db)
{
    // The tables must already exist (run database/migrate.sql once).
    $ready = $db->query("
        SELECT CASE WHEN OBJECT_ID('dbo.gatherings', 'U') IS NOT NULL
                     AND COL_LENGTH('dbo.registrations', 'registration_status') IS NOT NULL
                    THEN 1 ELSE 0 END
    ")->fetchColumn();

    if (!$ready) {
        error_log('Database is not on the new schema. Run database/migrate.sql in SSMS.');
        http_response_code(500);
        die('The database needs the upgrade script first. Run database/migrate.sql in SQL Server Management Studio.');
    }

    // Categories (normally created by migrate.sql).
    if (!$db->query("SELECT COUNT(*) FROM categories")->fetchColumn()) {
        $add = $db->prepare("INSERT INTO categories (category_name) VALUES (?)");
        foreach (['Ceramic Arts', 'Culinary', 'Outdoor', 'Printmaking & Paper', 'Mindful Living'] as $name) {
            $add->execute([$name]);
        }
    }

    // Admin account and sample events, only on an empty database.
    if ($db->query("SELECT COUNT(*) FROM organizers")->fetchColumn()) {
        return;
    }

    $db->prepare("
        INSERT INTO organizers (full_name, email, password_hash, studio_name)
        VALUES ('Organizer', 'admin@example.com', ?, 'Kith & Kin Gatherings')
    ")->execute([password_hash('admin123', PASSWORD_DEFAULT)]);

    $orgId = (int)$db->query("SELECT MIN(organizer_id) FROM organizers")->fetchColumn();

    $insert = $db->prepare("
        INSERT INTO gatherings
            (organizer_id, category_id, title, description, event_date,
             start_time, end_time, location, host_name, max_capacity, status)
        VALUES
            (?, (SELECT category_id FROM categories WHERE category_name = ?),
             ?, ?, ?, ?, ?, ?, ?, ?, 'Published')
    ");

    // Columns: title, category, description, days from today, start, end, location, capacity, host
    $samples = [
        [
            'Ceramic Glazing & Form Masterclass', 'Ceramic Arts',
            'Hands-on glazing and trimming. Materials and aprons provided.',
            7, '10:00', '13:00', 'Studio A, Downtown Arts', 24, 'Elena Rostova',
        ],
        [
            'Wild Foraging & Botanical Distillation', 'Outdoor',
            'A guided walk and distilling demo. Wear sturdy shoes.',
            14, '08:30', '12:00', 'Highwood Forest Ridge', 20, 'Soren Lindqvist',
        ],
        [
            'Morning Tea & Silent Journaling', 'Mindful Living',
            'Forty-five quiet minutes with oolong and a notebook.',
            21, '09:00', '10:30', 'Zen Courtyard', 15, 'Kenji Takahashi',
        ],
    ];

    foreach ($samples as $r) {
        $insert->execute([
            $orgId, $r[1], $r[0], $r[2],
            date('Y-m-d', strtotime("+$r[3] days")),
            $r[4], $r[5], $r[6], $r[8], $r[7],
        ]);
    }
}


/* ------------------------------------------------------------------
 * Categories
 * ------------------------------------------------------------------ */

// All category names, in the order they were created.
function category_names()
{
    return q("SELECT category_name FROM categories ORDER BY category_id")->fetchAll(PDO::FETCH_COLUMN);
}

// Upcoming published events per category, e.g. ['Outdoor' => 2], within an optional date range.
function category_counts($from = '', $to = '')
{
    $s = "SELECT c.category_name, COUNT(*) AS n
            FROM gatherings g
            JOIN categories c ON c.category_id = g.category_id
           WHERE g.status = 'Published' AND g.event_date >= CAST(GETDATE() AS DATE)";
    $a = [];

    if ($from) {
        $s .= " AND g.event_date >= ?";
        $a[] = $from;
    }
    if ($to) {
        $s .= " AND g.event_date <= ?";
        $a[] = $to;
    }

    return q($s . " GROUP BY c.category_name", $a)->fetchAll(PDO::FETCH_KEY_PAIR);
}


/* ------------------------------------------------------------------
 * Events (table: gatherings)
 * ------------------------------------------------------------------ */

// Base query: every gathering plus its category name and how many seats are taken.
// Seats taken = registrations with status Confirmed or Checked-In.
const EV = "
    SELECT g.gathering_id AS id,
           g.organizer_id,
           g.category_id,
           c.category_name AS category,
           g.title,
           g.description,
           g.event_date AS [date],
           g.start_time AS [start],
           g.end_time AS [end],
           g.location,
           g.host_name AS host,
           g.max_capacity AS capacity,
           LOWER(g.status) AS status,
           (SELECT COUNT(*) FROM registrations r
             WHERE r.gathering_id = g.gathering_id
               AND r.registration_status IN ('Confirmed', 'Checked-In')) AS taken
    FROM gatherings g
    JOIN categories c ON c.category_id = g.category_id
";

// Upcoming published events for the public list, with optional search, category and date range.
function events_public($t = '', $c = '', $from = '', $to = '')
{
    $s = EV . " WHERE g.status = 'Published' AND g.event_date >= CAST(GETDATE() AS DATE)";
    $a = [];

    if ($t) {
        $s .= " AND (g.title LIKE ? OR g.location LIKE ? OR g.host_name LIKE ?)";
        array_push($a, "%$t%", "%$t%", "%$t%");
    }
    if ($c) {
        $s .= " AND c.category_name = ?";
        $a[] = $c;
    }
    if ($from) {
        $s .= " AND g.event_date >= ?";
        $a[] = $from;
    }
    if ($to) {
        $s .= " AND g.event_date <= ?";
        $a[] = $to;
    }

    return q($s . " ORDER BY g.event_date, g.start_time", $a)->fetchAll();
}

// One published event (used by the public event page), or null.
function event_public($id)
{
    return q(EV . " WHERE g.gathering_id = ? AND g.status = 'Published'", [$id])->fetch() ?: null;
}

// One event of any status (used by the organizer), or null.
function event_get($id)
{
    return q(EV . " WHERE g.gathering_id = ?", [$id])->fetch() ?: null;
}

// Every event, newest date first (organizer list).
function events_all()
{
    return q(EV . " ORDER BY g.event_date DESC")->fetchAll();
}

// The organizer who is signed in (falls back to the first organizer for older sessions).
function current_organizer_id()
{
    if (!empty($_SESSION['uid'])) {
        return (int)$_SESSION['uid'];
    }
    return (int)q("SELECT MIN(organizer_id) FROM organizers")->fetchColumn();
}

// Creates a new event ($id = 0) or updates an existing one.
// $d = [title, category name, description, date, start, end, location, capacity, host, 'published'|'draft']
function event_save($id, $d)
{
    [$title, $category, $description, $date, $start, $end, $location, $capacity, $host, $status] = $d;

    $status = ($status === 'published') ? 'Published' : 'Draft';
    $host   = ($host !== '') ? $host : null;

    // Category name -> id (falls back to the first category if the name is unknown).
    $catId = (int)q("SELECT category_id FROM categories WHERE category_name = ?", [$category])->fetchColumn();
    if (!$catId) {
        $catId = (int)q("SELECT MIN(category_id) FROM categories")->fetchColumn();
    }

    if ($id) {
        q("UPDATE gatherings
              SET title = ?, category_id = ?, description = ?, event_date = ?,
                  start_time = ?, end_time = ?, location = ?, max_capacity = ?,
                  host_name = ?, status = ?
            WHERE gathering_id = ?",
          [$title, $catId, $description, $date, $start, $end, $location, $capacity, $host, $status, $id]);
    } else {
        q("INSERT INTO gatherings
              (organizer_id, category_id, title, description, event_date,
               start_time, end_time, location, max_capacity, host_name, status)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
          [current_organizer_id(), $catId, $title, $description, $date, $start, $end, $location, $capacity, $host, $status]);
    }
}

// Number of upcoming published events.
function upcoming_count()
{
    return (int)q("SELECT COUNT(*) FROM gatherings
                    WHERE status = 'Published' AND event_date >= CAST(GETDATE() AS DATE)")->fetchColumn();
}


/* ------------------------------------------------------------------
 * Registrations
 * ------------------------------------------------------------------ */

// Base query for one registration. "cancelled" is 1 when the status is Cancelled.
const REG = "
    SELECT r.registration_id AS id,
           r.gathering_id AS event_id,
           r.ticket_code AS code,
           r.cancel_token,
           r.attendee_name AS name,
           r.attendee_email AS email,
           r.attendee_phone AS phone,
           r.notes,
           r.registration_status,
           r.delivery_status,
           r.registered_at AS created,
           r.checked_in_at,
           CASE WHEN r.registration_status = 'Cancelled' THEN 1 ELSE 0 END AS cancelled
    FROM registrations r
";

// Seats currently taken for an event (Confirmed + Checked-In).
function seats_taken($id)
{
    return (int)q("SELECT COUNT(*) FROM registrations
                    WHERE gathering_id = ? AND registration_status IN ('Confirmed', 'Checked-In')", [$id])->fetchColumn();
}

// Active (not cancelled) registration by event and email, or null.
function reg_find($eid, $email)
{
    return q(REG . " WHERE r.gathering_id = ? AND r.attendee_email = ? AND r.registration_status <> 'Cancelled'",
             [$eid, strtolower(trim($email))])->fetch() ?: null;
}

// Active registration by ticket code, or null.
function reg_by_code($code, $eid)
{
    return q(REG . " WHERE r.ticket_code = ? AND r.gathering_id = ? AND r.registration_status <> 'Cancelled'",
             [$code, $eid])->fetch() ?: null;
}

// New registration (a random cancel token is created here).
function reg_create($eid, $n, $e, $p, $code, $notes = '')
{
    q("INSERT INTO registrations
          (gathering_id, ticket_code, cancel_token, attendee_name, attendee_email, attendee_phone, notes)
       VALUES (?, ?, ?, ?, ?, ?, ?)",
      [
          $eid,
          $code,
          bin2hex(random_bytes(16)),
          $n,
          strtolower(trim($e)),
          ($p !== '') ? $p : null,
          ($notes !== '') ? $notes : null,
      ]);
}

// Kept for older code: a person who cancelled registers again as a new row,
// because cancelled rows no longer block the unique index.
function reg_revive($eid, $n, $e, $p, $code)
{
    reg_create($eid, $n, $e, $p, $code);
}

// Guest cancels with their ticket code (frees the seat).
function reg_cancel($code, $eid)
{
    q("UPDATE registrations SET registration_status = 'Cancelled'
        WHERE ticket_code = ? AND gathering_id = ? AND registration_status <> 'Cancelled'", [$code, $eid]);
}

// Organizer removes a guest (frees the seat).
function reg_remove($id)
{
    q("UPDATE registrations SET registration_status = 'Cancelled'
        WHERE registration_id = ? AND registration_status <> 'Cancelled'", [$id]);
}

// Active guests, optionally for one event ($eid) and/or matching a search ($t).
function guests($eid = 0, $t = '')
{
    $s = "SELECT r.registration_id AS id,
                 r.gathering_id AS event_id,
                 r.ticket_code AS code,
                 r.attendee_name AS name,
                 r.attendee_email AS email,
                 r.attendee_phone AS phone,
                 r.registration_status,
                 r.delivery_status,
                 r.registered_at AS created,
                 g.title
            FROM registrations r
            JOIN gatherings g ON g.gathering_id = r.gathering_id
           WHERE r.registration_status <> 'Cancelled'";
    $a = [];

    if ($eid) {
        $s .= " AND r.gathering_id = ?";
        $a[] = $eid;
    }
    if ($t) {
        $s .= " AND (r.attendee_name LIKE ? OR r.attendee_email LIKE ? OR r.ticket_code LIKE ?)";
        array_push($a, "%$t%", "%$t%", "%$t%");
    }

    return q($s . " ORDER BY r.registered_at DESC", $a)->fetchAll();
}


/* ------------------------------------------------------------------
 * Organizer accounts
 * ------------------------------------------------------------------ */

function user_by_email($e)
{
    return q("SELECT organizer_id AS id, full_name AS name, email, password_hash AS hash, studio_name
                FROM organizers WHERE email = ?", [$e])->fetch() ?: null;
}
