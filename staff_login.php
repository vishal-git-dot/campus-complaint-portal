<?php
require_once 'includes/auth.php';

if (!empty($_SESSION['user'])) {
    redirect_by_role();
}

$error = '';
if (isset($_GET['inactive'])) {
    $error = 'Your staff account has been deactivated. Contact an administrator.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $st = $pdo->prepare('SELECT id, name, email, password, role, department, is_active FROM users WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    $u = $st->fetch();

    if ($u && password_verify($password, $u['password'])) {
        if (!(int)$u['is_active']) {
            $error = 'Your staff account is currently deactivated. Contact an administrator.';
        } elseif ($u['role'] !== 'staff') {
            $error = 'Staff accounts only. Please use the Student Login or Admin Login page.';
        } else {
            session_regenerate_id(true);
            unset($u['password']);
            $_SESSION['user'] = $u;
            redirect_by_role();
        }
    } else {
        $error = 'Staff email or password is incorrect.';
    }
}

$page_title = 'Staff Sign in';
include 'includes/header.php';
?>
<section class="auth-page">
  <div class="auth-visual">
    <div class="visual-badge">MAINTENANCE & STAFF</div>
    <h1>Resolve assigned issues <em>faster.</em></h1>
    <p>View your assigned work queue, inspect linked campus assets, and update resolution progress in real time.</p>
    <div class="visual-flow"><span>Assigned</span><i>→</i><span>In Progress</span><i>→</i><span>Resolved</span></div>
  </div>
  <div class="auth-card">
    <div class="eyebrow">STAFF PORTAL</div>
    <h2>Staff sign in</h2>
    <p class="muted">Sign in with your campus maintenance or operations staff account.</p>

    <?php if ($error): ?>
      <div class="alert error">⚠ <?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="form-stack">
      <?= csrf_field() ?>
      <label>Staff Email
        <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required autocomplete="email" placeholder="staff@campus.edu">
      </label>
      <label>Password
        <input type="password" name="password" required autocomplete="current-password" placeholder="••••••••">
      </label>
      <button class="btn btn-primary btn-wide" type="submit">Sign in to Staff Queue <span>→</span></button>
    </form>

    <div class="auth-links">
      <span class="auth-portals">
        <a href="login.php">Student login</a> · <a href="admin_login.php">Admin login</a>
      </span>
    </div>

    <div class="demo-box">
      <b>Demo staff access</b>
      <span>Staff: staff@campus.edu / staff123</span>
    </div>
  </div>
</section>
<?php include 'includes/footer.php'; ?>
