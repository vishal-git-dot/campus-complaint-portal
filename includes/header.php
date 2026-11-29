<?php
require_once __DIR__ . '/auth.php';

$currentUser = $_SESSION['user'] ?? null;
$userRole = $currentUser['role'] ?? '';
$currentPage = basename($_SERVER['PHP_SELF']);
$unreadNotifs = 0;

if (!empty($currentUser['id'])) {
    if ($userRole === 'admin') {
        check_overdue_complaints($pdo);
    }
    $unreadNotifs = get_unread_notification_count($pdo, (int)$currentUser['id']);
}

$brandHref = !empty($currentUser) ? dashboard_url_for_role($userRole) : 'login.php';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($page_title ?? 'CampusCare') ?> · CampusCare</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
<link rel="icon" href="assets/icons/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="16x16" href="assets/icons/favicon-16.png">
<link rel="icon" type="image/png" sizes="32x32" href="assets/icons/favicon-32.png">
<link rel="icon" type="image/png" sizes="512x512" href="assets/icons/favicon-512.png">
<link rel="apple-touch-icon" sizes="180x180" href="assets/icons/apple-touch-icon.png">
<link rel="stylesheet" href="assets/css/style.css">
<script>document.documentElement.dataset.theme=localStorage.getItem('campus-theme')||'light';</script>
</head>
<body>
<div class="app-shell">
  <header class="topbar">
    <a class="brand" href="<?= e($brandHref) ?>">
      <span class="brand-mark">✦</span>
      <span>Campus<span>Care</span></span>
    </a>
    <nav class="top-actions">
      <button class="theme-toggle" id="themeToggle" type="button">
        <span id="themeIcon">☀</span>
        <span id="themeText">Light Mode</span>
      </button>
      <?php if (!empty($currentUser)): ?>
        <a class="notif-bell <?= $currentPage === 'notifications.php' ? 'active' : '' ?>" href="notifications.php" title="Notifications" aria-label="Notifications">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
          </svg>
          <?php if ($unreadNotifs > 0): ?>
            <span class="notif-badge"><?= $unreadNotifs > 99 ? '99+' : $unreadNotifs ?></span>
          <?php endif; ?>
        </a>
        <span class="user-chip">
          <span class="avatar"><?= e(strtoupper(substr($currentUser['name'], 0, 1))) ?></span>
          <span><?= e($currentUser['name']) ?></span>
          <span class="role-tag"><?= e(ucfirst($userRole)) ?></span>
        </span>
        <a class="btn btn-ghost btn-small" href="logout.php">Log out</a>
      <?php endif; ?>
    </nav>
  </header>

  <div class="layout">
    <?php if (!empty($currentUser)): ?>
      <aside class="sidebar">
        <?php if ($userRole === 'student'): ?>
          <a class="nav-item <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php">⌂ <span>Dashboard</span></a>
          <a class="nav-item <?= $currentPage === 'submit_complaint.php' ? 'active' : '' ?>" href="submit_complaint.php">＋ <span>Report Issue</span></a>
          <a class="nav-item <?= $currentPage === 'my_complaints.php' ? 'active' : '' ?>" href="my_complaints.php">▤ <span>My Complaints</span></a>
          <a class="nav-item <?= $currentPage === 'facilities.php' ? 'active' : '' ?>" href="facilities.php">🏛 <span>Campus Facilities</span></a>
        <?php elseif ($userRole === 'staff'): ?>
          <a class="nav-item <?= $currentPage === 'staff.php' ? 'active' : '' ?>" href="staff.php">⚒ <span>Assigned Queue</span></a>
          <a class="nav-item <?= $currentPage === 'facilities.php' ? 'active' : '' ?>" href="facilities.php">🏛 <span>Campus Facilities</span></a>
        <?php elseif ($userRole === 'admin'): ?>
          <a class="nav-item <?= $currentPage === 'admin.php' ? 'active' : '' ?>" href="admin.php">⌂ <span>Dashboard</span></a>
          <a class="nav-item <?= in_array($currentPage, ['manage_complaints.php', 'update_status.php'], true) ? 'active' : '' ?>" href="manage_complaints.php">▦ <span>Operations</span></a>
          <a class="nav-item <?= $currentPage === 'manage_staff.php' ? 'active' : '' ?>" href="manage_staff.php">👥 <span>Staff</span></a>
          <a class="nav-item <?= in_array($currentPage, ['assets.php', 'asset.php'], true) ? 'active' : '' ?>" href="assets.php">▣ <span>Assets</span></a>
          <a class="nav-item <?= $currentPage === 'manage_facilities.php' ? 'active' : '' ?>" href="manage_facilities.php">🏛 <span>Facilities</span></a>
        <?php endif; ?>
        <a class="nav-item <?= $currentPage === 'notifications.php' ? 'active' : '' ?>" href="notifications.php">
          🔔 <span>Notifications</span>
          <?php if ($unreadNotifs > 0): ?>
            <span class="nav-pill"><?= $unreadNotifs > 99 ? '99+' : $unreadNotifs ?></span>
          <?php endif; ?>
        </a>
        <div class="sidebar-bottom">
          <div class="help-card">
            <b>CampusCare</b>
            <span>Make campus better, one issue at a time.</span>
          </div>
        </div>
      </aside>
    <?php endif; ?>
    <main class="main-content">
