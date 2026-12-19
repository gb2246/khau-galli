<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';

if (isset($_SESSION['user'])) { header("Location: index.php"); exit(); }

$errors = [];
$old = ['name' => '', 'username' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name']     ?? '');
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';
    $confirm  = $_POST['confirm']       ?? '';
    $old = compact('name', 'username', 'email');

    if (!preg_match("/^[\p{L} .'-]{2,100}$/u", $name))           $errors['name'] = 'Please enter your name (letters only).';
    if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username))         $errors['username'] = '3–20 characters: letters, numbers and underscores.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))               $errors['email'] = 'Please enter a valid email address.';
    if (strlen($password) < 8)                                    $errors['password'] = 'Use at least 8 characters.';
    elseif ($password !== $confirm)                               $errors['confirm'] = 'The passwords don\'t match.';

    if (!$errors) {
        $stmt = $conn->prepare("SELECT email = ? AS same_email FROM users WHERE email = ? OR username = ? LIMIT 1");
        $stmt->bind_param("sss", $email, $email, $username);
        $stmt->execute();
        $taken = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($taken) {
            if ($taken['same_email']) $errors['email'] = 'An account with this email already exists. Try logging in.';
            else                      $errors['username'] = 'That username is taken. Try another.';
        }
    }

    if (!$errors) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO users (name, username, email, password, role) VALUES (?, ?, ?, ?, 'user')");
        $stmt->bind_param("ssss", $name, $username, $email, $hashed);
        if ($stmt->execute()) {
            $_SESSION['success'] = 'Account created. Log in to start your Food Passport.';
            header("Location: login.php");
            exit();
        }
        $errors['form'] = 'Something went wrong. Please try again.';
    }
}

function fieldError(array $errors, string $k): string {
    return isset($errors[$k]) ? '<p class="small" style="color:var(--rani-dk);margin-top:6px;font-weight:600">' . e($errors[$k]) . '</p>' : '';
}

$pageTitle = 'Sign up';
include 'partials/top.php';
?>
<main class="auth">
  <section class="auth-art" style="background:var(--neel)">
    <p class="label" style="color:rgba(255,255,255,.8)">Join Khau Galli</p>
    <p class="big">Eat your way across Mumbai.<span class="deva">खाऊ गल्ली</span></p>
    <ul style="list-style:none;display:grid;gap:10px;font-weight:600">
      <li class="row"><?= icon('stamp') ?> Collect a stamp at every spot you visit</li>
      <li class="row"><?= icon('heart') ?> Save trails and spots for later</li>
      <li class="row"><?= icon('star') ?> Review what you ate and help others order</li>
    </ul>
  </section>

  <section class="auth-form">
    <form method="post" action="register.php" novalidate>
      <h1>Sign up</h1>
      <p class="muted" style="margin-bottom:24px">It takes a minute. We only ask for what we need.</p>
      <?php if (isset($errors['form'])): ?><div class="alert alert-err" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>

      <div class="field">
        <label for="name">Your name</label>
        <input type="text" id="name" name="name" value="<?= e($old['name']) ?>" autocomplete="name" required>
        <?= fieldError($errors, 'name') ?>
      </div>
      <div class="field">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" value="<?= e($old['username']) ?>" autocomplete="username" placeholder="e.g. vadapav_fan" required>
        <?= fieldError($errors, 'username') ?: '<p class="small muted" style="margin-top:6px">Shown on your reviews.</p>' ?>
      </div>
      <div class="field">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($old['email']) ?>" autocomplete="email" required>
        <?= fieldError($errors, 'email') ?>
      </div>
      <div class="form-grid">
        <div class="field">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" autocomplete="new-password" minlength="8" required>
          <?= fieldError($errors, 'password') ?: '<p class="small muted" style="margin-top:6px">8+ characters.</p>' ?>
        </div>
        <div class="field">
          <label for="confirm">Confirm password</label>
          <input type="password" id="confirm" name="confirm" autocomplete="new-password" required>
          <?= fieldError($errors, 'confirm') ?>
        </div>
      </div>
      <button class="btn btn-primary btn-block" type="submit" style="margin-top:6px">Create account</button>
      <p class="switch">Already have an account? <a href="login.php">Log in</a></p>
    </form>
  </section>
</main>

<?php include 'partials/bottom.php'; ?>
