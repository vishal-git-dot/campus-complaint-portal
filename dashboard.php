<?php
require_once 'includes/auth.php';
require_login();
if (($_SESSION['user']['role'] ?? '') !== 'student') {
    redirect_by_role();
}

$uid = (int)$_SESSION['user']['id'];
$stats = [];
foreach (['Pending', 'Assigned', 'In Progress', 'Resolved'] as $s) {
    $q = $pdo->prepare('SELECT COUNT(*) c FROM complaints WHERE user_id = ? AND status = ?');
    $q->execute([$uid, $s]);
    $stats[$s] = (int)$q->fetch()['c'];
}

$q = $pdo->prepare('SELECT * FROM complaints WHERE user_id = ? ORDER BY created_at DESC LIMIT 5');
$q->execute([$uid]);
$recent = $q->fetchAll();

$page_title = 'Student Dashboard';
include 'includes/header.php';
?>
<div class="page-head">
  <div>
    <div class="eyebrow">STUDENT PORTAL</div>
    <h1>Good day, <?= e(explode(' ', trim($_SESSION['user']['name']))[0]) ?> <span class="wave">👋</span></h1>
    <p class="muted">Track campus issues and see what needs attention.</p>
  </div>
  <a href="submit_complaint.php" class="btn btn-primary">＋ Report an issue</a>
</div>

<div class="stats-grid">
  <div class="stat-card"><span class="stat-icon blue">◷</span><div><b><?= $stats['Pending'] ?></b><span>Pending</span></div></div>
  <div class="stat-card"><span class="stat-icon amber">↗</span><div><b><?= $stats['Assigned'] ?></b><span>Assigned</span></div></div>
  <div class="stat-card"><span class="stat-icon violet">◌</span><div><b><?= $stats['In Progress'] ?></b><span>In progress</span></div></div>
  <div class="stat-card"><span class="stat-icon green">✓</span><div><b><?= $stats['Resolved'] ?></b><span>Resolved</span></div></div>
</div>

<div class="section-head">
  <div>
    <h2>Recent complaints</h2>
    <p class="muted">Your latest reported campus issues.</p>
  </div>
  <a href="my_complaints.php" class="text-link">View all →</a>
</div>

<?php if (!$recent): ?>
  <div class="empty-state">
    <div class="empty-icon">✓</div>
    <h3>No complaints yet</h3>
    <p>Everything looks quiet. If you spot an issue, report it here.</p>
    <a href="submit_complaint.php" class="btn btn-primary">Report your first issue</a>
  </div>
<?php else: ?>
  <div class="complaint-list">
    <?php foreach ($recent as $c): ?>
      <a class="complaint-card" href="complaint.php?id=<?= (int)$c['id'] ?>">
        <div class="category-dot <?= e(strtolower(str_replace(' ', '-', $c['category']))) ?>"></div>
        <div class="complaint-main">
          <div class="complaint-title">
            <b>#<?= e($c['id']) ?> · <?= e($c['description']) ?></b>
            <div class="badge-group">
              <?= priority_badge($c['priority']) ?>
              <?= status_badge($c['status']) ?>
              <?php if (!empty($c['verified_at'])): ?>
                <span class="status verified">Verified</span>
              <?php endif; ?>
            </div>
          </div>
          <div class="complaint-meta">
            <span><?= e($c['category']) ?></span>
            <span>•</span>
            <span><?= e($c['location']) ?></span>
            <span>•</span>
            <span>By <?= e(reporter_label($c, $uid)) ?></span>
            <span>•</span>
            <span><?= e(date('d M Y', strtotime($c['created_at']))) ?></span>
          </div>
        </div>
        <span class="chevron">›</span>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
