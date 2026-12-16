<?php
/*
 * DATA LAYER
 * No SQL lives in this project. Every function below runs a stored
 * procedure that is defined in SQL Server (see the .sql scripts).
 */

// Shared PDO connection (created on first use).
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
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    } catch (PDOException $x) {
        error_log($x->getMessage());
        http_response_code(500);
        die('Cannot connect to the database. Check config.php and the pdo_sqlsrv driver.');
    }

    // Is the database set up? sp_stats only exists after the scripts have run.
    try {
        $st    = $db->query('EXEC dbo.sp_stats');
        $stats = $st->fetch();
        $st->closeCursor();
    } catch (PDOException $x) {
        error_log($x->getMessage());
        die('Database not set up yet. Run the .sql scripts in SSMS first.');
    }

    // First run: create the organizer login.
    if (!$stats['organizers']) {
        $u = $db->prepare('EXEC dbo.sp_user_create ?,?,?');
        $u->execute(['Organizer', 'admin@example.com', password_hash('admin123', PASSWORD_DEFAULT)]);
        $u->closeCursor();
    }

    return $db;
}

// Runs a stored procedure: sp('sp_name', [param1, param2]).
function sp($name, $params = [])
{
    $marks = implode(',', array_fill(0, count($params), '?'));
    $st    = db()->prepare("EXEC dbo.$name $marks");
    $st->execute($params);
    return $st;
}


/* ---------- Categories ---------- */

function category_names()
{
    return sp('sp_categories')->fetchAll(PDO::FETCH_COLUMN);
}


/* ---------- Events ---------- */

// Upcoming published events (public list), with optional search text and category.
function events_public($text = '', $category = '')
{
    return sp('sp_events_public', [$text, $category])->fetchAll();
}

// One published event, or null (public event page).
function event_public($id)
{
    return sp('sp_event_get', [$id, 1])->fetch() ?: null;
}

// One event of any status, or null (organizer).
function event_get($id)
{
    return sp('sp_event_get', [$id, 0])->fetch() ?: null;
}

// Every event, newest first (organizer list).
function events_all()
{
    return sp('sp_events_all')->fetchAll();
}

// Creates ($id = 0) or updates an event. $uid is the organizer who saved it.
function event_save($id, $fields, $uid = null)
{
    sp('sp_event_save', array_merge([$id], $fields, [$uid]));
}

function seats_taken($id)
{
    return (int)sp('sp_seats_taken', [$id])->fetchColumn();
}

function upcoming_count()
{
    return (int)sp('sp_stats')->fetchColumn();
}


/* ---------- Registrations ---------- */

// Registers a guest. Returns ['status' => OK|DUPLICATE|FULL|NOT_FOUND, 'code' => ...].
function register($eventId, $name, $email, $phone, $code)
{
    return sp('sp_register', [$eventId, $name, $email, $phone, $code])->fetch();
}

function reg_by_code($code, $eventId)
{
    return sp('sp_reg_by_code', [$code, $eventId])->fetch() ?: null;
}

// Finds an active booking from the ticket code AND the email it was booked with.
function booking_find($code, $email)
{
    return sp('sp_booking_find', [$code, strtolower(trim($email))])->fetch() ?: null;
}

function reg_cancel($code, $eventId)
{
    sp('sp_cancel_registration', [$code, $eventId]);
}

function reg_remove($id)
{
    sp('sp_remove_guest', [$id]);
}

// Active guests, optionally for one event and/or matching a search.
function guests($eventId = 0, $text = '')
{
    return sp('sp_guests', [$eventId, $text])->fetchAll();
}


/* ---------- Organizer accounts and activity log ---------- */

function user_by_email($email)
{
    return sp('sp_user_get', [$email])->fetch() ?: null;
}

// Latest rows of the audit log (written by database triggers).
function audit_recent($count = 8)
{
    try {
        return sp('sp_audit_log', [$count])->fetchAll();
    } catch (PDOException $x) {
        return [];   // log not installed yet
    }
}