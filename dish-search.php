<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
$user   = requireLogin();
$search = trim($_GET['q'] ?? '');
$diet   = $_GET['diet'] ?? '';
if (!in_array($diet, ['', 'veg', 'nonveg', 'jain', 'vegan'], true)) $diet = '';
$results = [];

if ($search !== '') {
    // Dishes on the menu plus seasonal specials, matched by dish or spot name
    $sql = "SELECT x.dish_name, x.seasonal, fs.id AS spot_id, fs.name AS spot_name, fs.area, fs.type, fs.diet_tags, fs.price_range, t.city,
                   t.name AS trail_name,
                   (SELECT ROUND(AVG(rating),1) FROM reviews r WHERE r.spot_id = fs.id) AS avg_rating
            FROM (
                SELECT spot_id, dish_name, 0 AS seasonal FROM dishes
                UNION ALL
                SELECT spot_id, dish_name, 1 AS seasonal FROM seasonal_specials
            ) x
            JOIN food_spots fs ON x.spot_id = fs.id
            JOIN trails t ON fs.trail_id = t.id
            WHERE (x.dish_name LIKE ? OR fs.name LIKE ?)";
    if ($diet === 'veg')    $sql .= " AND fs.type = 'veg'";
    if ($diet === 'nonveg') $sql .= " AND fs.type IN ('nonveg','both')";
    if ($diet === 'jain' || $diet === 'vegan') $sql .= " AND FIND_IN_SET('$diet', fs.diet_tags)";
    $sql .= " ORDER BY (x.dish_name LIKE ?) DESC, avg_rating IS NULL, avg_rating DESC, fs.name";

    $stmt = $conn->prepare($sql);
    $like = "%$search%"; $starts = "$search%";
    $stmt->bind_param("sss", $like, $like, $starts);
    $stmt->execute();
    $results = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$popular = $conn->query("SELECT dish_name, COUNT(*) AS cnt FROM dishes GROUP BY dish_name ORDER BY cnt DESC, dish_name LIMIT 14")->fetch_all(MYSQLI_ASSOC);

$pageTitle = $search !== '' ? "“{$search}”" : 'Find a dish';
$activeNav = 'dish';
include 'partials/top.php';
?>
<style>
.result { display: grid; grid-template-columns: 1fr auto; gap: 18px; align-items: center; padding: 18px 20px; }
.result .dish { font-family: var(--brand); font-size: 1.45rem; line-height: 1.15; }
.result .at { font-weight: 700; margin: 2px 0 8px; }
.result .at a { text-decoration: none; }
.result .at a:hover { text-decoration: underline; }
.diet { display: flex; gap: 8px; flex-wrap: wrap; }
@media (max-width: 640px) { .result { grid-template-columns: 1fr; } }
</style>

<main class="page">
  <div class="wrap">
    <header class="page-hero">
      <p class="label">Craving something?</p>
      <h1>Find a dish</h1>
      <p class="lead">Search for a dish and see every spot that serves it.</p>
    </header>

    <form class="toolbar" method="get" action="dish-search.php" role="search">
      <div class="searchbox">
        <?= icon('search') ?>
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="Misal pav, pani puri, biryani…" aria-label="Dish name" <?= $search === '' ? 'autofocus' : '' ?>>
        <button class="btn btn-primary" type="submit">Search</button>
      </div>
      <input type="hidden" name="diet" value="<?= e($diet) ?>" id="dietInput">
      <div class="diet" role="group" aria-label="Diet">
        <?php foreach (['' => 'Everything', 'veg' => 'Pure veg', 'jain' => 'Jain', 'vegan' => 'Vegan', 'nonveg' => 'Non-veg'] as $v => $l): ?>
          <button type="submit" class="chip <?= $diet === $v ? 'on' : '' ?>" onclick="document.getElementById('dietInput').value='<?= $v ?>'" aria-pressed="<?= $diet === $v ? 'true' : 'false' ?>"><?= $l ?></button>
        <?php endforeach; ?>
      </div>
    </form>

    <?php if ($search === ''): ?>
      <section>
        <h3 style="margin-bottom:12px">Popular right now</h3>
        <div class="chips-row">
          <?php foreach ($popular as $d): ?>
            <a class="chip" href="?q=<?= urlencode($d['dish_name']) ?>"><?= e($d['dish_name']) ?></a>
          <?php endforeach; ?>
        </div>
      </section>
    <?php else: ?>
      <p class="muted small" style="margin:-8px 0 16px"><?= count($results) ?> place<?= count($results) === 1 ? '' : 's' ?> for “<?= e($search) ?>”<?= $diet ? ' · ' . ['veg' => 'pure veg', 'nonveg' => 'non-veg', 'jain' => 'Jain-friendly', 'vegan' => 'vegan options'][$diet] : '' ?></p>

      <?php if (!$results): ?>
        <div class="empty">
          <?= icon('food') ?>
          <h3>No one on our trails serves “<?= e($search) ?>” yet</h3>
          <p><?= $diet ? 'Try removing the diet filter, or search' : 'Try' ?> a shorter name, like “pav” or “dosa”.</p>
        </div>
      <?php else: ?>
        <div class="spot-list">
          <?php foreach ($results as $r): ?>
          <article class="card result">
            <div>
              <div class="dish"><?= e($r['dish_name']) ?></div>
              <p class="at">at <a href="spot-details.php?id=<?= (int)$r['spot_id'] ?>"><?= e($r['spot_name']) ?></a> <span class="muted" style="font-weight:500">· <?= e($r['area']) ?>, <?= e($r['city']) ?></span></p>
              <div class="tags">
                <?= typeTag($r['type']) ?><?= dietTagsHtml($r['diet_tags']) ?>
                <?php if ($r['price_range']): ?><span class="tag tag-cost"><?= e($r['price_range']) ?></span><?php endif; ?>
                <?php if ($r['avg_rating']): ?><span class="tag"><?= icon('star') ?> <?= e($r['avg_rating']) ?></span><?php endif; ?>
                <?php if ($r['seasonal']): ?><span class="tag tag-both">Seasonal</span><?php endif; ?>
                <span class="tag">On <?= e($r['trail_name']) ?></span>
              </div>
            </div>
            <a class="btn btn-outline btn-sm" href="spot-details.php?id=<?= (int)$r['spot_id'] ?>">View spot</a>
          </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</main>

<?php include 'partials/bottom.php'; ?>
