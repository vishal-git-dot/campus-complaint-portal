<?php
require_once 'includes/auth.php';
require_login();

$allowedTypes = ['Classroom', 'Laboratory', 'Library', 'Hostel', 'Canteen', 'Washroom', 'Sports', 'Auditorium', 'Parking', 'Other'];

$q = trim($_GET['q'] ?? '');
$type = trim($_GET['type'] ?? '');
$availableOnly = !empty($_GET['available_only']);

$sql = 'SELECT * FROM facilities WHERE 1=1';
$args = [];

if ($q !== '') {
    $sql .= ' AND (name LIKE ? OR block LIKE ? OR location LIKE ? OR description LIKE ?)';
    $like = "%$q%";
    $args = array_merge($args, [$like, $like, $like, $like]);
}
if ($type !== '' && in_array($type, $allowedTypes, true)) {
    $sql .= ' AND type = ?';
    $args[] = $type;
}
if ($availableOnly) {
    $sql .= " AND status = 'Available'";
}

$sql .= ' ORDER BY block ASC, name ASC';
$st = $pdo->prepare($sql);
$st->execute($args);
$facilities = $st->fetchAll();

$isStudent = ($_SESSION['user']['role'] ?? '') === 'student';

$page_title = 'Campus Facilities';
include 'includes/header.php';
?>
<div class="page-head compact">
  <div>
    <div class="eyebrow">CAMPUS DIRECTORY</div>
    <h1>Campus facilities</h1>
    <p class="muted">Browse classrooms, labs, hostels, and shared campus spaces and check availability.</p>
  </div>
  <?php if ($isStudent): ?>
    <a href="submit_complaint.php" class="btn btn-primary">＋ Report an issue</a>
  <?php endif; ?>
</div>

<form class="filters filters-wrap" method="get">
  <div class="search-wrap">
    <span>⌕</span>
    <input name="q" value="<?= e($q) ?>" placeholder="Search by facility name, block, or location...">
  </div>
  <select name="type">
    <option value="">All facility types</option>
    <?php foreach ($allowedTypes as $t): ?>
      <option value="<?= e($t) ?>" <?= $type === $t ? 'selected' : '' ?>><?= e($t) ?></option>
    <?php endforeach; ?>
  </select>
  <label class="checkbox-filter">
    <input type="checkbox" name="available_only" value="1" <?= $availableOnly ? 'checked' : '' ?>>
    <span>Available only</span>
  </label>
  <button class="btn btn-secondary" type="submit">Filter</button>
  <?php if ($q !== '' || $type !== '' || $availableOnly): ?>
    <a class="btn btn-ghost" href="facilities.php">Clear</a>
  <?php endif; ?>
</form>

<div class="results-label"><?= count($facilities) ?> facilit<?= count($facilities) === 1 ? 'y' : 'ies' ?></div>

<?php if (!$facilities): ?>
  <div class="empty-state small">
    <div class="empty-icon">🏛</div>
    <h3>No matching facilities</h3>
    <p>Try adjusting your search query or clearing the filters.</p>
  </div>
<?php else: ?>
  <div class="facilities-grid">
    <?php foreach ($facilities as $f): ?>
      <article class="detail-card facility-card">
        <div class="facility-card-top">
          <span class="facility-type-pill"><?= e($f['type']) ?></span>
          <?= status_badge($f['status']) ?>
        </div>
        <h3><?= e($f['name']) ?></h3>
        <div class="complaint-meta">
          <span>🏢 <?= e($f['block']) ?></span>
          <span>•</span>
          <span>📍 <?= e($f['location']) ?></span>
        </div>
        <?php if (!empty($f['description'])): ?>
          <p class="facility-desc"><?= nl2br(e($f['description'])) ?></p>
        <?php endif; ?>
        <?php if ($isStudent): ?>
          <div class="facility-card-foot">
            <a href="submit_complaint.php?facility_id=<?= (int)$f['id'] ?>" class="text-link">Report issue for this facility →</a>
          </div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
