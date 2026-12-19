<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$user = $_SESSION['user'];
$userId = (int)$user['id'];
$displayName = !empty($user['username']) ? $user['username'] : $user['name'];

date_default_timezone_set('Asia/Kolkata');
$hour = (int) date('H');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

// Time-of-day pick
if      ($hour >= 6  && $hour < 11) $pick = ['when'=>'Breakfast', 'title'=>'Idli, dosa and filter coffee', 'desc'=>'Matunga\'s South Indian cafés are at their best before noon.', 'slug'=>'matunga-south-indian'];
elseif  ($hour >= 11 && $hour < 15) $pick = ['when'=>'Lunch',     'title'=>'Vada pav and misal',          'desc'=>'Dadar\'s Maharashtrian classics make a perfect midday meal.', 'slug'=>'dadar-vada-pav'];
elseif  ($hour >= 15 && $hour < 19) $pick = ['when'=>'Chai time', 'title'=>'Bun maska, then beach bhel',  'desc'=>'Old Bombay cafés, then bhel on Chowpatty at sunset.',          'slug'=>'south-bombay-classics'];
else                                 $pick = ['when'=>'Late night','title'=>'Kebabs and malpua',           'desc'=>'Mohammed Ali Road comes alive after dark.',                     'slug'=>'mohammed-ali-road'];

$stmt = $conn->prepare("SELECT t.id, t.name, t.duration, t.cost, COUNT(fs.id) AS spots
                        FROM trails t LEFT JOIN food_spots fs ON fs.trail_id = t.id
                        WHERE t.slug = ? GROUP BY t.id");
$stmt->bind_param("s", $pick['slug']);
$stmt->execute();
$pickTrail = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Trails with spot counts and ratings
$trails = $conn->query("
    SELECT t.*, COUNT(DISTINCT fs.id) AS spot_count, ROUND(AVG(r.rating),1) AS avg_rating, COUNT(r.id) AS review_count
    FROM trails t
    LEFT JOIN food_spots fs ON fs.trail_id = t.id
    LEFT JOIN reviews r     ON r.spot_id = fs.id
    GROUP BY t.id
    ORDER BY review_count DESC, t.id ASC
    LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

// The user's passport progress
$stmt = $conn->prepare("SELECT (SELECT COUNT(*) FROM checkins WHERE user_id = ?) AS visited, (SELECT COUNT(*) FROM food_spots) AS total");
$stmt->bind_param("i", $userId);
$stmt->execute();
$passport = $stmt->get_result()->fetch_assoc();
$stmt->close();
$pct = $passport['total'] ? round($passport['visited'] / $passport['total'] * 100) : 0;

$popularDishes = ['Vada pav', 'Misal', 'Dosa', 'Bhel puri', 'Malpua'];
$blocks = ['block-rani', 'block-tangerine', 'block-neel', 'block-marigold'];

$pageTitle = 'Home';
$activeNav = '';
include 'partials/top.php';
?>
<style>
.hero .wrap { display: grid; grid-template-columns: 1.25fr 1fr; gap: 48px; align-items: center; padding-top: 56px; padding-bottom: 8px; }
.hero h1 { margin: 6px 0 14px; }
.hero .searchbox { margin-top: 26px; }
.hero .chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; align-items: center; }

.pick { background: var(--neel); color: #fff; border-radius: var(--r-lg); padding: 28px; }
.pick .muted, .pick .meta { color: rgba(255,255,255,.82); }
.pick .pick-time { background: rgba(255,255,255,.14); padding: 5px 10px; border-radius: 999px; }
.pick-time { display: inline-flex; align-items: center; gap: 6px; font-weight: 700; font-size: .9rem; }
.pick h2 { margin: 12px 0 6px; }
.pick .meta { margin: 14px 0 20px; }

.passport-strip.block-rani { background: var(--rani); color: #fff; }
.passport-strip { display: grid; grid-template-columns: auto 1fr auto; gap: 24px; align-items: center; }
.passport-strip .count { font-family: var(--brand); font-size: 2.6rem; line-height: 1; color: var(--marigold); }
.passport-strip .muted { color: rgba(255,255,255,.88) !important; }
.passport-strip .progress { background: rgba(255,255,255,.28); }
.passport-strip .progress > span { background: var(--marigold); }
.passport-strip .progress { margin-top: 8px; }

.trail-card .card-head { padding: 18px 20px 20px; min-height: 118px; display: flex; flex-direction: column; justify-content: flex-end; gap: 4px; }
.trail-card h3 { font-size: 1.25rem; }
.trail-card .desc { color: var(--muted); font-size: .93rem; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

.tools { display: grid; gap: 14px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
a.tool { display: flex; align-items: center; gap: 14px; padding: 18px; text-decoration: none; }
.tool .ico { width: 44px; height: 44px; border-radius: var(--r); display: grid; place-items: center; flex: none; }
.tool strong { display: block; }
.tool span.small { color: var(--muted); }

@media (max-width: 900px) {
  .hero .wrap { grid-template-columns: 1fr; gap: 28px; padding-top: 32px; }
  .passport-strip { grid-template-columns: 1fr; gap: 12px; }
}
</style>

<main class="page">
  <section class="hero">
    <div class="wrap">
      <div>
        <p class="label"><?= $greeting ?>, <?= htmlspecialchars($displayName) ?></p>
        <h1>What are you craving?</h1>
        <p class="lead">Search a dish, follow a food trail, or let us pick one for the time of day.</p>

        <form class="searchbox" action="dish-search.php" method="get" role="search">
          <?= icon('search') ?>
          <input type="search" name="q" placeholder="Try vada pav, dosa, kebab…" aria-label="Search for a dish" required>
          <button class="btn btn-primary" type="submit">Search</button>
        </form>
        <div class="chips">
          <span class="small muted">Popular:</span>
          <?php foreach ($popularDishes as $d): ?>
            <a class="chip" href="dish-search.php?q=<?= urlencode($d) ?>"><?= htmlspecialchars($d) ?></a>
          <?php endforeach; ?>
        </div>
      </div>

      <?php if ($pickTrail): ?>
      <aside class="pick" aria-label="Suggested trail for right now">
        <span class="pick-time"><?= icon('clock') ?> <?= date('g:i A') ?> · <?= htmlspecialchars($pick['when']) ?> pick</span>
        <h2><?= htmlspecialchars($pick['title']) ?></h2>
        <p class="muted"><?= htmlspecialchars($pick['desc']) ?></p>
        <div class="meta">
          <span><?= icon('food') ?> <?= (int)$pickTrail['spots'] ?> spots</span>
          <?php if ($pickTrail['duration']): ?><span><?= icon('clock') ?> <?= htmlspecialchars($pickTrail['duration']) ?></span><?php endif; ?>
          <?php if ($pickTrail['cost']): ?><span><?= htmlspecialchars($pickTrail['cost']) ?></span><?php endif; ?>
        </div>
        <a class="btn btn-marigold btn-block" href="trail-details.php?id=<?= (int)$pickTrail['id'] ?>"><?= htmlspecialchars($pickTrail['name']) ?> <?= icon('arrow') ?></a>
      </aside>
      <?php endif; ?>
    </div>
  </section>

  <!-- Passport progress -->
  <section class="section">
    <div class="wrap">
      <div class="panel passport-strip block-rani" style="border:0">
        <div class="count"><?= (int)$passport['visited'] ?><span class="muted" style="font-size:1.2rem">/<?= (int)$passport['total'] ?></span></div>
        <div>
          <h3>Your Food Passport</h3>
          <p class="small muted"><?= $passport['visited'] ? "You've stamped {$pct}% of all the spots. Keep going!" : "Check in at a food spot to collect your first stamp." ?></p>
          <div class="progress" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?= max($pct, 2) ?>%"></span></div>
        </div>
        <a class="btn btn-light" href="food-passport.php">Open passport</a>
      </div>
    </div>
  </section>

  <!-- Trails -->
  <section class="section">
    <div class="wrap">
      <div class="section-head">
        <h2>Food trails</h2>
        <a class="btn btn-quiet" href="trails.php">All trails <?= icon('arrow') ?></a>
      </div>
      <div class="grid">
        <?php foreach ($trails as $i => $t): ?>
        <a class="card trail-card" href="trail-details.php?id=<?= (int)$t['id'] ?>">
          <div class="card-head <?= $blocks[$i % count($blocks)] ?>">
            <p class="label"><?= htmlspecialchars($t['area']) ?></p>
            <h3><?= htmlspecialchars($t['name']) ?></h3>
          </div>
          <div class="card-body">
            <p class="desc"><?= htmlspecialchars($t['description']) ?></p>
            <div class="meta">
              <span><?= icon('food') ?> <?= (int)$t['spot_count'] ?> spots</span>
              <?php if ($t['duration']): ?><span><?= icon('clock') ?> <?= htmlspecialchars($t['duration']) ?></span><?php endif; ?>
              <?php if ($t['avg_rating']): ?><span><?= icon('star') ?> <?= htmlspecialchars($t['avg_rating']) ?></span><?php endif; ?>
            </div>
          </div>
          <div class="card-foot">
            <span class="tag"><?= htmlspecialchars($t['cost'] ?: '—') ?></span>
            <span class="small" style="font-weight:700">View trail →</span>
          </div>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- Tools -->
  <section class="section">
    <div class="wrap">
      <div class="section-head"><h2>More ways to find food</h2></div>
      <div class="tools">
        <a class="card tool" href="nearby.php"><span class="ico" style="background:var(--rani);color:#fff"><?= icon('pin') ?></span><span><strong>Nearby spots</strong><span class="small">Food within walking distance</span></span></a>
        <a class="card tool" href="budget-planner.php"><span class="ico" style="background:var(--tangerine);color:var(--ink)"><?= icon('wallet') ?></span><span><strong>Budget planner</strong><span class="small">Trails that fit your wallet</span></span></a>
        <a class="card tool" href="favourites.php"><span class="ico" style="background:var(--marigold);color:var(--ink)"><?= icon('heart') ?></span><span><strong>Favourites</strong><span class="small">Spots and trails you saved</span></span></a>
        <a class="card tool" href="surprise.php"><span class="ico" style="background:var(--neel);color:#fff"><?= icon('shuffle') ?></span><span><strong>Surprise me</strong><span class="small">A random spot to try</span></span></a>
      </div>
    </div>
  </section>
</main>

<?php include 'partials/bottom.php'; ?>
