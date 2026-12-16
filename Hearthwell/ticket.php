<?php
require 'inc.php';

$err     = [];
$booking = null;
$v       = [
    'code'  => strtoupper(trim($_GET['code'] ?? '')),   // may be pre-filled from a link
    'email' => '',
];


/* ---------- Form handling ---------- */

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    chk();

    $v['code']  = strtoupper(trim($_POST['code'] ?? ''));
    $v['email'] = strtolower(trim($_POST['email'] ?? ''));

    // Both the code and the email must match one booking.
    $booking = booking_find($v['code'], $v['email']);

    if (!$booking) {
        $err['form'] = 'We could not find a booking with that code and email. Check both and try again.';
    } elseif (($_POST['do'] ?? '') == 'cancel') {
        reg_cancel($booking['code'], $booking['event_id']);
        unset($_SESSION['mine'][$booking['event_id']]);
        header('Location: ticket.php?cancelled=' . (int)$booking['event_id']);
        exit;
    }
}

$cancelledId = (int)($_GET['cancelled'] ?? 0);
$ev          = $booking ? event_get($booking['event_id']) : null;

head('My booking');
?>
<section class="panel narrow">

    <?php if ($cancelledId): ?>

        <!-- After cancelling -->
        <h1>Booking cancelled</h1>
        <p>Your seat has been released. You can book it again whenever you like.</p>

        <p>
            <a class="btn" href="event.php?id=<?= $cancelledId ?>">Register again</a>
            <a class="btn ghost" href="index.php">Browse gatherings</a>
        </p>

    <?php elseif ($booking): ?>

        <!-- Found the booking: show the ticket and the cancel button -->
        <h1>Your booking</h1>

        <div class="ticket">
            <small>Ticket code</small>
            <strong><?= e($booking['code']) ?></strong>
            <span><?= e($booking['name']) ?> · <?= e($booking['email']) ?></span>
        </div>

        <?php if ($ev): ?>
            <ul class="facts">
                <li><b>Event</b> <?= e($ev['title']) ?></li>
                <li><b>When</b> <?= e(when($ev)) ?></li>
                <li><b>Where</b> <?= e($ev['location']) ?></li>
            </ul>
        <?php endif; ?>

        <form method="post" onsubmit="return confirm('Cancel this booking? Your seat will be released.')">
            <input type="hidden" name="t" value="<?= csrf() ?>">
            <input type="hidden" name="do" value="cancel">
            <input type="hidden" name="code" value="<?= e($booking['code']) ?>">
            <input type="hidden" name="email" value="<?= e($booking['email']) ?>">
            <button class="btn ghost wide">Cancel my booking</button>
        </form>

        <p class="muted"><a href="ticket.php">Look up a different booking</a></p>

    <?php else: ?>

        <!-- Look up a booking -->
        <h1>My booking</h1>
        <p class="muted">Enter your ticket code and the email you registered with to view or cancel your booking.</p>

        <?php if (!empty($err['form'])): ?>
            <p class="note err" role="alert"><?= e($err['form']) ?></p>
        <?php endif; ?>

        <form method="post" novalidate>
            <input type="hidden" name="t" value="<?= csrf() ?>">

            <?= field('Ticket code', 'code', $v['code'], $err, 'text', '', 'It looks like ' . CODE_PREFIX . 'A1B2C3 and is shown on your ticket.', 'off') ?>
            <?= field('Email', 'email', $v['email'], $err, 'email', '', 'The email you used to register.', 'email') ?>

            <button class="btn wide">Find my booking</button>
        </form>

    <?php endif; ?>

</section>
<?php
foot();