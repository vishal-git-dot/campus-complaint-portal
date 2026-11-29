<?php
require_once 'includes/auth.php';
require_login();
if (($_SESSION['user']['role'] ?? '') !== 'student') {
    redirect_by_role();
}

$uid = (int)$_SESSION['user']['id'];
$q = trim($_GET['q'] ?? '');
$status = trim($_GET['status'] ?? '');
$sql = 'SELECT c.*, a.asset_tag, a.name AS asset_name, fac.name AS facility_name
        FROM complaints c
        LEFT JOIN assets a ON a.id = c.asset_id
        LEFT JOIN facilities fac ON fac.id = c.facility_id
        WHERE c.user_id = ?';
$args = [$uid];

if ($q !== '') {
    $sql .= ' AND (c.description LIKE ? OR c.location LIKE ? OR c.category LIKE ?)';
    $like = "%$q%";
    $args = array_merge($args, [$like, $like, $like]);
}
if ($status !== '') {
    $sql .= ' AND c.status = ?';
    $args[] = $status;
}

$sql .= ' ORDER BY c.created_at DESC';
$st = $pdo->prepare($sql);
$st->execute($args);
$rows = $st->fetchAll();

$stageMap = ['Pending' => 1, 'Assigned' => 2, 'In Progress' => 3, 'Resolved' => 4];

$page_title = 'My Complaints';
include 'includes/header.php';
?>
<div class="page-head compact">
  <div>
    <div class="eyebrow">YOUR REPORTS</div>
    <h1>My complaints</h1>
    <p class="muted">Search and track every issue you've reported.</p>
  </div>
  <a href="submit_complaint.php" class="btn btn-primary">＋ New complaint</a>
</div>

<form class="filters" method="get">
  <div class="search-wrap">
    <span>⌕</span>
    <input name="q" value="<?= e($q) ?>" placeholder="Search by issue, category or location...">
  </div>
  <select name="status">
    <option value="">All statuses</option>
    <?php foreach (['Pending', 'Assigned', 'In Progress', 'Resolved'] as $s): ?>
      <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-secondary" type="submit">Filter</button>
  <?php if ($q !== '' || $status !== ''): ?>
    <a class="btn btn-ghost" href="my_complaints.php">Clear</a>
  <?php endif; ?>
</form>

<div class="results-label"><?= count($rows) ?> complaint<?= count($rows) === 1 ? '' : 's' ?></div>

<div class="complaint-list">
  <?php foreach ($rows as $c): ?>
    <?php
      $step = !empty($c['verified_at']) ? 5 : ($stageMap[$c['status']] ?? 1);
      $stageLabel = !empty($c['verified_at']) ? 'Verified' : $c['status'];
    ?>
    <a class="complaint-card" href="complaint.php?id=<?= (int)$c['id'] ?>">
      <div class="category-dot"></div>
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
          <?php if (!empty($c['facility_name'])): ?>
            <span>•</span>
            <span>🏛 <?= e($c['facility_name']) ?></span>
          <?php endif; ?>
          <?php if (!empty($c['asset_tag'])): ?>
            <span>•</span>
            <span>Asset: <?= e($c['asset_tag']) ?></span>
          <?php endif; ?>
          <span>•</span>
          <span>By <?= e(reporter_label($c, $uid)) ?></span>
          <span>•</span>
          <span><?= e(date('d M Y, g:i A', strtotime($c['created_at']))) ?></span>
        </div>
        <div class="mini-progress-wrap" aria-label="Progress step <?= $step ?> of 5">
          <div class="mini-steps">
            <?php for ($i = 1; $i <= 5; $i++): ?>
              <span class="mini-step <?= $i <= $step ? 'done' : '' ?>"></span>
            <?php endfor; ?>
          </div>
          <span class="mini-progress-label">Step <?= $step ?>/5 · <?= e($stageLabel) ?></span>
        </div>
      </div>
      <span class="chevron">›</span>
    </a>
  <?php endforeach; ?>
</div>

<?php if (!$rows): ?>
  <div class="empty-state small">
    <div class="empty-icon">⌕</div>
    <h3>No matching complaints</h3>
    <p>Try another search or clear the filters.</p>
  </div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
