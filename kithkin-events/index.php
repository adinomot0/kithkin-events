<?php
require 'inc.php';

/* ------------------------------------------------------------------
 * Read and validate the filters from the URL
 * ------------------------------------------------------------------ */

$today = date('Y-m-d');

// Search text.
$t = trim($_GET['q'] ?? '');

// Category (must be one of the known categories).
$c = $_GET['c'] ?? '';
$c = in_array($c, CATS, true) ? $c : '';

// Quick date range: today / week / month.
$w = $_GET['w'] ?? '';
$w = in_array($w, ['today', 'week', 'month'], true) ? $w : '';

// Exact date (must be a real date, today or later).
$d  = $_GET['d'] ?? '';
$dt = DateTime::createFromFormat('!Y-m-d', $d);
$d  = ($dt && $dt->format('Y-m-d') === $d && $d >= $today) ? $d : '';

// An exact date replaces the quick range.
if ($d) {
    $w = '';
}

// Turn the date filter into a from/to range.
$from = $to = '';
if ($d) {
    $from = $to = $d;
} elseif ($w === 'today') {
    $from = $to = $today;
} elseif ($w === 'week') {
    $from = $today;
    $to   = date('Y-m-d', strtotime('sunday this week'));
} elseif ($w === 'month') {
    $from = $today;
    $to   = date('Y-m-t');
}

/* ------------------------------------------------------------------
 * Load data
 * ------------------------------------------------------------------ */

$ev  = events_public($t, $c, $from, $to);
$cnt = category_counts($from, $to);

// Builds a link that keeps the current filters but changes the ones in $o.
$u = function ($o = []) use ($t, $c, $w, $d) {
    $params = array_filter(
        array_merge(['q' => $t, 'c' => $c, 'w' => $w, 'd' => $d], $o),
        'strlen'
    );
    return 'index.php' . ($params ? '?' . http_build_query($params) : '');
};

$dateLabels = ['today' => 'Today', 'week' => 'This week', 'month' => 'This month'];

head('Events');
?>

<section class="hero">
    <h1>Gatherings worth showing up for</h1>
    <p>Pick an event, enter your name and email, and your pass appears right away. No account needed.</p>

    <!-- Search box (keeps the other filters) -->
    <form class="search" role="search">
        <input name="q" value="<?= e($t) ?>" placeholder="Search by title, place or host" aria-label="Search events">
        <?php foreach (['c' => $c, 'w' => $w, 'd' => $d] as $k => $v): ?>
            <?php if ($v !== ''): ?>
                <input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>">
            <?php endif; ?>
        <?php endforeach; ?>
        <button class="btn">Search</button>
    </form>

    <!-- Category chips -->
    <nav class="chips" aria-label="Filter by category">
        <a class="chip<?= $c === '' ? ' on' : '' ?>"
           href="<?= e($u(['c' => ''])) ?>"
           <?= $c === '' ? 'aria-current="true"' : '' ?>>
            All <span><?= array_sum($cnt) ?></span>
        </a>

        <?php foreach (CATS as $k): ?>
            <a class="chip<?= $c === $k ? ' on' : '' ?>"
               href="<?= e($u(['c' => $k])) ?>"
               <?= $c === $k ? 'aria-current="true"' : '' ?>>
                <?= e($k) ?> <span><?= (int)($cnt[$k] ?? 0) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <!-- Date chips -->
    <nav class="chips dates" aria-label="Filter by date">
        <a class="chip<?= ($w === '' && $d === '') ? ' on' : '' ?>"
           href="<?= e($u(['w' => '', 'd' => ''])) ?>"
           <?= ($w === '' && $d === '') ? 'aria-current="true"' : '' ?>>
            Any date
        </a>

        <?php foreach ($dateLabels as $k => $label): ?>
            <a class="chip<?= $w === $k ? ' on' : '' ?>"
               href="<?= e($u(['w' => $k, 'd' => ''])) ?>"
               <?= $w === $k ? 'aria-current="true"' : '' ?>>
                <?= $label ?>
            </a>
        <?php endforeach; ?>

        <!-- Pick an exact date -->
        <form class="datef" method="get">
            <?php foreach (['q' => $t, 'c' => $c] as $k => $v): ?>
                <?php if ($v !== ''): ?>
                    <input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>">
                <?php endif; ?>
            <?php endforeach; ?>

            <label class="chip<?= $d ? ' on' : '' ?>">
                Pick a date
                <input type="date" name="d" min="<?= $today ?>" value="<?= e($d) ?>"
                       onchange="this.form.submit()" aria-label="Pick a date">
            </label>
        </form>
    </nav>
</section>

<?php if (!$ev): ?>
    <?php empty_state('No gatherings match', 'Try a different word or <a href="index.php">clear the filters</a>.'); ?>
<?php endif; ?>

<!-- Event cards -->
<div class="grid">
    <?php foreach ($ev as $x): ?>
        <?php
        $l   = left($x);
        $pct = min(100, round($x['taken'] / max(1, $x['capacity']) * 100));
        ?>
        <article class="card">
            <div class="head">
                <time class="dt" datetime="<?= e($x['date']) ?>">
                    <b><?= date('j', strtotime($x['date'])) ?></b><?= date('M', strtotime($x['date'])) ?>
                </time>
                <span class="tag"><?= e($x['category']) ?></span>
            </div>

            <h2><a href="event.php?id=<?= $x['id'] ?>"><?= e($x['title']) ?></a></h2>

            <p class="muted">
                <?= e(when($x)) ?><br>
                <?= e($x['location']) ?>
            </p>
            <p><?= e($x['description']) ?></p>

            <div class="bar" aria-hidden="true"><i style="width:<?= $pct ?>%"></i></div>

            <div class="row">
                <span class="seats <?= $l < 1 ? 'full' : ($l <= 5 ? 'low' : '') ?>">
                    <?= $l < 1 ? 'Fully booked' : $l . ' seats left' ?>
                </span>
                <a class="btn sm" href="event.php?id=<?= $x['id'] ?>"><?= $l < 1 ? 'View' : 'Register' ?></a>
            </div>
        </article>
    <?php endforeach; ?>
</div>

<?php foot(); ?>
