<?php
require_once __DIR__ . '/partials/session.php';
require 'db.php';
require 'partials/helpers.php';

if (isset($_SESSION['user'])) { header("Location: index.php"); exit(); }

$error   = '';
$success = $_SESSION['success'] ?? '';
unset($_SESSION['success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        $stmt = $conn->prepare("SELECT id, name, username, email, password, role, is_banned FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user || !password_verify($password, $user['password'])) {
            $error = 'That email and password don\'t match. Try again.';
        } elseif (!empty($user['is_banned'])) {
            $error = 'This account has been suspended. Please contact support.';
        } else {
            session_regenerate_id(true); // new session id after login
            $_SESSION['user'] = [
                'id'       => (int)$user['id'],
                'name'     => $user['name'],
                'username' => $user['username'],
                'email'    => $user['email'],
                'role'     => $user['role'],
            ];
            header('Location: ' . ($user['role'] === 'admin' ? 'admin.php' : 'index.php'));
            exit();
        }
    }
}

$pageTitle = 'Log in';
include 'partials/top.php';
?>
<main class="auth">
  <section class="auth-art">
    <p class="label" style="color:rgba(255,255,255,.8)">Welcome back</p>
    <p class="big">Your next plate is waiting.<span class="deva">खाऊ गल्ली</span></p>
    <div class="dishes"><span>Vada pav</span><span>Malpua</span><span>Filter coffee</span><span>Bun maska</span><span>Misal</span></div>
  </section>

  <section class="auth-form">
    <form method="post" action="login.php" novalidate>
      <h1>Log in</h1>
      <p class="muted" style="margin-bottom:24px">Pick up where you left off: your passport, saved spots and trails.</p>

      <?php if ($error):   ?><div class="alert alert-err" role="alert"><?= e($error) ?></div><?php endif; ?>
      <?php if ($success): ?><div class="alert alert-ok" role="status"><?= e($success) ?></div><?php endif; ?>

      <div class="field">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" autocomplete="email" required autofocus>
      </div>
      <div class="field">
        <label for="password">Password</label>
        <div class="pw-wrap">
          <input type="password" id="password" name="password" autocomplete="current-password" required>
          <button type="button" onclick="togglePw('password', this)">Show</button>
        </div>
      </div>
      <button class="btn btn-primary btn-block" type="submit" style="margin-top:8px">Log in</button>
      <p class="switch">New here? <a href="register.php">Create an account</a></p>
    </form>
  </section>
</main>

<script>
function togglePw(id, btn){
  var i = document.getElementById(id), show = i.type === 'password';
  i.type = show ? 'text' : 'password'; btn.textContent = show ? 'Hide' : 'Show';
}
</script>

<?php include 'partials/bottom.php'; ?>
