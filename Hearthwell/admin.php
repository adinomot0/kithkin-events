<?php
require 'inc.php';

$p = $_GET['p'] ?? 'dash';


/* ==================================================================
 * LOG OUT
 * ================================================================== */

if ($p == 'logout') {
    session_destroy();
    header('Location: admin.php?p=login');
    exit;
}


/* =================================================================
 * LOG IN
 * ================================================================== */

if ($p == 'login') {
    $err = '';

    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        chk();
        $u = user_by_email(trim($_POST['email']));

        if ($u && password_verify($_POST['pw'], $u['hash'])) {
            session_regenerate_id(true);
            $_SESSION['u']   = $u['name'];
            $_SESSION['uid'] = $u['id'];
            header('Location: admin.php');
            exit;
        }

        $err = 'Email or password is incorrect.';
    }

    head('Sign in');
    ?>
    <section class="panel narrow">
        <h1>Sign in to your studio</h1>

        <?php if ($err): ?>
            <p class="note err" role="alert"><?= e($err) ?></p>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="t" value="<?= csrf() ?>">
            <label>Email <input type="email" name="email" required autofocus></label>
            <label>Password <input type="password" name="pw" required></label>
            <button class="btn wide">Sign in</button>
        </form>

        <p class="muted">Demo: admin@example.com / admin123</p>
    </section>
    <?php
    foot();
    exit;
}


/* ==================================================================
 * REQUIRE LOGIN FOR EVERYTHING BELOW
 * ================================================================== */

if (empty($_SESSION['u'])) {
    header('Location: admin.php?p=login');
    exit;
}

$id  = (int)($_GET['id'] ?? 0);      // event being edited
$eid = (int)($_GET['event'] ?? 0);   // event used to filter guests
$t   = trim($_GET['q'] ?? '');       // guest search text


/* ==================================================================
 * CSV EXPORT OF THE GUEST LIST
 * ================================================================== */

if ($p == 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename=guests.csv');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Event', 'Name', 'Email', 'Phone', 'Code', 'Registered']);

    foreach (guests($eid, $t) as $g) {
        fputcsv($out, [$g['title'], $g['name'], $g['email'], $g['phone'], $g['code'], $g['created']]);
    }
    exit;
}


/* ==================================================================
 * FORM ACTIONS (all POST requests)
 * ================================================================== */

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    chk();
    $do = $_POST['do'] ?? '';

    /* ---------- Save (create or update) an event ---------- */
    if ($do == 'save') {
        $f = array_map('trim', $_POST);

        // Required fields.
        $miss = [];
        $required = [
            'title'       => 'title',
            'description' => 'description',
            'date'        => 'date',
            'start'       => 'start time',
            'end'         => 'end time',
            'location'    => 'location',
        ];
        foreach ($required as $key => $label) {
            if ($f[$key] === '') {
                $miss[] = $label;
            }
        }
        if ($f['capacity'] < 1) {
            $miss[] = 'max guests';
        }

        // Collect every problem so they are shown together.
        $bad = [];

        if ($miss) {
            $bad[] = 'Please fill in: ' . implode(', ', $miss) . '.';
        }

        // The date must be real and not in the past
        // (an existing event may keep its own old date while other fields are edited).
        if ($f['date'] !== '') {
            $dt = DateTime::createFromFormat('!Y-m-d', $f['date']);

            if (!$dt || $dt->format('Y-m-d') !== $f['date']) {
                $bad[] = 'Enter a valid date.';
            } else {
                $old = $id ? event_get($id) : null;
                $keepsOldDate = $old && $old['date'] === $f['date'];

                if ($f['date'] < date('Y-m-d') && !$keepsOldDate) {
                    $bad[] = 'The date cannot be in the past.';
                }
            }
        }

        // End time must come after start time.
        if ($f['start'] !== '' && $f['end'] !== '' && $f['end'] <= $f['start']) {
            $bad[] = 'The end time must be after the start time.';
        }

        // An event with an expired date would be hidden, so it cannot be published.
        if ($f['status'] === 'published' && $f['date'] !== '' && $f['date'] < date('Y-m-d')) {
            $bad[] = 'To publish this event, change the date to today or later.';
        }

        // Go back to the form with what the organizer typed.
        if ($bad) {
            flash(implode(' ', $bad));
            $_SESSION['old'] = $f;
            header('Location: admin.php?p=edit&id=' . $id);
            exit;
        }

        $pub = $f['status'] === 'published';

        event_save($id, [
            $f['title'],
            $f['category'],
            $f['description'],
            $f['date'],
            $f['start'],
            $f['end'],
            $f['location'],
            (int)$f['capacity'],
            $f['host'],
            $pub ? 'published' : 'draft',
        ], $_SESSION['uid'] ?? null);

        flash($pub
            ? 'Event published. It is now visible on the public site.'
            : 'Draft saved. It stays hidden until you publish it.');
        header('Location: admin.php?p=events');
        exit;
    }

    /* ---------- Remove a guest ---------- */
    if ($do == 'remove') {
        reg_remove((int)$_POST['rid']);
        flash('Guest removed.');
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'admin.php?p=guests'));
        exit;
    }

    /* ---------- Email the guests ---------- */
    if ($do == 'mail') {
        $sent = 0;

        foreach (guests((int)$_POST['event']) as $g) {
            if (@mail($g['email'], trim($_POST['subject']), trim($_POST['body']))) {
                $sent++;
            }
        }

        flash("Message sent to $sent guests.");
        header('Location: admin.php');
        exit;
    }
}


/* ==================================================================
 * PAGE: OVERVIEW (dashboard)
 * ================================================================== */

if ($p == 'dash') {
    head('Overview', 1, 'dash');
    echo flash();
    $all = guests();
    ?>
    <h1>Overview</h1>

    <div class="stats">
        <div><b><?= upcoming_count() ?></b>Upcoming events</div>
        <div><b><?= count($all) ?></b>Registered guests</div>
    </div>

    <!-- Latest registrations -->
    <section class="panel">
        <h2>Latest registrations</h2>

        <?php if (!$all): ?>
            <?php empty_state('No registrations yet', 'They appear here the moment someone signs up.'); ?>
        <?php else: ?>
            <div class="tw">
                <table>
                    <tr>
                        <th>Event</th>
                        <th>Guest</th>
                        <th>Email</th>
                        <th>Registered</th>
                    </tr>
                    <?php foreach (array_slice($all, 0, 6) as $g): ?>
                        <tr>
                            <td><?= e($g['title']) ?></td>
                            <td><?= e($g['name']) ?></td>
                            <td><?= e($g['email']) ?></td>
                            <td><?= e($g['created']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Recent activity (written automatically by database triggers) -->
    <?php $activity = audit_recent(8); ?>
    <?php if ($activity): ?>
        <section class="panel">
            <h2>Recent activity</h2>

            <div class="tw">
                <table>
                    <tr>
                        <th>When</th>
                        <th>What</th>
                        <th>Details</th>
                    </tr>
                    <?php foreach ($activity as $row): ?>
                        <tr>
                            <td><?= e($row['changed_at']) ?></td>
                            <td><?= e($row['table_name']) ?> · <?= e($row['action']) ?></td>
                            <td><?= e($row['details']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <!-- Email the guests -->
    <section class="panel">
        <h2>Email your guests</h2>

        <form method="post">
            <input type="hidden" name="t" value="<?= csrf() ?>">
            <input type="hidden" name="do" value="mail">

            <label>To
                <select name="event">
                    <option value="0">Everyone registered</option>
                    <?php foreach (events_all() as $x): ?>
                        <option value="<?= $x['id'] ?>"><?= e($x['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label>Subject <input name="subject" required></label>
            <label>Message <textarea name="body" rows="4" required></textarea></label>

            <button class="btn" onclick="return confirm('Send this email now?')">Send email</button>
        </form>
    </section>
    <?php
    foot();
    exit;
}


/* ==================================================================
 * PAGE: EVENTS LIST
 * ================================================================== */

if ($p == 'events') {
    $evs = events_all();
    head('Events', 1, 'events');
    echo flash();
    ?>
    <div class="row">
        <h1>Events</h1>
        <a class="btn" href="admin.php?p=edit">New event</a>
    </div>

    <?php if (!$evs): ?>
        <?php empty_state('No events yet', 'Create your first gathering to start taking registrations.'); ?>
    <?php else: ?>
        <div class="tw">
            <table>
                <tr>
                    <th>Event</th>
                    <th>Date</th>
                    <th>Seats</th>
                    <th>Status</th>
                    <th></th>
                </tr>

                <?php foreach ($evs as $x): ?>
                    <?php
                    $isPublished = $x['status'] == 'published';
                    $isExpired   = $isPublished && $x['date'] < date('Y-m-d');
                    ?>
                    <tr>
                        <td>
                            <b><?= e($x['title']) ?></b><br>
                            <small><?= e($x['location']) ?></small>
                        </td>
                        <td><?= e($x['date']) ?></td>
                        <td><?= $x['taken'] ?> / <?= $x['capacity'] ?></td>
                        <td>
                            <span class="pill <?= e($x['status']) ?>"><?= e($x['status']) ?></span>
                            <?php if ($isExpired): ?>
                                <br><small class="bad">Hidden: date has passed</small>
                            <?php endif; ?>
                        </td>
                        <td class="nw">
                            <a href="admin.php?p=edit&id=<?= $x['id'] ?>">Edit</a> ·
                            <a href="admin.php?p=guests&event=<?= $x['id'] ?>">Guests</a>
                            <?php if ($isPublished): ?>
                                · <a href="event.php?id=<?= $x['id'] ?>">View</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>
    <?php
    foot();
    exit;
}


/* ==================================================================
 * PAGE: CREATE / EDIT EVENT
 * ================================================================== */

if ($p == 'edit') {
    // Defaults for a new event.
    $x = [
        'title'       => '',
        'category'    => category_names()[0] ?? '',
        'description' => '',
        'date'        => '',
        'start'       => '10:00',
        'end'         => '12:00',
        'location'    => '',
        'capacity'    => 20,
        'host'        => $_SESSION['u'],
        'status'      => 'draft',
    ];

    // Editing: load the saved event.
    if ($id) {
        $x = event_get($id) ?: $x;
    }

    // After a failed save: show what the organizer typed.
    if (!empty($_SESSION['old'])) {
        $x = array_merge($x, $_SESSION['old']);
        unset($_SESSION['old']);
    }

    // Times come from SQL as "10:00:00"; the form wants "10:00".
    foreach (['start', 'end'] as $k) {
        $x[$k] = substr($x[$k], 0, 5);
    }

    // The date picker blocks past dates (but keeps an existing old date selectable).
    $minDate = ($x['date'] !== '' && $x['date'] < date('Y-m-d')) ? $x['date'] : date('Y-m-d');

    head($id ? 'Edit event' : 'New event', 1, 'events');
    echo flash();
    ?>
    <h1><?= $id ? 'Edit event' : 'New event' ?></h1>

    <form method="post" class="panel">
        <input type="hidden" name="t" value="<?= csrf() ?>">
        <input type="hidden" name="do" value="save">

        <label>Title
            <input name="title" value="<?= e($x['title']) ?>" required>
        </label>

        <label>Category
            <select name="category">
                <?php foreach (category_names() as $k): ?>
                    <option<?= $x['category'] == $k ? ' selected' : '' ?>><?= e($k) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Description
            <textarea name="description" rows="4" required><?= e($x['description']) ?></textarea>
        </label>

        <div class="cols">
            <label>Date
                <input type="date" name="date" value="<?= e($x['date']) ?>" min="<?= e($minDate) ?>" required>
            </label>
            <label>Starts
                <input type="time" name="start" value="<?= e($x['start']) ?>" required>
            </label>
            <label>Ends
                <input type="time" name="end" value="<?= e($x['end']) ?>" required>
            </label>
        </div>

        <label>Location
            <input name="location" value="<?= e($x['location']) ?>" required>
        </label>

        <div class="cols">
            <label>Max guests
                <input type="number" min="1" name="capacity" value="<?= e($x['capacity']) ?>" required>
            </label>
            <label>Host
                <input name="host" value="<?= e($x['host']) ?>">
            </label>
            <label>Status
                <select name="status">
                    <option value="draft"<?= $x['status'] == 'draft' ? ' selected' : '' ?>>Draft (hidden)</option>
                    <option value="published"<?= $x['status'] == 'published' ? ' selected' : '' ?>>Published (visible)</option>
                </select>
            </label>
        </div>

        <div class="row">
            <a href="admin.php?p=events">Cancel</a>
            <button class="btn">Save event</button>
        </div>
    </form>
    <?php
    foot();
    exit;
}


/* ==================================================================
 * PAGE: GUESTS
 * ================================================================== */

if ($p == 'guests') {
    $g = guests($eid, $t);
    head('Guests', 1, 'guests');
    echo flash();
    ?>
    <div class="row">
        <h1>Guests</h1>
        <a class="btn ghost" href="admin.php?p=csv&event=<?= $eid ?>&q=<?= urlencode($t) ?>">Download CSV</a>
    </div>

    <!-- Search and event filter -->
    <form class="search">
        <input type="hidden" name="p" value="guests">
        <input name="q" value="<?= e($t) ?>" placeholder="Search name, email or code" aria-label="Search guests">

        <select name="event" aria-label="Event" onchange="this.form.submit()">
            <option value="0">All events</option>
            <?php foreach (events_all() as $x): ?>
                <option value="<?= $x['id'] ?>"<?= $eid == $x['id'] ? ' selected' : '' ?>><?= e($x['title']) ?></option>
            <?php endforeach; ?>
        </select>

        <button class="btn">Search</button>
    </form>

    <?php if (!$g): ?>
        <?php empty_state('No guests found', 'Registrations appear here as soon as someone signs up.'); ?>
    <?php else: ?>
        <div class="tw">
            <table>
                <tr>
                    <th>Guest</th>
                    <th>Email</th>
                    <th>Event</th>
                    <th>Code</th>
                    <th></th>
                </tr>

                <?php foreach ($g as $r): ?>
                    <tr>
                        <td><?= e($r['name']) ?></td>
                        <td><?= e($r['email']) ?></td>
                        <td><?= e($r['title']) ?></td>
                        <td><code><?= e($r['code']) ?></code></td>
                        <td>
                            <form method="post" onsubmit="return confirm('Remove this guest?')">
                                <input type="hidden" name="t" value="<?= csrf() ?>">
                                <input type="hidden" name="do" value="remove">
                                <input type="hidden" name="rid" value="<?= $r['id'] ?>">
                                <button class="link">Remove</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <p class="muted"><?= count($g) ?> guests</p>
    <?php endif; ?>
    <?php
    foot();
}