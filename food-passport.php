<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
$user    = requireLogin();
$user_id = (int)$user['id'];

$stmt = $conn->prepare("
    SELECT fs.id, fs.name, fs.area, t.name AS trail_name, t.id AS trail_id, t.area AS trail_area,
           c.created_at AS visited_at,
           (SELECT dish_name FROM dishes d WHERE d.spot_id = fs.id ORDER BY d.id LIMIT 1) AS dish
    FROM food_spots fs
    JOIN trails t ON fs.trail_id = t.id
    LEFT JOIN checkins c ON c.spot_id = fs.id AND c.user_id = ?
    ORDER BY t.id, fs.id
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$allSpots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$byTrail = [];
foreach ($allSpots as $s) {
    $byTrail[$s['trail_id']]['name']   = $s['trail_name'];
    $byTrail[$s['trail_id']]['area']   = $s['trail_area'];
    $byTrail[$s['trail_id']]['spots'][] = $s;
}

$totalSpots   = count($allSpots);
$visitedSpots = count(array_filter($allSpots, fn($s) => $s['visited_at']));
$totalTrails  = count($byTrail);
$completedTrails = 0;
foreach ($byTrail as $t) {
    $done = count(array_filter($t['spots'], fn($s) => $s['visited_at']));
    if ($done === count($t['spots'])) $completedTrails++;
}
$pct = $totalSpots ? round($visitedSpots / $totalSpots * 100) : 0;

$ranks = [
    [100, 'Mumbai Food Legend'],
    [75,  'Trail Connoisseur'],
    [50,  'Seasoned Explorer'],
    [25,  'Hungry Adventurer'],
    [0,   'Fresh off the Plate'],
];
foreach ($ranks as [$min, $name]) { if ($pct >= $min) { $rank = $name; break; } }

$badges = [
    ['First Bite',         'Check in at your first spot',       $visitedSpots >= 1],
    ['Hungry Adventurer',  'Visit a quarter of all spots',      $pct >= 25],
    ['Seasoned Explorer',  'Visit half of all spots',           $pct >= 50],
    ['Trail Connoisseur',  'Visit three quarters of all spots', $pct >= 75],
    ['Mumbai Food Legend', 'Visit every spot',                  $pct === 100 && $totalSpots > 0],
    ['Trail Blazer',       'Finish a whole trail',              $completedTrails >= 1],
    ['Trail Master',       'Finish three trails',               $completedTrails >= 3],
];
$earned = count(array_filter($badges, fn($b) => $b[2]));
$stampTints = ['tomato', '', 'cobalt', 'pink'];

$pageTitle = 'Food Passport';
$activeNav = 'passport';
include 'partials/top.php';
?>
<style>
.cover { display: grid; grid-template-columns: 1fr auto; gap: 32px; align-items: center; border-radius: var(--r-lg); padding: 36px; margin-top: 32px; }
.cover h1 { margin: 6px 0 4px; font-size: clamp(2.2rem, 4.6vw, 3.4rem); }
.cover .owner { font-size: 1.05rem; opacity: .9; }
.cover .rank { display: inline-flex; align-items: center; gap: 8px; margin-top: 18px; background: rgba(255,255,255,.16); padding: 8px 14px; border-radius: 999px; font-weight: 700; }
.cover .progress { background: rgba(255,255,255,.28); margin-top: 18px; max-width: 460px; }
.cover .progress > span { background: var(--marigold); }
.cover .small { opacity: .9; margin-top: 8px; }
.big-count { font-family: var(--brand); font-size: clamp(4rem, 9vw, 6.5rem); line-height: .9; color: var(--marigold); text-align: right; }
.big-count small { display: block; font-family: var(--body); font-size: .95rem; font-weight: 700; color: #fff; opacity: .9; margin-top: 10px; }

.stats .stat { background: var(--surface); border: 1.5px solid var(--line); }

.seals { display: grid; gap: 14px; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); }
.seal { display: flex; gap: 12px; align-items: center; padding: 14px; border-radius: var(--r); background: var(--surface); border: 1.5px solid var(--line); }
.seal .ring { width: 46px; height: 46px; flex: none; border-radius: 50%; display: grid; place-items: center; background: var(--marigold); color: var(--ink); box-shadow: inset 0 0 0 3px rgba(255,255,255,.7), 0 0 0 2px var(--marigold); }
.seal.locked { opacity: .55; }
.seal.locked .ring { background: var(--tint-ink); color: var(--muted); box-shadow: inset 0 0 0 3px #fff, 0 0 0 2px var(--line-strong); }
.seal strong { display: block; font-size: .95rem; line-height: 1.25; }
.seal span.small { color: var(--muted); line-height: 1.35; display: block; margin-top: 2px; }

.trail-block + .trail-block { margin-top: 40px; }
.trail-block .section-head { align-items: center; }
.mini-progress { display: flex; align-items: center; gap: 10px; font-weight: 700; font-size: .9rem; }
.mini-progress .progress { width: 120px; height: 8px; }
.stamps { display: grid; gap: 18px; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); }
a.stamp { display: block; text-decoration: none; color: var(--ink); transition: transform .18s ease; }
a.stamp:hover { transform: translateY(-3px) rotate(-.6deg); }
.stamp-inner { min-height: 180px; position: relative; }
.stamp .dish { flex: 1; }
.stamp .dish { font-family: var(--brand); font-size: 1.35rem; line-height: 1.1; }
.stamp .where { font-size: .82rem; font-weight: 700; }
.stamp .where span { display: block; font-weight: 500; color: var(--muted); }
.stamp .post { position: absolute; right: 8px; bottom: 8px; width: 70px; height: 70px; background: rgba(255,255,255,.35); border-radius: 50%; border: 2.5px solid var(--rani-dk);
  color: var(--rani-dk); display: grid; place-items: center; text-align: center; font-size: .62rem; font-weight: 800; letter-spacing: .06em; line-height: 1.2;
  transform: rotate(-14deg); opacity: .85; text-transform: uppercase; }
.stamp .post::before { content: ""; position: absolute; inset: 4px; border-radius: 50%; border: 1px solid currentColor; }
.stamp.locked .dish { color: var(--muted); }
.stamp .top { display: flex; justify-content: space-between; align-items: center; font-size: .72rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
.stamp .top .lock { display: inline-flex; gap: 4px; align-items: center; }
.stamp .post { mix-blend-mode: multiply; background: none; opacity: .7; }
.stamp .top .icon { width: 14px; height: 14px; }
@media (max-width: 900px) { .cover { grid-template-columns: 1fr; padding: 26px; } .big-count { text-align: left; } }
</style>

<main class="page">
  <div class="wrap">
    <section class="cover block-rani">
      <div>
        <p class="label">Khau Galli · Mumbai</p>
        <h1>Food Passport</h1>
        <p class="owner">Issued to <strong><?= e($user['name']) ?></strong></p>
        <span class="rank"><?= icon('star') ?> <?= e($rank) ?></span>
        <div class="progress" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?= max($pct, 2) ?>%"></span></div>
        <p class="small"><?= $visitedSpots ?> of <?= $totalSpots ?> stamps collected · <?= $pct ?>%</p>
      </div>
      <div class="big-count"><?= $visitedSpots ?><small>stamps</small></div>
    </section>

    <section class="section" style="padding-top:28px">
      <div class="stats">
        <div class="stat"><div class="num"><?= $visitedSpots ?></div><p class="label">Spots visited</p></div>
        <div class="stat"><div class="num"><?= $totalSpots - $visitedSpots ?></div><p class="label">Still to try</p></div>
        <div class="stat"><div class="num"><?= $completedTrails ?>/<?= $totalTrails ?></div><p class="label">Trails finished</p></div>
        <div class="stat"><div class="num"><?= $earned ?>/<?= count($badges) ?></div><p class="label">Badges earned</p></div>
      </div>
    </section>

    <section class="section">
      <div class="section-head"><h2>Badges</h2></div>
      <div class="seals">
        <?php foreach ($badges as [$name, $desc, $got]): ?>
          <div class="seal <?= $got ? '' : 'locked' ?>">
            <span class="ring"><?= icon($got ? 'star' : 'shield') ?></span>
            <div><strong><?= e($name) ?></strong><span class="small"><?= e($desc) ?></span></div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="section">
      <div class="section-head" style="margin-bottom:6px"><h2>Stamps</h2></div>
      <p class="muted" style="margin-bottom:24px">Check in at a spot to stamp it. Tap any stamp to open the spot.</p>

      <?php foreach ($byTrail as $tid => $t):
        $done = count(array_filter($t['spots'], fn($s) => $s['visited_at']));
        $tot  = count($t['spots']);
        $tp   = round($done / $tot * 100); ?>
      <div class="trail-block">
        <div class="section-head">
          <div>
            <h3><a href="trail-details.php?id=<?= (int)$tid ?>" style="text-decoration:none"><?= e($t['name']) ?></a></h3>
            <p class="small muted"><?= e($t['area']) ?></p>
          </div>
          <div class="mini-progress">
            <?php if ($done === $tot): ?><span class="tag tag-open"><?= icon('check') ?> Complete</span><?php endif; ?>
            <div class="progress"><span style="width:<?= max($tp, 3) ?>%"></span></div>
            <?= $done ?>/<?= $tot ?>
          </div>
        </div>
        <div class="stamps">
          <?php foreach ($t['spots'] as $i => $s): $got = (bool)$s['visited_at']; ?>
          <a href="spot-details.php?id=<?= (int)$s['id'] ?>" class="stamp <?= $got ? $stampTints[$tid % 4] : 'locked' ?>" aria-label="<?= e($s['name']) ?>, <?= $got ? 'visited' : 'not visited yet' ?>">
            <div class="stamp-inner">
              <span class="top"><span>Stop <?= $i + 1 ?></span><?php if (!$got): ?><span class="lock"><?= icon('shield') ?> Not yet</span><?php endif; ?></span>
              <?php if ($got): ?>
                <span class="post">Visited<br><?= date('j M', strtotime($s['visited_at'])) ?><br><?= date('Y', strtotime($s['visited_at'])) ?></span>
              <?php endif; ?>
              <span class="dish"><?= e($s['dish'] ?: $s['name']) ?></span>
              <span class="where"><?= e($s['name']) ?><span><?= e($s['area']) ?></span></span>
            </div>
          </a>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </section>
  </div>
</main>

<?php include 'partials/bottom.php'; ?>
