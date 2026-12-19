<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
$user   = requireLogin();
$userId = (int)$user['id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $public = (int)!empty($_POST['is_public']);
    if (!csrf_ok())                                         $errors['form'] = 'Your session expired. Please try again.';
    elseif (mb_strlen($name) < 3 || mb_strlen($name) > 120) $errors['name'] = 'Give your trail a name (3 to 120 characters).';
    elseif (mb_strlen($desc) > 500)                         $errors['description'] = 'Please keep the description under 500 characters.';
    else {
        $stmt = $conn->prepare("SELECT COUNT(*) AS n FROM user_trails WHERE user_id = ?");
        $stmt->bind_param("i", $userId); $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()['n'] >= 30) $errors['form'] = 'You can have up to 30 trails.';
        $stmt->close();
    }
    if (!$errors) {
        $stmt = $conn->prepare("INSERT INTO user_trails (user_id, name, description, is_public) VALUES (?,?,?,?)");
        $stmt->bind_param("issi", $userId, $name, $desc, $public);
        $stmt->execute();
        $newId = (int)$conn->insert_id;
        // Started from a spot page? Put that spot in straight away.
        $first = (int)($_POST['first_spot'] ?? 0);
        if ($first) {
            $stmt = $conn->prepare("INSERT IGNORE INTO user_trail_spots (user_trail_id, spot_id, position) SELECT ?, id, 1 FROM food_spots WHERE id = ?");
            $stmt->bind_param("ii", $newId, $first); $stmt->execute();
        }
        header("Location: user-trail.php?id=$newId&new=1");
        exit();
    }
}

$stmt = $conn->prepare("SELECT ut.*, COUNT(uts.id) AS stops,
          GROUP_CONCAT(fs.name ORDER BY uts.position SEPARATOR ' → ') AS route
        FROM user_trails ut
        LEFT JOIN user_trail_spots uts ON uts.user_trail_id = ut.id
        LEFT JOIN food_spots fs ON fs.id = uts.spot_id
        WHERE ut.user_id = ? GROUP BY ut.id ORDER BY ut.created_at DESC, ut.id DESC");
$stmt->bind_param("i", $userId);
$stmt->execute();
$trails = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$firstSpot = (int)($_GET['spot'] ?? 0);
$blocks = ['block-rani', 'block-tangerine', 'block-neel', 'block-marigold'];

$pageTitle = 'My trails';
$activeNav = '';
include 'partials/top.php';
?>
<style>
.mt { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: 28px; align-items: start; }
.mt-card .card-head { padding: 16px 20px; }
.mt-card .route { color: var(--muted); font-size: .9rem; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
@media (max-width: 900px) { .mt { grid-template-columns: 1fr; } .mt aside { order: -1; } }
</style>

<main class="page">
  <div class="wrap">
    <header class="page-hero">
      <p class="label">Your own routes</p>
      <h1>My trails</h1>
      <p class="lead">Make a trail from any spots on Khau Galli, like a playlist for food. Share it with friends, or keep it to yourself.</p>
    </header>

    <?php if (isset($errors['form'])): ?><div class="alert alert-err" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>

    <div class="mt" style="margin-top:20px">
      <section>
        <?php if (!$trails): ?>
          <div class="empty"><?= icon('map') ?><h3>No trails yet</h3><p>Start one on the right, then add stops from any spot page.</p></div>
        <?php else: ?>
          <div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(240px,1fr))">
            <?php foreach ($trails as $i => $t): ?>
            <a class="card mt-card" href="user-trail.php?id=<?= (int)$t['id'] ?>">
              <div class="card-head <?= $blocks[$i % 4] ?>">
                <p class="label"><?= $t['is_public'] ? 'Public' : 'Only you' ?><?= $t['featured'] ? ' · Featured' : '' ?></p>
                <h3><?= e($t['name']) ?></h3>
              </div>
              <div class="card-body">
                <p class="route"><?= $t['route'] ? e($t['route']) : 'No stops yet' ?></p>
              </div>
              <div class="card-foot"><span class="tag"><?= (int)$t['stops'] ?> stop<?= $t['stops'] == 1 ? '' : 's' ?></span><span class="small" style="font-weight:700">Open →</span></div>
            </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <aside>
        <form class="panel" method="post" action="my-trails.php">
          <?= csrf_field() ?>
          <?php if ($firstSpot): ?><input type="hidden" name="first_spot" value="<?= $firstSpot ?>"><?php endif; ?>
          <h3 style="margin-bottom:14px">Start a new trail</h3>
          <div class="field">
            <label for="name">Name</label>
            <input id="name" name="name" value="<?= e($_POST['name'] ?? '') ?>" placeholder="e.g. Sunday chai and bun maska" required <?= $firstSpot ? 'autofocus' : '' ?>>
            <?= isset($errors['name']) ? '<p class="hint bad">' . e($errors['name']) . '</p>' : '' ?>
          </div>
          <div class="field">
            <label for="description">What's it for? <span class="muted" style="font-weight:500">(optional)</span></label>
            <textarea id="description" name="description" maxlength="500" style="min-height:80px" placeholder="Best on a rainy evening…"><?= e($_POST['description'] ?? '') ?></textarea>
          </div>
          <label class="check" style="margin-bottom:16px"><input type="checkbox" name="is_public" value="1" checked> Anyone can see it</label>
          <button class="btn btn-primary btn-block" type="submit">Create trail</button>
          <?php if ($firstSpot): ?><p class="hint">The spot you came from will be the first stop.</p><?php endif; ?>
        </form>
      </aside>
    </div>
  </div>
</main>

<?php include 'partials/bottom.php'; ?>
