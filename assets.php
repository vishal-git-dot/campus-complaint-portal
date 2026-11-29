<?php
require_once 'includes/auth.php';
require_once 'includes/assets.php';
require_admin();

$errors = [];
$allowedTypes = ['Projector', 'AC', 'Computer', 'Other'];
$allowedStatuses = ['Active', 'Under Repair', 'Retired'];

$editAsset = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM assets WHERE id = ? LIMIT 1');
    $st->execute([$editId]);
    $editAsset = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $assetId = (int)($_POST['asset_id'] ?? 0);
    $tag = trim($_POST['asset_tag'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $type = $_POST['type'] ?? 'Other';
    $location = trim($_POST['location'] ?? '');
    $purchaseDate = trim($_POST['purchase_date'] ?? '');
    $lifeYears = (int)($_POST['expected_life_years'] ?? 5);
    $status = $_POST['status'] ?? 'Active';

    if ($tag === '') $errors[] = 'Asset tag is required.';
    if ($name === '') $errors[] = 'Asset name is required.';
    if (!in_array($type, $allowedTypes, true)) $errors[] = 'Invalid asset type.';
    if ($location === '') $errors[] = 'Location is required.';
    if (!in_array($status, $allowedStatuses, true)) $errors[] = 'Invalid status.';
    if ($lifeYears < 1 || $lifeYears > 100) $errors[] = 'Expected life years must be between 1 and 100.';
    if ($purchaseDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $purchaseDate)) {
        $errors[] = 'Purchase date must be a valid YYYY-MM-DD date.';
    }

    if (!$errors) {
        $chk = $pdo->prepare('SELECT id FROM assets WHERE asset_tag = ? AND id != ? LIMIT 1');
        $chk->execute([$tag, $assetId]);
        if ($chk->fetch()) {
            $errors[] = 'Another asset already uses that asset tag.';
        }
    }

    if (!$errors) {
        if ($assetId > 0) {
            $upd = $pdo->prepare('UPDATE assets SET asset_tag = ?, name = ?, type = ?, location = ?, purchase_date = ?, expected_life_years = ?, status = ? WHERE id = ?');
            $upd->execute([$tag, $name, $type, $location, $purchaseDate !== '' ? $purchaseDate : null, $lifeYears, $status, $assetId]);
            header('Location: assets.php?saved=updated');
            exit;
        } else {
            $ins = $pdo->prepare('INSERT INTO assets (asset_tag, name, type, location, purchase_date, expected_life_years, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([$tag, $name, $type, $location, $purchaseDate !== '' ? $purchaseDate : null, $lifeYears, $status]);
            header('Location: assets.php?saved=created');
            exit;
        }
    }

    $editAsset = [
        'id' => $assetId,
        'asset_tag' => $tag,
        'name' => $name,
        'type' => $type,
        'location' => $location,
        'purchase_date' => $purchaseDate,
        'expected_life_years' => $lifeYears,
        'status' => $status,
    ];
}

$q = trim($_GET['q'] ?? '');
$typeFilter = trim($_GET['type'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$assets = get_assets_with_stats($pdo, $q, $typeFilter, $statusFilter);

$page_title = 'Campus Assets';
include 'includes/header.php';
?>
<div class="page-head compact">
  <div>
    <div class="eyebrow">ASSET INVENTORY</div>
    <h1>Campus assets</h1>
    <p class="muted">Track campus equipment, recurring failures, and replacement needs.</p>
  </div>
</div>

<?php if (isset($_GET['saved'])): ?>
  <div class="alert success">✓ Asset <?= $_GET['saved'] === 'updated' ? 'updated' : 'added' ?> successfully.</div>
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
      <h2><?= $editAsset && !empty($editAsset['id']) ? 'Edit asset' : 'Add new asset' ?></h2>
      <p class="muted">Register campus equipment so complaints and maintenance can be linked.</p>
    </div>
    <form method="post" class="form-stack">
      <?= csrf_field() ?>
      <input type="hidden" name="asset_id" value="<?= (int)($editAsset['id'] ?? 0) ?>">
      <label>Asset Tag
        <input type="text" name="asset_tag" value="<?= e($editAsset['asset_tag'] ?? '') ?>" required placeholder="e.g. PROJ-B204">
      </label>
      <label>Asset Name
        <input type="text" name="name" value="<?= e($editAsset['name'] ?? '') ?>" required placeholder="e.g. Epson Classroom Projector">
      </label>
      <div class="update-grid">
        <label>Type
          <select name="type">
            <?php foreach ($allowedTypes as $t): ?>
              <option value="<?= e($t) ?>" <?= ($editAsset['type'] ?? 'Other') === $t ? 'selected' : '' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Status
          <select name="status">
            <?php foreach ($allowedStatuses as $st): ?>
              <option value="<?= e($st) ?>" <?= ($editAsset['status'] ?? 'Active') === $st ? 'selected' : '' ?>><?= e($st) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <label>Location
        <input type="text" name="location" value="<?= e($editAsset['location'] ?? '') ?>" required placeholder="e.g. Block B, Room 204">
      </label>
      <div class="update-grid">
        <label>Purchase Date <small class="muted">(optional)</small>
          <input type="date" name="purchase_date" value="<?= e($editAsset['purchase_date'] ?? '') ?>">
        </label>
        <label>Expected Life (Years)
          <input type="number" name="expected_life_years" min="1" max="100" value="<?= (int)($editAsset['expected_life_years'] ?? 5) ?>" required>
        </label>
      </div>
      <div class="form-actions-inline">
        <button type="submit" class="btn btn-primary"><?= $editAsset && !empty($editAsset['id']) ? 'Save changes' : 'Add asset' ?></button>
        <?php if ($editAsset && !empty($editAsset['id'])): ?>
          <a href="assets.php" class="btn btn-ghost">Cancel</a>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <div>
    <form class="filters filters-wrap" method="get">
      <div class="search-wrap">
        <span>⌕</span>
        <input name="q" value="<?= e($q) ?>" placeholder="Search by tag, name, or location...">
      </div>
      <select name="type">
        <option value="">All types</option>
        <?php foreach ($allowedTypes as $t): ?>
          <option value="<?= e($t) ?>" <?= $typeFilter === $t ? 'selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="status">
        <option value="">All statuses</option>
        <?php foreach ($allowedStatuses as $st): ?>
          <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-secondary" type="submit">Filter</button>
      <?php if ($q !== '' || $typeFilter !== '' || $statusFilter !== ''): ?>
        <a class="btn btn-ghost" href="assets.php">Clear</a>
      <?php endif; ?>
    </form>

    <div class="results-label"><?= count($assets) ?> asset<?= count($assets) === 1 ? '' : 's' ?></div>

    <div class="table-card">
      <?php if (!$assets): ?>
        <div class="empty-state small">
          <div class="empty-icon">▣</div>
          <h3>No assets found</h3>
          <p>Add an asset using the form or clear your search filters.</p>
        </div>
      <?php else: ?>
        <div class="data-table assets-table">
          <div class="tr th">
            <span>Asset</span>
            <span>Location</span>
            <span>Complaints</span>
            <span>Status</span>
            <span>Actions</span>
          </div>
          <?php foreach ($assets as $a): ?>
            <div class="tr">
              <span>
                <a href="asset.php?id=<?= (int)$a['id'] ?>" class="text-link">
                  <b><?= e($a['asset_tag']) ?> · <?= e($a['name']) ?></b>
                </a>
                <small><?= e($a['type']) ?><?= !empty($a['purchase_date']) ? ' · Purchased ' . e($a['purchase_date']) : '' ?> (Life: <?= (int)$a['expected_life_years'] ?>y)</small>
                <?php if ($a['needs_replacement']): ?>
                  <div class="asset-flag-wrap">
                    <span class="priority critical">Needs replacement</span>
                    <small><?= e(implode('; ', $a['replacement_reasons'])) ?></small>
                  </div>
                <?php endif; ?>
              </span>
              <span><?= e($a['location']) ?></span>
              <span>
                <b><?= (int)$a['recent_complaints'] ?> in <?= (int)ASSET_REPLACEMENT_DAYS ?>d</b>
                <small><?= (int)$a['total_complaints'] ?> total</small>
              </span>
              <span><?= status_badge($a['status']) ?></span>
              <span class="table-actions">
                <a href="asset.php?id=<?= (int)$a['id'] ?>" class="btn btn-ghost btn-small">View</a>
                <a href="assets.php?edit=<?= (int)$a['id'] ?>" class="btn btn-secondary btn-small">Edit</a>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>
