<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
$user     = requireLogin();
$userId   = (int)$user['id'];
$trail_id = (int)($_GET['id'] ?? 0);
if (!$trail_id) { header("Location: trails.php"); exit(); }

// Rating submission (post/redirect/get)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['trail_rating'])) {
    $rating = (int)$_POST['trail_rating'];
    if ($rating >= 1 && $rating <= 5) {
        $stmt = $conn->prepare("INSERT INTO trail_ratings (trail_id, user_id, rating) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE rating = VALUES(rating)");
        $stmt->bind_param("iii", $trail_id, $userId, $rating);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: trail-details.php?id=$trail_id&rated=1");
    exit();
}

$stmt = $conn->prepare("SELECT t.*, ROUND(AVG(tr.rating),1) AS avg_rating, COUNT(tr.id) AS rating_count
                        FROM trails t LEFT JOIN trail_ratings tr ON tr.trail_id = t.id
                        WHERE t.id = ? GROUP BY t.id");
$stmt->bind_param("i", $trail_id);
$stmt->execute();
$trail = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$trail) { http_response_code(404); $pageTitle = 'Trail not found'; include 'partials/top.php'; ?>
  <main class="page"><div class="wrap" style="padding-top:48px"><div class="empty"><?= icon('map') ?><h3>We couldn't find that trail</h3><a class="btn btn-outline" href="trails.php">Back to trails</a></div></div></main>
<?php include 'partials/bottom.php'; exit(); }

// Spots, with this user's check-ins and review averages
$stmt = $conn->prepare("SELECT fs.*,
          (SELECT COUNT(*) FROM checkins c WHERE c.spot_id = fs.id AND c.user_id = ?) AS visited,
          (SELECT ROUND(AVG(rating),1) FROM reviews r WHERE r.spot_id = fs.id) AS avg_rating,
          (SELECT GROUP_CONCAT(dish_name ORDER BY id SEPARATOR ', ') FROM dishes d WHERE d.spot_id = fs.id) AS dishes
        FROM food_spots fs WHERE fs.trail_id = ? ORDER BY fs.id");
$stmt->bind_param("ii", $userId, $trail_id);
$stmt->execute();
$spots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$visited = array_sum(array_column($spots, 'visited'));
$total   = count($spots);
$pct     = $total ? round($visited / $total * 100) : 0;

$stmt = $conn->prepare("SELECT rating FROM trail_ratings WHERE trail_id = ? AND user_id = ?");
$stmt->bind_param("ii", $trail_id, $userId);
$stmt->execute();
$userRating = (int)($stmt->get_result()->fetch_assoc()['rating'] ?? 0);
$stmt->close();

$stmt = $conn->prepare("SELECT id FROM favourites WHERE user_id = ? AND trail_id = ?");
$stmt->bind_param("ii", $userId, $trail_id);
$stmt->execute();
$trailFaved = $stmt->get_result()->num_rows > 0;
$stmt->close();

// Whole trail as one walking route in Google Maps (a plain link: free, no API key)
$routeUrl = walkRouteUrl(array_map(fn($s) => $s + ['city' => $trail['city']], $spots));

$blocks = ['block-rani', 'block-tangerine', 'block-neel', 'block-marigold'];
$block  = $blocks[($trail_id - 1) % 4];
$light  = in_array($block, ['block-tangerine', 'block-marigold']);

$pageTitle = $trail['name'];
$activeNav = 'trails';
include 'partials/top.php';
?>
<main class="page">
  <div class="wrap">
    <div style="padding:28px 0 18px"><a class="crumb" href="trails.php"><?= icon('arrow') ?> All trails</a></div>

    <section class="trail-hero <?= $block ?>">
      <div>
        <p class="label"><?= e($trail['area']) ?>, <?= e($trail['city']) ?></p>
        <h1><?= e($trail['name']) ?></h1>
        <p><?= e($trail['description']) ?></p>
        <div class="meta">
          <span><?= icon('food') ?> <?= $total ?> spots</span>
          <?php if ($trail['duration']): ?><span><?= icon('clock') ?> <?= e($trail['duration']) ?></span><?php endif; ?>
          <?php if ($trail['cost']): ?><span><?= icon('wallet') ?> <?= e($trail['cost']) ?></span><?php endif; ?>
          <?php if ($trail['avg_rating']): ?><span><?= icon('star') ?> <?= e($trail['avg_rating']) ?> from <?= (int)$trail['rating_count'] ?> rating<?= $trail['rating_count'] == 1 ? '' : 's' ?></span><?php endif; ?>
        </div>
      </div>
      <div class="actions">
        <?php if ($routeUrl): ?>
          <a class="btn <?= $light ? '' : 'btn-light' ?>" href="<?= e($routeUrl) ?>" target="_blank" rel="noopener"><?= icon('nav') ?> Walk this trail</a>
        <?php endif; ?>
        <button class="btn btn-outline btn-fav <?= $trailFaved ? 'on' : '' ?>" id="favBtn" onclick="toggleFav()" aria-pressed="<?= $trailFaved ? 'true' : 'false' ?>">
          <?= icon('heart') ?> <span><?= $trailFaved ? 'Saved' : 'Save' ?></span>
        </button>
        <button class="btn btn-outline" onclick="shareLink()"><?= icon('share') ?> Share</button>
      </div>
    </section>

    <div class="detail" style="margin-top:28px">
      <section>
        <div class="section-head" style="margin-bottom:14px">
          <h2>Stops on this trail</h2>
          <span class="muted small"><?= $routeUrl ? 'Opens in Google Maps as a walking route' : '' ?></span>
        </div>

        <?php if (!$spots): ?>
          <div class="empty"><?= icon('food') ?><h3>No spots on this trail yet</h3></div>
        <?php else: ?>
        <div class="spot-list">
          <?php foreach ($spots as $i => $s): ?>
          <article class="card spot-row">
            <span class="spot-num <?= $s['visited'] ? 'done' : '' ?>" title="<?= $s['visited'] ? 'Visited' : 'Stop ' . ($i + 1) ?>">
              <?= $s['visited'] ? icon('check') : $i + 1 ?>
            </span>
            <div>
              <h3><a href="spot-details.php?id=<?= (int)$s['id'] ?>" style="text-decoration:none"><?= e($s['name']) ?></a></h3>
              <p class="desc"><?= e($s['description']) ?></p>
              <div class="tags">
                <?= typeTag($s['type']) ?><?= dietTagsHtml($s['diet_tags']) ?>
                <?php if ($s['price_range']): ?><span class="tag tag-cost"><?= e($s['price_range']) ?></span><?php endif; ?>
                <?php if ($s['avg_rating']): ?><span class="tag"><?= icon('star') ?> <?= e($s['avg_rating']) ?></span><?php endif; ?>
              </div>
              <?php if ($s['dishes']): ?><p class="small muted" style="margin-top:8px"><strong style="color:var(--ink)">Try:</strong> <?= e($s['dishes']) ?></p><?php endif; ?>
            </div>
            <a class="btn btn-sm btn-outline" href="spot-details.php?id=<?= (int)$s['id'] ?>">View spot</a>
          </article>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </section>

      <aside class="side">
        <div class="panel">
          <p class="label">Your progress</p>
          <p style="font-family:var(--brand);font-size:2.2rem;line-height:1.2;margin:6px 0"><?= $visited ?><span class="muted" style="font-size:1.1rem">/<?= $total ?></span></p>
          <div class="progress" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?= max($pct, 2) ?>%"></span></div>
          <p class="small muted" style="margin-top:10px">
            <?= $visited >= $total && $total ? 'Trail complete. Nicely eaten!' : 'Check in at each stop to collect its stamp in your Food Passport.' ?>
          </p>
        </div>

        <div class="panel">
          <p class="label">Rate this trail</p>
          <form method="post" class="rate" id="rateForm" style="margin-top:8px">
            <?php for ($i = 1; $i <= 5; $i++): ?>
              <button type="submit" name="trail_rating" value="<?= $i ?>" class="<?= $i <= $userRating ? 'on' : '' ?>" aria-label="<?= $i ?> star<?= $i > 1 ? 's' : '' ?>"><?= icon('star') ?></button>
            <?php endfor; ?>
          </form>
          <p class="small muted" style="margin-top:6px"><?= $userRating ? "You rated it $userRating out of 5." : 'Tap a star to rate.' ?></p>
        </div>
      </aside>
    </div>
  </div>
</main>

<script>
var faved = <?= $trailFaved ? 'true' : 'false' ?>;
function toggleFav(){
  var body = new FormData(); body.append('trail_id', <?= $trail_id ?>);
  fetch('toggle_favourite.php', { method: 'POST', body: body }).then(function(r){ return r.json(); }).then(function(d){
    if (!d.success) return;
    faved = d.action === 'added';
    var b = document.getElementById('favBtn');
    b.classList.toggle('on', faved); b.setAttribute('aria-pressed', faved);
    b.querySelector('span').textContent = faved ? 'Saved' : 'Save';
    showToast(faved ? 'Trail saved to favourites' : 'Removed from favourites');
  });
}
function shareLink(){
  if (navigator.share) { navigator.share({ title: document.title, url: location.href }).catch(function(){}); return; }
  navigator.clipboard.writeText(location.href).then(function(){ showToast('Link copied'); });
}
// hover preview on the rating stars
(function(){
  var btns = document.querySelectorAll('#rateForm button');
  btns.forEach(function(b, i){
    b.addEventListener('mouseenter', function(){ btns.forEach(function(x, j){ x.classList.toggle('hover', j <= i); }); });
    b.addEventListener('mouseleave', function(){ btns.forEach(function(x){ x.classList.remove('hover'); }); });
  });
})();
<?php if (isset($_GET['rated'])): ?>window.addEventListener('load', function(){ showToast('Thanks for rating!'); });<?php endif; ?>
</script>

<?php include 'partials/bottom.php'; ?>
