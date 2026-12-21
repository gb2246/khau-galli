<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
$user = requireLogin();

// Re-check the role in the database on every request
$stmt = $conn->prepare("SELECT role, is_banned FROM users WHERE id = ?");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$me || $me['role'] !== 'admin' || $me['is_banned']) { header("Location: index.php"); exit(); }

$tabs = ['overview' => 'Overview', 'suggestions' => 'Suggestions', 'trails' => 'Trails', 'spots' => 'Spots', 'import' => 'Import', 'seasonal' => 'Seasonal', 'reviews' => 'Reviews', 'users' => 'Users'];


$tab  = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'overview';
$months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

const IMPORT_COLUMNS = ['name', 'trail', 'city', 'area', 'maps_link', 'latitude', 'longitude', 'type', 'diet_tags', 'price', 'dishes', 'opens', 'closes', 'days', 'description'];

// Finds a trail by name in a city, creating it if needed
function trailFor(mysqli $conn, string $name, string $city, string $area = ''): int {
    $stmt = $conn->prepare("SELECT id FROM trails WHERE name = ? AND city = ?");
    $stmt->bind_param("ss", $name, $city); $stmt->execute();
    if ($row = $stmt->get_result()->fetch_assoc()) return (int)$row['id'];
    $slug = slugify($name . '-' . $city);
    $desc = $name === "Community picks · $city" ? "Places suggested by Khau Galli users in $city." : '';
    $stmt = $conn->prepare("INSERT INTO trails (slug, name, area, city, description) VALUES (?,?,?,?,?)");
    $areaVal = $area ?: $city;
    $stmt->bind_param("sssss", $slug, $name, $areaVal, $city, $desc); $stmt->execute();
    return (int)$conn->insert_id;
}

function flash(string $msg, bool $ok = true): void { $_SESSION['flash'] = [$msg, $ok]; }
function slugify(string $s): string { return trim(strtolower(preg_replace('/[^a-z0-9]+/i', '-', $s)), '-'); }
function saveDishes(mysqli $conn, int $spotId, string $csv): void {
    $del = $conn->prepare("DELETE FROM dishes WHERE spot_id = ?");
    $del->bind_param("i", $spotId); $del->execute(); $del->close();
    $ins = $conn->prepare("INSERT INTO dishes (spot_id, dish_name) VALUES (?, ?)");
    foreach (array_filter(array_map('trim', explode(',', $csv))) as $d) { $ins->bind_param("is", $spotId, $d); $ins->execute(); }
    $ins->close();
}

// Downloadable CSV template for bulk import
if (($_GET['template'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="khau-galli-import-template.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel reads ₹ correctly
    fputcsv($out, IMPORT_COLUMNS);
    fputcsv($out, ['Ashok Vada Pav', 'Dadar Vada Pav & Maharashtrian Trail', 'Mumbai', 'Dadar West', 'https://maps.app.goo.gl/…', '19.0213', '72.8424', 'veg', '', '₹30-80', 'Vada pav; Chura pav', '11:00', '21:00', 'Mon-Sat', 'The vada pav stall people queue for.']);
    exit();
}

// ---------- actions (post / redirect / get) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);
    $selfId = (int)$user['id'];

    if (!csrf_ok()) {
        flash('Your session expired. Please try again.', false);
    } elseif ($action === 'save_trail') {
        $name = trim($_POST['name'] ?? ''); $area = trim($_POST['area'] ?? ''); $desc = trim($_POST['desc'] ?? '');
        $cost = trim($_POST['cost'] ?? ''); $dur = trim($_POST['duration'] ?? ''); $city = trim($_POST['city'] ?? '') ?: 'Mumbai';
        if ($name === '' || $area === '' || $desc === '') flash('Name, area and description are required.', false);
        elseif ($id) {
            $stmt = $conn->prepare("UPDATE trails SET name=?, area=?, city=?, description=?, cost=?, duration=? WHERE id=?");
            $stmt->bind_param("ssssssi", $name, $area, $city, $desc, $cost, $dur, $id);
            flash($stmt->execute() ? 'Trail updated.' : 'Update failed.', true);
        } else {
            $slug = slugify($name . ($city !== 'Mumbai' ? "-$city" : ''));
            $stmt = $conn->prepare("INSERT INTO trails (slug, name, area, city, description, cost, duration) VALUES (?,?,?,?,?,?,?)");
            $stmt->bind_param("sssssss", $slug, $name, $area, $city, $desc, $cost, $dur);
            try { $stmt->execute(); flash('Trail added.'); } catch (mysqli_sql_exception $e) { flash('A trail with that name already exists.', false); }
        }
    } elseif ($action === 'delete_trail') {
        $stmt = $conn->prepare("DELETE FROM trails WHERE id = ?"); $stmt->bind_param("i", $id); $stmt->execute();
        flash('Trail and its spots deleted.');
    } elseif ($action === 'save_spot') {
        $f = fn($k) => trim($_POST[$k] ?? '');
        $trailId = (int)$f('trail_id'); $type = in_array($f('type'), ['veg', 'nonveg', 'both'], true) ? $f('type') : 'both';
        $open  = $f('open_time') ?: null;  $close = $f('close_time') ?: null;
        $lat   = $f('latitude')  !== '' ? (float)$f('latitude')  : null;
        $lng   = $f('longitude') !== '' ? (float)$f('longitude') : null;
        $map   = str_starts_with($f('map_src'), 'https://www.google.com/maps/embed') ? $f('map_src') : '';
        $image = filter_var($f('image'), FILTER_VALIDATE_URL) && str_starts_with($f('image'), 'http') ? $f('image') : '';
        $name = $f('name'); $area = $f('area'); $desc = $f('desc'); $price = $f('price'); $days = $f('days');
        $diet = cleanDietTags((array)($_POST['diet'] ?? []));
        $mapsUrl = $f('maps_url');
        if ($mapsUrl !== '' && !isGoogleMapsHost(parse_url($mapsUrl, PHP_URL_HOST) ?: '')) $mapsUrl = '';
        if ($mapsUrl !== '' && $lat === null && ($loc = lookupMapsLink($mapsUrl)) && $loc['lat'] !== null) { $lat = $loc['lat']; $lng = $loc['lng']; }
        if (!$trailId || $name === '' || $area === '' || $desc === '') flash('Trail, name, area and description are required.', false);
        elseif ($lat !== null && ($lat < -90 || $lat > 90 || $lng === null || $lng < -180 || $lng > 180)) flash('Check the latitude and longitude.', false);
        else {
            if ($id) {
                $stmt = $conn->prepare("UPDATE food_spots SET trail_id=?, name=?, area=?, description=?, type=?, diet_tags=?, price_range=?, image_url=?, open_time=?, close_time=?, days_open=?, map_src=?, maps_url=?, latitude=?, longitude=? WHERE id=?");
                $stmt->bind_param("issssssssssssddi", $trailId, $name, $area, $desc, $type, $diet, $price, $image, $open, $close, $days, $map, $mapsUrl, $lat, $lng, $id);
                $stmt->execute();
            } else {
                $slug = slugify($name) . '-' . substr(bin2hex(random_bytes(3)), 0, 5);
                $stmt = $conn->prepare("INSERT INTO food_spots (slug, trail_id, name, area, description, type, diet_tags, price_range, image_url, open_time, close_time, days_open, map_src, maps_url, latitude, longitude) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                $stmt->bind_param("sissssssssssssdd", $slug, $trailId, $name, $area, $desc, $type, $diet, $price, $image, $open, $close, $days, $map, $mapsUrl, $lat, $lng);
                $stmt->execute();
                $id = $conn->insert_id;
            }
            saveDishes($conn, $id, $f('dishes'));
            flash($_POST['id'] ? 'Spot updated.' : 'Spot added.');
        }
    } elseif ($action === 'approve_suggestion') {
        $stmt = $conn->prepare("SELECT * FROM spot_suggestions WHERE id = ? AND status = 'pending'");
        $stmt->bind_param("i", $id); $stmt->execute();
        $sg = $stmt->get_result()->fetch_assoc();
        if (!$sg) { flash('That suggestion was already reviewed.', false); }
        else {
            $f = fn($k) => trim($_POST[$k] ?? '');
            $name = $f('name') ?: $sg['name']; $area = $f('area') ?: $sg['area']; $city = $sg['city'];
            $type = in_array($f('type'), ['veg', 'nonveg', 'both'], true) ? $f('type') : $sg['type'];
            $price = $f('price'); $desc = $f('desc'); $diet = cleanDietTags((array)($_POST['diet'] ?? []));
            $lat = $f('latitude') !== '' ? (float)$f('latitude') : null; $lng = $f('longitude') !== '' ? (float)$f('longitude') : null;
            $trailId = (int)$f('trail_id') ?: trailFor($conn, "Community picks · $city", $city, $city);
            $slug = slugify($name) . '-' . substr(bin2hex(random_bytes(3)), 0, 5);
            $uid = (int)$sg['user_id'];
            $stmt = $conn->prepare("INSERT INTO food_spots (slug, trail_id, name, area, description, type, diet_tags, price_range, maps_url, latitude, longitude, added_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param("sisssssssddi", $slug, $trailId, $name, $area, $desc, $type, $diet, $price, $sg['maps_url'], $lat, $lng, $uid);
            $stmt->execute();
            $spotId = (int)$conn->insert_id;
            saveDishes($conn, $spotId, $f('dishes'));
            $stmt = $conn->prepare("UPDATE spot_suggestions SET status = 'approved', spot_id = ?, reviewed_at = NOW() WHERE id = ?");
            $stmt->bind_param("ii", $spotId, $id); $stmt->execute();
            flash("$name is live.");
        }
    } elseif ($action === 'reject_suggestion') {
        $note = mb_substr(trim($_POST['admin_note'] ?? ''), 0, 255) ?: null;
        $stmt = $conn->prepare("UPDATE spot_suggestions SET status = 'rejected', admin_note = ?, reviewed_at = NOW() WHERE id = ? AND status = 'pending'");
        $stmt->bind_param("si", $note, $id); $stmt->execute();
        flash('Suggestion declined.');
    } elseif ($action === 'import_csv') {
        $file = $_FILES['csv']['tmp_name'] ?? '';
        if (!$file || ($_FILES['csv']['error'] ?? 1) !== UPLOAD_ERR_OK) { flash('Choose a CSV file to import.', false); }
        elseif ($_FILES['csv']['size'] > 1024 * 1024) { flash('That file is too big (1 MB max).', false); }
        else {
            $fh = fopen($file, 'r');
            $head = fgetcsv($fh);
            $head = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))), $head ?: []);
            if (array_diff(['name', 'trail', 'area'], $head)) { flash('The first row must have the column names from the template.', false); }
            else {
                $added = 0; $skipped = []; $line = 1;
                $dupe = $conn->prepare("SELECT 1 FROM food_spots WHERE name = ? AND trail_id = ?");
                while (($row = fgetcsv($fh)) !== false && $line < 501) {
                    $line++;
                    if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) continue;
                    $r = array_combine($head, array_pad(array_slice($row, 0, count($head)), count($head), ''));
                    $r = array_map(fn($v) => trim((string)$v), $r);
                    if ($r['name'] === '' || $r['trail'] === '' || $r['area'] === '') { $skipped[] = "row $line (needs name, trail and area)"; continue; }
                    $city = ($r['city'] ?? '') ?: 'Mumbai';
                    $trailId = trailFor($conn, $r['trail'], $city, $r['area']);
                    $dupe->bind_param("si", $r['name'], $trailId); $dupe->execute();
                    if ($dupe->get_result()->num_rows) { $skipped[] = "row $line (" . $r['name'] . ' is already on that trail)'; continue; }
                    $lat = is_numeric($r['latitude'] ?? '') ? (float)$r['latitude'] : null;
                    $lng = is_numeric($r['longitude'] ?? '') ? (float)$r['longitude'] : null;
                    $maps = $r['maps_link'] ?? '';
                    if ($maps !== '' && !isGoogleMapsHost(parse_url($maps, PHP_URL_HOST) ?: '')) $maps = '';
                    if ($lat === null && $maps !== '' && ($loc = lookupMapsLink($maps)) && $loc['lat'] !== null) { $lat = $loc['lat']; $lng = $loc['lng']; }
                    $type = in_array($r['type'] ?? '', ['veg', 'nonveg', 'both'], true) ? $r['type'] : 'both';
                    $diet = cleanDietTags(str_replace(';', ',', $r['diet_tags'] ?? ''));
                    $open = preg_match('/^\d{1,2}:\d{2}$/', $r['opens'] ?? '') ? $r['opens'] : null;
                    $close = preg_match('/^\d{1,2}:\d{2}$/', $r['closes'] ?? '') ? $r['closes'] : null;
                    $slug = slugify($r['name']) . '-' . substr(bin2hex(random_bytes(3)), 0, 5);
                    $price = $r['price'] ?? ''; $days = $r['days'] ?? ''; $desc = $r['description'] ?? '';
                    $stmt = $conn->prepare("INSERT INTO food_spots (slug, trail_id, name, area, description, type, diet_tags, price_range, open_time, close_time, days_open, maps_url, latitude, longitude) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                    $stmt->bind_param("sissssssssssdd", $slug, $trailId, $r['name'], $r['area'], $desc, $type, $diet, $price, $open, $close, $days, $maps, $lat, $lng);
                    $stmt->execute();
                    saveDishes($conn, (int)$conn->insert_id, str_replace(';', ',', $r['dishes'] ?? ''));
                    $added++;
                }
                fclose($fh);
                $msg = "Imported $added spot" . ($added === 1 ? '' : 's') . '.';
                if ($skipped) $msg .= ' Skipped ' . count($skipped) . ': ' . implode('; ', array_slice($skipped, 0, 5)) . (count($skipped) > 5 ? '…' : '');
                flash($msg, $added > 0);
            }
        }
    } elseif ($action === 'save_pins') {
        $saved = 0;
        $stmt = $conn->prepare("UPDATE food_spots SET latitude = ?, longitude = ? WHERE id = ? AND latitude IS NULL");
        foreach ((array)($_POST['pins'] ?? []) as $pin) {
            $parts = explode(',', (string)$pin);
            if (count($parts) !== 3) continue;
            [$pid, $plat, $plng] = $parts;
            if (!ctype_digit($pid) || !is_numeric($plat) || !is_numeric($plng)) continue;
            $plat = (float)$plat; $plng = (float)$plng; $pid = (int)$pid;
            if ($plat < 6 || $plat > 37 || $plng < 68 || $plng > 98) continue; // must be in India
            $stmt->bind_param('ddi', $plat, $plng, $pid);
            $stmt->execute();
            $saved += $stmt->affected_rows;
        }
        flash("Saved pins for $saved spots.");
    } elseif ($action === 'feature_trail') {
        $f = (int)!empty($_POST['featured']);
        $stmt = $conn->prepare("UPDATE user_trails SET featured = ? WHERE id = ?");
        $stmt->bind_param("ii", $f, $id); $stmt->execute();
        flash($f ? 'Trail featured on the Trails page.' : 'Trail no longer featured.');
    } elseif ($action === 'delete_spot') {
        $stmt = $conn->prepare("DELETE FROM food_spots WHERE id = ?"); $stmt->bind_param("i", $id); $stmt->execute();
        flash('Spot deleted.');
    } elseif ($action === 'add_seasonal') {
        $spot = (int)($_POST['spot_id'] ?? 0); $dish = trim($_POST['dish_name'] ?? ''); $season = trim($_POST['season_name'] ?? '');
        $sm = max(1, min(12, (int)($_POST['start_month'] ?? 1))); $em = max(1, min(12, (int)($_POST['end_month'] ?? 1)));
        if (!$spot || $dish === '' || $season === '') flash('Pick a spot and fill in the dish and season.', false);
        else {
            $stmt = $conn->prepare("INSERT INTO seasonal_specials (spot_id, dish_name, season_name, start_month, end_month) VALUES (?,?,?,?,?)");
            $stmt->bind_param("issii", $spot, $dish, $season, $sm, $em); $stmt->execute();
            flash('Seasonal special added.');
        }
    } elseif ($action === 'delete_seasonal') {
        $stmt = $conn->prepare("DELETE FROM seasonal_specials WHERE id = ?"); $stmt->bind_param("i", $id); $stmt->execute();
        flash('Seasonal special removed.');
    } elseif ($action === 'delete_review') {
        $stmt = $conn->prepare("DELETE FROM reviews WHERE id = ?"); $stmt->bind_param("i", $id); $stmt->execute();
        flash('Review deleted.');
    } elseif ($id === $selfId) {
        flash('You can\'t change your own account from here.', false);
    } elseif ($action === 'ban_user') {
        $ban = (int)!empty($_POST['ban']);
        $stmt = $conn->prepare("UPDATE users SET is_banned = ? WHERE id = ? AND role != 'admin'");
        $stmt->bind_param("ii", $ban, $id); $stmt->execute();
        flash($ban ? 'User suspended.' : 'User restored.');
    } elseif ($action === 'promote_user') {
        $stmt = $conn->prepare("UPDATE users SET role = 'admin' WHERE id = ? AND is_banned = 0");
        $stmt->bind_param("i", $id); $stmt->execute();
        flash('User is now an admin.');
    } elseif ($action === 'delete_user') {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role != 'admin'");
        $stmt->bind_param("i", $id); $stmt->execute();
        flash('User deleted.');
    }
    header("Location: admin.php?tab=$tab");
    exit();
}
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ---------- data ----------
$trails = $conn->query("SELECT t.*, COUNT(fs.id) AS spots FROM trails t LEFT JOIN food_spots fs ON fs.trail_id = t.id GROUP BY t.id ORDER BY t.name")->fetch_all(MYSQLI_ASSOC);
$spots  = $conn->query("SELECT fs.*, t.name AS trail_name, t.city AS trail_city,
            (SELECT GROUP_CONCAT(dish_name ORDER BY id SEPARATOR ', ') FROM dishes d WHERE d.spot_id = fs.id) AS dishes
          FROM food_spots fs JOIN trails t ON fs.trail_id = t.id ORDER BY t.name, fs.name")->fetch_all(MYSQLI_ASSOC);
$counts = $conn->query("SELECT (SELECT COUNT(*) FROM users) AS users, (SELECT COUNT(*) FROM reviews) AS reviews,
            (SELECT COUNT(*) FROM checkins) AS checkins, (SELECT COUNT(*) FROM favourites) AS saves")->fetch_assoc();

if ($tab === 'overview') {
    $topSpots  = $conn->query("SELECT fs.id, fs.name, COUNT(r.id) AS cnt, ROUND(AVG(r.rating),1) AS avg_r FROM reviews r JOIN food_spots fs ON r.spot_id = fs.id GROUP BY fs.id ORDER BY cnt DESC, avg_r DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);
    $topTrails = $conn->query("SELECT t.id, t.name, ROUND(AVG(tr.rating),1) AS avg_r, COUNT(*) AS cnt FROM trail_ratings tr JOIN trails t ON tr.trail_id = t.id GROUP BY t.id ORDER BY avg_r DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);
    $perMonth  = $conn->query("SELECT DATE_FORMAT(created_at, '%b %Y') AS m, COUNT(*) AS cnt FROM reviews WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY YEAR(created_at), MONTH(created_at), m ORDER BY YEAR(created_at), MONTH(created_at)")->fetch_all(MYSQLI_ASSOC);
}
$pendingCount = (int)$conn->query("SELECT COUNT(*) AS n FROM spot_suggestions WHERE status = 'pending'")->fetch_assoc()['n'];
$tabs['suggestions'] .= $pendingCount ? " ($pendingCount)" : '';
if ($tab === 'suggestions') {
    $suggestions = $conn->query("SELECT s.*, u.username FROM spot_suggestions s JOIN users u ON u.id = s.user_id WHERE s.status = 'pending' ORDER BY s.created_at, s.id")->fetch_all(MYSQLI_ASSOC);
    $recent = $conn->query("SELECT s.name, s.status, s.reviewed_at, s.spot_id, u.username FROM spot_suggestions s JOIN users u ON u.id = s.user_id WHERE s.status != 'pending' ORDER BY s.reviewed_at DESC LIMIT 10")->fetch_all(MYSQLI_ASSOC);
    $userTrails = $conn->query("SELECT ut.id, ut.name, ut.featured, u.username, COUNT(uts.id) AS spots FROM user_trails ut JOIN users u ON u.id = ut.user_id LEFT JOIN user_trail_spots uts ON uts.user_trail_id = ut.id WHERE ut.is_public = 1 GROUP BY ut.id ORDER BY ut.featured DESC, ut.created_at DESC LIMIT 30")->fetch_all(MYSQLI_ASSOC);
}
if ($tab === 'seasonal') $seasonals = $conn->query("SELECT ss.*, fs.name AS spot_name FROM seasonal_specials ss JOIN food_spots fs ON ss.spot_id = fs.id ORDER BY ss.start_month, ss.dish_name")->fetch_all(MYSQLI_ASSOC);
if ($tab === 'reviews')  $reviews   = $conn->query("SELECT r.id, r.rating, r.review_text, r.created_at, u.username, fs.name AS spot_name, fs.id AS spot_id FROM reviews r JOIN users u ON r.user_id = u.id JOIN food_spots fs ON r.spot_id = fs.id ORDER BY r.created_at DESC, r.id DESC")->fetch_all(MYSQLI_ASSOC);
if ($tab === 'users')    $users     = $conn->query("SELECT u.id, u.name, u.username, u.email, u.role, u.is_banned, u.created_at, (SELECT COUNT(*) FROM reviews r WHERE r.user_id = u.id) AS reviews FROM users u ORDER BY u.created_at DESC")->fetch_all(MYSQLI_ASSOC);

function hiddenFields(string $action, int $id = 0): string {
    return csrf_field() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . $id . '">';
}
function bars(array $rows, string $label, string $val, float $max, string $suffix = ''): string {
    if (!$rows) return '<p class="muted">Nothing yet.</p>';
    $out = '';
    foreach ($rows as $r) {
        $w = $max ? round($r[$val] / $max * 100) : 0;
        $out .= '<div class="bar"><span class="bar-label">' . e($r[$label]) . '</span><span class="bar-track"><span style="width:' . max($w, 3) . '%"></span></span><span class="bar-val">' . e($r[$val]) . $suffix . '</span></div>';
    }
    return $out;
}

$pageTitle = 'Admin';
$activeNav = '';
include 'partials/top.php';
?>
<style>
.admin-head { display: flex; justify-content: space-between; align-items: end; gap: 16px; flex-wrap: wrap; padding: 36px 0 20px; }
.admin-head h1 { font-size: clamp(2rem, 4vw, 2.8rem); }
.bar { display: grid; grid-template-columns: minmax(120px, 220px) 1fr 48px; gap: 12px; align-items: center; padding: 6px 0; font-size: .93rem; }
.bar-label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; }
.bar-track { height: 10px; background: var(--tint-ink); border-radius: 999px; overflow: hidden; }
.bar-track span { display: block; height: 100%; background: var(--rani); border-radius: 999px; }
.bar-val { text-align: right; font-weight: 700; }
td .row { flex-wrap: nowrap; justify-content: flex-end; gap: 6px; }
td form { display: inline; }
.btn-danger { color: var(--rani-dk); }
dialog { border: 0; border-radius: var(--r-lg); padding: 0; width: min(720px, calc(100% - 32px)); box-shadow: var(--shadow-up); color: var(--ink); }
dialog::backdrop { background: rgba(43,36,32,.45); }
dialog form { padding: 24px; }
dialog h3 { margin-bottom: 16px; }
.dialog-foot { display: flex; justify-content: flex-end; gap: 10px; margin-top: 8px; }
.add-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; gap: 12px; flex-wrap: wrap; }
.trunc { max-width: 360px; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
</style>

<main class="page">
  <div class="wrap">
    <header class="admin-head">
      <div><p class="label">Khau Galli</p><h1>Admin</h1></div>
      <a class="btn btn-outline btn-sm" href="index.php">View site <?= icon('arrow') ?></a>
    </header>

    <nav class="tabs" aria-label="Admin sections">
      <?php foreach ($tabs as $k => $l): ?>
        <a class="tab <?= $tab === $k ? 'active' : '' ?>" href="?tab=<?= $k ?>" style="text-decoration:none"><?= $l ?></a>
      <?php endforeach; ?>
    </nav>

    <?php if ($flash): ?><div class="alert <?= $flash[1] ? 'alert-ok' : 'alert-err' ?>" role="status"><?= e($flash[0]) ?></div><?php endif; ?>

    <?php if ($tab === 'overview'): ?>
      <div class="stats">
        <div class="stat block-rani"><div class="num"><?= count($trails) ?>/<?= count($spots) ?></div><p class="label">Trails / spots</p></div>
        <div class="stat block-tangerine"><div class="num"><?= (int)$counts['users'] ?></div><p class="label">Users</p></div>
        <div class="stat block-neel"><div class="num"><?= (int)$counts['reviews'] ?></div><p class="label">Reviews</p></div>
        <div class="stat block-marigold"><div class="num"><?= (int)$counts['checkins'] ?></div><p class="label">Check-ins</p></div>
      </div>
      <div class="grid-2" style="margin-top:20px">
        <section class="panel"><h3 style="margin-bottom:12px">Most reviewed spots</h3><?= bars($topSpots, 'name', 'cnt', (float)($topSpots[0]['cnt'] ?? 0)) ?></section>
        <section class="panel"><h3 style="margin-bottom:12px">Best rated trails</h3><?= bars($topTrails, 'name', 'avg_r', 5, '★') ?></section>
        <section class="panel"><h3 style="margin-bottom:12px">Reviews per month</h3><?= bars($perMonth, 'm', 'cnt', (float)max(array_column($perMonth, 'cnt') ?: [0])) ?></section>
        <section class="panel"><h3 style="margin-bottom:12px">Engagement</h3>
          <dl class="kv"><dt>Favourites saved</dt><dd><?= (int)$counts['saves'] ?></dd><dt>Check-ins per user</dt><dd><?= $counts['users'] ? round($counts['checkins'] / $counts['users'], 1) : 0 ?></dd><dt>Reviews per spot</dt><dd><?= count($spots) ? round($counts['reviews'] / count($spots), 1) : 0 ?></dd></dl>
        </section>
      </div>

    <?php elseif ($tab === 'suggestions'): ?>
      <?php if (!$suggestions): ?>
        <div class="empty"><?= icon('check') ?><h3>All caught up</h3><p>New spots from users will wait here for you to check.</p></div>
      <?php else: ?>
        <p class="muted" style="margin-bottom:14px">Open the Google Maps link to check the place, fix anything, then approve. Approved spots go live straight away.</p>
        <div class="spot-list">
        <?php foreach ($suggestions as $sg): ?>
          <form class="panel" method="post">
            <?= hiddenFields('approve_suggestion', (int)$sg['id']) ?>
            <div class="section-head" style="margin-bottom:12px">
              <div><h3><?= e($sg['name']) ?></h3><p class="small muted">From @<?= e($sg['username']) ?> · <?= e($sg['area']) ?>, <?= e($sg['city']) ?> · <?= date('j M, g:i A', strtotime($sg['created_at'])) ?></p></div>
              <a class="btn btn-sm btn-outline" href="<?= e($sg['maps_url']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('map') ?> Check on Google Maps</a>
            </div>
            <?php if ($sg['note']): ?><p style="margin-bottom:12px">“<?= e($sg['note']) ?>”</p><?php endif; ?>
            <div class="form-grid">
              <div class="field"><label>Name</label><input name="name" value="<?= e($sg['name']) ?>" required></div>
              <div class="field"><label>Area</label><input name="area" value="<?= e($sg['area']) ?>" required></div>
              <div class="field"><label>Add to trail</label><select name="trail_id">
                <option value="0">Community picks · <?= e($sg['city']) ?> (new spots)</option>
                <?php foreach ($trails as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?> (<?= e($t['city']) ?>)</option><?php endforeach; ?>
              </select></div>
              <div class="field"><label>Food</label><select name="type"><?php foreach (['veg' => 'Pure veg', 'nonveg' => 'Non-veg', 'both' => 'Veg and non-veg'] as $v => $l): ?><option value="<?= $v ?>" <?= $sg['type'] === $v ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
              <div class="field"><label>Price per person</label><input name="price" value="<?= e($sg['price_range']) ?>"></div>
              <div class="field"><label>Latitude</label><input name="latitude" value="<?= e($sg['latitude']) ?>" placeholder="Copy from Google Maps"></div>
              <div class="field"><label>Longitude</label><input name="longitude" value="<?= e($sg['longitude']) ?>"></div>
            </div>
            <div class="field"><label>Must-try dishes</label><input name="dishes" value="<?= e($sg['dishes']) ?>"></div>
            <div class="field"><label>Description</label><textarea name="desc" style="min-height:70px"><?= e($sg['note']) ?></textarea></div>
            <div class="field"><div class="check-row"><?php $tags = explode(',', (string)$sg['diet_tags']); foreach (DIET_TAGS as $v => $l): ?><label class="check"><input type="checkbox" name="diet[]" value="<?= $v ?>" <?= in_array($v, $tags, true) ? 'checked' : '' ?>> <?= $l ?></label><?php endforeach; ?></div></div>
            <div class="row" style="justify-content:space-between;margin-top:6px">
              <div class="row">
                <input name="admin_note" placeholder="Reason, if declining (they'll see it)" style="width:280px;height:40px" form="reject-<?= (int)$sg['id'] ?>">
                <button class="btn btn-sm btn-quiet btn-danger" type="submit" form="reject-<?= (int)$sg['id'] ?>">Decline</button>
              </div>
              <button class="btn btn-primary" type="submit"><?= icon('check') ?> Approve and publish</button>
            </div>
          </form>
          <form id="reject-<?= (int)$sg['id'] ?>" method="post" hidden><?= hiddenFields('reject_suggestion', (int)$sg['id']) ?></form>
        <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($recent): ?>
        <h3 style="margin:32px 0 10px">Recently reviewed</h3>
        <div class="table-wrap"><table><thead><tr><th>Place</th><th>From</th><th>Result</th><th>When</th></tr></thead><tbody>
        <?php foreach ($recent as $r): ?><tr><td style="font-weight:700"><?= $r['spot_id'] ? '<a href="spot-details.php?id=' . (int)$r['spot_id'] . '">' . e($r['name']) . '</a>' : e($r['name']) ?></td><td>@<?= e($r['username']) ?></td><td><span class="tag status-<?= e($r['status']) ?>"><?= $r['status'] === 'approved' ? 'Live' : 'Declined' ?></span></td><td class="small muted"><?= $r['reviewed_at'] ? date('j M', strtotime($r['reviewed_at'])) : '' ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>

      <h3 style="margin:32px 0 10px">Trails made by users</h3>
      <?php if (!$userTrails): ?><p class="muted">No public user trails yet.</p><?php else: ?>
        <div class="table-wrap"><table><thead><tr><th>Trail</th><th>By</th><th>Stops</th><th></th></tr></thead><tbody>
        <?php foreach ($userTrails as $ut): ?><tr>
          <td style="font-weight:700"><a href="user-trail.php?id=<?= (int)$ut['id'] ?>"><?= e($ut['name']) ?></a> <?= $ut['featured'] ? '<span class="tag status-approved">Featured</span>' : '' ?></td>
          <td>@<?= e($ut['username']) ?></td><td><?= (int)$ut['spots'] ?></td>
          <td style="text-align:right"><form method="post"><?= hiddenFields('feature_trail', (int)$ut['id']) ?><input type="hidden" name="featured" value="<?= $ut['featured'] ? 0 : 1 ?>"><button class="btn btn-sm btn-outline"><?= $ut['featured'] ? 'Unfeature' : 'Feature' ?></button></form></td>
        </tr><?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>

    <?php elseif ($tab === 'import'): ?>
      <div class="grid-2">
        <form class="panel" method="post" enctype="multipart/form-data">
          <?= hiddenFields('import_csv') ?>
          <h3 style="margin-bottom:6px">Add many spots at once</h3>
          <p class="muted" style="margin-bottom:16px">Fill in the template in Google Sheets or Excel, download it as <strong>CSV</strong>, and upload it here. New trails are created automatically from the <em>trail</em> column.</p>
          <div class="field"><label for="csv">CSV file</label><input type="file" id="csv" name="csv" accept=".csv,text/csv" required style="height:auto;padding:10px"></div>
          <div class="row"><button class="btn btn-primary" type="submit">Import spots</button><a class="btn btn-outline" href="admin.php?template=1">Download template</a></div>
        </form>
        <div class="panel">
          <h3 style="margin-bottom:10px">Columns</h3>
          <dl class="kv small">
            <dt>name, trail, area</dt><dd>Required</dd>
            <dt>city</dt><dd>Defaults to Mumbai</dd>
            <dt>maps_link</dt><dd>Google Maps link; location is read from it if lat/long are empty</dd>
            <dt>type</dt><dd>veg, nonveg or both</dd>
            <dt>diet_tags</dt><dd>jain; vegan; eggless</dd>
            <dt>dishes</dt><dd>Separate with ; (semicolons)</dd>
            <dt>opens, closes</dt><dd>24-hour time, e.g. 18:30</dd>
          </dl>
          <p class="small muted" style="margin-top:12px">Spots already on the same trail are skipped, so uploading a file twice is safe. Up to 500 rows per file.</p>
        </div>
      </div>

    <?php elseif ($tab === 'trails'): ?>
      <div class="add-bar"><p class="muted"><?= count($trails) ?> trails</p><button class="btn btn-primary btn-sm" onclick="editTrail({})">Add trail</button></div>
      <div class="table-wrap"><table>
        <thead><tr><th>Trail</th><th>Area</th><th>City</th><th>Spots</th><th>Cost</th><th></th></tr></thead>
        <tbody><?php foreach ($trails as $t): ?>
          <tr>
            <td style="font-weight:700"><a href="trail-details.php?id=<?= (int)$t['id'] ?>"><?= e($t['name']) ?></a></td>
            <td><?= e($t['area']) ?></td><td><?= e($t['city']) ?></td><td><?= (int)$t['spots'] ?></td><td><?= e($t['cost']) ?></td>
            <td><div class="row">
              <button class="btn btn-sm btn-outline" onclick='editTrail(<?= json_encode($t, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>Edit</button>
              <form method="post" onsubmit="return confirm('Delete this trail and all <?= (int)$t['spots'] ?> of its spots?')"><?= hiddenFields('delete_trail', (int)$t['id']) ?><button class="btn btn-sm btn-quiet btn-danger">Delete</button></form>
            </div></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>

    <?php elseif ($tab === 'spots'): ?>
      <div class="add-bar"><p class="muted"><?= count($spots) ?> spots</p><button class="btn btn-primary btn-sm" onclick="editSpot({})">Add spot</button></div>
      <?php $unpinned = array_values(array_filter($spots, fn($s) => $s['latitude'] === null || $s['latitude'] === '')); ?>
      <?php if ($unpinned): ?>
      <div class="panel" id="pinPanel" style="margin-bottom:20px">
        <h3 style="margin-top:0"><?= count($unpinned) ?> spots have no map pin</h3>
        <p class="muted">Without a pin, a spot can't show up on Nearby. This looks each one up on OpenStreetMap (free) from your browser, about one per second. Check the results, untick anything wrong, then save.</p>
        <button type="button" class="btn btn-primary btn-sm" id="findPins">Find missing pins</button>
        <span class="small muted" id="pinStatus"></span>
        <form method="post" id="pinForm" hidden style="margin-top:16px">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_pins">
          <div class="table-wrap"><table>
            <thead><tr><th></th><th>Spot</th><th>Found</th><th>Match</th></tr></thead>
            <tbody id="pinRows"></tbody>
          </table></div>
          <button class="btn btn-primary btn-sm" type="submit" style="margin-top:12px">Save ticked pins</button>
        </form>
      </div>
      <script>
      (() => {
        const spots = <?= json_encode(array_map(fn($s) => ['id' => (int)$s['id'], 'name' => $s['name'], 'area' => $s['area'], 'city' => $s['trail_city'] ?: 'Mumbai'], $unpinned), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const btn = document.getElementById('findPins'), status = document.getElementById('pinStatus');
        const rows = document.getElementById('pinRows'), form = document.getElementById('pinForm');
        const sleep = ms => new Promise(r => setTimeout(r, ms));
        // Mumbai Metropolitan Region, so a same-named place elsewhere isn't picked
        const base = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&countrycodes=in&viewbox=72.75,19.40,73.25,18.85&bounded=1&q=';
        async function look(q) {
          const r = await fetch(base + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
          if (!r.ok) throw new Error('lookup failed');
          const j = await r.json();
          return j[0] || null;
        }
        function row(s, hit, kind) {
          const tr = document.createElement('tr');
          const td = (t) => { const c = document.createElement('td'); if (t !== undefined) c.textContent = t; tr.appendChild(c); return c; };
          const box = td();
          if (hit) {
            const cb = document.createElement('input'); cb.type = 'checkbox'; cb.name = 'pins[]';
            cb.value = s.id + ',' + (+hit.lat).toFixed(6) + ',' + (+hit.lon).toFixed(6); cb.checked = true; box.appendChild(cb);
          }
          td(s.name + (s.area ? ' · ' + s.area : ''));
          const found = td();
          if (hit) {
            const a = document.createElement('a'); a.target = '_blank'; a.rel = 'noopener';
            a.href = 'https://www.openstreetmap.org/?mlat=' + hit.lat + '&mlon=' + hit.lon + '#map=17/' + hit.lat + '/' + hit.lon;
            a.textContent = hit.display_name.split(',').slice(0, 3).join(','); found.appendChild(a);
          } else found.textContent = 'Not found: add it by hand with Edit';
          const tag = td(); const sp = document.createElement('span');
          sp.className = 'tag ' + (kind === 'exact' ? 'tag-open' : ''); sp.textContent = kind === 'exact' ? 'Exact place' : kind === 'area' ? 'Area only (approx.)' : '—';
          tag.appendChild(sp);
          rows.appendChild(tr);
        }
        btn.addEventListener('click', async () => {
          btn.disabled = true; form.hidden = false; rows.textContent = '';
          let n = 0;
          for (const s of spots) {
            n++; status.textContent = ' Looking up ' + n + ' of ' + spots.length + '…';
            try {
              let hit = await look(s.name + ', ' + (s.area ? s.area + ', ' : '') + s.city);
              let kind = 'exact';
              if (!hit && s.area) { await sleep(1100); hit = await look(s.area + ', ' + s.city); kind = 'area'; }
              row(s, hit, hit ? kind : 'none');
            } catch (e) { row(s, null, 'none'); }
            await sleep(1100); // OpenStreetMap's free service allows one lookup per second
          }
          status.textContent = ' Done. Check the links, untick anything wrong, then save.';
        });
      })();
      </script>
      <?php endif; ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Spot</th><th>Trail</th><th>Type</th><th>Price</th><th>Map</th><th></th></tr></thead>
        <tbody><?php foreach ($spots as $s): ?>
          <tr>
            <td style="font-weight:700"><a href="spot-details.php?id=<?= (int)$s['id'] ?>"><?= e($s['name']) ?></a><div class="small muted" style="font-weight:400"><?= e($s['area']) ?></div></td>
            <td><?= e($s['trail_name']) ?></td><td><?= typeTag($s['type']) ?></td><td><?= e($s['price_range']) ?></td>
            <td><?= $s['latitude'] ? '<span class="tag tag-open">Pinned</span>' : '<span class="tag">Missing</span>' ?></td>
            <td><div class="row">
              <button class="btn btn-sm btn-outline" onclick='editSpot(<?= json_encode($s, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>Edit</button>
              <form method="post" onsubmit="return confirm('Delete this spot?')"><?= hiddenFields('delete_spot', (int)$s['id']) ?><button class="btn btn-sm btn-quiet btn-danger">Delete</button></form>
            </div></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>

    <?php elseif ($tab === 'seasonal'): ?>
      <form class="panel" method="post" style="margin-bottom:20px">
        <?= hiddenFields('add_seasonal') ?>
        <h3 style="margin-bottom:14px">Add a seasonal special</h3>
        <div class="form-grid">
          <div class="field"><label for="ss_spot">Spot</label><select id="ss_spot" name="spot_id" required><option value="">Choose a spot</option><?php foreach ($spots as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
          <div class="field"><label for="ss_dish">Dish</label><input id="ss_dish" name="dish_name" placeholder="Ukadiche modak" required></div>
          <div class="field"><label for="ss_season">Season or festival</label><input id="ss_season" name="season_name" placeholder="Ganesh Chaturthi" required></div>
          <div class="field"><label for="ss_from">From</label><select id="ss_from" name="start_month"><?php foreach ($months as $i => $m): ?><option value="<?= $i + 1 ?>"><?= $m ?></option><?php endforeach; ?></select></div>
          <div class="field"><label for="ss_to">To</label><select id="ss_to" name="end_month"><?php foreach ($months as $i => $m): ?><option value="<?= $i + 1 ?>"><?= $m ?></option><?php endforeach; ?></select></div>
        </div>
        <button class="btn btn-primary" type="submit">Add special</button>
      </form>
      <div class="table-wrap"><table>
        <thead><tr><th>Dish</th><th>Spot</th><th>Season</th><th>Months</th><th></th></tr></thead>
        <tbody><?php foreach ($seasonals as $ss): ?>
          <tr><td style="font-weight:700"><?= e($ss['dish_name']) ?></td><td><?= e($ss['spot_name']) ?></td><td><?= e($ss['season_name']) ?></td>
            <td><?= $months[$ss['start_month'] - 1] ?>–<?= $months[$ss['end_month'] - 1] ?></td>
            <td style="text-align:right"><form method="post" onsubmit="return confirm('Remove this special?')"><?= hiddenFields('delete_seasonal', (int)$ss['id']) ?><button class="btn btn-sm btn-quiet btn-danger">Remove</button></form></td></tr>
        <?php endforeach; if (!$seasonals): ?><tr><td colspan="5" class="muted">No seasonal specials yet.</td></tr><?php endif; ?></tbody>
      </table></div>

    <?php elseif ($tab === 'reviews'): ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Spot</th><th>By</th><th>Rating</th><th>Review</th><th>Date</th><th></th></tr></thead>
        <tbody><?php foreach ($reviews as $r): ?>
          <tr><td style="font-weight:700"><a href="spot-details.php?id=<?= (int)$r['spot_id'] ?>#reviews"><?= e($r['spot_name']) ?></a></td><td>@<?= e($r['username']) ?></td>
            <td><?= stars($r['rating']) ?></td><td><div class="trunc"><?= e($r['review_text']) ?></div></td>
            <td class="small muted" style="white-space:nowrap"><?= date('j M Y', strtotime($r['created_at'])) ?></td>
            <td><form method="post" onsubmit="return confirm('Delete this review?')"><?= hiddenFields('delete_review', (int)$r['id']) ?><button class="btn btn-sm btn-quiet btn-danger">Delete</button></form></td></tr>
        <?php endforeach; if (!$reviews): ?><tr><td colspan="6" class="muted">No reviews yet.</td></tr><?php endif; ?></tbody>
      </table></div>

    <?php elseif ($tab === 'users'): ?>
      <div class="table-wrap"><table>
        <thead><tr><th>User</th><th>Email</th><th>Reviews</th><th>Joined</th><th>Status</th><th></th></tr></thead>
        <tbody><?php foreach ($users as $u): $self = (int)$u['id'] === (int)$user['id']; ?>
          <tr>
            <td style="font-weight:700"><?= e($u['name']) ?><div class="small muted" style="font-weight:400">@<?= e($u['username']) ?></div></td>
            <td><?= e($u['email']) ?></td><td><?= (int)$u['reviews'] ?></td>
            <td class="small muted" style="white-space:nowrap"><?= date('j M Y', strtotime($u['created_at'])) ?></td>
            <td><?= $u['role'] === 'admin' ? '<span class="tag tag-cost">Admin</span>' : ($u['is_banned'] ? '<span class="tag tag-closed">Suspended</span>' : '<span class="tag tag-open">Active</span>') ?></td>
            <td><?php if (!$self && $u['role'] !== 'admin'): ?><div class="row">
              <form method="post"><?= hiddenFields('ban_user', (int)$u['id']) ?><input type="hidden" name="ban" value="<?= $u['is_banned'] ? 0 : 1 ?>"><button class="btn btn-sm btn-outline"><?= $u['is_banned'] ? 'Restore' : 'Suspend' ?></button></form>
              <?php if (!$u['is_banned']): ?><form method="post" onsubmit="return confirm('Make <?= e($u['username']) ?> an admin? They will be able to edit everything.')"><?= hiddenFields('promote_user', (int)$u['id']) ?><button class="btn btn-sm btn-quiet">Make admin</button></form><?php endif; ?>
              <form method="post" onsubmit="return confirm('Delete this user and all their reviews?')"><?= hiddenFields('delete_user', (int)$u['id']) ?><button class="btn btn-sm btn-quiet btn-danger">Delete</button></form>
            </div><?php elseif ($self): ?><span class="small muted">You</span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </div>
</main>

<?php if ($tab === 'trails'): ?>
<dialog id="trailDialog">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_trail"><input type="hidden" name="id" id="t_id">
    <h3 id="t_title">Trail</h3>
    <div class="form-grid">
      <div class="field"><label for="t_name">Name</label><input id="t_name" name="name" required></div>
      <div class="field"><label for="t_area">Area</label><input id="t_area" name="area" required></div>
      <div class="field"><label for="t_city">City</label><input id="t_city" name="city" placeholder="Mumbai"></div>
      <div class="field"><label for="t_cost">Cost per person</label><input id="t_cost" name="cost" placeholder="₹200-400"></div>
      <div class="field"><label for="t_duration">Duration</label><input id="t_duration" name="duration" placeholder="2-3 hours"></div>
    </div>
    <div class="field"><label for="t_desc">Description</label><textarea id="t_desc" name="desc" required></textarea></div>
    <div class="dialog-foot"><button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">Cancel</button><button class="btn btn-primary" type="submit">Save trail</button></div>
  </form>
</dialog>
<?php endif; ?>

<?php if ($tab === 'spots'): ?>
<dialog id="spotDialog">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_spot"><input type="hidden" name="id" id="s_id">
    <h3 id="s_title">Spot</h3>
    <div class="form-grid">
      <div class="field"><label for="s_name">Name</label><input id="s_name" name="name" required></div>
      <div class="field"><label for="s_trail">Trail</label><select id="s_trail" name="trail_id" required><option value="">Choose a trail</option><?php foreach ($trails as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="s_area">Area</label><input id="s_area" name="area" required></div>
      <div class="field"><label for="s_type">Food</label><select id="s_type" name="type"><option value="veg">Pure veg</option><option value="nonveg">Non-veg</option><option value="both">Veg and non-veg</option></select></div>
      <div class="field"><label for="s_price">Price per person</label><input id="s_price" name="price" placeholder="₹100-250"></div>
      <div class="field"><label for="s_days">Days open</label><input id="s_days" name="days" placeholder="All days"></div>
      <div class="field"><label for="s_open">Opens</label><input type="time" id="s_open" name="open_time"></div>
      <div class="field"><label for="s_close">Closes</label><input type="time" id="s_close" name="close_time"></div>
    </div>
    <div class="field"><label for="s_desc">Description</label><textarea id="s_desc" name="desc" required></textarea></div>
    <div class="field"><label for="s_dishes">Must-try dishes <span class="muted" style="font-weight:500">(comma separated)</span></label><input id="s_dishes" name="dishes" placeholder="Vada pav, Chura pav"></div>
    <div class="field"><label>Also good for</label><div class="check-row"><?php foreach (DIET_TAGS as $v => $l): ?><label class="check"><input type="checkbox" name="diet[]" value="<?= $v ?>" class="s_diet"> <?= $l ?></label><?php endforeach; ?></div></div>
    <div class="field"><label for="s_maps">Google Maps link</label><input id="s_maps" name="maps_url" type="url" placeholder="https://maps.app.goo.gl/…"><p class="hint">Paste the Share link. If latitude and longitude are empty, they're read from it.</p></div>
    <div class="form-grid">
      <div class="field"><label for="s_lat">Latitude</label><input id="s_lat" name="latitude" inputmode="decimal" placeholder="19.0178"></div>
      <div class="field"><label for="s_lng">Longitude</label><input id="s_lng" name="longitude" inputmode="decimal" placeholder="72.8478"></div>
    </div>
    <p class="small muted" style="margin:-6px 0 14px">Tip: in Google Maps, right-click the place and click the numbers to copy them.</p>
    <div class="field"><label for="s_image">Photo URL <span class="muted" style="font-weight:500">(optional)</span></label><input id="s_image" name="image" type="url"></div>
    <div class="field"><label for="s_map">Google Maps embed link <span class="muted" style="font-weight:500">(optional, starts with https://www.google.com/maps/embed)</span></label><input id="s_map" name="map_src" type="url"></div>
    <div class="dialog-foot"><button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">Cancel</button><button class="btn btn-primary" type="submit">Save spot</button></div>
  </form>
</dialog>
<?php endif; ?>

<script>
function fill(map, obj){ for (var id in map) { var el = document.getElementById(id); if (el) el.value = obj[map[id]] == null ? '' : obj[map[id]]; } }
function editTrail(t){
  fill({ t_id: 'id', t_name: 'name', t_area: 'area', t_city: 'city', t_cost: 'cost', t_duration: 'duration', t_desc: 'description' }, t);
  document.getElementById('t_title').textContent = t.id ? 'Edit trail' : 'Add a trail';
  document.getElementById('trailDialog').showModal();
}
function editSpot(s){
  fill({ s_id: 'id', s_name: 'name', s_trail: 'trail_id', s_area: 'area', s_type: 'type', s_price: 'price_range', s_days: 'days_open',
         s_desc: 'description', s_dishes: 'dishes', s_maps: 'maps_url', s_lat: 'latitude', s_lng: 'longitude', s_image: 'image_url', s_map: 'map_src' }, s);
  document.getElementById('s_open').value  = (s.open_time  || '').slice(0, 5);
  document.getElementById('s_close').value = (s.close_time || '').slice(0, 5);
  if (!s.id) document.getElementById('s_type').value = 'both';
  var tags = (s.diet_tags || '').split(',');
  document.querySelectorAll('.s_diet').forEach(function(c){ c.checked = tags.indexOf(c.value) > -1; });
  document.getElementById('s_title').textContent = s.id ? 'Edit spot' : 'Add a spot';
  document.getElementById('spotDialog').showModal();
}
document.querySelectorAll('dialog').forEach(function(d){ d.addEventListener('click', function(e){ if (e.target === d) d.close(); }); });
</script>

<?php include 'partials/bottom.php'; ?>
