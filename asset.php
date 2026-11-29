<?php
require_once 'includes/auth.php';
require_once 'includes/assets.php';
require_admin();

$id = (int)($_GET['id'] ?? 0);
$days = (int)ASSET_REPLACEMENT_DAYS;

$st = $pdo->prepare("
    SELECT a.*,
           (SELECT COUNT(*) FROM complaints c WHERE c.asset_id = a.id) AS total_complaints,
           (SELECT COUNT(*) FROM complaints c WHERE c.asset_id = a.id AND c.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) AS recent_complaints
    FROM assets a
    WHERE a.id = ?
    LIMIT 1
");
$st->execute([$days, $id]);
$asset = $st->fetch();

if (!$asset) {
    http_response_code(404);
    exit('Asset not found.');
}

$reasons = evaluate_asset_replacement($asset, (int)$asset['recent_complaints']);
$needsReplacement = count($reasons) > 0;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $desc = trim($_POST['description'] ?? '');
    $costRaw = trim($_POST['cost'] ?? '');
    $performedBy = trim($_POST['performed_by'] ?? '');
    $performedAt = trim($_POST['performed_at'] ?? '');
    $complaintIdRaw = trim($_POST['complaint_id'] ?? '');
    $complaintId = $complaintIdRaw !== '' ? (int)$complaintIdRaw : null;

    if ($desc === '') $errors[] = 'Maintenance description is required.';
    if ($performedBy === '') $errors[] = 'Performed by is required.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $performedAt)) $errors[] = 'Valid maintenance date is required.';
    if ($costRaw !== '' && (!is_numeric($costRaw) || (float)$costRaw < 0)) {
        $errors[] = 'Cost must be a non-negative number.';
    }
    if ($complaintId !== null) {
        $chkC = $pdo->prepare('SELECT id FROM complaints WHERE id = ? AND asset_id = ? LIMIT 1');
        $chkC->execute([$complaintId, $id]);
        if (!$chkC->fetch()) {
            $errors[] = 'Selected complaint is not linked to this asset.';
        }
    }

    if (!$errors) {
        $cost = $costRaw !== '' ? (float)$costRaw : null;
        $ins = $pdo->prepare('INSERT INTO asset_maintenance (asset_id, complaint_id, description, cost, performed_by, performed_at) VALUES (?, ?, ?, ?, ?, ?)');
        $ins->execute([$id, $complaintId, $desc, $cost, $performedBy, $performedAt]);
        header("Location: asset.php?id={$id}&maint_added=1");
        exit;
    }
}

$maintSt = $pdo->prepare('SELECT * FROM asset_maintenance WHERE asset_id = ? ORDER BY performed_at DESC, id DESC');
$maintSt->execute([$id]);
$maintenance = $maintSt->fetchAll();

$compSt = $pdo->prepare('SELECT c.* FROM complaints c WHERE c.asset_id = ? ORDER BY c.created_at DESC');
$compSt->execute([$id]);
$linkedComplaints = $compSt->fetchAll();
$viewerId = (int)$_SESSION['user']['id'];

$page_title = $asset['asset_tag'] . ' · ' . $asset['name'];
include 'includes/header.php';
?>
<div class="detail-head">
  <a href="assets.php" class="back-link">← Back to assets</a>
  <div class="detail-title">
    <div>
      <div class="eyebrow">ASSET · <?= e($asset['asset_tag']) ?></div>
      <h1><?= e($asset['name']) ?></h1>
      <p class="muted"><?= e($asset['type']) ?> · <?= e($asset['location']) ?></p>
    </div>
    <div class="badge-group">
      <?php if ($needsReplacement): ?>
        <span class="priority critical">Needs replacement</span>
      <?php endif; ?>
      <?= status_badge($asset['status']) ?>
      <a href="assets.php?edit=<?= (int)$asset['id'] ?>" class="btn btn-secondary btn-small">Edit asset</a>
    </div>
  </div>
</div>

<?php if (isset($_GET['maint_added'])): ?>
  <div class="alert success">✓ Maintenance record added.</div>
<?php endif; ?>
<?php if ($needsReplacement): ?>
  <div class="alert warning">
    <b>Replacement recommended:</b> <?= e(implode(' · ', $reasons)) ?>
  </div>
<?php endif; ?>
<?php if ($errors): ?>
  <div class="alert error">
    <ul>
      <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<div class="detail-grid">
  <section class="detail-card">
    <div class="section-head">
      <div>
        <h2>Maintenance history</h2>
        <p class="muted"><?= count($maintenance) ?> recorded service<?= count($maintenance) === 1 ? '' : 's' ?></p>
      </div>
    </div>

    <?php if (!$maintenance): ?>
      <div class="empty-state small">
        <div class="empty-icon">🛠</div>
        <h3>No maintenance records yet</h3>
        <p>Log repairs or routine servicing using the form below.</p>
      </div>
    <?php else: ?>
      <div class="history-list">
        <?php foreach ($maintenance as $m): ?>
          <div class="history-item">
            <div class="history-top">
              <b><?= e($m['performed_by']) ?></b>
              <span class="muted history-time">
                <?= e(date('d M Y', strtotime($m['performed_at']))) ?>
                <?php if ($m['cost'] !== null): ?>
                  · $<?= number_format((float)$m['cost'], 2) ?>
                <?php endif; ?>
              </span>
            </div>
            <p class="history-note"><?= nl2br(e($m['description'])) ?></p>
            <?php if (!empty($m['complaint_id'])): ?>
              <div class="history-actor">
                <a href="complaint.php?id=<?= (int)$m['complaint_id'] ?>" class="text-link">Linked Complaint #<?= (int)$m['complaint_id'] ?> →</a>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <aside class="detail-card info-card">
    <h2>Asset specifications</h2>
    <dl>
      <dt>Asset Tag</dt><dd><?= e($asset['asset_tag']) ?></dd>
      <dt>Type</dt><dd><?= e($asset['type']) ?></dd>
      <dt>Location</dt><dd><?= e($asset['location']) ?></dd>
      <dt>Status</dt><dd><?= status_badge($asset['status']) ?></dd>
      <dt>Purchase Date</dt><dd><?= e($asset['purchase_date'] ?: 'Not set') ?></dd>
      <dt>Expected Life</dt><dd><?= (int)$asset['expected_life_years'] ?> years</dd>
      <dt>Last <?= $days ?>d Issues</dt><dd><?= (int)$asset['recent_complaints'] ?></dd>
      <dt>Total Issues</dt><dd><?= (int)$asset['total_complaints'] ?></dd>
    </dl>
  </aside>
</div>

<section class="detail-card admin-update">
  <h2>Add maintenance record</h2>
  <form method="post" class="form-stack">
    <?= csrf_field() ?>
    <div class="update-grid update-grid-3">
      <label>Performed by
        <input type="text" name="performed_by" value="<?= e($_POST['performed_by'] ?? $_SESSION['user']['name']) ?>" required>
      </label>
      <label>Date
        <input type="date" name="performed_at" value="<?= e($_POST['performed_at'] ?? date('Y-m-d')) ?>" required>
      </label>
      <label>Cost <small class="muted">(optional)</small>
        <input type="number" step="0.01" min="0" name="cost" value="<?= e($_POST['cost'] ?? '') ?>" placeholder="0.00">
      </label>
    </div>
    <?php if ($linkedComplaints): ?>
      <label>Linked complaint <small class="muted">(optional)</small>
        <select name="complaint_id">
          <option value="">None</option>
          <?php foreach ($linkedComplaints as $lc): ?>
            <option value="<?= (int)$lc['id'] ?>">#<?= (int)$lc['id'] ?> · <?= e(mb_strimwidth($lc['description'], 0, 50, '…')) ?> (<?= e($lc['status']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>
    <label>Work performed
      <textarea name="description" rows="3" required placeholder="Describe parts replaced, servicing, or diagnostics..."><?= e($_POST['description'] ?? '') ?></textarea>
    </label>
    <div>
      <button type="submit" class="btn btn-primary">Add maintenance record</button>
    </div>
  </form>
</section>

<div class="section-head" style="margin-top:26px;">
  <div>
    <h2>Linked complaints (<?= count($linkedComplaints) ?>)</h2>
    <p class="muted">All campus complaints reported against this asset.</p>
  </div>
</div>

<?php if (!$linkedComplaints): ?>
  <div class="empty-state small">
    <div class="empty-icon">✓</div>
    <h3>No complaints linked</h3>
    <p>No students have reported an issue against this asset yet.</p>
  </div>
<?php else: ?>
  <div class="table-card">
    <div class="data-table">
      <div class="tr th">
        <span>Complaint</span>
        <span>Reporter</span>
        <span>Priority</span>
        <span>Status</span>
        <span></span>
      </div>
      <?php foreach ($linkedComplaints as $lc): ?>
        <a class="tr" href="complaint.php?id=<?= (int)$lc['id'] ?>">
          <span>
            <b>#<?= (int)$lc['id'] ?></b>
            <small><?= e($lc['category']) ?> · <?= e(mb_strimwidth($lc['description'], 0, 44, '…')) ?></small>
          </span>
          <span><?= e(reporter_label($lc, $viewerId)) ?></span>
          <span><?= priority_badge($lc['priority']) ?></span>
          <span><?= status_badge($lc['status']) ?></span>
          <span class="chevron">›</span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
