<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
date_default_timezone_set('Asia/Kolkata');
$user    = requireLogin();
$userId  = (int)$user['id'];
$spot_id = (int)($_GET['id'] ?? 0);
if (!$spot_id) { header("Location: trails.php"); exit(); }

// ---------- post a review (post/redirect/get) ----------
$reviewError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rating   = (int)($_POST['rating'] ?? 0);
    $text     = trim($_POST['review_text'] ?? '');
    $photoUrl = null;

    if (!empty($_FILES['review_photo']['tmp_name']) && $_FILES['review_photo']['error'] === UPLOAD_ERR_OK) {
        $tmp  = $_FILES['review_photo']['tmp_name'];
        $info = @getimagesize($tmp);
        $okTypes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!$info || !in_array($info['mime'], $okTypes, true)) {
            $reviewError = 'Photos must be JPG, PNG or WebP.';
        } elseif (filesize($tmp) > 1.5 * 1024 * 1024) {
            $reviewError = 'Please choose a photo under 1.5 MB.';
        } else {
            $photoUrl = 'data:' . $info['mime'] . ';base64,' . base64_encode(file_get_contents($tmp));
        }
    } elseif (!empty($_FILES['review_photo']['name']) && $_FILES['review_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $reviewError = 'That photo could not be uploaded. Try a smaller one.';
    }

    if (!$reviewError) {
        if ($rating < 1 || $rating > 5)        $reviewError = 'Please pick a star rating.';
        elseif ($text === '')                  $reviewError = 'Please write a few words about it.';
        elseif (mb_strlen($text) > 1000)       $reviewError = 'Please keep your review under 1000 characters.';
    }

    if (!$reviewError) {
        $stmt = $conn->prepare("INSERT INTO reviews (spot_id, user_id, rating, review_text, photo_url) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("iiiss", $spot_id, $userId, $rating, $text, $photoUrl);
        $stmt->execute();
        $stmt->close();
        header("Location: spot-details.php?id=$spot_id&posted=1#reviews");
        exit();
    }
}

// ---------- spot ----------
$stmt = $conn->prepare("SELECT fs.*, t.name AS trail_name, t.city, u.username AS added_by_name FROM food_spots fs JOIN trails t ON fs.trail_id = t.id LEFT JOIN users u ON u.id = fs.added_by WHERE fs.id = ?");
$stmt->bind_param("i", $spot_id);
$stmt->execute();
$spot = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$spot) { http_response_code(404); $pageTitle = 'Spot not found'; include 'partials/top.php'; ?>
  <main class="page"><div class="wrap" style="padding-top:48px"><div class="empty"><?= icon('food') ?><h3>We couldn't find that spot</h3><a class="btn btn-outline" href="trails.php">Back to trails</a></div></div></main>
<?php include 'partials/bottom.php'; exit(); }

$stmt = $conn->prepare("SELECT dish_name FROM dishes WHERE spot_id = ? ORDER BY id");
$stmt->bind_param("i", $spot_id);
$stmt->execute();
$dishes = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'dish_name');
$stmt->close();

$stmt = $conn->prepare("SELECT * FROM seasonal_specials WHERE spot_id = ? ORDER BY start_month");
$stmt->bind_param("i", $spot_id);
$stmt->execute();
$seasonals = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare("SELECT r.*, u.name AS user_name, u.username FROM reviews r JOIN users u ON r.user_id = u.id WHERE r.spot_id = ? ORDER BY r.created_at DESC, r.id DESC");
$stmt->bind_param("i", $spot_id);
$stmt->execute();
$reviews = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$avgRating = $reviews ? round(array_sum(array_column($reviews, 'rating')) / count($reviews), 1) : 0;

$stmt = $conn->prepare("SELECT
    (SELECT COUNT(*) FROM favourites WHERE user_id = ? AND spot_id = ?) AS faved,
    (SELECT COUNT(*) FROM checkins   WHERE user_id = ? AND spot_id = ?) AS visited");
$stmt->bind_param("iiii", $userId, $spot_id, $userId, $spot_id);
$stmt->execute();
$state = $stmt->get_result()->fetch_assoc();
$stmt->close();
$isFaved = (bool)$state['faved'];
$isVisited = (bool)$state['visited'];

// ---------- open now ----------
$openStatus = null;
if ($spot['open_time'] && $spot['close_time']) {
    $now = date('H:i:s');
    $o = $spot['open_time']; $c = $spot['close_time'];
    $openStatus = $o <= $c ? ($now >= $o && $now < $c) : ($now >= $o || $now < $c); // handles past-midnight closing
}
$fmt = fn($t) => $t ? date('g:i A', strtotime($t)) : '–';

$months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
$curMonth = (int)date('n');
$inSeason = fn($s) => $s['start_month'] <= $s['end_month']
    ? ($curMonth >= $s['start_month'] && $curMonth <= $s['end_month'])
    : ($curMonth >= $s['start_month'] || $curMonth <= $s['end_month']);

$notice = $_SESSION['notice'] ?? null;
unset($_SESSION['notice']);

// The user's own trails, for "Add to my trail"
$stmt = $conn->prepare("SELECT ut.id, ut.name, (SELECT COUNT(*) FROM user_trail_spots x WHERE x.user_trail_id = ut.id AND x.spot_id = ?) AS has_it FROM user_trails ut WHERE ut.user_id = ? ORDER BY ut.created_at DESC");
$stmt->bind_param("ii", $spot_id, $userId);
$stmt->execute();
$myTrails = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$hasCoords  = $spot['latitude'] && $spot['longitude'];
$mapsUrl    = $spot['maps_url'] ? $spot['maps_url'] : ($hasCoords
    ? 'https://www.google.com/maps/search/?api=1&query=' . $spot['latitude'] . ',' . $spot['longitude']
    : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($spot['name'] . ', ' . $spot['area'] . ', ' . $spot['city']));
$dirUrl     = 'https://www.google.com/maps/dir/?api=1&destination='
    . ($hasCoords ? $spot['latitude'] . ',' . $spot['longitude'] : rawurlencode($spot['name'] . ', ' . $spot['area'] . ', ' . $spot['city']));

$pageTitle = $spot['name'];
$activeNav = 'trails';
include 'partials/top.php';
?>
<style>
.spot-head { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: 28px; align-items: end; padding: 8px 0 28px; }
.spot-head h1 { font-size: clamp(2.1rem, 4.4vw, 3.3rem); margin: 6px 0 12px; }
.spot-head .tags { margin-bottom: 14px; }
.spot-photo { border-radius: var(--r-lg); overflow: hidden; aspect-ratio: 4/3; background: var(--tangerine); display: grid; place-items: center; }
.spot-photo img { width: 100%; height: 100%; object-fit: cover; }
.spot-photo .ph { font-family: var(--brand); font-size: 2.4rem; color: var(--ink); opacity: .85; text-align: center; padding: 20px; line-height: 1.1; }
.actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 20px; }
.btn-visit.on { background: var(--neel); color: #fff; border-color: var(--neel); }
.dish-list { display: flex; flex-wrap: wrap; gap: 8px; }
.dish-list span { background: var(--tint-marigold); border: 1px solid #F3DB9C; padding: 6px 12px; border-radius: 999px; font-weight: 600; font-size: .92rem; }
.season { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 12px 0; border-bottom: 1px solid var(--line); }
.season:last-child { border-bottom: 0; }
.avg { display: flex; align-items: center; gap: 16px; }
.avg .num { font-family: var(--brand); font-size: 3rem; line-height: 1; }
.review-form .rate button .icon { width: 32px; height: 32px; }
.file-pick { display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 700; font-size: .9rem; margin: 0; }
.file-pick input { display: none; }
#photoPreview { display: none; margin-top: 10px; max-width: 160px; border-radius: var(--r); }
.section-card + .section-card { margin-top: 20px; }
@media (max-width: 900px) { .spot-head { grid-template-columns: 1fr; } .spot-photo { order: -1; aspect-ratio: 16/9; } }
</style>

<main class="page">
  <div class="wrap">
    <div style="padding:28px 0 14px"><a class="crumb" href="trail-details.php?id=<?= (int)$spot['trail_id'] ?>"><?= icon('arrow') ?> <?= e($spot['trail_name']) ?></a></div>

    <section class="spot-head">
      <div>
        <?php if ($notice): ?><div class="alert alert-info" role="status"><?= e($notice) ?></div><?php endif; ?>
        <p class="label"><?= e($spot['area']) ?>, <?= e($spot['city']) ?></p>
        <h1><?= e($spot['name']) ?></h1>
        <div class="tags">
          <?= typeTag($spot['type']) ?>
          <?= dietTagsHtml($spot['diet_tags']) ?>
          <?php if ($spot['price_range']): ?><span class="tag tag-cost"><?= e($spot['price_range']) ?></span><?php endif; ?>
          <?php if ($openStatus !== null): ?><span class="tag <?= $openStatus ? 'tag-open' : 'tag-closed' ?>"><?= $openStatus ? 'Open now' : 'Closed now' ?></span><?php endif; ?>
          <?php if ($reviews): ?><span class="tag"><?= icon('star') ?> <?= $avgRating ?> (<?= count($reviews) ?>)</span><?php endif; ?>
        </div>
        <p class="lead"><?= e($spot['description']) ?></p>
        <div class="actions">
          <button class="btn btn-outline btn-visit <?= $isVisited ? 'on' : '' ?>" id="visitBtn" onclick="toggleCheckin()" aria-pressed="<?= $isVisited ? 'true' : 'false' ?>">
            <?= icon('check') ?> <span><?= $isVisited ? 'Visited' : 'Check in' ?></span>
          </button>
          <button class="btn btn-outline btn-fav <?= $isFaved ? 'on' : '' ?>" id="favBtn" onclick="toggleFav()" aria-pressed="<?= $isFaved ? 'true' : 'false' ?>">
            <?= icon('heart') ?> <span><?= $isFaved ? 'Saved' : 'Save' ?></span>
          </button>
          <a class="btn btn-primary" href="<?= e($dirUrl) ?>" target="_blank" rel="noopener"><?= icon('nav') ?> Directions</a>
          <button class="btn btn-quiet" onclick="shareLink()"><?= icon('share') ?> Share</button>
        </div>
      </div>
      <div class="spot-photo">
        <?php if ($spot['image_url']): ?>
          <img src="<?= e($spot['image_url']) ?>" alt="<?= e($spot['name']) ?>" onerror="this.replaceWith(Object.assign(document.createElement('div'),{className:'ph',textContent:<?= e(json_encode($dishes[0] ?? $spot['name'])) ?>}))">
        <?php else: ?>
          <div class="ph"><?= e($dishes[0] ?? $spot['name']) ?></div>
        <?php endif; ?>
      </div>
    </section>

    <div class="detail">
      <div>
        <?php if ($dishes): ?>
        <section class="panel section-card">
          <h3 style="margin-bottom:12px">Must-try dishes</h3>
          <div class="dish-list"><?php foreach ($dishes as $d): ?><span><?= e($d) ?></span><?php endforeach; ?></div>
        </section>
        <?php endif; ?>

        <?php if ($seasonals): ?>
        <section class="panel section-card">
          <h3 style="margin-bottom:4px">Seasonal specials</h3>
          <?php foreach ($seasonals as $s): $on = $inSeason($s); ?>
            <div class="season">
              <div>
                <strong><?= e($s['dish_name']) ?></strong>
                <div class="small muted"><?= e($s['season_name']) ?> · <?= $months[$s['start_month'] - 1] ?>–<?= $months[$s['end_month'] - 1] ?></div>
              </div>
              <span class="tag <?= $on ? 'tag-open' : '' ?>"><?= $on ? 'Available now' : 'Out of season' ?></span>
            </div>
          <?php endforeach; ?>
        </section>
        <?php endif; ?>

        <section class="panel section-card" id="reviews">
          <div class="section-head" style="margin-bottom:8px">
            <h3>Reviews</h3>
            <?php if ($reviews): ?>
              <div class="avg"><span class="num"><?= $avgRating ?></span><div><?= stars($avgRating) ?><div class="small muted"><?= count($reviews) ?> review<?= count($reviews) > 1 ? 's' : '' ?></div></div></div>
            <?php endif; ?>
          </div>

          <form class="review-form" method="post" enctype="multipart/form-data" action="spot-details.php?id=<?= $spot_id ?>#reviews" style="padding:14px 0 20px;border-bottom:1.5px solid var(--line)">
            <?php if ($reviewError): ?><div class="alert alert-err"><?= e($reviewError) ?></div><?php endif; ?>
            <label>Your rating</label>
            <div class="rate" id="starInput" role="radiogroup" aria-label="Rating">
              <?php $chosen = (int)($_POST['rating'] ?? 0); for ($i = 1; $i <= 5; $i++): ?>
                <button type="button" data-v="<?= $i ?>" class="<?= $i <= $chosen ? 'on' : '' ?>" role="radio" aria-checked="<?= $i === $chosen ? 'true' : 'false' ?>" aria-label="<?= $i ?> star<?= $i > 1 ? 's' : '' ?>"><?= icon('star') ?></button>
              <?php endfor; ?>
            </div>
            <input type="hidden" name="rating" id="ratingInput" value="<?= $chosen ?>">
            <div class="field" style="margin-top:14px">
              <label for="reviewText">Your review</label>
              <textarea id="reviewText" name="review_text" maxlength="1000" placeholder="What did you eat? Was it worth the queue?"><?= e($_POST['review_text'] ?? '') ?></textarea>
            </div>
            <div class="row" style="justify-content:space-between">
              <label class="file-pick btn btn-outline btn-sm"><?= icon('camera') ?> Add a photo
                <input type="file" name="review_photo" accept="image/jpeg,image/png,image/webp" onchange="previewPhoto(this)">
              </label>
              <button class="btn btn-primary" type="submit">Post review</button>
            </div>
            <img id="photoPreview" alt="Selected photo preview">
          </form>

          <?php if (!$reviews): ?>
            <p class="muted" style="padding-top:18px">No reviews yet. Be the first to tell people what to order.</p>
          <?php else: foreach ($reviews as $r): $nm = $r['username'] ?: $r['user_name']; ?>
            <article class="review">
              <div class="review-head">
                <span class="avatar"><?= initial($nm) ?></span>
                <strong><?= e($nm) ?></strong>
                <?= stars($r['rating']) ?>
                <span class="small muted" style="margin-left:auto"><?= date('j M Y', strtotime($r['created_at'])) ?></span>
              </div>
              <p><?= nl2br(e($r['review_text'])) ?></p>
              <?php if (!empty($r['photo_url']) && preg_match('#^data:image/(jpeg|png|webp);base64,#', $r['photo_url'])): ?>
                <img class="review-photo" src="<?= e($r['photo_url']) ?>" alt="Photo from <?= e($nm) ?>" loading="lazy">
              <?php endif; ?>
            </article>
          <?php endforeach; endif; ?>
        </section>
      </div>

      <aside class="side">
        <div class="panel">
          <h3 style="margin-bottom:12px">Add to my trail</h3>
          <?php if ($myTrails): ?>
            <form method="post" action="user-trail.php" class="row" style="flex-wrap:nowrap">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="add_spot"><input type="hidden" name="spot_id" value="<?= $spot_id ?>">
              <input type="hidden" name="back" value="spot-details.php?id=<?= $spot_id ?>">
              <select name="trail_id" aria-label="Your trail" required>
                <?php foreach ($myTrails as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $t['has_it'] ? 'disabled' : '' ?>><?= e($t['name']) ?><?= $t['has_it'] ? ' (added)' : '' ?></option><?php endforeach; ?>
              </select>
              <button class="btn btn-outline" type="submit">Add</button>
            </form>
            <p class="hint"><a href="my-trails.php?spot=<?= $spot_id ?>">Or start a new trail with this spot</a></p>
          <?php else: ?>
            <p class="small muted" style="margin-bottom:12px">Build your own route of places to eat, and share it with friends.</p>
            <a class="btn btn-outline btn-block" href="my-trails.php?spot=<?= $spot_id ?>">Start a trail with this spot</a>
          <?php endif; ?>
        </div>

        <div class="panel">
          <h3 style="margin-bottom:12px">Timings</h3>
          <dl class="kv">
            <dt><?= icon('calendar') ?> Days</dt><dd><?= e($spot['days_open'] ?: '–') ?></dd>
            <dt><?= icon('clock') ?> Hours</dt><dd><?= $fmt($spot['open_time']) ?> – <?= $fmt($spot['close_time']) ?></dd>
          </dl>
        </div>

        <div class="panel">
          <h3 style="margin-bottom:12px">Location</h3>
          <?php if ($spot['map_src'] && str_starts_with($spot['map_src'], 'https://www.google.com/maps/embed')): ?>
            <iframe class="map-frame" src="<?= e($spot['map_src']) ?>" loading="lazy" title="Map of <?= e($spot['name']) ?>" referrerpolicy="no-referrer-when-downgrade"></iframe>
          <?php elseif ($hasCoords):
            $la = (float)$spot['latitude']; $lo = (float)$spot['longitude']; ?>
            <iframe class="map-frame" loading="lazy" title="Map of <?= e($spot['name']) ?>"
              src="https://www.openstreetmap.org/export/embed.html?bbox=<?= $lo - 0.006 ?>,<?= $la - 0.004 ?>,<?= $lo + 0.006 ?>,<?= $la + 0.004 ?>&amp;layer=mapnik&amp;marker=<?= $la ?>,<?= $lo ?>"></iframe>
          <?php endif; ?>
          <p class="small muted" style="margin:10px 0 14px"><?= icon('pin') ?> <?= e($spot['area']) ?>, <?= e($spot['city']) ?></p>
          <a class="btn btn-outline btn-block" href="<?= e($mapsUrl) ?>" target="_blank" rel="noopener"><?= icon('map') ?> Open in Google Maps</a>
        </div>
        <?php if ($spot['added_by_name']): ?><p class="small muted">Suggested by @<?= e($spot['added_by_name']) ?> · added to Khau Galli by an admin</p><?php endif; ?>
      </aside>
    </div>
  </div>
</main>

<script>
var SPOT = <?= $spot_id ?>;
function post(url, data){ var b = new FormData(); for (var k in data) b.append(k, data[k]); return fetch(url, { method: 'POST', body: b }).then(function(r){ return r.json(); }); }

function toggleFav(){
  post('toggle_favourite.php', { spot_id: SPOT }).then(function(d){
    if (!d.success) return;
    var on = d.action === 'added', b = document.getElementById('favBtn');
    b.classList.toggle('on', on); b.setAttribute('aria-pressed', on);
    b.querySelector('span').textContent = on ? 'Saved' : 'Save';
    showToast(on ? 'Saved to favourites' : 'Removed from favourites');
  });
}
function toggleCheckin(){
  post('checkin.php', { spot_id: SPOT }).then(function(d){
    if (!d.success) return;
    var on = d.action === 'added', b = document.getElementById('visitBtn');
    b.classList.toggle('on', on); b.setAttribute('aria-pressed', on);
    b.querySelector('span').textContent = on ? 'Visited' : 'Check in';
    showToast(on ? (d.trail_complete ? 'Trail complete! Stamp collected.' : 'Checked in. Stamp added to your passport.') : 'Check-in removed');
  });
}
function shareLink(){
  if (navigator.share) { navigator.share({ title: document.title, url: location.href }).catch(function(){}); return; }
  navigator.clipboard.writeText(location.href).then(function(){ showToast('Link copied'); });
}
function previewPhoto(input){
  var p = document.getElementById('photoPreview');
  if (!input.files || !input.files[0]) return;
  if (input.files[0].size > 1.5 * 1024 * 1024) { showToast('Please choose a photo under 1.5 MB'); input.value = ''; p.style.display = 'none'; return; }
  var r = new FileReader(); r.onload = function(e){ p.src = e.target.result; p.style.display = 'block'; }; r.readAsDataURL(input.files[0]);
}
// star rating input
(function(){
  var btns = document.querySelectorAll('#starInput button'), input = document.getElementById('ratingInput');
  function paint(n, cls){ btns.forEach(function(x, j){ x.classList.toggle(cls, j < n); }); }
  btns.forEach(function(b, i){
    b.addEventListener('click', function(){ input.value = i + 1; paint(i + 1, 'on'); btns.forEach(function(x, j){ x.setAttribute('aria-checked', j === i); }); });
    b.addEventListener('mouseenter', function(){ paint(i + 1, 'hover'); });
    b.addEventListener('mouseleave', function(){ paint(0, 'hover'); });
  });
})();
<?php if (isset($_GET['posted'])): ?>window.addEventListener('load', function(){ showToast('Your review is up. Thanks!'); });<?php endif; ?>
</script>

<?php include 'partials/bottom.php'; ?>
