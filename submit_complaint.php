<?php
require_once 'includes/auth.php';
require_login();
if (($_SESSION['user']['role'] ?? '') !== 'student') {
    redirect_by_role();
}

$assets = $pdo->query("SELECT id, asset_tag, name, type, location, status FROM assets WHERE status != 'Retired' ORDER BY name ASC, asset_tag ASC")->fetchAll();
$facilities = $pdo->query("SELECT id, name, type, block, location, status FROM facilities ORDER BY block ASC, name ASC")->fetchAll();
$selectedFacilityId = (string)($_POST['facility_id'] ?? ($_GET['facility_id'] ?? ''));
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $cat = trim($_POST['category'] ?? '');
    $loc = trim($_POST['location'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $assetIdRaw = trim($_POST['asset_id'] ?? '');
    $assetId = $assetIdRaw !== '' ? (int)$assetIdRaw : null;
    $facilityIdRaw = trim($_POST['facility_id'] ?? '');
    $facilityId = $facilityIdRaw !== '' ? (int)$facilityIdRaw : null;
    $image = null;

    if ($facilityId !== null) {
        $chkFac = $pdo->prepare('SELECT id, location FROM facilities WHERE id = ? LIMIT 1');
        $chkFac->execute([$facilityId]);
        $facRow = $chkFac->fetch();
        if (!$facRow) {
            $errors[] = 'Selected facility was not found.';
        } elseif ($loc === '') {
            $loc = (string)$facRow['location'];
        }
    }

    if (!$cat) $errors[] = 'Choose a category.';
    if (!$loc) $errors[] = 'Enter the location or choose a facility.';
    if (strlen($desc) < 10) $errors[] = 'Please describe the problem in at least 10 characters.';

    if ($assetId !== null) {
        $chkAsset = $pdo->prepare('SELECT id FROM assets WHERE id = ? LIMIT 1');
        $chkAsset->execute([$assetId]);
        if (!$chkAsset->fetch()) {
            $errors[] = 'Selected asset was not found.';
        }
    }

    if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $f = $_FILES['image'];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Image upload failed. Please try again.';
        } else {
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            if ($f['size'] > 5 * 1024 * 1024 || !isset($allowed[$mime])) {
                $errors[] = 'Image must be JPG, PNG or WEBP and under 5MB.';
            } else {
                $name = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
                if (move_uploaded_file($f['tmp_name'], __DIR__ . '/uploads/' . $name)) {
                    $image = $name;
                } else {
                    $errors[] = 'Could not upload image.';
                }
            }
        }
    }

    if (!$errors) {
        $uid = (int)$_SESSION['user']['id'];
        $st = $pdo->prepare('INSERT INTO complaints (user_id, category, location, description, image, asset_id, facility_id) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $st->execute([$uid, $cat, $loc, $desc, $image, $assetId, $facilityId]);
        $newId = (int)$pdo->lastInsertId();

        $hist = $pdo->prepare('INSERT INTO complaint_updates (complaint_id, user_id, old_status, new_status, note) VALUES (?, ?, NULL, ?, ?)');
        $hist->execute([$newId, $uid, 'Pending', 'Complaint submitted.']);

        header('Location: complaint.php?id=' . $newId . '&created=1');
        exit;
    }
}

$page_title = 'Report an Issue';
include 'includes/header.php';
?>
<div class="page-head compact">
  <div>
    <div class="eyebrow">NEW COMPLAINT</div>
    <h1>Report a campus issue</h1>
    <p class="muted">Give the campus team enough detail to act quickly.</p>
  </div>
</div>

<?php if ($errors): ?>
  <div class="alert error">
    <b>Please check the form:</b>
    <ul>
      <?php foreach ($errors as $x): ?>
        <li><?= e($x) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form class="form-card" method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <div class="form-section">
    <div class="form-section-title">
      <span>01</span>
      <div>
        <b>What needs attention?</b>
        <small>Select the closest category.</small>
      </div>
    </div>
    <div class="category-grid">
      <?php foreach (['Electrical' => '⚡', 'Plumbing' => '◉', 'Internet' => '⌁', 'Furniture' => '▣', 'Cleaning' => '✦', 'Other' => '＋'] as $name => $icon): ?>
        <label class="category-option">
          <input type="radio" name="category" value="<?= e($name) ?>" <?= ($_POST['category'] ?? '') === $name ? 'checked' : '' ?> required>
          <span><i><?= $icon ?></i><b><?= e($name) ?></b></span>
        </label>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="form-section">
    <div class="form-section-title">
      <span>02</span>
      <div>
        <b>Where is it?</b>
        <small>Choose a campus facility (optional), specify the location, and optionally link an asset.</small>
      </div>
    </div>
    <div class="update-grid update-grid-3">
      <label>Facility <small class="muted">(optional)</small>
        <select name="facility_id" id="facilitySelect">
          <option value="">None / Other location</option>
          <?php foreach ($facilities as $fac): ?>
            <option value="<?= (int)$fac['id'] ?>"
                    data-location="<?= e($fac['location']) ?>"
                    <?= $selectedFacilityId === (string)$fac['id'] ? 'selected' : '' ?>>
              <?= e($fac['name']) ?> (<?= e($fac['block']) ?> · <?= e($fac['status']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Location
        <input name="location" id="locationInput" value="<?= e($_POST['location'] ?? '') ?>" placeholder="e.g. Block B, Room 204">
      </label>
      <label>Related asset <small class="muted">(optional)</small>
        <select name="asset_id">
          <option value="">None / Not applicable</option>
          <?php foreach ($assets as $a): ?>
            <option value="<?= (int)$a['id'] ?>" <?= (string)($_POST['asset_id'] ?? '') === (string)$a['id'] ? 'selected' : '' ?>>
              <?= e($a['asset_tag']) ?> — <?= e($a['name']) ?> (<?= e($a['location']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>
  </div>

  <div class="form-section">
    <div class="form-section-title">
      <span>03</span>
      <div>
        <b>Tell us what happened</b>
        <small>A clear description helps us resolve it faster.</small>
      </div>
    </div>
    <label>Description
      <textarea name="description" rows="6" required minlength="10" placeholder="Describe the issue, what you noticed, and anything else that may help..."><?= e($_POST['description'] ?? '') ?></textarea>
      <div class="char-count" data-for="description">0 / 1000</div>
    </label>
  </div>

  <div class="form-section">
    <div class="form-section-title">
      <span>04</span>
      <div>
        <b>Add a photo <small>(optional)</small></b>
        <small>JPG, PNG or WEBP · max 5MB</small>
      </div>
    </div>
    <label class="upload-box" for="image">
      <input id="image" type="file" name="image" accept="image/jpeg,image/png,image/webp">
      <span class="upload-icon">↑</span>
      <b>Drop an image here or browse</b>
      <small id="fileName">No file selected</small>
    </label>
  </div>

  <div class="form-actions">
    <a class="btn btn-ghost" href="dashboard.php">Cancel</a>
    <button class="btn btn-primary" type="submit">Submit complaint <span>→</span></button>
  </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const fac = document.getElementById('facilitySelect');
  const loc = document.getElementById('locationInput');
  const syncLoc = () => {
    if (!fac || !loc) return;
    const opt = fac.options[fac.selectedIndex];
    if (opt && opt.dataset.location && loc.value.trim() === '') {
      loc.value = opt.dataset.location;
    }
  };
  fac?.addEventListener('change', syncLoc);
  syncLoc();
});
</script>

<?php include 'includes/footer.php'; ?>
