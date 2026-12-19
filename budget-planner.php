<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';
$user   = requireLogin();
$budget = (int)($_GET['budget'] ?? 0);
$budget = $budget ? max(50, min(2000, $budget)) : 0;
$diet   = $_GET['diet'] ?? '';
if (!in_array($diet, ['', 'veg', 'nonveg'], true)) $diet = '';

// "₹200-400" -> [200, 400]
function priceRange(?string $s): array {
    preg_match_all('/\d+/', $s ?? '', $m);
    $n = array_map('intval', $m[0]);
    return $n ? [min($n), max($n)] : [0, 0];
}

$trailResults = $spotResults = [];
if ($budget) {
    $trails = $conn->query("SELECT t.*, COUNT(fs.id) AS spots FROM trails t LEFT JOIN food_spots fs ON fs.trail_id = t.id GROUP BY t.id")->fetch_all(MYSQLI_ASSOC);
    foreach ($trails as $t) {
        [$lo, $hi] = priceRange($t['cost']);
        if ($hi && $hi <= $budget) { $t['hi'] = $hi; $trailResults[] = $t; }
    }
    usort($trailResults, fn($a, $b) => $a['hi'] <=> $b['hi']);

    $sql = "SELECT fs.*, t.name AS trail_name FROM food_spots fs JOIN trails t ON fs.trail_id = t.id";
    if ($diet === 'veg')    $sql .= " WHERE fs.type = 'veg'";
    if ($diet === 'nonveg') $sql .= " WHERE fs.type IN ('nonveg','both')";
    foreach ($conn->query($sql)->fetch_all(MYSQLI_ASSOC) as $s) {
        [$lo, $hi] = priceRange($s['price_range']);
        if ($hi && $hi <= $budget) { $s['hi'] = $hi; $spotResults[] = $s; }
    }
    usort($spotResults, fn($a, $b) => $a['hi'] <=> $b['hi']);
}
$shown = $budget ?: 300;

$pageTitle = 'Budget planner';
$activeNav = 'budget';
include 'partials/top.php';
?>
<style>
.planner { border-radius: var(--r-lg); padding: 28px; display: grid; grid-template-columns: 1fr auto; gap: 24px 32px; align-items: end; margin-top: 12px; }
.planner .amount { font-family: var(--brand); font-size: clamp(3rem, 7vw, 4.6rem); line-height: 1; }
.planner .amount small { font-family: var(--body); font-size: 1rem; font-weight: 700; opacity: .8; margin-left: 6px; }
.planner input[type=range] { width: 100%; accent-color: var(--ink); margin-top: 14px; height: 28px; }
.planner .ticks { display: flex; justify-content: space-between; font-size: .8rem; font-weight: 700; opacity: .75; }
.planner .diet { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 16px; }
.planner .chip { background: rgba(255,255,255,.5); border-color: rgba(43,36,32,.25); font-family: var(--body); cursor: pointer; }
.planner .chip.on { background: var(--ink); color: #fff; border-color: var(--ink); }
.fit { display: flex; align-items: center; gap: 8px; font-size: .85rem; color: var(--muted); font-weight: 600; }
.fit .bar { width: 90px; height: 6px; border-radius: 999px; background: var(--line); overflow: hidden; }
.fit .bar span { display: block; height: 100%; background: var(--olive); }
.result-row { display: grid; grid-template-columns: 1fr auto; gap: 16px; align-items: center; padding: 16px 20px; }
.result-row h3 a { text-decoration: none; }
@media (max-width: 700px) { .planner { grid-template-columns: 1fr; } .result-row { grid-template-columns: 1fr; } }
</style>

<main class="page">
  <div class="wrap">
    <header class="page-hero">
      <p class="label">Eat well on any budget</p>
      <h1>Budget planner</h1>
    </header>

    <form class="planner block-tangerine" method="get" action="budget-planner.php">
      <div>
        <label for="budget" style="margin:0">How much can you spend per person?</label>
        <div class="amount">₹<span id="amt"><?= $shown ?></span><small>per person</small></div>
        <input type="range" id="budget" name="budget" min="50" max="1000" step="50" value="<?= min($shown, 1000) ?>" oninput="document.getElementById('amt').textContent=this.value">
        <div class="ticks"><span>₹50</span><span>₹500</span><span>₹1000</span></div>
        <input type="hidden" name="diet" id="dietInput" value="<?= e($diet) ?>">
        <div class="diet" role="group" aria-label="Diet">
          <?php foreach (['' => 'Everything', 'veg' => 'Pure veg', 'nonveg' => 'Non-veg'] as $v => $l): ?>
            <button type="button" class="chip <?= $diet === $v ? 'on' : '' ?>" onclick="pickDiet('<?= $v ?>', this)"><?= $l ?></button>
          <?php endforeach; ?>
        </div>
      </div>
      <button class="btn" type="submit">Show what fits <?= icon('arrow') ?></button>
    </form>

    <?php if (!$budget): ?>
      <div class="empty" style="margin-top:28px">
        <?= icon('wallet') ?>
        <h3>Set a budget to start</h3>
        <p>We'll show trails and spots where a meal costs no more than that.</p>
      </div>
    <?php else: ?>
      <section class="section" style="padding-top:36px">
        <div class="section-head"><h2>Trails under ₹<?= $budget ?></h2><span class="muted small"><?= count($trailResults) ?> found</span></div>
        <?php if (!$trailResults): ?>
          <div class="empty"><h3>No full trail fits ₹<?= $budget ?></h3><p>Try a little more, or pick single spots below.</p></div>
        <?php else: ?>
          <div class="spot-list">
            <?php foreach ($trailResults as $t): ?>
            <article class="card result-row">
              <div>
                <h3><a href="trail-details.php?id=<?= (int)$t['id'] ?>"><?= e($t['name']) ?></a></h3>
                <div class="meta" style="margin:4px 0 8px"><span><?= e($t['area']) ?></span><span><?= (int)$t['spots'] ?> spots</span><?php if ($t['duration']): ?><span><?= e($t['duration']) ?></span><?php endif; ?></div>
                <div class="fit"><span class="tag tag-cost"><?= e($t['cost']) ?></span><span class="bar"><span style="width:<?= round($t['hi'] / $budget * 100) ?>%"></span></span> ₹<?= $budget - $t['hi'] ?> to spare</div>
              </div>
              <a class="btn btn-outline btn-sm" href="trail-details.php?id=<?= (int)$t['id'] ?>">View trail</a>
            </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <section class="section">
        <div class="section-head"><h2>Spots under ₹<?= $budget ?></h2><span class="muted small"><?= count($spotResults) ?> found</span></div>
        <?php if (!$spotResults): ?>
          <div class="empty"><h3>Nothing fits yet</h3><p>Raise the budget<?= $diet ? ' or remove the diet filter' : '' ?>.</p></div>
        <?php else: ?>
          <div class="grid">
            <?php foreach ($spotResults as $s): ?>
            <a class="card" href="spot-details.php?id=<?= (int)$s['id'] ?>">
              <div class="card-body">
                <p class="label"><?= e($s['area']) ?></p>
                <h3><?= e($s['name']) ?></h3>
                <div class="tags"><?= typeTag($s['type']) ?><span class="tag tag-cost"><?= e($s['price_range']) ?></span></div>
              </div>
              <div class="card-foot"><span class="small muted">On <?= e($s['trail_name']) ?></span><span class="small" style="font-weight:700">View →</span></div>
            </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </div>
</main>

<script>
function pickDiet(v, el){
  document.getElementById('dietInput').value = v;
  document.querySelectorAll('.planner .chip').forEach(function(c){ c.classList.toggle('on', c === el); });
}
</script>

<?php include 'partials/bottom.php'; ?>
