<?php
require_once __DIR__ . '/partials/session.php';
require 'partials/helpers.php';

// Khau Galli only uses the two cookies listed below. Dismissing the notice
// records that you've seen it, then sends you back to where you were.
if (isset($_GET['action']) || $_SERVER['REQUEST_METHOD'] === 'POST') {
    setcookie('cookie_consent', 'seen', [
        'expires'  => time() + 365 * 24 * 60 * 60,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $back = 'index.php';
    $ref  = parse_url($_SERVER['HTTP_REFERER'] ?? '');
    if (($ref['host'] ?? '') === ($_SERVER['HTTP_HOST'] ?? '') && !empty($ref['path']) && !str_contains($ref['path'], 'cookie-preferences')) {
        $back = $ref['path'] . (isset($ref['query']) ? '?' . $ref['query'] : '');
    }
    header('Location: ' . $back);
    exit();
}

$seen = isset($_COOKIE['cookie_consent']);
$pageTitle = 'Cookies';
include 'partials/top.php';
?>
<main class="page">
  <div class="wrap" style="max-width:760px">
    <header class="page-hero">
      <p class="label">Privacy</p>
      <h1>Cookies</h1>
      <p class="lead">Khau Galli uses as few cookies as possible: only the two it needs to work. No ads, no tracking, no analytics.</p>
    </header>

    <div class="table-wrap" style="margin-top:20px">
      <table>
        <thead><tr><th>Cookie</th><th>What it does</th><th>Lasts</th></tr></thead>
        <tbody>
          <tr><td style="font-weight:700">PHPSESSID</td><td>Keeps you logged in while you move between pages.</td><td>Until you close the browser</td></tr>
          <tr><td style="font-weight:700">cookie_consent</td><td>Remembers that you've seen the cookie notice, so it stops showing.</td><td>1 year</td></tr>
        </tbody>
      </table>
    </div>

    <div class="panel" style="margin-top:24px">
      <h3 style="margin-bottom:6px">Your data</h3>
      <p class="muted">Your account, check-ins, favourites and reviews are stored in Khau Galli's database so the app can show them back to you. They aren't shared with or sold to anyone. Location is only used in your browser on the Nearby page and is never sent to the server.</p>
    </div>

    <form method="post" class="row" style="margin-top:24px">
      <button class="btn btn-primary" type="submit"><?= $seen ? 'Done' : 'Got it' ?></button>
      <span class="small muted"><?= $seen ? 'You\'ve already dismissed the cookie notice.' : 'This hides the cookie notice.' ?></span>
    </form>
  </div>
</main>

<?php include 'partials/bottom.php'; ?>
