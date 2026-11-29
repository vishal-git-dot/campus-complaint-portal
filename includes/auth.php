<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/notifications.php';

function require_login() {
    global $pdo;
    if (empty($_SESSION['user']['id'])) {
        header('Location: login.php');
        exit;
    }
    $st = $pdo->prepare('SELECT id, name, email, role, department, is_active FROM users WHERE id = ? LIMIT 1');
    $st->execute([(int)$_SESSION['user']['id']]);
    $user = $st->fetch();
    if (!$user || !(int)$user['is_active']) {
        $role = $_SESSION['user']['role'] ?? 'student';
        $_SESSION = [];
        session_destroy();
        header('Location: ' . login_url_for_role($role) . '?inactive=1');
        exit;
    }
    $_SESSION['user'] = $user;
}

function require_student() {
    require_login();
    if (($_SESSION['user']['role'] ?? '') !== 'student') {
        http_response_code(403);
        exit('Access denied.');
    }
}

function require_staff() {
    require_login();
    if (($_SESSION['user']['role'] ?? '') !== 'staff') {
        http_response_code(403);
        exit('Access denied.');
    }
}

function require_admin() {
    require_login();
    if (($_SESSION['user']['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Access denied.');
    }
    check_overdue_complaints($pdo_unused = $GLOBALS['pdo']);
}

function login_url_for_role($role) {
    if ($role === 'admin') return 'admin_login.php';
    if ($role === 'staff') return 'staff_login.php';
    return 'login.php';
}

function dashboard_url_for_role($role) {
    if ($role === 'admin') return 'admin.php';
    if ($role === 'staff') return 'staff.php';
    return 'dashboard.php';
}

function redirect_by_role() {
    header('Location: ' . dashboard_url_for_role($_SESSION['user']['role'] ?? 'student'));
    exit;
}

function status_badge($s) {
    $s = (string)$s;
    $cls = strtolower(trim(str_replace(' ', '-', $s)));
    return '<span class="status ' . e($cls) . '">' . e($s) . '</span>';
}

function priority_badge($p) {
    $p = (string)($p ?: 'Medium');
    $cls = strtolower(trim($p));
    return '<span class="priority ' . e($cls) . '">' . e($p) . '</span>';
}

function reporter_label(array $c, int $viewerId): string {
    $ownerId = (int)($c['user_id'] ?? 0);
    if ($viewerId > 0 && $ownerId === $viewerId) {
        if (!empty($c['name'])) {
            return (string)$c['name'];
        }
        if (!empty($c['student_name'])) {
            return (string)$c['student_name'];
        }
        if (!empty($_SESSION['user']['id']) && (int)$_SESSION['user']['id'] === $viewerId && !empty($_SESSION['user']['name'])) {
            return (string)$_SESSION['user']['name'];
        }
        return 'You';
    }
    $hash = strtoupper(substr(hash_hmac('sha256', (string)$ownerId, ANONYMOUS_REPORTER_SALT), 0, 4));
    return 'Anonymous #' . $hash;
}

function is_complaint_locked(array $c): bool {
    return ($c['status'] ?? '') === 'Resolved';
}
