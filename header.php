<?php
// header.php: site header + navigation (included by partials/top.php)
if (session_status() === PHP_SESSION_NONE) { session_start(); }
$user = $_SESSION['user'] ?? null;
$displayName = $user['username'] ?? $user['name'] ?? 'Guest';
$activeNav = $activeNav ?? '';
$navItems = [
  'trails'   => ['trails.php', 'Trails'],
  'nearby'   => ['nearby.php', 'Nearby'],
  'dish'     => ['dish-search.php', 'Find a dish'],
  'budget'   => ['budget-planner.php', 'Budget'],
  'passport' => ['food-passport.php', 'Passport'],
];
?>
<header class="site-header">
  <div class="wrap">
    <a class="logo" href="index.php" aria-label="Khau Galli home">
      <span class="logo-main">Khau Galli</span><span class="logo-deva">खाऊ गल्ली</span>
    </a>

    <?php if ($user): ?>
    <nav class="nav" id="siteNav" aria-label="Main">
      <?php foreach ($navItems as $key => [$href, $label]): ?>
        <a href="<?= $href ?>" class="<?= $activeNav === $key ? 'active' : '' ?>" <?= $activeNav === $key ? 'aria-current="page"' : '' ?>><?= $label ?></a>
      <?php endforeach; ?>
    </nav>

    <div class="header-right">
      <a class="btn btn-sm btn-primary hide-mobile" href="suggest.php"><?= function_exists('icon') ? icon('pin') : '' ?> Add a spot</a>
      <div class="user-menu" id="userMenu">
        <button class="user-btn" aria-haspopup="true" aria-expanded="false" onclick="kgToggle('userDropdown', this)">
          <span class="avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($displayName, 0, 1))) ?></span>
          <span class="name"><?= htmlspecialchars($displayName) ?></span>
        </button>
        <div class="dropdown" id="userDropdown">
          <div class="dropdown-head">Signed in as<strong><?= htmlspecialchars($displayName) ?></strong></div>
          <a href="profile.php">My profile</a>
          <a href="favourites.php">Favourites</a>
          <a href="my-trails.php">My trails</a>
          <a href="suggest.php">Suggest a spot</a>
          <a href="food-passport.php">Food Passport</a>
          <a href="surprise.php">Surprise me</a>
          <?php if (!empty($user['role']) && $user['role'] === 'admin'): ?>
            <div class="divider"></div>
            <a href="admin.php">Admin panel</a>
          <?php endif; ?>
          <div class="divider"></div>
          <a class="logout" href="logout.php">Log out</a>
        </div>
      </div>
      <button class="menu-toggle" aria-label="Open menu" aria-expanded="false" aria-controls="siteNav" onclick="kgToggle('siteNav', this)">
        <svg class="icon" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
      </button>
    </div>
    <?php else: ?>
    <div class="header-right">
      <a class="btn btn-sm btn-quiet" href="login.php">Log in</a>
      <a class="btn btn-sm btn-primary" href="register.php">Sign up</a>
    </div>
    <?php endif; ?>
  </div>
</header>

<?php include_once __DIR__ . '/cookie-banner.php'; ?>

<script>
function kgToggle(id, btn){
  var el = document.getElementById(id);
  var open = el.classList.toggle('open');
  if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
}
document.addEventListener('click', function(e){
  var m = document.getElementById('userMenu'), d = document.getElementById('userDropdown');
  if (m && d && !m.contains(e.target)) d.classList.remove('open');
});
document.addEventListener('keydown', function(e){
  if (e.key === 'Escape') { var d = document.getElementById('userDropdown'); if (d) d.classList.remove('open'); }
});
</script>
