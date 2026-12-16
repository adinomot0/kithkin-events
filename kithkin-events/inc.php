<?php
/*
 * Shared setup and helper functions, loaded by every page.
 */

session_start();
require __DIR__ . '/data.php';
date_default_timezone_set('Asia/Manila');

// Event categories, read from the categories table
// (used by the filters and the organizer form).
define('CATS', category_names());


/* ------------------------------------------------------------------
 * Security and messages
 * ------------------------------------------------------------------ */

// Escape text so it is safe to print inside HTML.
function e($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

// CSRF token for the current session.
function csrf()
{
    return $_SESSION['t'] ??= bin2hex(random_bytes(16));
}

// Stop the request if the submitted CSRF token is wrong.
function chk()
{
    if (!hash_equals(csrf(), $_POST['t'] ?? '')) {
        die('Your session expired. Go back, refresh and try again.');
    }
}

// Flash message: flash('text') stores one, flash() returns it as HTML and clears it.
function flash($m = null)
{
    if ($m) {
        $_SESSION['f'] = $m;
        return;
    }

    $f = $_SESSION['f'] ?? '';
    unset($_SESSION['f']);

    return $f ? '<p class="toast" role="status">' . e($f) . '</p>' : '';
}


/* ------------------------------------------------------------------
 * Event helpers
 * ------------------------------------------------------------------ */

// Seats still available for an event row.
function left($x)
{
    return max(0, $x['capacity'] - $x['taken']);
}

// Human-readable date and time range, e.g. "Sat, Dec 20, 2026 · 10:00 AM–1:00 PM".
function when($x)
{
    return date('D, M j, Y', strtotime($x['date']))
        . ' · ' . date('g:i A', strtotime($x['start']))
        . '–' . date('g:i A', strtotime($x['end']));
}


/* ------------------------------------------------------------------
 * Form field
 * ------------------------------------------------------------------ */

// Builds one labelled input with an optional error message or hint.
function field($label, $name, $val, $err, $type = 'text', $opt = '', $hint = '', $ac = '')
{
    $m = $err[$name] ?? '';

    $html  = '<label>' . e($label) . ($opt ? ' <i>' . $opt . '</i>' : '');
    $html .= '<input type="' . $type . '" name="' . $name . '" value="' . e($val) . '"';
    $html .= ' autocomplete="' . $ac . '"';
    $html .= $m ? ' aria-invalid="true"' : '';
    $html .= $opt ? '' : ' required';
    $html .= '>';

    if ($m) {
        $html .= '<small class="bad">' . e($m) . '</small>';
    } elseif ($hint) {
        $html .= '<small>' . e($hint) . '</small>';
    }

    return $html . '</label>';
}


/* ------------------------------------------------------------------
 * Page layout
 * ------------------------------------------------------------------ */

// Opens the page. $admin = true uses the organizer layout; $cur marks the active menu item.
function head($t, $admin = false, $cur = '')
{
    $fonts = 'https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500'
           . '&family=DM+Sans:wght@400;500;700&display=swap';
    $css   = 'assets/style.css?v=' . filemtime(__DIR__ . '/assets/style.css');

    echo '<!doctype html><html lang="en">';
    echo '<meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . e($t) . ' | Kith &amp; Kin</title>';
    echo '<link href="' . $fonts . '" rel="stylesheet">';
    echo '<link rel="stylesheet" href="' . $css . '">';
    echo '<body class="' . ($admin ? 'adm' : 'pub') . '">';
    echo '<a class="skip" href="#main">Skip to content</a>';

    // Public layout: top bar only.
    if (!$admin) {
        echo '<header class="top">';
        echo '<a class="brand" href="index.php">Kith &amp; Kin</a>';
        echo '<nav><a href="index.php">Events</a><a class="btn sm" href="admin.php">Organizer</a></nav>';
        echo '</header>';
        echo '<main id="main" class="wrap">';
        return;
    }

    // Organizer layout: sidebar + content.
    $GLOBALS['adm'] = 1;

    echo '<div class="shell"><aside>';
    echo '<a class="brand" href="admin.php">Organizer Studio</a>';
    echo '<nav>';

    $menu = ['dash' => 'Overview', 'events' => 'Events', 'guests' => 'Guests'];
    foreach ($menu as $key => $label) {
        $active = ($cur == $key) ? ' class="on" aria-current="page"' : '';
        echo '<a href="admin.php?p=' . $key . '"' . $active . '>' . $label . '</a>';
    }

    echo '</nav>';
    echo '<a href="index.php">← Public site</a>';
    echo '<a href="admin.php?p=logout">Log out</a>';
    echo '<div class="who">Signed in as ' . e($_SESSION['u'] ?? '') . '</div>';
    echo '</aside>';
    echo '<main id="main" class="wrap">';
}

// Closes the page.
function foot()
{
    echo '</main>';
    echo isset($GLOBALS['adm']) ? '</div>' : '';
    echo '<footer>© Kith &amp; Kin Gatherings</footer>';
}

// Centered "nothing here" message.
function empty_state($h, $p)
{
    echo '<div class="empty"><h2>' . e($h) . '</h2><p>' . $p . '</p></div>';
}
