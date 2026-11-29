<?php
require_once 'includes/auth.php';

if (!empty($_SESSION['user'])) {
    redirect_by_role();
}

$error = '';
$info = '';
if (isset($_GET['registered'])) {
    $info = 'Registration successful! Sign in with your college email and password.';
} elseif (isset($_GET['inactive'])) {
    $error = 'Your account is currently inactive. Please contact an administrator.';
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
            $error = 'Your account has been deactivated. Contact an administrator.';
        } elseif ($u['role'] !== 'student') {
            $error = 'Student login only. Please use the Staff Login or Admin Login page for your account.';
        } else {
            session_regenerate_id(true);
            unset($u['password']);
            $_SESSION['user'] = $u;
            redirect_by_role();
        }
    } else {
        $error = 'Email or password is incorrect.';
    }
}

$page_title = 'Student Sign in';
include 'includes/header.php';
?>
<section class="auth-page">
  <div class="auth-visual">
    <div class="visual-badge">STUDENT PORTAL</div>
    <h1>Make campus better, <em>one issue at a time.</em></h1>
    <p>Report problems, follow progress, and help your campus team keep things running smoothly.</p>
    <div class="visual-flow"><span>Report</span><i>→</i><span>Resolve</span><i>→</i><span>Verify</span></div>
  </div>
  <div class="auth-card">
    <div class="eyebrow">STUDENT SIGN IN</div>
    <h2>Sign in to CampusCare</h2>
    <p class="muted">Use your student account to report and track campus issues.</p>

    <?php if ($info): ?>
      <div class="alert success">✓ <?= e($info) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert error">⚠ <?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="form-stack">
      <?= csrf_field() ?>
      <label>College Email
        <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required autocomplete="email" placeholder="you<?= e(COLLEGE_EMAIL_DOMAIN) ?>">
      </label>
      <label>Password
        <input type="password" name="password" required autocomplete="current-password" placeholder="••••••••">
      </label>
      <button class="btn btn-primary btn-wide" type="submit">Sign in <span>→</span></button>
    </form>

    <div class="auth-links">
      <span>New student? <a href="register.php" class="text-link">Register with college email</a></span>
      <span class="auth-portals">
        <a href="staff_login.php">Staff login</a> · <a href="admin_login.php">Admin login</a>
      </span>
    </div>

    <div class="demo-box">
      <b>Demo student access</b>
      <span>Student: student@campus.local / password123</span>
    </div>
  </div>
</section>
<?php include 'includes/footer.php'; ?>
