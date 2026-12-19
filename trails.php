<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
$user   = requireLogin();
$search = trim($_GET['search'] ?? '');
$sort   = $_GET['sort'] ?? 'popular';
$cities = array_column($conn->query("SELECT city, COUNT(*) AS n FROM trails GROUP BY city ORDER BY n DESC, city")->fetch_all(MYSQLI_ASSOC), 'city');
$city   = in_array($_GET['city'] ?? '', $cities, true) ? $_GET['city'] : '';

$orderBy = [
    'popular' => 'review_count DESC, t.name',
    'rating'  => 'avg_rating IS NULL, avg_rating DESC, t.name',
    'name'    => 't.name',
][$sort] ?? 'review_count DESC, t.name';

$where = []; $types = ''; $args = [];
if ($city !== '')   { $where[] = 't.city = ?'; $types .= 's'; $args[] = $city; }
if ($search !== '') { $where[] = '(t.name LIKE ? OR t.area LIKE ? OR t.description LIKE ?)'; $types .= 'sss'; $like = "%$search%"; array_push($args, $like, $like, $like); }

$sql = "SELECT t.*, COUNT(DISTINCT fs.id) AS spot_count,
               ROUND(AVG(r.rating),1) AS avg_rating, COUNT(r.id) AS review_count
        FROM trails t
        LEFT JOIN food_spots fs ON fs.trail_id = t.id
        LEFT JOIN reviews r     ON r.spot_id = fs.id";
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= " GROUP BY t.id HAVING spot_count > 0 ORDER BY $orderBy";

$stmt = $conn->prepare($sql);
if ($args) $stmt->bind_param($types, ...$args);
$stmt->execute();
$trails = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Public trails made by users (at least 2 stops), featured first
$csql = "SELECT ut.id, ut.name, ut.description, ut.featured, u.username, COUNT(uts.id) AS stops,
           GROUP_CONCAT(DISTINCT t.city ORDER BY t.city SEPARATOR ', ') AS cities
         FROM user_trails ut JOIN users u ON u.id = ut.user_id
         JOIN user_trail_spots uts ON uts.user_trail_id = ut.id
         JOIN food_spots fs ON fs.id = uts.spot_id JOIN trails t ON t.id = fs.trail_id
         WHERE ut.is_public = 1 AND u.is_banned = 0
         GROUP BY ut.id HAVING stops >= 2" . ($city !== '' ? " AND FIND_IN_SET(?, REPLACE(cities, ', ', ','))" : '') . "
         ORDER BY ut.featured DESC, ut.created_at DESC LIMIT 12";
$stmt = $conn->prepare($csql);
if ($city !== '') $stmt->bind_param("s", $city);
$stmt->execute();
$community = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$blocks = ['block-rani', 'block-tangerine', 'block-neel', 'block-marigold'];

$pageTitle = 'Food trails';
$activeNav = 'trails';
include 'partials/top.php';
?>
<style>
.trail-card .card-head { padding: 18px 20px 20px; min-height: 118px; display: flex; flex-direction: column; justify-content: flex-end; gap: 4px; }
.trail-card h3 { font-size: 1.25rem; }
.trail-card .desc { color: var(--muted); font-size: .93rem; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
</style>

<main class="page">
  <div class="wrap">
    <header class="page-hero">
      <p class="label"><?= $city !== '' ? e($city) : (count($cities) > 1 ? 'Across India' : e($cities[0] ?? 'Mumbai')) ?></p>
      <h1>Food trails</h1>
      <p class="lead">Walk a neighbourhood one stop at a time. Each trail is a short route of spots worth the detour.</p>
    </header>

    <form class="toolbar" method="get" action="trails.php" role="search">
      <div class="searchbox">
        <?= icon('search') ?>
        <?php if ($city !== ''): ?><input type="hidden" name="city" value="<?= e($city) ?>"><?php endif; ?>
        <input type="search" name="search" value="<?= e($search) ?>" placeholder="Search by trail, area or food" aria-label="Search trails">
        <button class="btn btn-primary" type="submit">Search</button>
      </div>
      <select name="sort" aria-label="Sort trails" onchange="this.form.submit()">
        <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>Most reviewed</option>
        <option value="rating"  <?= $sort === 'rating'  ? 'selected' : '' ?>>Highest rated</option>
        <option value="name"    <?= $sort === 'name'    ? 'selected' : '' ?>>A to Z</option>
      </select>
      <?php if ($search !== ''): ?><a class="btn btn-quiet" href="trails.php<?= $city !== '' ? '?city=' . urlencode($city) : '' ?>">Clear</a><?php endif; ?>
    </form>

    <?php if (count($cities) > 1): ?>
    <nav class="chips-row" aria-label="Cities" style="margin:-10px 0 26px">
      <a class="chip <?= $city === '' ? 'on' : '' ?>" href="trails.php">All cities</a>
      <?php foreach ($cities as $c): ?><a class="chip <?= $city === $c ? 'on' : '' ?>" href="trails.php?city=<?= urlencode($c) ?>"><?= e($c) ?></a><?php endforeach; ?>
    </nav>
    <?php endif; ?>

    <?php if ($search !== ''): ?>
      <p class="muted small" style="margin:-12px 0 18px"><?= count($trails) ?> result<?= count($trails) === 1 ? '' : 's' ?> for “<?= e($search) ?>”</p>
    <?php endif; ?>

    <?php if (!$trails): ?>
      <div class="empty">
        <?= icon('map') ?>
        <h3>No trails match “<?= e($search) ?>”</h3>
        <p>Try an area like Dadar, or a dish like kebab.</p>
        <a class="btn btn-outline" href="trails.php">See all trails</a>
      </div>
    <?php else: ?>
      <div class="grid">
        <?php foreach ($trails as $i => $t): ?>
        <a class="card trail-card" href="trail-details.php?id=<?= (int)$t['id'] ?>">
          <div class="card-head <?= $blocks[$i % count($blocks)] ?>">
            <p class="label"><?= e($t['area']) ?><?= count($cities) > 1 && $t['area'] !== $t['city'] ? ' · ' . e($t['city']) : '' ?></p>
            <h3><?= e($t['name']) ?></h3>
          </div>
          <div class="card-body">
            <p class="desc"><?= e($t['description']) ?></p>
            <div class="meta">
              <span><?= icon('food') ?> <?= (int)$t['spot_count'] ?> spots</span>
              <?php if ($t['duration']): ?><span><?= icon('clock') ?> <?= e($t['duration']) ?></span><?php endif; ?>
              <?php if ($t['avg_rating']): ?><span><?= icon('star') ?> <?= e($t['avg_rating']) ?> (<?= (int)$t['review_count'] ?>)</span><?php endif; ?>
            </div>
          </div>
          <div class="card-foot">
            <?php if ($t['cost']): ?><span class="tag"><?= e($t['cost']) ?></span><?php else: ?><span class="small muted"><?= $t['spot_count'] ?> place<?= $t['spot_count'] == 1 ? '' : 's' ?></span><?php endif; ?>
            <span class="small" style="font-weight:700">View trail →</span>
          </div>
        </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <section class="section" id="community">
      <div class="section-head">
        <div><h2>Made by the community</h2><p class="muted small">Routes people built from their favourite spots.</p></div>
        <a class="btn btn-outline btn-sm" href="my-trails.php"><?= icon('map') ?> Make your own</a>
      </div>
      <?php if (!$community): ?>
        <div class="empty"><?= icon('map') ?><h3>No community trails yet</h3><p>Be the first: build a trail from spots you love and make it public.</p></div>
      <?php else: ?>
        <div class="grid">
          <?php foreach ($community as $c): ?>
          <a class="card trail-card" href="user-trail.php?id=<?= (int)$c['id'] ?>">
            <div class="card-head" style="background:var(--tint-neel)">
              <p class="label"><?= $c['featured'] ? 'Featured · ' : '' ?>by @<?= e($c['username']) ?></p>
              <h3><?= e($c['name']) ?></h3>
            </div>
            <div class="card-body">
              <?php if ($c['description']): ?><p class="desc"><?= e($c['description']) ?></p><?php endif; ?>
              <div class="meta"><span><?= icon('food') ?> <?= (int)$c['stops'] ?> stops</span><span><?= icon('pin') ?> <?= e($c['cities']) ?></span></div>
            </div>
          </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
</main>

<?php include 'partials/bottom.php'; ?>
