<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
$user   = requireLogin();
$userId = (int)$user['id'];
$errors = [];
$old    = ['name' => '', 'area' => '', 'city' => 'Mumbai', 'maps_url' => '', 'type' => 'both', 'diet' => [], 'price' => '', 'dishes' => '', 'note' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = [
        'name' => trim($_POST['name'] ?? ''), 'area' => trim($_POST['area'] ?? ''), 'city' => trim($_POST['city'] ?? '') ?: 'Mumbai',
        'maps_url' => trim($_POST['maps_url'] ?? ''), 'type' => $_POST['type'] ?? 'both', 'diet' => (array)($_POST['diet'] ?? []),
        'price' => trim($_POST['price'] ?? ''), 'dishes' => trim($_POST['dishes'] ?? ''), 'note' => trim($_POST['note'] ?? ''),
    ];
    $host = parse_url($old['maps_url'], PHP_URL_HOST) ?: '';

    if (!csrf_ok())                                                   $errors['form'] = 'Your session expired. Please try again.';
    if (mb_strlen($old['name']) < 2 || mb_strlen($old['name']) > 120) $errors['name'] = 'Please enter the place\'s name.';
    if ($old['area'] === '')                                          $errors['area'] = 'Which area is it in?';
    if (!preg_match("/^[\p{L} .'-]{2,60}$/u", $old['city']))          $errors['city'] = 'Please enter a city name.';
    if (!str_starts_with(strtolower($old['maps_url']), 'https://') || !isGoogleMapsHost($host)) $errors['maps_url'] = 'Paste the link from Google Maps (Share → Copy link).';
    if (!in_array($old['type'], ['veg', 'nonveg', 'both'], true))     $old['type'] = 'both';
    if ($old['dishes'] === '')                                        $errors['dishes'] = 'What should people order here?';
    if (mb_strlen($old['note']) > 500)                                $errors['note'] = 'Please keep it under 500 characters.';

    if (!$errors) {
        $stmt = $conn->prepare("SELECT COUNT(*) AS n FROM spot_suggestions WHERE user_id = ? AND status = 'pending'");
        $stmt->bind_param("i", $userId); $stmt->execute();
        if ($stmt->get_result()->fetch_assoc()['n'] >= 10) $errors['form'] = 'You have 10 suggestions waiting already. Please wait until they\'re reviewed.';
        $stmt->close();

        $stmt = $conn->prepare("SELECT 1 FROM food_spots WHERE name = ? UNION SELECT 1 FROM spot_suggestions WHERE name = ? AND status = 'pending' LIMIT 1");
        $stmt->bind_param("ss", $old['name'], $old['name']); $stmt->execute();
        if ($stmt->get_result()->num_rows) $errors['name'] = 'This place is already on Khau Galli or waiting for review.';
        $stmt->close();
    }

    if (!$errors) {
        $loc = lookupMapsLink($old['maps_url']);
        $lat = $loc['lat'] ?? null; $lng = $loc['lng'] ?? null;
        $diet = cleanDietTags($old['diet']);
        $stmt = $conn->prepare("INSERT INTO spot_suggestions (user_id, name, area, city, maps_url, latitude, longitude, type, diet_tags, price_range, dishes, note) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->bind_param("issssddsssss", $userId, $old['name'], $old['area'], $old['city'], $old['maps_url'], $lat, $lng, $old['type'], $diet, $old['price'], $old['dishes'], $old['note']);
        $stmt->execute();
        $stmt->close();
        $_SESSION['notice'] = 'Thanks! ' . $old['name'] . ' is waiting for review. It will appear on Khau Galli once it\'s approved.';
        header('Location: suggest.php#mine');
        exit();
    }
}
$notice = $_SESSION['notice'] ?? null;
unset($_SESSION['notice']);

$stmt = $conn->prepare("SELECT s.*, fs.id AS live_id FROM spot_suggestions s LEFT JOIN food_spots fs ON fs.id = s.spot_id WHERE s.user_id = ? ORDER BY s.created_at DESC, s.id DESC");
$stmt->bind_param("i", $userId);
$stmt->execute();
$mine = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$cities = array_column($conn->query("SELECT DISTINCT city FROM trails ORDER BY city")->fetch_all(MYSQLI_ASSOC), 'city');

function ferr(array $errors, string $k): string { return isset($errors[$k]) ? '<p class="hint bad">' . e($errors[$k]) . '</p>' : ''; }

$pageTitle = 'Suggest a spot';
$activeNav = 'suggest';
include 'partials/top.php';
?>
<style>
.suggest { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 28px; align-items: start; }
.how ol { padding-left: 20px; display: grid; gap: 10px; margin-top: 10px; }
.mine-row { display: grid; grid-template-columns: 1fr auto; gap: 12px; align-items: center; padding: 16px 20px; }
@media (max-width: 900px) { .suggest { grid-template-columns: 1fr; } }
</style>

<main class="page">
  <div class="wrap">
    <header class="page-hero">
      <p class="label">Know a place?</p>
      <h1>Suggest a spot</h1>
      <p class="lead">Add a place you love, anywhere in India. Once an admin checks it, it goes live for everyone.</p>
    </header>

    <?php if ($notice): ?><div class="alert alert-ok" role="status"><?= e($notice) ?></div><?php endif; ?>
    <?php if (isset($errors['form'])): ?><div class="alert alert-err" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>

    <div class="suggest" style="margin-top:20px">
      <form class="panel" method="post" action="suggest.php" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label for="maps_url">Google Maps link</label>
          <input type="url" id="maps_url" name="maps_url" value="<?= e($old['maps_url']) ?>" placeholder="https://maps.app.goo.gl/…" required>
          <?= isset($errors['maps_url'])
              ? '<p class="hint bad" id="mapsHint">' . e($errors['maps_url']) . '</p>'
              : '<p class="hint" id="mapsHint">In Google Maps, open the place, tap <strong>Share</strong>, then <strong>Copy link</strong>, and paste it here. We read the location from it.</p>' ?>
        </div>
        <div class="form-grid">
          <div class="field"><label for="name">Name of the place</label><input id="name" name="name" value="<?= e($old['name']) ?>" required><?= ferr($errors, 'name') ?></div>
          <div class="field"><label for="area">Area</label><input id="area" name="area" value="<?= e($old['area']) ?>" placeholder="e.g. Bandra West" required><?= ferr($errors, 'area') ?></div>
          <div class="field"><label for="city">City</label><input id="city" name="city" value="<?= e($old['city']) ?>" list="cityList" required><datalist id="cityList"><?php foreach ($cities as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist><?= ferr($errors, 'city') ?></div>
          <div class="field"><label for="price">Price per person</label><input id="price" name="price" value="<?= e($old['price']) ?>" placeholder="₹100-250"></div>
        </div>
        <div class="field"><label for="dishes">Must-try dishes</label><input id="dishes" name="dishes" value="<?= e($old['dishes']) ?>" placeholder="Separate with commas: Kheema pav, Bun maska" required><?= ferr($errors, 'dishes') ?></div>

        <div class="field">
          <label>Food</label>
          <div class="check-row" role="radiogroup">
            <?php foreach (['veg' => 'Pure veg', 'nonveg' => 'Non-veg', 'both' => 'Veg and non-veg'] as $v => $l): ?>
              <label class="check"><input type="radio" name="type" value="<?= $v ?>" <?= $old['type'] === $v ? 'checked' : '' ?>> <?= $l ?></label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="field">
          <label>Also good for <span class="muted" style="font-weight:500">(optional)</span></label>
          <div class="check-row">
            <?php foreach (DIET_TAGS as $v => $l): ?>
              <label class="check"><input type="checkbox" name="diet[]" value="<?= $v ?>" <?= in_array($v, $old['diet'], true) ? 'checked' : '' ?>> <?= $l ?></label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="field"><label for="note">Why should people go? <span class="muted" style="font-weight:500">(optional)</span></label><textarea id="note" name="note" maxlength="500" placeholder="Best time to go, what makes it special…"><?= e($old['note']) ?></textarea><?= ferr($errors, 'note') ?></div>
        <button class="btn btn-primary" type="submit">Send for review</button>
      </form>

      <aside class="side">
        <div class="panel how block-marigold" style="border:0">
          <h3>How it works</h3>
          <ol>
            <li>You paste the Google Maps link and tell us what to order.</li>
            <li>An admin checks the details.</li>
            <li>It goes live and joins a trail. You get credit on the spot page.</li>
          </ol>
        </div>
      </aside>
    </div>

    <section class="section" id="mine">
      <div class="section-head"><h2>Your suggestions</h2><span class="muted small"><?= count($mine) ?> sent</span></div>
      <?php if (!$mine): ?>
        <div class="empty"><?= icon('pin') ?><h3>Nothing yet</h3><p>Your first suggestion will show up here with its status.</p></div>
      <?php else: ?>
        <div class="spot-list">
          <?php foreach ($mine as $s): ?>
          <article class="card mine-row">
            <div>
              <h3><?= e($s['name']) ?></h3>
              <p class="small muted"><?= e($s['area']) ?>, <?= e($s['city']) ?> · sent <?= date('j M', strtotime($s['created_at'])) ?></p>
              <?php if ($s['status'] === 'rejected' && $s['admin_note']): ?><p class="small" style="margin-top:6px"><strong>Note from admin:</strong> <?= e($s['admin_note']) ?></p><?php endif; ?>
            </div>
            <div class="row">
              <span class="tag status-<?= e($s['status']) ?>"><?= ['pending' => 'Waiting for review', 'approved' => 'Live', 'rejected' => 'Not added'][$s['status']] ?></span>
              <?php if ($s['live_id']): ?><a class="btn btn-sm btn-outline" href="spot-details.php?id=<?= (int)$s['live_id'] ?>">View</a><?php endif; ?>
            </div>
          </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
</main>

<script>
// Read the place's name and location from the pasted link, so the form fills itself in
(function(){
  var input = document.getElementById('maps_url'), hint = document.getElementById('mapsHint'), name = document.getElementById('name'), t;
  if (!input || !hint) return;
  input.addEventListener('input', function(){
    clearTimeout(t);
    var v = input.value.trim();
    if (!/^https:\/\//i.test(v)) return;
    t = setTimeout(function(){
      hint.className = 'hint'; hint.textContent = 'Reading the link…';
      fetch('maps-lookup.php?url=' + encodeURIComponent(v)).then(function(r){ return r.json(); }).then(function(d){
        if (d.name && !name.value) name.value = d.name;
        if (d.ok) { hint.className = 'hint ok'; hint.textContent = 'Location found (' + (+d.lat).toFixed(4) + ', ' + (+d.lng).toFixed(4) + ').'; }
        else { hint.className = 'hint'; hint.textContent = 'Couldn\'t read the location from this link, but you can still send it. An admin will add it.'; }
      }).catch(function(){ hint.className = 'hint'; hint.textContent = ''; });
    }, 500);
  });
})();
</script>

<?php include 'partials/bottom.php'; ?>
