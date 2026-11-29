<?php
require_once 'includes/auth.php';

if (!empty($_SESSION['user'])) {
    redirect_by_role();
}

$errors = [];
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (mb_strlen($name) < 2) {
        $errors[] = 'Please enter your full name (at least 2 characters).';
    }

    $domain = strtolower(COLLEGE_EMAIL_DOMAIN);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with(strtolower($email), $domain)) {
        $errors[] = 'Please use a valid college email ending with ' . COLLEGE_EMAIL_DOMAIN . '.';
    }

    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }

    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        $chk = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $chk->execute([$email]);
        if ($chk->fetch()) {
            $errors[] = 'An account with this college email is already registered.';
        }
    }

    if (!$errors) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $st = $pdo->prepare("INSERT INTO users (name, email, password, role, is_active) VALUES (?, ?, ?, 'student', 1)");
        $st->execute([$name, $email, $hash]);
        header('Location: login.php?registered=1');
        exit;
    }
}

$page_title = 'Student Registration';
include 'includes/header.php';
?>
<section class="auth-page">
  <div class="auth-visual">
    <div class="visual-badge">STUDENT REGISTRATION</div>
    <h1>Join CampusCare with your <em>college email.</em></h1>
    <p>Create your student account to submit maintenance issues, track real-time progress, and verify fixes.</p>
    <div class="visual-flow"><span>Register</span><i>→</i><span>Report</span><i>→</i><span>Track</span></div>
  </div>
  <div class="auth-card">
    <div class="eyebrow">CREATE ACCOUNT</div>
    <h2>Student registration</h2>
    <p class="muted">Must use an email ending with <strong><?= e(COLLEGE_EMAIL_DOMAIN) ?></strong>.</p>

    <?php if ($errors): ?>
      <div class="alert error">
        <b>Please fix the following:</b>
        <ul>
          <?php foreach ($errors as $err): ?>
            <li><?= e($err) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="post" class="form-stack">
      <?= csrf_field() ?>
      <label>Full Name
        <input type="text" name="name" value="<?= e($name) ?>" required autocomplete="name" placeholder="Jane Doe">
      </label>
      <label>College Email
        <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email" placeholder="you<?= e(COLLEGE_EMAIL_DOMAIN) ?>">
      </label>
      <label>Password
        <input type="password" name="password" required minlength="6" autocomplete="new-password" placeholder="Minimum 6 characters">
      </label>
      <label>Confirm Password
        <input type="password" name="confirm_password" required minlength="6" autocomplete="new-password" placeholder="Repeat your password">
      </label>
      <button class="btn btn-primary btn-wide" type="submit">Create student account <span>→</span></button>
    </form>

    <div class="auth-links">
      <span>Already have an account? <a href="login.php" class="text-link">Sign in</a></span>
      <span class="auth-portals">
        <a href="staff_login.php">Staff login</a> · <a href="admin_login.php">Admin login</a>
      </span>
    </div>
  </div>
</section>
<?php include 'includes/footer.php'; ?>
