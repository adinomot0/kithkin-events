<?php
require 'inc.php';

$text     = trim($_GET['q'] ?? '');
$category = $_GET['c'] ?? '';
$events   = events_public($text, $category);

head('Events');
?>
<section class="welcome" id="home">
    <div class="welcome-text">
        <h1>Gatherings worth showing up for.</h1>
        <p style="max-width: 55ch; color: #f7f7f7;">Discover and register for events that bring people together. From workshops to meetups, find your next experience here.</p>
        <br>
        <div class="welcome-row">
            <a class="btn" href="#events">Explore Now ↗</a>

        </div>
    </div>
</section>

<section class="hero" id="events">
    <h2>Upcoming events</h2>

    <form class="search" role="search" action="index.php#events">
        <input name="q" value="<?= e($text) ?>" placeholder="Search by title, place or host" aria-label="Search events">

        <select name="c" aria-label="Category" onchange="this.form.submit()">
            <option value="">All categories</option>
            <?php foreach (category_names() as $name): ?>
                <option<?= $category == $name ? ' selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>

        <button class="btn">Search</button>
    </form>
</section>

<?php if (!$events): ?>
    <?php empty_state('No gatherings match', 'Try a different word or <a href="index.php">clear the filters</a>.'); ?>
<?php endif; ?>

<div class="grid">
    <?php foreach ($events as $x): ?>
        <?php
        $free    = left($x);
        $percent = min(100, round($x['taken'] / max(1, $x['capacity']) * 100));
        $level   = $free < 1 ? 'full' : ($free <= 5 ? 'low' : '');
        ?>
        <article class="card">
            <div class="head">
                <time class="dt" datetime="<?= e($x['date']) ?>">
                    <b><?= date('j', strtotime($x['date'])) ?></b><?= date('M', strtotime($x['date'])) ?>
                </time>
                <span class="tag"><?= e($x['category']) ?></span>
            </div>

            <h2><a href="event.php?id=<?= $x['id'] ?>"><?= e($x['title']) ?></a></h2>
            <p class="muted"><?= e(when($x)) ?><br><?= e($x['location']) ?></p>
            <p><?= e($x['description']) ?></p>

            <div class="bar" aria-hidden="true"><i style="width:<?= $percent ?>%"></i></div>

            <div class="row">
                <span class="seats <?= $level ?>"><?= $free < 1 ? 'Fully booked' : $free . ' seats left' ?></span>
                <a class="btn sm" href="event.php?id=<?= $x['id'] ?>"><?= $free < 1 ? 'View' : 'Register' ?></a>
            </div>
        </article>
    <?php endforeach; ?>
</div>
<?php
foot();
