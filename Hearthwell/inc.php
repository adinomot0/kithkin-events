<?php
session_start();
require __DIR__ . '/data.php';

const APP_NAME    = 'Hearthwell';   // change the whole site's name here
const CODE_PREFIX = 'HW-';          // ticket codes look like HW-A1B2C3


/* ---------- Small helpers ---------- */

// Escapes text for safe output in HTML.
function e($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

// CSRF token for forms, and the check for it.
function csrf()
{
    return $_SESSION['t'] ??= bin2hex(random_bytes(16));
}

function chk()
{
    if (!hash_equals(csrf(), $_POST['t'] ?? '')) {
        die('Your session expired. Go back, refresh and try again.');
    }
}

// flash('message') stores a message; flash() returns it once as HTML.
function flash($message = null)
{
    if ($message) {
        $_SESSION['f'] = $message;
        return;
    }

    $f = $_SESSION['f'] ?? '';
    unset($_SESSION['f']);

    return $f ? '<p class="toast" role="status">' . e($f) . '</p>' : '';
}

// Seats still free for an event row.
function left($x)
{
    return max(0, $x['capacity'] - $x['taken']);
}

// "Fri, Dec 18, 2026 · 10:00 AM–1:00 PM"
function when($x)
{
    return date('D, M j, Y', strtotime($x['date']))
        . ' · ' . date('g:i A', strtotime($x['start']))
        . '–' . date('g:i A', strtotime($x['end']));
}

// One labelled form input with an optional hint and error message.
function field($label, $name, $value, $errors, $type = 'text', $optional = '', $hint = '', $autocomplete = '')
{
    $error = $errors[$name] ?? '';

    $html  = '<label>' . e($label);
    $html .= $optional ? ' <i>' . $optional . '</i>' : '';
    $html .= '<input type="' . $type . '" name="' . $name . '" value="' . e($value) . '"';
    $html .= ' autocomplete="' . $autocomplete . '"';
    $html .= $error ? ' aria-invalid="true"' : '';
    $html .= $optional ? '' : ' required';
    $html .= '>';

    if ($error) {
        $html .= '<small class="bad">' . e($error) . '</small>';
    } elseif ($hint) {
        $html .= '<small>' . e($hint) . '</small>';
    }

    return $html . '</label>';
}

function empty_state($heading, $text)
{
    echo '<div class="empty"><h2>' . e($heading) . '</h2><p>' . $text . '</p></div>';
}


/* ---------- Page layout ---------- */

// Top of every page. $admin = organizer layout; $current = highlighted menu item.
function head($title, $admin = false, $current = '')
{
    $css = 'assets/style.css?v=' . filemtime(__DIR__ . '/assets/style.css');
    ?>
<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> | <?= e(APP_NAME) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;1,500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e($css) ?>">
<body class="<?= $admin ? 'adm' : 'pub' ?>">
<a class="skip" href="#main">Skip to content</a>

<?php if ($admin): ?>
    <?php $GLOBALS['adm'] = true; ?>
    <div class="shell">
        <aside>
            <a class="brand" href="admin.php">Organizer Studio</a>

            <nav>
                <?php foreach (['dash' => 'Overview', 'events' => 'Events', 'guests' => 'Guests'] as $key => $label): ?>
                    <a href="admin.php?p=<?= $key ?>"<?= $current == $key ? ' class="on" aria-current="page"' : '' ?>><?= $label ?></a>
                <?php endforeach; ?>
            </nav>

            <a href="index.php">← Public site</a>
            <a href="admin.php?p=logout">Log out</a>
            <div class="who">Signed in as <?= e($_SESSION['u'] ?? '') ?></div>
        </aside>
<?php else: ?>
    <header class="top">
    <a class="brand" href="index.php"><?= e(APP_NAME) ?></a>
    <nav class="nav-center">
        <a href="index.php#home">Home</a>
        <a href="index.php#events">Events</a>
        <a href="ticket.php">My booking</a>
        <a href="#contact">Contacts</a>
    </nav>
    <a class="btn sm" href="admin.php">Organizer</a>
</header>
<?php endif; ?>

<main id="main" class="wrap">
<?php
}

// Bottom of every page.
function foot()
{
    echo '</main>';

    if (!empty($GLOBALS['adm'])) {
        echo '</div>';
    }

    echo '<footer id="contact">
    <div class="foot">
        <div>
            <a class="brand" href="index.php">' . e(APP_NAME) . '</a>
            <p>Gatherings worth showing up for.</p>
        </div>
        <div>
            <h3>Explore</h3>
            <a href="index.php#events">Events</a>
            <a href="ticket.php">My booking</a>
            <a href="admin.php">Organizer</a>
        </div>
        <div>
            <h3>Contact</h3>
            <p>Hearthwell27@gmail.com<br>Caloocan, Metro Manila</p>
        </div>
    </div>
    <p class="copy">© ' . date('Y') . ' ' . e(APP_NAME) . '</p>
</footer>';
}