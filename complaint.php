<?php
require_once 'includes/auth.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$role = $_SESSION['user']['role'] ?? '';
$uid = (int)$_SESSION['user']['id'];

// Never select the student's name or email for non-owners (admin / staff)
if ($role === 'student') {
    $st = $pdo->prepare("
        SELECT c.*,
               u.name, u.email,
               s.name AS staff_name, s.department AS staff_department,
               a.asset_tag, a.name AS asset_name, a.type AS asset_type, a.location AS asset_location, a.status AS asset_status,
               fac.name AS facility_name, fac.type AS facility_type, fac.block AS facility_block, fac.location AS facility_location, fac.status AS facility_status
        FROM complaints c
        JOIN users u ON u.id = c.user_id
        LEFT JOIN users s ON s.id = c.assigned_staff_id
        LEFT JOIN assets a ON a.id = c.asset_id
        LEFT JOIN facilities fac ON fac.id = c.facility_id
        WHERE c.id = ?
        LIMIT 1
    ");
} else {
    $st = $pdo->prepare("
        SELECT c.*,
               s.name AS staff_name, s.department AS staff_department,
               a.asset_tag, a.name AS asset_name, a.type AS asset_type, a.location AS asset_location, a.status AS asset_status,
               fac.name AS facility_name, fac.type AS facility_type, fac.block AS facility_block, fac.location AS facility_location, fac.status AS facility_status
        FROM complaints c
        LEFT JOIN users s ON s.id = c.assigned_staff_id
        LEFT JOIN assets a ON a.id = c.asset_id
        LEFT JOIN facilities fac ON fac.id = c.facility_id
        WHERE c.id = ?
        LIMIT 1
    ");
}
$st->execute([$id]);
$c = $st->fetch();

if (!$c) {
    http_response_code(404);
    exit('Complaint not found.');
}

if ($role === 'admin') {
    // Allowed
} elseif ($role === 'staff') {
    if ((int)$c['assigned_staff_id'] !== $uid) {
        http_response_code(403);
        exit('Access denied.');
    }
} else {
    if ((int)$c['user_id'] !== $uid) {
        http_response_code(403);
        exit('Access denied.');
    }
}

$actionError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'verify') {
        if ($role !== 'student' || (int)$c['user_id'] !== $uid || $c['status'] !== 'Resolved' || !empty($c['verified_at'])) {
            http_response_code(403);
            exit('Cannot verify this complaint.');
        }
        $rating = (int)($_POST['rating'] ?? 0);
        $comment = trim($_POST['comment'] ?? '');
        if ($rating < 1 || $rating > 5) {
            $actionError = 'Please select a star rating between 1 and 5.';
        } else {
            $pdo->prepare('UPDATE complaints SET verified_at = NOW() WHERE id = ?')->execute([$id]);
            $fb = $pdo->prepare('INSERT INTO complaint_feedback (complaint_id, user_id, rating, comment) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment)');
            $fb->execute([$id, $uid, $rating, $comment !== '' ? $comment : null]);

            $logNote = "Verified as resolved (Rating: {$rating}/5)" . ($comment !== '' ? " — {$comment}" : '');
            $pdo->prepare('INSERT INTO complaint_updates (complaint_id, user_id, old_status, new_status, note) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, $uid, 'Resolved', 'Resolved', $logNote]);

            notify_admins(
                $pdo,
                "Complaint #{$id} was verified as resolved ({$rating}/5 stars).",
                $id,
                'feedback'
            );

            header("Location: complaint.php?id={$id}&verified=1");
            exit;
        }
    } elseif ($action === 'reopen') {
        if ($role !== 'student' || (int)$c['user_id'] !== $uid || $c['status'] !== 'Resolved' || !empty($c['verified_at'])) {
            http_response_code(403);
            exit('Only the student who filed this complaint can reopen it.');
        }
        $reason = trim($_POST['reopen_reason'] ?? '');
        if (mb_strlen($reason) < 3) {
            $actionError = 'Please provide a reason for reopening this complaint.';
        } else {
            $pdo->prepare("UPDATE complaints SET status = 'In Progress', verified_at = NULL WHERE id = ?")->execute([$id]);
            $pdo->prepare('INSERT INTO complaint_updates (complaint_id, user_id, old_status, new_status, note) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, $uid, 'Resolved', 'In Progress', "Reopened: {$reason}"]);

            $anonLabel = reporter_label(['user_id' => $uid], 0);
            if (!empty($c['assigned_staff_id'])) {
                notify(
                    $pdo,
                    (int)$c['assigned_staff_id'],
                    "Complaint #{$id} was reopened by {$anonLabel}: {$reason}",
                    $id,
                    'reopen'
                );
            }
            notify_admins(
                $pdo,
                "Complaint #{$id} was reopened by {$anonLabel}: {$reason}",
                $id,
                'reopen'
            );

            header("Location: complaint.php?id={$id}&reopened=1");
            exit;
        }
    } elseif ($action === 'log_maintenance') {
        if (!in_array($role, ['admin', 'staff'], true) || empty($c['asset_id']) || $c['status'] !== 'Resolved') {
            http_response_code(403);
            exit('Cannot log maintenance for this complaint.');
        }
        if ($role === 'staff' && (int)$c['assigned_staff_id'] !== $uid) {
            http_response_code(403);
            exit('Access denied.');
        }
        $mDesc = trim($_POST['maintenance_description'] ?? '');
        $costRaw = trim($_POST['maintenance_cost'] ?? '');
        $performedBy = trim($_POST['performed_by'] ?? $_SESSION['user']['name']);
        $performedAt = trim($_POST['performed_at'] ?? date('Y-m-d'));
        if ($mDesc === '') {
            $actionError = 'Maintenance description is required.';
        } else {
            $chk = $pdo->prepare('SELECT id FROM asset_maintenance WHERE complaint_id = ? LIMIT 1');
            $chk->execute([$id]);
            if (!$chk->fetch()) {
                $cost = ($costRaw !== '' && is_numeric($costRaw)) ? (float)$costRaw : null;
                $ins = $pdo->prepare('INSERT INTO asset_maintenance (asset_id, complaint_id, description, cost, performed_by, performed_at) VALUES (?, ?, ?, ?, ?, ?)');
                $ins->execute([(int)$c['asset_id'], $id, $mDesc, $cost, $performedBy ?: $_SESSION['user']['name'], $performedAt ?: date('Y-m-d')]);
            }
            header("Location: complaint.php?id={$id}&maint_logged=1");
            exit;
        }
    }
}

$updatesSt = $pdo->prepare("
    SELECT cu.id, cu.complaint_id, cu.user_id, cu.old_status, cu.new_status, cu.note, cu.created_at,
           u.role AS actor_role,
           CASE WHEN u.role = 'student' AND cu.user_id != ? THEN NULL ELSE u.name END AS actor_name
    FROM complaint_updates cu
    JOIN users u ON u.id = cu.user_id
    WHERE cu.complaint_id = ?
    ORDER BY cu.created_at DESC, cu.id DESC
");
$updatesSt->execute([$uid, $id]);
$history = $updatesSt->fetchAll();

$fbSt = $pdo->prepare('SELECT cf.id, cf.complaint_id, cf.user_id, cf.rating, cf.comment, cf.created_at FROM complaint_feedback cf WHERE cf.complaint_id = ? LIMIT 1');
$fbSt->execute([$id]);
$feedback = $fbSt->fetch();

$hasMaintenance = false;
if (!empty($c['asset_id'])) {
    $mChk = $pdo->prepare('SELECT id FROM asset_maintenance WHERE complaint_id = ? LIMIT 1');
    $mChk->execute([$id]);
    $hasMaintenance = (bool)$mChk->fetch();
}

$locked = is_complaint_locked($c);

$staffOptions = [];
if ($role === 'admin' && !$locked) {
    $staffOptions = $pdo->prepare("SELECT id, name, department, is_active FROM users WHERE role = 'staff' AND (is_active = 1 OR id = ?) ORDER BY is_active DESC, name ASC");
    $staffOptions->execute([(int)($c['assigned_staff_id'] ?? 0)]);
    $staffOptions = $staffOptions->fetchAll();
}

$statuses = ['Pending', 'Assigned', 'In Progress', 'Resolved', 'Verified'];
$isVerified = !empty($c['verified_at']);
$currentStep = $isVerified ? 4 : (int)array_search($c['status'], ['Pending', 'Assigned', 'In Progress', 'Resolved'], true);

$backUrl = $role === 'admin' ? 'manage_complaints.php' : ($role === 'staff' ? 'staff.php' : 'my_complaints.php');
$assignedDisplay = $c['staff_name']
    ? $c['staff_name'] . (!empty($c['staff_department']) ? ' (' . $c['staff_department'] . ')' : '')
    : ($c['assigned_to'] ?: null);
$isOwner = ((int)$c['user_id'] === $uid);

$page_title = 'Complaint #' . $c['id'];
include 'includes/header.php';
?>
<div class="detail-head">
  <a href="<?= e($backUrl) ?>" class="back-link">← Back to complaints</a>
  <div class="detail-title">
    <div>
      <div class="eyebrow">COMPLAINT #<?= e($c['id']) ?></div>
      <h1><?= e($c['description']) ?></h1>
      <p class="muted">Reported <?= e(date('d M Y, g:i A', strtotime($c['created_at']))) ?></p>
    </div>
    <div class="badge-group">
      <?= priority_badge($c['priority']) ?>
      <?= status_badge($c['status']) ?>
      <?php if ($locked && in_array($role, ['admin', 'staff'], true)): ?>
        <span class="status locked">🔒 Resolved – locked</span>
      <?php endif; ?>
      <?php if ($isVerified): ?>
        <span class="status verified">Verified</span>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($actionError): ?>
  <div class="alert error">⚠ <?= e($actionError) ?></div>
<?php endif; ?>
<?php if (isset($_GET['verified'])): ?>
  <div class="alert success">✓ Thank you! Your resolution verification and feedback have been saved.</div>
<?php elseif (isset($_GET['reopened'])): ?>
  <div class="alert warning">↺ Complaint reopened and set back to In Progress. The team has been notified.</div>
<?php elseif (isset($_GET['maint_logged'])): ?>
  <div class="alert success">✓ Maintenance record logged for linked asset <?= e($c['asset_tag']) ?>.</div>
<?php endif; ?>

<div class="detail-grid">
  <section class="detail-card">
    <div class="detail-card-head">
      <h2>Resolution progress</h2>
    </div>
    <div class="timeline">
      <?php foreach ($statuses as $i => $s): ?>
        <?php
          $isDone = $isVerified ? true : ($i < $currentStep);
          $isCurrent = !$isVerified && ($i === $currentStep);
          $itemClass = $isDone ? 'done' : ($isCurrent ? 'current' : '');
        ?>
        <div class="timeline-item <?= $itemClass ?>">
          <div class="timeline-marker"><?= $isDone ? '✓' : ($i + 1) ?></div>
          <div>
            <b><?= e($s) ?></b>
            <?php if ($s === 'Verified' && $isVerified): ?>
              <span class="muted">Verified on <?= e(date('d M Y, g:i A', strtotime($c['verified_at']))) ?></span>
            <?php elseif ($isCurrent): ?>
              <span class="muted">Current status</span>
            <?php elseif ($isDone): ?>
              <span class="muted">Completed</span>
            <?php else: ?>
              <span class="muted"><?= $s === 'Verified' && $c['status'] === 'Resolved' ? 'Awaiting student confirmation' : 'Waiting' ?></span>
            <?php endif; ?>
          </div>
        </div>
        <?php if ($i < count($statuses) - 1): ?>
          <div class="timeline-line <?= ($isVerified || $i < $currentStep) ? 'filled' : '' ?>"></div>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>

    <div class="history-section">
      <h3>Activity history</h3>
      <?php if (!$history): ?>
        <p class="muted">No activity updates logged yet.</p>
      <?php else: ?>
        <div class="history-list">
          <?php foreach ($history as $h): ?>
            <?php
              if ($h['actor_role'] === 'student' && (int)$h['user_id'] !== $uid) {
                  $actorDisplay = reporter_label(['user_id' => $h['user_id']], $uid);
              } else {
                  $actorDisplay = (string)$h['actor_name'];
              }
            ?>
            <div class="history-item">
              <div class="history-top">
                <div class="history-transition">
                  <?php if ($h['old_status']): ?>
                    <span class="muted"><?= e($h['old_status']) ?> →</span>
                  <?php endif; ?>
                  <b><?= e($h['new_status']) ?></b>
                </div>
                <span class="muted history-time"><?= e(date('d M Y, g:i A', strtotime($h['created_at']))) ?></span>
              </div>
              <?php if (!empty($h['note'])): ?>
                <p class="history-note"><?= nl2br(e($h['note'])) ?></p>
              <?php endif; ?>
              <div class="history-actor muted">by <?= e($actorDisplay) ?> (<?= e(ucfirst($h['actor_role'])) ?>)</div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <aside class="detail-card info-card">
    <h2>Issue details</h2>
    <dl>
      <dt>Category</dt><dd><?= e($c['category']) ?></dd>
      <dt>Location</dt><dd><?= e($c['location']) ?></dd>
      <dt>Priority</dt><dd><?= priority_badge($c['priority']) ?></dd>
      <dt>Reported by</dt><dd><?= e(reporter_label($c, $uid)) ?></dd>
      <?php if ($isOwner && !empty($c['email'])): ?>
        <dt>Email</dt><dd><?= e($c['email']) ?></dd>
      <?php endif; ?>
      <?php if ($assignedDisplay): ?>
        <dt>Assigned to</dt><dd><?= e($assignedDisplay) ?></dd>
      <?php endif; ?>
      <?php if (!empty($c['facility_id'])): ?>
        <dt>Facility</dt>
        <dd>
          <div><?= e($c['facility_name']) ?></div>
          <div class="muted" style="font-weight:400;font-size:11px;margin:2px 0 4px;">
            <?= e($c['facility_type']) ?> · <?= e($c['facility_block']) ?>
          </div>
          <?= status_badge($c['facility_status']) ?>
        </dd>
      <?php endif; ?>
      <?php if (!empty($c['asset_id'])): ?>
        <dt>Linked asset</dt>
        <dd>
          <?php if ($role === 'admin'): ?>
            <a href="asset.php?id=<?= (int)$c['asset_id'] ?>" class="text-link">
              <?= e($c['asset_tag']) ?> — <?= e($c['asset_name']) ?>
            </a>
          <?php else: ?>
            <span><?= e($c['asset_tag']) ?> — <?= e($c['asset_name']) ?></span>
          <?php endif; ?>
          <div class="muted" style="font-weight:400;font-size:11px;margin-top:2px;">
            <?= e($c['asset_type']) ?> · <?= e($c['asset_location']) ?> · <?= e($c['asset_status']) ?>
          </div>
        </dd>
      <?php endif; ?>
      <?php if ($isVerified): ?>
        <dt>Verified at</dt><dd><?= e(date('d M Y, g:i A', strtotime($c['verified_at']))) ?></dd>
      <?php endif; ?>
    </dl>
    <?php if ($c['image']): ?>
      <div class="image-preview">
        <img src="uploads/<?= e($c['image']) ?>" alt="Complaint attachment">
      </div>
    <?php endif; ?>
  </aside>
</div>

<?php if ($c['admin_note']): ?>
  <section class="note-card">
    <b>Team note</b>
    <p><?= nl2br(e($c['admin_note'])) ?></p>
  </section>
<?php endif; ?>

<?php if ($feedback): ?>
  <section class="detail-card feedback-display-card">
    <div class="feedback-head">
      <div>
        <div class="eyebrow">VERIFICATION FEEDBACK · <?= e(reporter_label(['user_id' => $feedback['user_id'], 'name' => $c['name'] ?? ''], $uid)) ?></div>
        <h2>Resolution confirmed</h2>
      </div>
      <div class="star-display" aria-label="<?= (int)$feedback['rating'] ?> out of 5 stars">
        <?php for ($s = 1; $s <= 5; $s++): ?>
          <span class="<?= $s <= (int)$feedback['rating'] ? 'filled' : '' ?>">★</span>
        <?php endfor; ?>
        <b><?= (int)$feedback['rating'] ?>/5</b>
      </div>
    </div>
    <?php if (!empty($feedback['comment'])): ?>
      <p class="feedback-comment"><?= nl2br(e($feedback['comment'])) ?></p>
    <?php else: ?>
      <p class="muted">No additional comment provided.</p>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php if ($role === 'student' && $isOwner && $c['status'] === 'Resolved' && !$isVerified): ?>
  <section class="detail-card verify-card">
    <div class="eyebrow">ACTION REQUIRED</div>
    <h2>Verify resolution</h2>
    <p class="muted">This complaint has been marked Resolved. Confirm if the issue is fixed or reopen it if it still needs work.</p>
    <div class="verify-grid">
      <form method="post" class="verify-box">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="verify">
        <h3>Confirm resolved</h3>
        <label>Rating (1–5 stars)
          <div class="star-picker">
            <?php for ($r = 5; $r >= 1; $r--): ?>
              <input type="radio" id="star<?= $r ?>" name="rating" value="<?= $r ?>" required>
              <label for="star<?= $r ?>" title="<?= $r ?> stars">★</label>
            <?php endfor; ?>
          </div>
        </label>
        <label>Feedback comment <small class="muted">(optional)</small>
          <textarea name="comment" rows="3" placeholder="Share how the resolution went..."></textarea>
        </label>
        <button type="submit" class="btn btn-primary">✓ Confirm resolved</button>
      </form>

      <form method="post" class="verify-box">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reopen">
        <h3>Not fixed – reopen</h3>
        <p class="muted" style="font-size:12px;margin:0 0 12px;">Reopening sets the status back to In Progress and alerts the assigned staff and admin.</p>
        <label>Reason for reopening
          <textarea name="reopen_reason" rows="3" required minlength="3" placeholder="Explain what is still not working..."></textarea>
        </label>
        <button type="submit" class="btn btn-secondary">↺ Not fixed – reopen</button>
      </form>
    </div>
  </section>
<?php endif; ?>

<?php if (in_array($role, ['admin', 'staff'], true) && !empty($c['asset_id']) && $c['status'] === 'Resolved' && !$hasMaintenance): ?>
  <section class="detail-card admin-update">
    <div class="eyebrow">ASSET MAINTENANCE</div>
    <h2>Log maintenance for <?= e($c['asset_tag']) ?></h2>
    <p class="muted">This resolved complaint is linked to an asset and doesn't have a maintenance record yet.</p>
    <form method="post" class="form-stack">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="log_maintenance">
      <div class="update-grid">
        <label>Performed by
          <input type="text" name="performed_by" value="<?= e($_SESSION['user']['name']) ?>" required>
        </label>
        <label>Cost <small class="muted">(optional)</small>
          <input type="number" step="0.01" min="0" name="maintenance_cost" placeholder="0.00">
        </label>
      </div>
      <label>Maintenance description
        <textarea name="maintenance_description" rows="3" required><?= e($c['admin_note'] ?: "Resolved complaint #{$c['id']}: {$c['description']}") ?></textarea>
      </label>
      <div>
        <button type="submit" class="btn btn-secondary">＋ Log maintenance record</button>
      </div>
    </form>
  </section>
<?php endif; ?>

<?php if ($role === 'admin'): ?>
  <?php if ($locked): ?>
    <section class="detail-card admin-update locked-card">
      <div class="locked-notice">
        <span class="status locked">🔒 Resolved – locked</span>
        <span class="muted">This complaint is Resolved and locked. Administrators cannot edit or reopen a resolved complaint; only the reporting student can reopen it.</span>
      </div>
    </section>
  <?php else: ?>
    <section class="detail-card admin-update">
      <h2>Update complaint</h2>
      <form method="post" action="update_status.php">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <div class="update-grid update-grid-3">
          <label>Status
            <select name="status">
              <?php foreach (['Pending', 'Assigned', 'In Progress', 'Resolved'] as $s): ?>
                <option value="<?= e($s) ?>" <?= $c['status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Priority
            <select name="priority">
              <?php foreach (['Low', 'Medium', 'High', 'Critical'] as $p): ?>
                <option value="<?= e($p) ?>" <?= $c['priority'] === $p ? 'selected' : '' ?>><?= e($p) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Assigned staff
            <select name="assigned_staff_id">
              <option value="">Unassigned</option>
              <?php foreach ($staffOptions as $stf): ?>
                <option value="<?= (int)$stf['id'] ?>" <?= (int)($c['assigned_staff_id'] ?? 0) === (int)$stf['id'] ? 'selected' : '' ?>>
                  <?= e($stf['name']) ?><?= !empty($stf['department']) ? ' (' . e($stf['department']) . ')' : '' ?><?= !(int)$stf['is_active'] ? ' [Inactive]' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (empty($c['assigned_staff_id']) && !empty($c['assigned_to'])): ?>
              <small class="muted">Legacy assignment: <?= e($c['assigned_to']) ?></small>
            <?php endif; ?>
          </label>
        </div>
        <label>Internal / resolution note
          <textarea name="admin_note" rows="4" placeholder="Add an update for the student..."><?= e($c['admin_note'] ?? '') ?></textarea>
        </label>
        <?php if (!empty($c['asset_id']) && !$hasMaintenance): ?>
          <label class="checkbox-row" style="margin-top:12px;">
            <input type="checkbox" name="log_maintenance" value="1" checked>
            <span>If marked Resolved, auto-log maintenance record for <?= e($c['asset_tag']) ?></span>
          </label>
        <?php endif; ?>
        <button class="btn btn-primary save-update-btn" type="submit">Save update</button>
      </form>
    </section>
  <?php endif; ?>
<?php elseif ($role === 'staff'): ?>
  <?php if ($locked): ?>
    <section class="detail-card admin-update locked-card">
      <div class="locked-notice">
        <span class="status locked">🔒 Resolved – locked</span>
        <span class="muted">This complaint is Resolved and locked. Staff cannot edit or reopen a resolved complaint; only the reporting student can reopen it.</span>
      </div>
    </section>
  <?php else: ?>
    <section class="detail-card admin-update">
      <h2>Staff progress update</h2>
      <form method="post" action="staff.php">
        <?= csrf_field() ?>
        <input type="hidden" name="complaint_id" value="<?= (int)$c['id'] ?>">
        <input type="hidden" name="redirect_to" value="complaint">
        <div class="update-grid">
          <label>Status
            <select name="status">
              <option value="In Progress" <?= $c['status'] === 'In Progress' ? 'selected' : '' ?>>In Progress</option>
              <option value="Resolved" <?= $c['status'] === 'Resolved' ? 'selected' : '' ?>>Resolved</option>
            </select>
          </label>
          <label>Work note
            <input type="text" name="note" placeholder="Add a progress or resolution note...">
          </label>
        </div>
        <?php if (!empty($c['asset_id']) && !$hasMaintenance): ?>
          <label class="checkbox-row" style="margin-top:10px;">
            <input type="checkbox" name="log_maintenance" value="1" checked>
            <span>If marked Resolved, auto-log maintenance record for <?= e($c['asset_tag']) ?></span>
          </label>
        <?php endif; ?>
        <button class="btn btn-primary save-update-btn" type="submit">Save work update</button>
      </form>
    </section>
  <?php endif; ?>
<?php endif; ?>

<?php if (isset($_GET['created'])): ?>
  <script>document.addEventListener('DOMContentLoaded', () => showToast('Complaint submitted successfully.', 'success'))</script>
<?php endif; ?>
<?php include 'includes/footer.php'; ?>
