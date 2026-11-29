<?php
require_once 'includes/auth.php';
require_login();

$uid = (int)$_SESSION['user']['id'];
$role = $_SESSION['user']['role'] ?? 'student';

if ($role === 'admin') {
    check_overdue_complaints($pdo);
}

$page = max(1, (int)($_GET['page'] ?? 1));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $returnPage = max(1, (int)($_POST['page'] ?? 1));

    if ($action === 'mark_all_read') {
        $st = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $st->execute([$uid]);
        header('Location: notifications.php?page=' . $returnPage . '&marked=all');
        exit;
    } elseif ($action === 'mark_read') {
        $nid = (int)($_POST['notification_id'] ?? 0);
        $st = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $st->execute([$nid, $uid]);
        header('Location: notifications.php?page=' . $returnPage);
        exit;
    }
}

$perPage = 15;
$cntSt = $pdo->prepare('SELECT COUNT(*) AS c FROM notifications WHERE user_id = ?');
$cntSt->execute([$uid]);
$total = (int)$cntSt->fetch()['c'];
$totalPages = max(1, (int)ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$st = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?');
$st->bindValue(1, $uid, PDO::PARAM_INT);
$st->bindValue(2, $perPage, PDO::PARAM_INT);
$st->bindValue(3, $offset, PDO::PARAM_INT);
$st->execute();
$notifications = $st->fetchAll();

$unreadCount = get_unread_notification_count($pdo, $uid);

$page_title = 'Notifications';
include 'includes/header.php';
?>
<div class="page-head compact">
  <div>
    <div class="eyebrow">NOTIFICATION CENTRE</div>
    <h1>Notifications</h1>
    <p class="muted">Full history of status updates, assignments, feedback, and SLA alerts.</p>
  </div>
  <?php if ($unreadCount > 0): ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="mark_all_read">
      <input type="hidden" name="page" value="<?= $page ?>">
      <button type="submit" class="btn btn-secondary">✓ Mark all read (<?= $unreadCount ?>)</button>
    </form>
  <?php endif; ?>
</div>

<?php if (isset($_GET['marked']) && $_GET['marked'] === 'all'): ?>
  <div class="alert success">✓ All notifications marked as read.</div>
<?php endif; ?>

<div class="results-label">
  <?= $total ?> notification<?= $total === 1 ? '' : 's' ?> · <?= $unreadCount ?> unread
</div>

<?php if (!$notifications): ?>
  <div class="empty-state">
    <div class="empty-icon">🔔</div>
    <h3>No notifications yet</h3>
    <p>Updates about complaints, assignments, and SLA alerts will appear here.</p>
  </div>
<?php else: ?>
  <div class="notif-list">
    <?php foreach ($notifications as $n): ?>
      <div class="notif-card <?= !(int)$n['is_read'] ? 'unread' : '' ?>">
        <div class="notif-main">
          <div class="notif-meta">
            <span class="notif-type <?= e(strtolower(str_replace('_', '-', $n['type']))) ?>"><?= e(str_replace('_', ' ', $n['type'])) ?></span>
            <?php if (!(int)$n['is_read']): ?>
              <span class="unread-dot" title="Unread">Unread</span>
            <?php endif; ?>
            <span class="muted"><?= e(date('d M Y, g:i A', strtotime($n['created_at']))) ?></span>
          </div>
          <p class="notif-message"><?= e($n['message']) ?></p>
        </div>
        <div class="notif-actions">
          <?php if (!empty($n['complaint_id'])): ?>
            <a href="complaint.php?id=<?= (int)$n['complaint_id'] ?>" class="btn btn-ghost btn-small">View complaint →</a>
          <?php endif; ?>
          <?php if (!(int)$n['is_read']): ?>
            <form method="post" class="inline-form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="mark_read">
              <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>">
              <input type="hidden" name="page" value="<?= $page ?>">
              <button type="submit" class="btn btn-secondary btn-small">Mark read</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($totalPages > 1): ?>
    <nav class="pagination" aria-label="Notifications pagination">
      <?php if ($page > 1): ?>
        <a class="btn btn-secondary btn-small" href="notifications.php?page=<?= $page - 1 ?>">← Previous</a>
      <?php else: ?>
        <span class="btn btn-ghost btn-small disabled">← Previous</span>
      <?php endif; ?>
      <span class="muted pagination-info">Page <?= $page ?> of <?= $totalPages ?></span>
      <?php if ($page < $totalPages): ?>
        <a class="btn btn-secondary btn-small" href="notifications.php?page=<?= $page + 1 ?>">Next →</a>
      <?php else: ?>
        <span class="btn btn-ghost btn-small disabled">Next →</span>
      <?php endif; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
