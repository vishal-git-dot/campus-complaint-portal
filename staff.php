<?php
require_once 'includes/auth.php';
require_staff();

$staffId = (int)$_SESSION['user']['id'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $cid = (int)($_POST['complaint_id'] ?? 0);
    $newStatus = $_POST['status'] ?? '';
    $note = trim($_POST['note'] ?? '');

    $st = $pdo->prepare('SELECT * FROM complaints WHERE id = ? AND assigned_staff_id = ? LIMIT 1');
    $st->execute([$cid, $staffId]);
    $c = $st->fetch();

    if (!$c) {
        http_response_code(403);
        exit('Access denied.');
    }

    if (is_complaint_locked($c)) {
        http_response_code(403);
        exit('This complaint is Resolved and locked. Staff cannot edit or reopen a resolved complaint; only the reporting student can reopen it.');
    }

    if (!in_array($newStatus, ['In Progress', 'Resolved'], true)) {
        $error = 'Invalid status selected. Staff can update complaints to In Progress or Resolved.';
    } else {
        $oldStatus = $c['status'];
        $updateNote = $note !== '' ? $note : $c['admin_note'];

        $upd = $pdo->prepare('UPDATE complaints SET status = ?, admin_note = ? WHERE id = ? AND assigned_staff_id = ?');
        $upd->execute([$newStatus, $updateNote, $cid, $staffId]);

        if ($oldStatus !== $newStatus || $note !== '') {
            $logNote = $note !== '' ? $note : "Status updated to {$newStatus}.";
            $hist = $pdo->prepare('INSERT INTO complaint_updates (complaint_id, user_id, old_status, new_status, note) VALUES (?, ?, ?, ?, ?)');
            $hist->execute([$cid, $staffId, $oldStatus, $newStatus, $logNote]);
        }

        if ($oldStatus !== $newStatus) {
            notify(
                $pdo,
                (int)$c['user_id'],
                "Your complaint #{$cid} status changed from {$oldStatus} to {$newStatus}.",
                $cid,
                'status_change'
            );
        }

        if ($newStatus === 'Resolved' && !empty($c['asset_id']) && !empty($_POST['log_maintenance'])) {
            $chk = $pdo->prepare('SELECT id FROM asset_maintenance WHERE complaint_id = ? LIMIT 1');
            $chk->execute([$cid]);
            if (!$chk->fetch()) {
                $costRaw = trim($_POST['maintenance_cost'] ?? '');
                $cost = ($costRaw !== '' && is_numeric($costRaw)) ? (float)$costRaw : null;
                $mDesc = $note !== '' ? $note : "Resolved complaint #{$cid}: {$c['description']}";
                $insM = $pdo->prepare('INSERT INTO asset_maintenance (asset_id, complaint_id, description, cost, performed_by, performed_at) VALUES (?, ?, ?, ?, ?, ?)');
                $insM->execute([(int)$c['asset_id'], $cid, $mDesc, $cost, $_SESSION['user']['name'], date('Y-m-d')]);
            }
        }

        $redirectTo = ($_POST['redirect_to'] ?? '') === 'complaint'
            ? "complaint.php?id={$cid}&updated=1"
            : 'staff.php?updated=1';
        header('Location: ' . $redirectTo);
        exit;
    }
}

$statusFilter = trim($_GET['status'] ?? '');
$stats = [];
foreach (['Assigned', 'In Progress', 'Resolved'] as $s) {
    $q = $pdo->prepare('SELECT COUNT(*) AS c FROM complaints WHERE assigned_staff_id = ? AND status = ?');
    $q->execute([$staffId, $s]);
    $stats[$s] = (int)$q->fetch()['c'];
}

$sql = "SELECT c.*,
               a.asset_tag, a.name AS asset_name, a.type AS asset_type, a.location AS asset_location, a.status AS asset_status,
               fac.name AS facility_name, fac.type AS facility_type, fac.block AS facility_block, fac.status AS facility_status
        FROM complaints c
        LEFT JOIN assets a ON a.id = c.asset_id
        LEFT JOIN facilities fac ON fac.id = c.facility_id
        WHERE c.assigned_staff_id = ?";
$args = [$staffId];
if ($statusFilter !== '') {
    $sql .= ' AND c.status = ?';
    $args[] = $statusFilter;
}
$sql .= " ORDER BY (c.status = 'Resolved') ASC, FIELD(c.priority, 'Critical', 'High', 'Medium', 'Low'), c.created_at DESC";
$st = $pdo->prepare($sql);
$st->execute($args);
$assigned = $st->fetchAll();

$page_title = 'Staff Dashboard';
include 'includes/header.php';
?>
<div class="page-head">
  <div>
    <div class="eyebrow">STAFF WORKSPACE<?= !empty($_SESSION['user']['department']) ? ' · ' . e(strtoupper($_SESSION['user']['department'])) : '' ?></div>
    <h1>Assigned work queue</h1>
    <p class="muted">Update progress, record work notes, and view linked campus facilities and assets.</p>
  </div>
</div>

<?php if (isset($_GET['updated'])): ?>
  <div class="alert success">✓ Complaint updated successfully.</div>
<?php endif; ?>
<?php if ($error): ?>
  <div class="alert error">⚠ <?= e($error) ?></div>
<?php endif; ?>

<div class="stats-grid stats-3">
  <div class="stat-card">
    <span class="stat-icon amber">↗</span>
    <div><b><?= $stats['Assigned'] ?></b><span>Assigned</span></div>
  </div>
  <div class="stat-card">
    <span class="stat-icon violet">◌</span>
    <div><b><?= $stats['In Progress'] ?></b><span>In progress</span></div>
  </div>
  <div class="stat-card">
    <span class="stat-icon green">✓</span>
    <div><b><?= $stats['Resolved'] ?></b><span>Resolved</span></div>
  </div>
</div>

<form class="filters" method="get">
  <select name="status">
    <option value="">All assigned statuses</option>
    <?php foreach (['Assigned', 'In Progress', 'Resolved'] as $s): ?>
      <option value="<?= e($s) ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= e($s) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-secondary" type="submit">Filter</button>
  <?php if ($statusFilter !== ''): ?>
    <a class="btn btn-ghost" href="staff.php">Clear</a>
  <?php endif; ?>
</form>

<?php if (!$assigned): ?>
  <div class="empty-state">
    <div class="empty-icon">✓</div>
    <h3>No complaints in your queue</h3>
    <p>Issues assigned to you by an administrator will appear here.</p>
  </div>
<?php else: ?>
  <div class="staff-queue">
    <?php foreach ($assigned as $c): ?>
      <?php $locked = is_complaint_locked($c); ?>
      <article class="detail-card staff-card">
        <div class="staff-card-head">
          <div>
            <div class="staff-badges">
              <span class="eyebrow">#<?= (int)$c['id'] ?> · <?= e($c['category']) ?></span>
              <?= priority_badge($c['priority']) ?>
              <?= status_badge($c['status']) ?>
              <?php if ($locked): ?>
                <span class="status locked">🔒 Resolved – locked</span>
              <?php endif; ?>
              <?php if (!empty($c['verified_at'])): ?>
                <span class="status verified">Verified</span>
              <?php endif; ?>
            </div>
            <h3><a href="complaint.php?id=<?= (int)$c['id'] ?>" class="card-title-link"><?= e($c['description']) ?></a></h3>
            <div class="complaint-meta">
              <span>📍 <?= e($c['location']) ?></span>
              <span>•</span>
              <span>Reported by <?= e(reporter_label($c, $staffId)) ?></span>
              <span>•</span>
              <span><?= e(date('d M Y, g:i A', strtotime($c['created_at']))) ?></span>
            </div>
          </div>
          <a href="complaint.php?id=<?= (int)$c['id'] ?>" class="btn btn-ghost btn-small">Full timeline →</a>
        </div>

        <?php if (!empty($c['facility_id'])): ?>
          <div class="linked-asset-pill">
            <strong>Facility:</strong>
            <span><?= e($c['facility_name']) ?></span>
            <span class="muted">(<?= e($c['facility_type']) ?> · <?= e($c['facility_block']) ?>)</span>
            <?= status_badge($c['facility_status']) ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($c['asset_id'])): ?>
          <div class="linked-asset-pill">
            <strong>Linked Asset:</strong>
            <span><?= e($c['asset_tag']) ?> — <?= e($c['asset_name']) ?></span>
            <span class="muted">(<?= e($c['asset_type']) ?> · <?= e($c['asset_location']) ?> · <?= e($c['asset_status']) ?>)</span>
          </div>
        <?php endif; ?>

        <?php if (!empty($c['admin_note'])): ?>
          <div class="inline-note">
            <strong>Latest note:</strong> <?= nl2br(e($c['admin_note'])) ?>
          </div>
        <?php endif; ?>

        <?php if ($locked): ?>
          <div class="locked-notice">
            <span class="status locked">🔒 Resolved – locked</span>
            <span class="muted">Resolved complaints cannot be edited or reopened by staff.</span>
          </div>
        <?php else: ?>
          <form method="post" class="staff-update-form">
            <?= csrf_field() ?>
            <input type="hidden" name="complaint_id" value="<?= (int)$c['id'] ?>">
            <div class="update-grid">
              <label>Update status
                <select name="status">
                  <option value="In Progress" <?= $c['status'] === 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                  <option value="Resolved" <?= $c['status'] === 'Resolved' ? 'selected' : '' ?>>Resolved</option>
                </select>
              </label>
              <label>Work note
                <input type="text" name="note" placeholder="Describe work done or next steps...">
              </label>
            </div>
            <?php if (!empty($c['asset_id'])): ?>
              <label class="checkbox-row">
                <input type="checkbox" name="log_maintenance" value="1" checked>
                <span>If marked Resolved, auto-log maintenance record for <?= e($c['asset_tag']) ?></span>
              </label>
            <?php endif; ?>
            <div class="staff-form-actions">
              <button type="submit" class="btn btn-primary btn-small">Save progress</button>
            </div>
          </form>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
