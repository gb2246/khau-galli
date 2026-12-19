<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
$user    = requireLogin();
$user_id = (int)$user['id'];

$stmt = $conn->prepare("SELECT fs.*, t.name AS trail_name FROM favourites f
    JOIN food_spots fs ON f.spot_id = fs.id JOIN trails t ON fs.trail_id = t.id
    WHERE f.user_id = ? ORDER BY f.created_at DESC, f.id DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$favSpots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare("SELECT t.*, (SELECT COUNT(*) FROM food_spots WHERE trail_id = t.id) AS spots
    FROM favourites f JOIN trails t ON f.trail_id = t.id
    WHERE f.user_id = ? ORDER BY f.created_at DESC, f.id DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$favTrails = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$tab = ($_GET['tab'] ?? 'spots') === 'trails' ? 'trails' : 'spots';

$pageTitle = 'Favourites';
$activeNav = '';
include 'partials/top.php';
?>
<style>
.fav-row { display: grid; grid-template-columns: 1fr auto; gap: 16px; align-items: center; padding: 18px 20px; }
.fav-row h3 a { text-decoration: none; }
.fav-row .desc { color: var(--muted); font-size: .93rem; margin: 2px 0 8px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.fav-actions { display: flex; gap: 8px; }
.fav-row.leaving { opacity: 0; transform: translateX(12px); transition: opacity .25s, transform .25s; }
@media (max-width: 640px) { .fav-row { grid-template-columns: 1fr; } }
</style>

<main class="page">
  <div class="wrap">
    <header class="page-hero">
      <p class="label">Saved by you</p>
      <h1>Favourites</h1>
    </header>

    <nav class="tabs" aria-label="Favourites" style="margin-top:16px">
      <a class="tab <?= $tab === 'spots' ? 'active' : '' ?>" href="?tab=spots" style="text-decoration:none">Spots (<span id="countSpots"><?= count($favSpots) ?></span>)</a>
      <a class="tab <?= $tab === 'trails' ? 'active' : '' ?>" href="?tab=trails" style="text-decoration:none">Trails (<span id="countTrails"><?= count($favTrails) ?></span>)</a>
    </nav>

    <?php $list = $tab === 'spots' ? $favSpots : $favTrails; ?>
    <div class="empty" id="emptyState" <?= $list ? 'hidden' : '' ?>>
      <?= icon('heart') ?>
      <h3>No saved <?= $tab ?> yet</h3>
      <p>Tap <strong>Save</strong> on any <?= $tab === 'spots' ? 'spot' : 'trail' ?> and it will show up here.</p>
      <a class="btn btn-outline" href="trails.php">Explore trails</a>
    </div>

    <div class="spot-list" id="favList">
      <?php if ($tab === 'spots'): foreach ($favSpots as $s): ?>
        <article class="card fav-row" id="spot-<?= (int)$s['id'] ?>">
          <div>
            <p class="label"><?= e($s['area']) ?></p>
            <h3><a href="spot-details.php?id=<?= (int)$s['id'] ?>"><?= e($s['name']) ?></a></h3>
            <p class="desc"><?= e($s['description']) ?></p>
            <div class="tags"><?= typeTag($s['type']) ?><?php if ($s['price_range']): ?><span class="tag tag-cost"><?= e($s['price_range']) ?></span><?php endif; ?><span class="tag">On <?= e($s['trail_name']) ?></span></div>
          </div>
          <div class="fav-actions">
            <a class="btn btn-sm btn-outline" href="spot-details.php?id=<?= (int)$s['id'] ?>">View</a>
            <button class="btn btn-sm btn-quiet" onclick="removeFav('spot', <?= (int)$s['id'] ?>)">Remove</button>
          </div>
        </article>
      <?php endforeach; else: foreach ($favTrails as $t): ?>
        <article class="card fav-row" id="trail-<?= (int)$t['id'] ?>">
          <div>
            <p class="label"><?= e($t['area']) ?></p>
            <h3><a href="trail-details.php?id=<?= (int)$t['id'] ?>"><?= e($t['name']) ?></a></h3>
            <p class="desc"><?= e($t['description']) ?></p>
            <div class="meta"><span><?= icon('food') ?> <?= (int)$t['spots'] ?> spots</span><?php if ($t['duration']): ?><span><?= icon('clock') ?> <?= e($t['duration']) ?></span><?php endif; ?><?php if ($t['cost']): ?><span><?= icon('wallet') ?> <?= e($t['cost']) ?></span><?php endif; ?></div>
          </div>
          <div class="fav-actions">
            <a class="btn btn-sm btn-outline" href="trail-details.php?id=<?= (int)$t['id'] ?>">View</a>
            <button class="btn btn-sm btn-quiet" onclick="removeFav('trail', <?= (int)$t['id'] ?>)">Remove</button>
          </div>
        </article>
      <?php endforeach; endif; ?>
    </div>
  </div>
</main>

<script>
function removeFav(type, id){
  var body = new FormData(); body.append(type + '_id', id);
  fetch('toggle_favourite.php', { method: 'POST', body: body }).then(function(r){ return r.json(); }).then(function(d){
    if (!d.success || d.action !== 'removed') return;
    var row = document.getElementById(type + '-' + id);
    row.classList.add('leaving');
    setTimeout(function(){
      row.remove();
      var c = document.getElementById(type === 'spot' ? 'countSpots' : 'countTrails');
      c.textContent = Math.max(0, +c.textContent - 1);
      if (!document.querySelector('#favList .fav-row')) document.getElementById('emptyState').hidden = false;
    }, 250);
    showToast('Removed from favourites');
  });
}
</script>

<?php include 'partials/bottom.php'; ?>
