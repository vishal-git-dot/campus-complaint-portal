<?php
require_once 'includes/auth.php';

if (!empty($_SESSION['user'])) {
    redirect_by_role();
}

$error = '';
if (isset($_GET['inactive'])) {
    $error = 'Your administrator account is inactive.';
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
            $error = 'This account has been deactivated.';
        } elseif ($u['role'] !== 'admin') {
            $error = 'Administrator accounts only. Students and staff must sign in through their dedicated portals.';
        } else {
            session_regenerate_id(true);
            unset($u['password']);
            $_SESSION['user'] = $u;
            redirect_by_role();
        }
    } else {
        $error = 'Administrator email or password is incorrect.';
    }
}

$page_title = 'Admin Sign in';
include 'includes/header.php';
?>
<section class="auth-page">
  <div class="auth-visual">
    <div class="visual-badge">ADMINISTRATION</div>
    <h1>Manage campus operations <em>with clarity.</em></h1>
    <p>Prioritize incoming complaints, assign maintenance staff, monitor SLAs, and track campus assets.</p>
    <div class="visual-flow"><span>Triage</span><i>→</i><span>Assign</span><i>→</i><span>Monitor SLA</span></div>
  </div>
  <div class="auth-card">
    <div class="eyebrow">ADMIN PORTAL</div>
    <h2>Administrator sign in</h2>
    <p class="muted">Restricted to authorized campus administrators.</p>

    <?php if ($error): ?>
      <div class="alert error">⚠ <?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="form-stack">
      <?= csrf_field() ?>
      <label>Admin Email
        <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required autocomplete="email" placeholder="admin@campus.local">
      </label>
      <label>Password
        <input type="password" name="password" required autocomplete="current-password" placeholder="••••••••">
      </label>
      <button class="btn btn-primary btn-wide" type="submit">Sign in to Admin <span>→</span></button>
    </form>

    <div class="auth-links">
      <span class="auth-portals">
        <a href="login.php">Student login</a> · <a href="staff_login.php">Staff login</a>
      </span>
    </div>

    <div class="demo-box">
      <b>Demo admin access</b>
      <span>Admin: admin@campus.local / admin123</span>
    </div>
  </div>
</section>
<?php include 'includes/footer.php'; ?>
