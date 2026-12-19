<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
$user    = requireLogin();
$user_id = (int)$user['id'];
$tab     = in_array($_GET['tab'] ?? '', ['reviews', 'ratings', 'account'], true) ? $_GET['tab'] : 'reviews';
$notice  = $_SESSION['notice'] ?? null;
unset($_SESSION['notice']);
$errors  = [];

// ---------- actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $errors['form'] = 'Your session expired. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'delete_review') {
            $rid = (int)($_POST['review_id'] ?? 0);
            $stmt = $conn->prepare("DELETE FROM reviews WHERE id = ? AND user_id = ?"); // only your own
            $stmt->bind_param("ii", $rid, $user_id);
            $stmt->execute();
            $_SESSION['notice'] = $stmt->affected_rows ? 'Review deleted.' : 'That review could not be found.';
            $stmt->close();
            header("Location: profile.php?tab=reviews"); exit();
        }

        if ($action === 'update_name') {
            $tab  = 'account';
            $name = trim($_POST['name'] ?? '');
            if (!preg_match("/^[\p{L} .'-]{2,100}$/u", $name)) {
                $errors['name'] = 'Please enter your name (letters only).';
            } else {
                $stmt = $conn->prepare("UPDATE users SET name = ? WHERE id = ?");
                $stmt->bind_param("si", $name, $user_id);
                $stmt->execute();
                $stmt->close();
                $_SESSION['user']['name'] = $name;
                $_SESSION['notice'] = 'Name updated.';
                header("Location: profile.php?tab=account"); exit();
            }
        }

        if ($action === 'change_password') {
            $tab = 'account';
            $current = $_POST['current'] ?? '';
            $new     = $_POST['new'] ?? '';
            $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $hash = $stmt->get_result()->fetch_assoc()['password'] ?? '';
            $stmt->close();
            if (!password_verify($current, $hash))      $errors['current'] = 'That isn\'t your current password.';
            elseif (strlen($new) < 8)                   $errors['new'] = 'Use at least 8 characters.';
            elseif ($new !== ($_POST['confirm'] ?? '')) $errors['confirm'] = 'The new passwords don\'t match.';
            else {
                $h = password_hash($new, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->bind_param("si", $h, $user_id);
                $stmt->execute();
                $stmt->close();
                $_SESSION['notice'] = 'Password changed.';
                header("Location: profile.php?tab=account"); exit();
            }
        }
    }
}

// ---------- data ----------
$stmt = $conn->prepare("SELECT name, username, email, role, created_at FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$profile = $stmt->get_result()->fetch_assoc();
$stmt->close();

$stmt = $conn->prepare("SELECT r.id, r.rating, r.review_text, r.photo_url, r.created_at, fs.name AS spot_name, fs.id AS spot_id
    FROM reviews r JOIN food_spots fs ON r.spot_id = fs.id WHERE r.user_id = ? ORDER BY r.created_at DESC, r.id DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$myReviews = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare("SELECT tr.rating, t.name AS trail_name, t.id AS trail_id, t.area
    FROM trail_ratings tr JOIN trails t ON tr.trail_id = t.id WHERE tr.user_id = ? ORDER BY tr.rating DESC, t.name");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$myRatings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare("SELECT
    (SELECT COUNT(*) FROM checkins   WHERE user_id = ?) AS stamps,
    (SELECT COUNT(*) FROM favourites WHERE user_id = ?) AS saved");
$stmt->bind_param("ii", $user_id, $user_id);
$stmt->execute();
$counts = $stmt->get_result()->fetch_assoc();
$stmt->close();

function err(array $errors, string $k): string {
    return isset($errors[$k]) ? '<p class="small" style="color:var(--rani-dk);margin-top:6px;font-weight:600">' . e($errors[$k]) . '</p>' : '';
}

$pageTitle = 'Your profile';
$activeNav = '';
include 'partials/top.php';
?>
<style>
.profile-head { display: flex; gap: 22px; align-items: center; padding: 40px 0 28px; flex-wrap: wrap; }
.profile-head .avatar { width: 84px; height: 84px; font-family: var(--brand); font-size: 2.4rem; background: var(--marigold); }
.profile-head h1 { font-size: clamp(2rem, 4vw, 2.8rem); margin-bottom: 2px; }
.my-review { display: grid; grid-template-columns: 1fr auto; gap: 12px; padding: 18px 20px; }
.my-review h3 a { text-decoration: none; }
.account { display: grid; gap: 20px; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); align-items: start; }
.danger-link { color: var(--rani-dk); }
</style>

<main class="page">
  <div class="wrap">
    <header class="profile-head">
      <span class="avatar"><?= initial($profile['name']) ?></span>
      <div>
        <h1><?= e($profile['name']) ?></h1>
        <p class="muted">@<?= e($profile['username']) ?> · Eating since <?= date('M Y', strtotime($profile['created_at'])) ?><?= $profile['role'] === 'admin' ? ' · Admin' : '' ?></p>
      </div>
    </header>

    <div class="stats">
      <a class="stat block-rani" href="food-passport.php" style="text-decoration:none"><div class="num"><?= (int)$counts['stamps'] ?></div><p class="label">Passport stamps</p></a>
      <a class="stat block-tangerine" href="?tab=reviews" style="text-decoration:none"><div class="num"><?= count($myReviews) ?></div><p class="label">Reviews</p></a>
      <a class="stat block-neel" href="?tab=ratings" style="text-decoration:none"><div class="num"><?= count($myRatings) ?></div><p class="label">Trails rated</p></a>
      <a class="stat block-marigold" href="favourites.php" style="text-decoration:none"><div class="num"><?= (int)$counts['saved'] ?></div><p class="label">Saved</p></a>
    </div>

    <nav class="tabs" style="margin-top:36px" aria-label="Profile sections">
      <a class="tab <?= $tab === 'reviews' ? 'active' : '' ?>" href="?tab=reviews" style="text-decoration:none">Your reviews</a>
      <a class="tab <?= $tab === 'ratings' ? 'active' : '' ?>" href="?tab=ratings" style="text-decoration:none">Trail ratings</a>
      <a class="tab <?= $tab === 'account' ? 'active' : '' ?>" href="?tab=account" style="text-decoration:none">Account</a>
    </nav>

    <?php if ($notice): ?><div class="alert alert-ok" role="status"><?= e($notice) ?></div><?php endif; ?>
    <?php if (isset($errors['form'])): ?><div class="alert alert-err" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>

    <?php if ($tab === 'reviews'): ?>
      <?php if (!$myReviews): ?>
        <div class="empty"><?= icon('star') ?><h3>No reviews yet</h3><p>Ate somewhere good? Open the spot and tell people what to order.</p><a class="btn btn-outline" href="trails.php">Find a spot</a></div>
      <?php else: ?>
        <div class="spot-list">
          <?php foreach ($myReviews as $r): ?>
          <article class="card my-review">
            <div>
              <h3><a href="spot-details.php?id=<?= (int)$r['spot_id'] ?>"><?= e($r['spot_name']) ?></a></h3>
              <div class="row" style="margin:4px 0 8px"><?= stars($r['rating']) ?><span class="small muted"><?= date('j M Y', strtotime($r['created_at'])) ?></span></div>
              <p><?= nl2br(e($r['review_text'])) ?></p>
              <?php if (!empty($r['photo_url']) && preg_match('#^data:image/(jpeg|png|webp);base64,#', $r['photo_url'])): ?>
                <img class="review-photo" src="<?= e($r['photo_url']) ?>" alt="Your photo" loading="lazy">
              <?php endif; ?>
            </div>
            <form method="post" onsubmit="return confirm('Delete this review?')">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_review">
              <input type="hidden" name="review_id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-sm btn-quiet danger-link" type="submit"><?= icon('trash') ?> Delete</button>
            </form>
          </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

    <?php elseif ($tab === 'ratings'): ?>
      <?php if (!$myRatings): ?>
        <div class="empty"><?= icon('map') ?><h3>You haven't rated a trail yet</h3><p>Finish a trail, then rate it from the trail page.</p><a class="btn btn-outline" href="trails.php">See trails</a></div>
      <?php else: ?>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Trail</th><th>Area</th><th>Your rating</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($myRatings as $r): ?>
              <tr>
                <td style="font-weight:700"><?= e($r['trail_name']) ?></td>
                <td class="muted"><?= e($r['area']) ?></td>
                <td><?= stars($r['rating']) ?></td>
                <td style="text-align:right"><a class="btn btn-sm btn-outline" href="trail-details.php?id=<?= (int)$r['trail_id'] ?>">Change</a></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

    <?php else: ?>
      <div class="account">
        <form class="panel" method="post" action="profile.php?tab=account">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_name">
          <h3 style="margin-bottom:16px">Your details</h3>
          <div class="field">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" value="<?= e($_POST['name'] ?? $profile['name']) ?>" required>
            <?= err($errors, 'name') ?>
          </div>
          <div class="field">
            <label>Email</label>
            <input type="email" value="<?= e($profile['email']) ?>" disabled>
          </div>
          <div class="field">
            <label>Username</label>
            <input type="text" value="@<?= e($profile['username']) ?>" disabled>
          </div>
          <button class="btn btn-primary" type="submit">Save changes</button>
        </form>

        <form class="panel" method="post" action="profile.php?tab=account">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="change_password">
          <h3 style="margin-bottom:16px">Change password</h3>
          <div class="field"><label for="current">Current password</label><input type="password" id="current" name="current" autocomplete="current-password" required><?= err($errors, 'current') ?></div>
          <div class="field"><label for="new">New password</label><input type="password" id="new" name="new" autocomplete="new-password" minlength="8" required><?= err($errors, 'new') ?></div>
          <div class="field"><label for="confirm">Confirm new password</label><input type="password" id="confirm" name="confirm" autocomplete="new-password" required><?= err($errors, 'confirm') ?></div>
          <button class="btn" type="submit">Update password</button>
        </form>
      </div>
      <p style="margin-top:24px"><a class="btn btn-outline" href="logout.php">Log out</a></p>
    <?php endif; ?>
  </div>
</main>

<?php include 'partials/bottom.php'; ?>
