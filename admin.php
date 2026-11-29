<?php
require_once 'includes/auth.php';
require_once 'includes/assets.php';
require_admin();

$viewerId = (int)$_SESSION['user']['id'];
$counts = [];
foreach (['Pending', 'Assigned', 'In Progress', 'Resolved'] as $s) {
    $q = $pdo->prepare('SELECT COUNT(*) c FROM complaints WHERE status = ?');
    $q->execute([$s]);
    $counts[$s] = (int)$q->fetch()['c'];
}
$total = array_sum($counts);

// Do not select reporter name/email for admin
$recent = $pdo->query('
    SELECT c.*, fac.name AS facility_name
    FROM complaints c
    LEFT JOIN facilities fac ON fac.id = c.facility_id
    ORDER BY c.created_at DESC
    LIMIT 8
')->fetchAll();

$fbStats = $pdo->query('SELECT COUNT(*) AS cnt, AVG(rating) AS avg_rating FROM complaint_feedback')->fetch();
$fbCount = (int)($fbStats['cnt'] ?? 0);
$avgRating = $fbCount > 0 ? round((float)$fbStats['avg_rating'], 1) : 0.0;

$recentFeedback = $pdo->query('
    SELECT cf.id, cf.complaint_id, cf.user_id, cf.rating, cf.comment, cf.created_at,
           c.category, c.location
    FROM complaint_feedback cf
    JOIN complaints c ON c.id = cf.complaint_id
    ORDER BY cf.created_at DESC
    LIMIT 5
')->fetchAll();

$flaggedAssets = get_assets_needing_replacement($pdo);

$page_title = 'Admin Dashboard';
include 'includes/header.php';
?>
<div class="page-head">
  <div>
    <div class="eyebrow">CAMPUS OVERVIEW</div>
    <h1>Dashboard overview</h1>
    <p class="muted">Keep campus issues moving from report to resolution.</p>
  </div>
  <a href="manage_complaints.php" class="btn btn-primary">Manage complaints →</a>
</div>

<div class="admin-summary">
  <div class="summary-main">
    <span>Total complaints</span>
    <b><?= $total ?></b>
    <small>Across all campus reports</small>
  </div>
  <div class="summary-progress">
    <div>
      <span>Resolution rate</span>
      <b><?= $total ? round($counts['Resolved'] / $total * 100) : 0 ?>%</b>
    </div>
    <div class="progress">
      <span style="width:<?= $total ? round($counts['Resolved'] / $total * 100) : 0 ?>%"></span>
    </div>
    <small><?= $counts['Resolved'] ?> of <?= $total ?> resolved</small>
  </div>
</div>

<div class="stats-grid">
  <div class="stat-card"><span class="stat-icon blue">◷</span><div><b><?= $counts['Pending'] ?></b><span>Pending</span></div></div>
  <div class="stat-card"><span class="stat-icon amber">↗</span><div><b><?= $counts['Assigned'] ?></b><span>Assigned</span></div></div>
  <div class="stat-card"><span class="stat-icon violet">◌</span><div><b><?= $counts['In Progress'] ?></b><span>In progress</span></div></div>
  <div class="stat-card"><span class="stat-icon green">✓</span><div><b><?= $counts['Resolved'] ?></b><span>Resolved</span></div></div>
</div>

<div class="dashboard-panels">
  <section class="detail-card">
    <div class="section-head">
      <div>
        <h2>Assets needing replacement</h2>
        <p class="muted">Flagged for ≥<?= (int)ASSET_REPLACEMENT_COMPLAINT_THRESHOLD ?> complaints in <?= (int)ASSET_REPLACEMENT_DAYS ?> days or age past expected life.</p>
      </div>
      <a href="assets.php" class="text-link">All assets →</a>
    </div>
    <?php if (!$flaggedAssets): ?>
      <div class="empty-state small">
        <div class="empty-icon">✓</div>
        <h3>No assets flagged</h3>
        <p>All tracked campus assets are within normal age and complaint thresholds.</p>
      </div>
    <?php else: ?>
      <div class="panel-list">
        <?php foreach ($flaggedAssets as $fa): ?>
          <a href="asset.php?id=<?= (int)$fa['id'] ?>" class="panel-item">
            <div>
              <div class="panel-item-title">
                <b><?= e($fa['asset_tag']) ?> · <?= e($fa['name']) ?></b>
                <span class="priority critical">Needs replacement</span>
              </div>
              <small class="muted"><?= e($fa['type']) ?> · <?= e($fa['location']) ?></small>
              <div class="replacement-reasons">
                <?php foreach ($fa['replacement_reasons'] as $reason): ?>
                  <span>• <?= e($reason) ?></span>
                <?php endforeach; ?>
              </div>
            </div>
            <span class="chevron">›</span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="detail-card">
    <div class="section-head">
      <div>
        <h2>Student feedback</h2>
        <p class="muted">Verified resolutions and satisfaction ratings.</p>
      </div>
      <div class="rating-summary">
        <b>★ <?= $fbCount ? number_format($avgRating, 1) : '—' ?></b>
        <span class="muted">(<?= $fbCount ?> rating<?= $fbCount === 1 ? '' : 's' ?>)</span>
      </div>
    </div>
    <?php if (!$recentFeedback): ?>
      <div class="empty-state small">
        <div class="empty-icon">★</div>
        <h3>No feedback yet</h3>
        <p>Ratings appear here once students confirm resolved complaints.</p>
      </div>
    <?php else: ?>
      <div class="panel-list">
        <?php foreach ($recentFeedback as $fb): ?>
          <a href="complaint.php?id=<?= (int)$fb['complaint_id'] ?>" class="panel-item">
            <div>
              <div class="panel-item-title">
                <b>#<?= (int)$fb['complaint_id'] ?> · <?= e($fb['category']) ?></b>
                <span class="star-pill">★ <?= (int)$fb['rating'] ?>/5</span>
              </div>
              <small class="muted"><?= e(reporter_label($fb, $viewerId)) ?> · <?= e($fb['location']) ?></small>
              <?php if (!empty($fb['comment'])): ?>
                <p class="panel-comment">"<?= e(mb_strimwidth($fb['comment'], 0, 90, '…')) ?>"</p>
              <?php endif; ?>
            </div>
            <span class="chevron">›</span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<div class="section-head">
  <div>
    <h2>Latest reports</h2>
    <p class="muted">Most recently submitted campus issues.</p>
  </div>
  <a href="manage_complaints.php" class="text-link">View all →</a>
</div>

<div class="table-card">
  <div class="data-table">
    <div class="tr th">
      <span>Complaint</span>
      <span>Reporter</span>
      <span>Location</span>
      <span>Priority & Status</span>
      <span></span>
    </div>
    <?php foreach ($recent as $c): ?>
      <a class="tr" href="complaint.php?id=<?= (int)$c['id'] ?>">
        <span>
          <b>#<?= e($c['id']) ?></b>
          <small><?= e($c['category']) ?> · <?= e(mb_strimwidth($c['description'], 0, 40, '…')) ?></small>
        </span>
        <span><?= e(reporter_label($c, $viewerId)) ?></span>
        <span>
          <?= e($c['location']) ?>
          <?php if (!empty($c['facility_name'])): ?>
            <small>🏛 <?= e($c['facility_name']) ?></small>
          <?php endif; ?>
        </span>
        <span>
          <div class="badge-group">
            <?= priority_badge($c['priority']) ?>
            <?= status_badge($c['status']) ?>
          </div>
        </span>
        <span class="chevron">›</span>
      </a>
    <?php endforeach; ?>
  </div>
</div>

<?php include 'includes/footer.php'; ?>
