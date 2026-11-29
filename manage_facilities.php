<?php
require_once 'includes/auth.php';
require_admin();

$allowedTypes = ['Classroom', 'Laboratory', 'Library', 'Hostel', 'Canteen', 'Washroom', 'Sports', 'Auditorium', 'Parking', 'Other'];
$allowedStatuses = ['Available', 'Under Maintenance', 'Closed'];
$errors = [];

$editFacility = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM facilities WHERE id = ? LIMIT 1');
    $st->execute([$editId]);
    $editFacility = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'delete') {
        $fid = (int)($_POST['facility_id'] ?? 0);
        $del = $pdo->prepare('DELETE FROM facilities WHERE id = ?');
        $del->execute([$fid]);
        header('Location: manage_facilities.php?saved=deleted');
        exit;
    } elseif ($action === 'status') {
        $fid = (int)($_POST['facility_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        if (!in_array($status, $allowedStatuses, true)) {
            $errors[] = 'Invalid facility status.';
        } else {
            $upd = $pdo->prepare('UPDATE facilities SET status = ? WHERE id = ?');
            $upd->execute([$status, $fid]);
            header('Location: manage_facilities.php?saved=status');
            exit;
        }
    } else {
        $fid = (int)($_POST['facility_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['type'] ?? 'Other';
        $block = trim($_POST['block'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $status = $_POST['status'] ?? 'Available';

        if ($name === '') $errors[] = 'Facility name is required.';
        if (!in_array($type, $allowedTypes, true)) $errors[] = 'Invalid facility type.';
        if ($block === '') $errors[] = 'Block is required.';
        if ($location === '') $errors[] = 'Location is required.';
        if (!in_array($status, $allowedStatuses, true)) $errors[] = 'Invalid status.';

        if (!$errors) {
            if ($fid > 0) {
                $upd = $pdo->prepare('UPDATE facilities SET name = ?, type = ?, block = ?, location = ?, description = ?, status = ? WHERE id = ?');
                $upd->execute([$name, $type, $block, $location, $description !== '' ? $description : null, $status, $fid]);
                header('Location: manage_facilities.php?saved=updated');
                exit;
            } else {
                $ins = $pdo->prepare('INSERT INTO facilities (name, type, block, location, description, status) VALUES (?, ?, ?, ?, ?, ?)');
                $ins->execute([$name, $type, $block, $location, $description !== '' ? $description : null, $status]);
                header('Location: manage_facilities.php?saved=created');
                exit;
            }
        }

        $editFacility = [
            'id' => $fid,
            'name' => $name,
            'type' => $type,
            'block' => $block,
            'location' => $location,
            'description' => $description,
            'status' => $status,
        ];
    }
}

$q = trim($_GET['q'] ?? '');
$typeFilter = trim($_GET['type'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$sql = 'SELECT f.*, (SELECT COUNT(*) FROM complaints c WHERE c.facility_id = f.id) AS complaint_count FROM facilities f WHERE 1=1';
$args = [];

if ($q !== '') {
    $sql .= ' AND (f.name LIKE ? OR f.block LIKE ? OR f.location LIKE ? OR f.description LIKE ?)';
    $like = "%$q%";
    $args = array_merge($args, [$like, $like, $like, $like]);
}
if ($typeFilter !== '' && in_array($typeFilter, $allowedTypes, true)) {
    $sql .= ' AND f.type = ?';
    $args[] = $typeFilter;
}
if ($statusFilter !== '' && in_array($statusFilter, $allowedStatuses, true)) {
    $sql .= ' AND f.status = ?';
    $args[] = $statusFilter;
}

$sql .= ' ORDER BY f.block ASC, f.name ASC';
$st = $pdo->prepare($sql);
$st->execute($args);
$facilities = $st->fetchAll();

$page_title = 'Manage Facilities';
include 'includes/header.php';
?>
<div class="page-head compact">
  <div>
    <div class="eyebrow">CAMPUS INFRASTRUCTURE</div>
    <h1>Manage campus facilities</h1>
    <p class="muted">Add, edit, or delete campus spaces and update operational availability.</p>
  </div>
</div>

<?php if (isset($_GET['saved'])): ?>
  <?php
    $msgMap = [
        'created' => 'Facility added successfully.',
        'updated' => 'Facility updated successfully.',
        'status'  => 'Facility status updated.',
        'deleted' => 'Facility deleted.',
    ];
    $savedMsg = $msgMap[$_GET['saved']] ?? 'Changes saved.';
  ?>
  <div class="alert success">✓ <?= e($savedMsg) ?></div>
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
      <h2><?= $editFacility && !empty($editFacility['id']) ? 'Edit facility' : 'Add facility' ?></h2>
      <p class="muted">Facilities can be linked directly when students report issues.</p>
    </div>
    <form method="post" class="form-stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="facility_id" value="<?= (int)($editFacility['id'] ?? 0) ?>">
      <label>Facility Name
        <input type="text" name="name" value="<?= e($editFacility['name'] ?? '') ?>" required placeholder="e.g. Lecture Hall 101">
      </label>
      <div class="update-grid">
        <label>Type
          <select name="type">
            <?php foreach ($allowedTypes as $t): ?>
              <option value="<?= e($t) ?>" <?= ($editFacility['type'] ?? 'Other') === $t ? 'selected' : '' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Status
          <select name="status">
            <?php foreach ($allowedStatuses as $stOpt): ?>
              <option value="<?= e($stOpt) ?>" <?= ($editFacility['status'] ?? 'Available') === $stOpt ? 'selected' : '' ?>><?= e($stOpt) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <label>Block
        <input type="text" name="block" value="<?= e($editFacility['block'] ?? '') ?>" required placeholder="e.g. Block A">
      </label>
      <label>Location
        <input type="text" name="location" value="<?= e($editFacility['location'] ?? '') ?>" required placeholder="e.g. Block A, 1st Floor, Room 101">
      </label>
      <label>Description <small class="muted">(optional)</small>
        <textarea name="description" rows="3" placeholder="Brief notes on capacity, equipment, or maintenance..."><?= e($editFacility['description'] ?? '') ?></textarea>
      </label>
      <div class="form-actions-inline">
        <button type="submit" class="btn btn-primary"><?= $editFacility && !empty($editFacility['id']) ? 'Save changes' : 'Add facility' ?></button>
        <?php if ($editFacility && !empty($editFacility['id'])): ?>
          <a href="manage_facilities.php" class="btn btn-ghost">Cancel</a>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <div>
    <form class="filters filters-wrap" method="get">
      <div class="search-wrap">
        <span>⌕</span>
        <input name="q" value="<?= e($q) ?>" placeholder="Search facilities, blocks, locations...">
      </div>
      <select name="type">
        <option value="">All types</option>
        <?php foreach ($allowedTypes as $t): ?>
          <option value="<?= e($t) ?>" <?= $typeFilter === $t ? 'selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="status">
        <option value="">All statuses</option>
        <?php foreach ($allowedStatuses as $stOpt): ?>
          <option value="<?= e($stOpt) ?>" <?= $statusFilter === $stOpt ? 'selected' : '' ?>><?= e($stOpt) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-secondary" type="submit">Filter</button>
      <?php if ($q !== '' || $typeFilter !== '' || $statusFilter !== ''): ?>
        <a class="btn btn-ghost" href="manage_facilities.php">Clear</a>
      <?php endif; ?>
    </form>

    <div class="results-label"><?= count($facilities) ?> facilit<?= count($facilities) === 1 ? 'y' : 'ies' ?></div>

    <div class="table-card">
      <?php if (!$facilities): ?>
        <div class="empty-state small">
          <div class="empty-icon">🏛</div>
          <h3>No facilities found</h3>
          <p>Add a campus facility using the form or clear your filters.</p>
        </div>
      <?php else: ?>
        <div class="data-table facilities-table">
          <div class="tr th">
            <span>Facility</span>
            <span>Location</span>
            <span>Status</span>
            <span>Actions</span>
          </div>
          <?php foreach ($facilities as $f): ?>
            <div class="tr">
              <span>
                <b><?= e($f['name']) ?></b>
                <small><?= e($f['type']) ?> · <?= e($f['block']) ?> · <?= (int)$f['complaint_count'] ?> complaint<?= (int)$f['complaint_count'] === 1 ? '' : 's' ?></small>
              </span>
              <span><?= e($f['location']) ?></span>
              <span>
                <form method="post" class="inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="status">
                  <input type="hidden" name="facility_id" value="<?= (int)$f['id'] ?>">
                  <select name="status" class="compact-select" onchange="this.form.submit()" aria-label="Change status for <?= e($f['name']) ?>">
                    <?php foreach ($allowedStatuses as $stOpt): ?>
                      <option value="<?= e($stOpt) ?>" <?= $f['status'] === $stOpt ? 'selected' : '' ?>><?= e($stOpt) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </span>
              <span class="table-actions">
                <a href="manage_facilities.php?edit=<?= (int)$f['id'] ?>" class="btn btn-secondary btn-small">Edit</a>
                <form method="post" class="inline-form" onsubmit="return confirm('Delete facility <?= e(addslashes($f['name'])) ?>?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="facility_id" value="<?= (int)$f['id'] ?>">
                  <button type="submit" class="btn btn-ghost btn-small">Delete</button>
                </form>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>
