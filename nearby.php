<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
$user = requireLogin();

$spots = $conn->query("
    SELECT fs.id, fs.name, fs.area, fs.type, fs.price_range, fs.latitude, fs.longitude,
           t.name AS trail_name,
           (SELECT ROUND(AVG(rating),1) FROM reviews r WHERE r.spot_id = fs.id) AS avg_rating
    FROM food_spots fs
    JOIN trails t ON fs.trail_id = t.id
    WHERE fs.latitude IS NOT NULL AND fs.longitude IS NOT NULL
")->fetch_all(MYSQLI_ASSOC);

// Starting points for people who can't (or don't want to) share their location
$places = [
    'CST'     => [18.9398, 72.8355],
    'Colaba'  => [18.9067, 72.8147],
    'Girgaon' => [18.9543, 72.8170],
    'Dadar'   => [19.0178, 72.8478],
    'Matunga' => [19.0270, 72.8553],
    'Bandra'  => [19.0596, 72.8295],
    'Andheri' => [19.1197, 72.8468],
    'Vile Parle' => [19.0996, 72.8437],
    'Chembur'    => [19.0622, 72.9005],
    'Ghatkopar'  => [19.0864, 72.9081],
    'Powai'      => [19.1176, 72.9060],
    'Mulund'     => [19.1726, 72.9565],
    'Thane'      => [19.1860, 72.9756],
];

$pageTitle = 'Nearby';
$activeNav = 'nearby';
include 'partials/top.php';
?>
<style>
.locate { border-radius: var(--r-lg); padding: 28px; display: grid; grid-template-columns: 1fr auto; gap: 24px; align-items: center; }
.locate h2 { margin-bottom: 6px; }
.locate p { opacity: .9; }
.or-pick { margin-top: 16px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.or-pick .chip { background: rgba(255,255,255,.14); color: #fff; border-color: rgba(255,255,255,.35); cursor: pointer; font-family: var(--body); }
.or-pick .chip:hover, .or-pick .chip.on { background: #fff; color: var(--ink); border-color: #fff; }
.controls { display: flex; gap: 20px; align-items: center; flex-wrap: wrap; margin: 28px 0 18px; }
.controls .range { display: flex; align-items: center; gap: 12px; flex: 1 1 280px; }
.controls input[type=range] { flex: 1; accent-color: var(--rani); }
.controls .range output { font-weight: 800; min-width: 54px; }
.near { display: grid; grid-template-columns: 72px 1fr auto; gap: 18px; align-items: center; padding: 16px 20px; }
.dist { text-align: center; }
.dist strong { display: block; font-family: var(--brand); font-size: 1.5rem; line-height: 1.1; color: var(--rani); }
.dist span { font-size: .78rem; font-weight: 700; color: var(--muted); }
.near h3 a { text-decoration: none; }
.near .meta { margin: 2px 0 8px; }
.near-actions { display: flex; gap: 8px; }
@media (max-width: 700px) {
  .locate { grid-template-columns: 1fr; }
  .near { grid-template-columns: 56px 1fr; }
  .near-actions { grid-column: 1 / -1; }
}
</style>

<main class="page">
  <div class="wrap">
    <header class="page-hero">
      <p class="label">Within walking distance</p>
      <h1>Nearby</h1>
    </header>

    <section class="locate block-neel" style="margin-top:12px">
      <div>
        <h2>What's good around you?</h2>
        <p>Share your location and we'll sort every spot by distance. Nothing is saved.</p>
        <div class="or-pick">
          <span class="small" style="font-weight:700">Or start from an area:</span>
          <?php foreach ($places as $name => [$la, $lo]): ?>
            <button type="button" class="chip" data-lat="<?= $la ?>" data-lng="<?= $lo ?>" onclick="useArea(this)"><?= e($name) ?></button>
          <?php endforeach; ?>
        </div>
      </div>
      <button class="btn btn-marigold" id="locateBtn" onclick="locate()"><?= icon('nav') ?> <span>Use my location</span></button>
    </section>

    <div id="results" hidden>
      <div class="controls">
        <div class="range">
          <label for="radius" style="margin:0">Within</label>
          <input type="range" id="radius" min="1" max="25" value="5" oninput="setRadius(this.value)">
          <output id="radiusOut">5 km</output>
        </div>
        <select id="typeFilter" onchange="render()" aria-label="Food type" style="width:auto">
          <option value="">Veg and non-veg</option>
          <option value="veg">Pure veg</option>
          <option value="nonveg">Non-veg</option>
        </select>
      </div>
      <p class="small muted" id="countLine" style="margin-bottom:14px"></p>
      <div class="spot-list" id="list"></div>
    </div>

    <div class="empty" id="startHint" style="margin-top:28px">
      <?= icon('pin') ?>
      <h3>Pick a starting point</h3>
      <p>Use your location, or tap an area above to explore from there.</p>
    </div>
  </div>
</main>

<script>
var SPOTS = <?= json_encode($spots, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
var here = null, radiusKm = 5;
var TYPES = { veg: ['tag-veg', 'Veg'], nonveg: ['tag-nonveg', 'Non-veg'], both: ['tag-both', 'Veg & non-veg'] };

function esc(v){ return String(v == null ? '' : v).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
function km(a, b, c, d){ var R = 6371, x = (c - a) * Math.PI / 180, y = (d - b) * Math.PI / 180;
  var h = Math.sin(x/2) * Math.sin(x/2) + Math.cos(a * Math.PI/180) * Math.cos(c * Math.PI/180) * Math.sin(y/2) * Math.sin(y/2);
  return R * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h)); }

function start(lat, lng, label){
  here = { lat: lat, lng: lng, label: label };
  document.getElementById('results').hidden = false;
  document.getElementById('startHint').hidden = true;
  render();
}
function locate(){
  var btn = document.getElementById('locateBtn'), t = btn.querySelector('span');
  if (!navigator.geolocation) { showToast('Your browser can\'t share location. Pick an area instead.'); return; }
  btn.disabled = true; t.textContent = 'Finding you…';
  navigator.geolocation.getCurrentPosition(function(p){
    btn.disabled = false; t.textContent = 'Update location';
    document.querySelectorAll('.or-pick .chip').forEach(function(c){ c.classList.remove('on'); });
    start(p.coords.latitude, p.coords.longitude, 'you');
  }, function(){
    btn.disabled = false; t.textContent = 'Use my location';
    showToast('Location is off. Pick an area to start from instead.');
  }, { enableHighAccuracy: true, timeout: 10000 });
}
function useArea(el){
  document.querySelectorAll('.or-pick .chip').forEach(function(c){ c.classList.toggle('on', c === el); });
  start(parseFloat(el.dataset.lat), parseFloat(el.dataset.lng), el.textContent);
}
function setRadius(v){ radiusKm = +v; document.getElementById('radiusOut').textContent = v + ' km'; render(); }

function render(){
  if (!here) return;
  var type = document.getElementById('typeFilter').value;
  var rows = SPOTS.map(function(s){ return Object.assign({}, s, { d: km(here.lat, here.lng, +s.latitude, +s.longitude) }); })
    .filter(function(s){ return s.d <= radiusKm && (!type || s.type === type || (type === 'nonveg' && s.type === 'both')); })
    .sort(function(a, b){ return a.d - b.d; });

  document.getElementById('countLine').textContent = rows.length + ' spot' + (rows.length === 1 ? '' : 's') + ' within ' + radiusKm + ' km of ' + here.label;
  var list = document.getElementById('list');
  if (!rows.length) {
    list.innerHTML = '<div class="empty"><h3>Nothing within ' + radiusKm + ' km</h3><p>Drag the slider to look a little further.</p></div>';
    return;
  }
  list.innerHTML = rows.map(function(s){
    var dist = s.d < 1 ? Math.round(s.d * 1000) + '' : s.d.toFixed(1), unit = s.d < 1 ? 'm away' : 'km away';
    var walk = Math.max(1, Math.round(s.d / 4.5 * 60));
    var tp = TYPES[s.type] || ['', esc(s.type)];
    var dir = 'https://www.google.com/maps/dir/?api=1&travelmode=walking&origin=' + here.lat + ',' + here.lng + '&destination=' + s.latitude + ',' + s.longitude;
    return '<article class="card near">'
      + '<div class="dist"><strong>' + dist + '</strong><span>' + unit + '</span></div>'
      + '<div><h3><a href="spot-details.php?id=' + encodeURIComponent(s.id) + '">' + esc(s.name) + '</a></h3>'
      + '<div class="meta"><span>' + esc(s.area) + '</span><span>' + (s.d < 3 ? '~' + walk + ' min walk' : 'on ' + esc(s.trail_name)) + '</span></div>'
      + '<div class="tags"><span class="tag ' + tp[0] + '">' + tp[1] + '</span>'
      + (s.price_range ? '<span class="tag tag-cost">' + esc(s.price_range) + '</span>' : '')
      + (s.avg_rating ? '<span class="tag">★ ' + esc(s.avg_rating) + '</span>' : '') + '</div></div>'
      + '<div class="near-actions"><a class="btn btn-sm btn-outline" href="spot-details.php?id=' + encodeURIComponent(s.id) + '">View</a>'
      + '<a class="btn btn-sm btn-primary" target="_blank" rel="noopener" href="' + esc(dir) + '">Directions</a></div>'
      + '</article>';
  }).join('');
}
</script>

<?php include 'partials/bottom.php'; ?>
