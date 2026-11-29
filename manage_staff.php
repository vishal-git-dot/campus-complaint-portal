<?php
require_once 'includes/auth.php';
require_admin();

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $password = $_POST['password'] ?? '';

        if (mb_strlen($name) < 2) {
            $errors[] = 'Staff name must be at least 2 characters.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (mb_strlen($department) < 2) {
            $errors[] = 'Please specify a department.';
        }
        if (strlen($password) < 6) {
            $errors[] = 'Temporary password must be at least 6 characters.';
        }

        if (!$errors) {
            $chk = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $chk->execute([$email]);
            if ($chk->fetch()) {
                $errors[] = 'An account with this email already exists.';
            }
        }

        if (!$errors) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $st = $pdo->prepare("INSERT INTO users (name, email, password, role, department, is_active) VALUES (?, ?, ?, 'staff', ?, 1)");
            $st->execute([$name, $email, $hash, $department]);
            header('Location: manage_staff.php?created=1');
            exit;
        }
    } elseif ($action === 'toggle') {
        $staffId = (int)($_POST['staff_id'] ?? 0);
        $st = $pdo->prepare("UPDATE users SET is_active = 1 - is_active WHERE id = ? AND role = 'staff'");
        $st->execute([$staffId]);
        header('Location: manage_staff.php?toggled=1');
        exit;
    }
}

if (isset($_GET['created'])) {
    $success = 'Staff account created successfully.';
} elseif (isset($_GET['toggled'])) {
    $success = 'Staff account status updated.';
}

$staffList = $pdo->query("
    SELECT u.id, u.name, u.email, u.department, u.is_active, u.created_at,
           (SELECT COUNT(*) FROM complaints c WHERE c.assigned_staff_id = u.id AND c.status != 'Resolved') AS open_count,
           (SELECT COUNT(*) FROM complaints c WHERE c.assigned_staff_id = u.id) AS total_count
    FROM users u
    WHERE u.role = 'staff'
    ORDER BY u.is_active DESC, u.name ASC
")->fetchAll();

$page_title = 'Manage Staff';
include 'includes/header.php';
?>
<div class="page-head compact">
  <div>
    <div class="eyebrow">TEAM DIRECTORY</div>
    <h1>Manage staff accounts</h1>
    <p class="muted">Create maintenance staff logins and manage active access.</p>
  </div>
</div>

<?php if ($success): ?>
  <div class="alert success">✓ <?= e($success) ?></div>
<?php endif; ?>
<?php if ($errors): ?>
  <div class="alert error">
    <b>Please check the form:</b>
    <ul>
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<div class="split-grid">
  <section class="detail-card">
    <div class="detail-card-head compact-head">
      <h2>Add staff member</h2>
      <p class="muted">Create a new staff account with a temporary password.</p>
    </div>
    <form method="post" class="form-stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <label>Full Name
        <input type="text" name="name" value="<?= e($_POST['name'] ?? '') ?>" required placeholder="e.g. Alex Rivera">
      </label>
      <label>Email
        <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required placeholder="alex.rivera@campus.edu">
      </label>
      <label>Department
        <input type="text" name="department" value="<?= e($_POST['department'] ?? '') ?>" required placeholder="e.g. Electrical, IT Support, Plumbing">
      </label>
      <label>Temporary Password
        <input type="password" name="password" required minlength="6" placeholder="Minimum 6 characters">
      </label>
      <button type="submit" class="btn btn-primary">Create staff account</button>
    </form>
  </section>

  <section class="table-card">
    <div class="card-bar">
      <div>
        <h2>Staff accounts (<?= count($staffList) ?>)</h2>
        <p class="muted">Active staff appear in the complaint assignment dropdown.</p>
      </div>
    </div>
    <?php if (!$staffList): ?>
      <div class="empty-state small">
        <div class="empty-icon">👥</div>
        <h3>No staff accounts yet</h3>
        <p>Use the form on the left to add your first staff member.</p>
      </div>
    <?php else: ?>
      <div class="data-table staff-table">
        <div class="tr th">
          <span>Staff Member</span>
          <span>Department</span>
          <span>Workload</span>
          <span>Status</span>
          <span>Action</span>
        </div>
        <?php foreach ($staffList as $s): ?>
          <div class="tr">
            <span>
              <b><?= e($s['name']) ?></b>
              <small><?= e($s['email']) ?></small>
            </span>
            <span><?= e($s['department'] ?: '—') ?></span>
            <span>
              <b><?= (int)$s['open_count'] ?> open</b>
              <small><?= (int)$s['total_count'] ?> total assigned</small>
            </span>
            <span>
              <?php if ((int)$s['is_active']): ?>
                <span class="status resolved">Active</span>
              <?php else: ?>
                <span class="status inactive">Inactive</span>
              <?php endif; ?>
            </span>
            <span>
              <form method="post" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="staff_id" value="<?= (int)$s['id'] ?>">
                <button type="submit" class="btn btn-small <?= (int)$s['is_active'] ? 'btn-ghost' : 'btn-secondary' ?>">
                  <?= (int)$s['is_active'] ? 'Deactivate' : 'Activate' ?>
                </button>
              </form>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>
<?php include 'includes/footer.php'; ?>
