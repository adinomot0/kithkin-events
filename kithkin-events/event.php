<?php
require 'inc.php';

/* ------------------------------------------------------------------
 * Load the event (only published events are public)
 * ------------------------------------------------------------------ */

$ev = event_public((int)($_GET['id'] ?? 0));

if (!$ev) {
    http_response_code(404);
    head('Not found');
    empty_state('Event not found', '<a href="index.php">See all gatherings</a>');
    foot();
    exit;
}

$err  = [];
$v    = ['name' => '', 'email' => '', 'phone' => ''];
$code = $_GET['done'] ?? '';


/* ------------------------------------------------------------------
 * Handle form submissions
 * ------------------------------------------------------------------ */

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    chk();

    // Guest cancels their registration.
    if (($_POST['do'] ?? '') == 'cancel') {
        reg_cancel($_POST['code'], $ev['id']);
        flash('Registration cancelled. Your seat is free for someone else.');
        header('Location: event.php?id=' . $ev['id']);
        exit;
    }

    // Registration form: read and validate the fields.
    foreach ($v as $k => $_) {
        $v[$k] = trim($_POST[$k] ?? '');
    }

    if (strlen($v['name']) < 2) {
        $err['name'] = 'Enter your full name.';
    }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $err['email'] = 'Enter a valid email, like maya@example.com.';
    }

    if (!$err) {
        $o = reg_find($ev['id'], $v['email']);

        // Already registered with this email: show the existing pass.
        if ($o && !$o['cancelled']) {
            header('Location: event.php?id=' . $ev['id'] . '&done=' . $o['code'] . '&again=1');
            exit;
        }

        if (seats_taken($ev['id']) >= $ev['capacity']) {
            $err['form'] = 'Sorry, this gathering just filled up.';
        } else {
            $code = 'KK-' . strtoupper(bin2hex(random_bytes(3)));

            // Re-use the old row if this email cancelled before.
            if ($o) {
                reg_revive($ev['id'], $v['name'], $v['email'], $v['phone'], $code);
            } else {
                reg_create($ev['id'], $v['name'], $v['email'], $v['phone'], $code);
            }

            // Confirmation email (needs mail() to be configured on the server).
            @mail(
                $v['email'],
                'Your pass: ' . $ev['title'],
                "Hi {$v['name']},\n\nYou're in! Ticket code: $code\n{$ev['title']}\n"
                    . when($ev) . "\n{$ev['location']}\n"
            );

            header('Location: event.php?id=' . $ev['id'] . '&done=' . $code);
            exit;
        }
    }
}


/* ------------------------------------------------------------------
 * Prepare what the page needs
 * ------------------------------------------------------------------ */

// The guest's active registration, if a ticket code is in the URL.
$r = $code ? reg_by_code($code, $ev['id']) : null;

// Seats still free.
$l = max(0, $ev['capacity'] - seats_taken($ev['id']));

head($ev['title']);
echo flash();
?>

<a href="index.php">← All gatherings</a>

<div class="two">

    <!-- Left: event details -->
    <section class="panel">
        <span class="tag"><?= e($ev['category']) ?></span>
        <h1><?= e($ev['title']) ?></h1>
        <p><?= nl2br(e($ev['description'])) ?></p>

        <ul class="facts">
            <li><b>When</b> <?= e(when($ev)) ?></li>
            <li><b>Where</b> <?= e($ev['location']) ?></li>
            <li><b>Host</b> <?= e($ev['host']) ?></li>
            <li><b>Cost</b> Free</li>
        </ul>
    </section>

    <!-- Right: ticket, "fully booked", or the registration form -->
    <section class="panel">

        <?php if ($r): ?>
            <!-- Registered: show the pass -->
            <h2>You're registered</h2>

            <?php if (isset($_GET['again'])): ?>
                <p class="note">You already registered with this email. Here is your pass.</p>
            <?php endif; ?>

            <div class="ticket">
                <small>Ticket code</small>
                <strong><?= e($r['code']) ?></strong>
                <span><?= e($r['name']) ?> · <?= e($r['email']) ?></span>
            </div>

            <div class="row act">
                <button class="btn ghost sm" type="button"
                        onclick="navigator.clipboard.writeText('<?= e($r['code']) ?>');this.textContent='Copied'">
                    Copy code
                </button>
                <button class="btn ghost sm" type="button" onclick="print()">Print pass</button>
            </div>

            <p class="muted">Keep this code. Bring it to the event.</p>

            <form method="post" onsubmit="return confirm('Cancel this registration?')">
                <input type="hidden" name="t" value="<?= csrf() ?>">
                <input type="hidden" name="do" value="cancel">
                <input type="hidden" name="code" value="<?= e($r['code']) ?>">
                <button class="link">Cancel my registration</button>
            </form>

        <?php elseif ($l < 1): ?>
            <!-- No seats left -->
            <h2>Fully booked</h2>
            <p>All seats are taken. <a href="index.php">Browse other gatherings</a>.</p>

        <?php else: ?>
            <!-- Registration form -->
            <h2>Reserve your seat</h2>
            <p class="muted"><?= $l ?> of <?= $ev['capacity'] ?> seats left.</p>

            <?php if (!empty($err['form'])): ?>
                <p class="note err" role="alert"><?= e($err['form']) ?></p>
            <?php endif; ?>

            <form method="post" novalidate>
                <input type="hidden" name="t" value="<?= csrf() ?>">

                <?= field('Full name', 'name', $v['name'], $err, 'text', '', '', 'name') ?>
                <?= field('Email', 'email', $v['email'], $err, 'email', '', 'Your ticket code is shown right after you register.', 'email') ?>
                <?= field('Phone', 'phone', $v['phone'], $err, 'tel', 'optional', '', 'tel') ?>

                <button class="btn wide">Confirm registration</button>
            </form>
        <?php endif; ?>

    </section>
</div>

<?php foot(); ?>
