<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
$user   = requireLogin();
$userId = (int)$user['id'];
$id     = (int)($_GET['id'] ?? $_POST['trail_id'] ?? 0);

$stmt = $conn->prepare("SELECT ut.*, u.username, u.name AS owner_name FROM user_trails ut JOIN users u ON u.id = ut.user_id WHERE ut.id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$trail = $stmt->get_result()->fetch_assoc();
$stmt->close();

$isOwner = $trail && (int)$trail['user_id'] === $userId;
if (!$trail || (!$trail['is_public'] && !$isOwner)) {
    http_response_code(404); $pageTitle = 'Trail not found'; include 'partials/top.php'; ?>
    <main class="page"><div class="wrap" style="padding-top:48px"><div class="empty"><?= icon('map') ?><h3>This trail doesn't exist or is private</h3><a class="btn btn-outline" href="trails.php">See trails</a></div></div></main>
    <?php include 'partials/bottom.php'; exit();
}

// ---------- owner actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = $_POST['back'] ?? '';
    $back = preg_match('#^spot-details\.php\?id=\d+$#', $back) ? $back : "user-trail.php?id=$id";
    if (!$isOwner || !csrf_ok()) { $_SESSION['notice'] = 'That didn\'t work. Please try again.'; header("Location: $back"); exit(); }

    $action = $_POST['action'] ?? '';
    $spot   = (int)($_POST['spot_id'] ?? 0);
    if ($action === 'add_spot' && $spot) {
        $stmt = $conn->prepare("SELECT COUNT(*) AS n FROM user_trail_spots WHERE user_trail_id = ?");
        $stmt->bind_param("i", $id); $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()['n'] >= 15) { $_SESSION['notice'] = 'A trail can have up to 15 stops.'; }
        else {
            $stmt = $conn->prepare("INSERT IGNORE INTO user_trail_spots (user_trail_id, spot_id, position)
                SELECT ?, fs.id, COALESCE((SELECT MAX(position) FROM user_trail_spots WHERE user_trail_id = ?), 0) + 1 FROM food_spots fs WHERE fs.id = ?");
            $stmt->bind_param("iii", $id, $id, $spot); $stmt->execute();
            $_SESSION['notice'] = $stmt->affected_rows ? 'Added to ' . $trail['name'] . '.' : 'That spot is already on this trail.';
        }
    } elseif ($action === 'remove_spot') {
        $stmt = $conn->prepare("DELETE FROM user_trail_spots WHERE user_trail_id = ? AND spot_id = ?");
        $stmt->bind_param("ii", $id, $spot); $stmt->execute();
    } elseif ($action === 'move' && in_array($_POST['dir'] ?? '', ['up', 'down'], true)) {
        $rows = $conn->query("SELECT spot_id FROM user_trail_spots WHERE user_trail_id = $id ORDER BY position, id")->fetch_all(MYSQLI_ASSOC);
        $order = array_map('intval', array_column($rows, 'spot_id'));
        $i = array_search($spot, $order, true);
        $j = $_POST['dir'] === 'up' ? $i - 1 : $i + 1;
        if ($i !== false && isset($order[$j])) { [$order[$i], $order[$j]] = [$order[$j], $order[$i]]; }
        $upd = $conn->prepare("UPDATE user_trail_spots SET position = ? WHERE user_trail_id = ? AND spot_id = ?");
        foreach ($order as $pos => $sid) { $p = $pos + 1; $upd->bind_param("iii", $p, $id, $sid); $upd->execute(); }
    } elseif ($action === 'update') {
        $name = trim($_POST['name'] ?? ''); $desc = mb_substr(trim($_POST['description'] ?? ''), 0, 500); $pub = (int)!empty($_POST['is_public']);
        if (mb_strlen($name) >= 3 && mb_strlen($name) <= 120) {
            $stmt = $conn->prepare("UPDATE user_trails SET name = ?, description = ?, is_public = ? WHERE id = ?");
            $stmt->bind_param("ssii", $name, $desc, $pub, $id); $stmt->execute();
            $_SESSION['notice'] = 'Trail updated.';
        } else { $_SESSION['notice'] = 'The name needs 3 to 120 characters.'; }
    } elseif ($action === 'delete') {
        $stmt = $conn->prepare("DELETE FROM user_trails WHERE id = ?");
        $stmt->bind_param("i", $id); $stmt->execute();
        header("Location: my-trails.php"); exit();
    }
    header("Location: $back");
    exit();
}
$notice = $_SESSION['notice'] ?? null;
unset($_SESSION['notice']);

$stmt = $conn->prepare("SELECT fs.id, fs.name, fs.area, fs.type, fs.diet_tags, fs.price_range, fs.latitude, fs.longitude, t.city,
          (SELECT GROUP_CONCAT(dish_name ORDER BY id SEPARATOR ', ') FROM dishes d WHERE d.spot_id = fs.id) AS dishes,
          (SELECT COUNT(*) FROM checkins c WHERE c.spot_id = fs.id AND c.user_id = ?) AS visited
        FROM user_trail_spots uts JOIN food_spots fs ON fs.id = uts.spot_id JOIN trails t ON t.id = fs.trail_id
        WHERE uts.user_trail_id = ? ORDER BY uts.position, uts.id");
$stmt->bind_param("ii", $userId, $id);
$stmt->execute();
$stops = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$routeUrl = walkRouteUrl($stops);
$cities = array_unique(array_column($stops, 'city'));

$allSpots = [];
if ($isOwner) {
    $inTrail = array_column($stops, 'id');
    foreach ($conn->query("SELECT fs.id, fs.name, fs.area, t.city FROM food_spots fs JOIN trails t ON t.id = fs.trail_id ORDER BY t.city, fs.name")->fetch_all(MYSQLI_ASSOC) as $s) {
        if (!in_array($s['id'], $inTrail)) $allSpots[$s['city']][] = $s;
    }
}

$pageTitle = $trail['name'];
$activeNav = 'trails';
include 'partials/top.php';
?>
<style>
.move { display: flex; flex-direction: column; gap: 2px; }
.move button { width: 30px; height: 26px; border: 1.5px solid var(--line-strong); border-radius: 6px; background: var(--surface); cursor: pointer; font-weight: 800; line-height: 1; }
.move button:disabled { opacity: .35; cursor: default; }
.stop-actions { display: flex; gap: 8px; align-items: center; }
</style>

<main class="page">
  <div class="wrap">
    <div style="padding:28px 0 18px"><a class="crumb" href="<?= $isOwner ? 'my-trails.php' : 'trails.php#community' ?>"><?= icon('arrow') ?> <?= $isOwner ? 'My trails' : 'Trails' ?></a></div>

    <?php if (isset($_GET['new'])): ?><div class="alert alert-ok">Trail created. Add stops below, or tap <strong>Add to my trail</strong> on any spot page.</div><?php endif; ?>
    <?php if ($notice): ?><div class="alert alert-info" role="status"><?= e($notice) ?></div><?php endif; ?>

    <section class="trail-hero block-neel">
      <div>
        <p class="label">A trail by @<?= e($trail['username']) ?><?= $trail['is_public'] ? '' : ' · Only you can see this' ?><?= $trail['featured'] ? ' · Featured' : '' ?></p>
        <h1><?= e($trail['name']) ?></h1>
        <?php if ($trail['description']): ?><p><?= e($trail['description']) ?></p><?php endif; ?>
        <div class="meta"><span><?= icon('food') ?> <?= count($stops) ?> stop<?= count($stops) === 1 ? '' : 's' ?></span><?php if ($cities): ?><span><?= icon('pin') ?> <?= e(implode(', ', $cities)) ?></span><?php endif; ?></div>
      </div>
      <div class="actions">
        <?php if ($routeUrl): ?><a class="btn btn-light" href="<?= e($routeUrl) ?>" target="_blank" rel="noopener"><?= icon('nav') ?> Walk this trail</a><?php endif; ?>
        <?php if ($trail['is_public']): ?><button class="btn btn-outline" onclick="shareLink()"><?= icon('share') ?> Share</button><?php endif; ?>
      </div>
    </section>

    <div class="detail" style="margin-top:28px">
      <section>
        <h2 style="margin-bottom:14px">Stops</h2>
        <?php if (!$stops): ?>
          <div class="empty"><?= icon('food') ?><h3>No stops yet</h3><p><?= $isOwner ? 'Pick a spot on the right to add your first stop.' : 'The owner hasn\'t added any stops yet.' ?></p></div>
        <?php else: ?>
          <div class="spot-list">
          <?php foreach ($stops as $i => $s): ?>
            <article class="card spot-row">
              <span class="spot-num <?= $s['visited'] ? 'done' : '' ?>"><?= $s['visited'] ? icon('check') : $i + 1 ?></span>
              <div>
                <h3><a href="spot-details.php?id=<?= (int)$s['id'] ?>" style="text-decoration:none"><?= e($s['name']) ?></a></h3>
                <p class="small muted" style="margin-bottom:8px"><?= e($s['area']) ?>, <?= e($s['city']) ?><?= $s['dishes'] ? ' · Try: ' . e($s['dishes']) : '' ?></p>
                <div class="tags"><?= typeTag($s['type']) ?><?= dietTagsHtml($s['diet_tags']) ?><?php if ($s['price_range']): ?><span class="tag tag-cost"><?= e($s['price_range']) ?></span><?php endif; ?></div>
              </div>
              <?php if ($isOwner): ?>
              <div class="stop-actions">
                <form method="post" class="move">
                  <?= csrf_field() ?><input type="hidden" name="action" value="move"><input type="hidden" name="trail_id" value="<?= $id ?>"><input type="hidden" name="spot_id" value="<?= (int)$s['id'] ?>">
                  <button name="dir" value="up" aria-label="Move up" <?= $i === 0 ? 'disabled' : '' ?>>↑</button>
                  <button name="dir" value="down" aria-label="Move down" <?= $i === count($stops) - 1 ? 'disabled' : '' ?>>↓</button>
                </form>
                <form method="post">
                  <?= csrf_field() ?><input type="hidden" name="action" value="remove_spot"><input type="hidden" name="trail_id" value="<?= $id ?>"><input type="hidden" name="spot_id" value="<?= (int)$s['id'] ?>">
                  <button class="btn btn-sm btn-quiet btn-danger">Remove</button>
                </form>
              </div>
              <?php else: ?>
                <a class="btn btn-sm btn-outline" href="spot-details.php?id=<?= (int)$s['id'] ?>">View spot</a>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <?php if ($isOwner): ?>
      <aside class="side">
        <form class="panel" method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="add_spot"><input type="hidden" name="trail_id" value="<?= $id ?>">
          <h3 style="margin-bottom:12px">Add a stop</h3>
          <select name="spot_id" required aria-label="Spot">
            <option value="">Choose a spot</option>
            <?php foreach ($allSpots as $city => $list): ?>
              <optgroup label="<?= e($city) ?>"><?php foreach ($list as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?> · <?= e($s['area']) ?></option><?php endforeach; ?></optgroup>
            <?php endforeach; ?>
          </select>
          <button class="btn btn-primary btn-block" style="margin-top:12px">Add stop</button>
          <p class="hint">Can't find a place? <a href="suggest.php">Suggest it</a> and it can join your trail once it's approved.</p>
        </form>

        <form class="panel" method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="trail_id" value="<?= $id ?>">
          <h3 style="margin-bottom:12px">Trail details</h3>
          <div class="field"><label for="tn">Name</label><input id="tn" name="name" value="<?= e($trail['name']) ?>" required></div>
          <div class="field"><label for="td">Description</label><textarea id="td" name="description" maxlength="500" style="min-height:70px"><?= e($trail['description']) ?></textarea></div>
          <label class="check" style="margin-bottom:14px"><input type="checkbox" name="is_public" value="1" <?= $trail['is_public'] ? 'checked' : '' ?>> Anyone can see it</label>
          <button class="btn btn-outline btn-block">Save</button>
        </form>

        <form method="post" onsubmit="return confirm('Delete this trail? This can\'t be undone.')">
          <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="trail_id" value="<?= $id ?>">
          <button class="btn btn-quiet btn-danger"><?= icon('trash') ?> Delete trail</button>
        </form>
      </aside>
      <?php endif; ?>
    </div>
  </div>
</main>

<script>
function shareLink(){
  if (navigator.share) { navigator.share({ title: document.title, url: location.href.split('&')[0] }).catch(function(){}); return; }
  navigator.clipboard.writeText(location.href.split('&')[0]).then(function(){ showToast('Link copied'); });
}
</script>

<?php include 'partials/bottom.php'; ?>
