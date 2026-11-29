<?php
require_once 'includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: admin.php');
    exit;
}

verify_csrf();

$id = (int)($_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM complaints WHERE id = ? LIMIT 1');
$st->execute([$id]);
$c = $st->fetch();

if (!$c) {
    http_response_code(404);
    exit('Complaint not found.');
}

if (is_complaint_locked($c)) {
    http_response_code(403);
    exit('This complaint is Resolved and locked. Administrators cannot edit or reopen a resolved complaint; only the reporting student can reopen it.');
}

$status = $_POST['status'] ?? $c['status'];
$allowedStatuses = ['Pending', 'Assigned', 'In Progress', 'Resolved'];
if (!in_array($status, $allowedStatuses, true)) {
    http_response_code(400);
    exit('Invalid status.');
}

$priority = $_POST['priority'] ?? ($c['priority'] ?? 'Medium');
$allowedPriorities = ['Low', 'Medium', 'High', 'Critical'];
if (!in_array($priority, $allowedPriorities, true)) {
    http_response_code(400);
    exit('Invalid priority.');
}

$staffIdRaw = trim($_POST['assigned_staff_id'] ?? '');
$newStaffId = $staffIdRaw !== '' ? (int)$staffIdRaw : null;
$newStaffName = null;

if ($newStaffId !== null) {
    $stStaff = $pdo->prepare("SELECT id, name FROM users WHERE id = ? AND role = 'staff' LIMIT 1");
    $stStaff->execute([$newStaffId]);
    $staffRow = $stStaff->fetch();
    if (!$staffRow) {
        http_response_code(400);
        exit('Invalid staff member selected.');
    }
    $newStaffName = $staffRow['name'];
}

$oldStatus = $c['status'];
$oldPriority = $c['priority'] ?? 'Medium';
$oldStaffId = $c['assigned_staff_id'] !== null ? (int)$c['assigned_staff_id'] : null;

// Automatically move Pending -> Assigned when staff is newly assigned and status was left Pending
if ($newStaffId !== null && $newStaffId !== $oldStaffId && $oldStatus === 'Pending' && $status === 'Pending') {
    $status = 'Assigned';
}

$note = trim($_POST['admin_note'] ?? '');
$oldNote = trim((string)($c['admin_note'] ?? ''));

$assignedToValue = $newStaffName !== null
    ? $newStaffName
    : ($oldStaffId !== null ? null : $c['assigned_to']);

$verifiedAtSql = $status !== 'Resolved' ? ', verified_at = NULL' : '';
$upd = $pdo->prepare("UPDATE complaints SET status = ?, priority = ?, assigned_staff_id = ?, assigned_to = ?, admin_note = ?{$verifiedAtSql} WHERE id = ?");
$upd->execute([
    $status,
    $priority,
    $newStaffId,
    $assignedToValue ?: null,
    $note !== '' ? $note : null,
    $id,
]);

// Record update history for any status, assignment, priority, or note change
$changes = [];
if ($oldPriority !== $priority) {
    $changes[] = "Priority changed from {$oldPriority} to {$priority}";
}
if ($oldStaffId !== $newStaffId) {
    $changes[] = $newStaffName !== null ? "Assigned to {$newStaffName}" : 'Staff assignment cleared';
}
if ($note !== '' && $note !== $oldNote) {
    $changes[] = "Note: {$note}";
}
if ($oldStatus !== $status || $changes) {
    $logNote = $changes ? implode(' · ', $changes) : "Status updated to {$status}.";
    $hist = $pdo->prepare('INSERT INTO complaint_updates (complaint_id, user_id, old_status, new_status, note) VALUES (?, ?, ?, ?, ?)');
    $hist->execute([$id, (int)$_SESSION['user']['id'], $oldStatus, $status, $logNote]);
}

// Notify student on status change
if ($oldStatus !== $status) {
    notify(
        $pdo,
        (int)$c['user_id'],
        "Your complaint #{$id} status changed from {$oldStatus} to {$status}.",
        $id,
        'status_change'
    );
}

// Notify assigned staff when newly assigned (or reassigned)
if ($newStaffId !== null && $newStaffId !== $oldStaffId) {
    notify(
        $pdo,
        $newStaffId,
        "You have been assigned to complaint #{$id} ({$c['category']} at {$c['location']}, Priority: {$priority}).",
        $id,
        'assignment'
    );
}

// Auto-log maintenance record if linked asset, marked Resolved, and requested
if ($status === 'Resolved' && !empty($c['asset_id']) && !empty($_POST['log_maintenance'])) {
    $chk = $pdo->prepare('SELECT id FROM asset_maintenance WHERE complaint_id = ? LIMIT 1');
    $chk->execute([$id]);
    if (!$chk->fetch()) {
        $costRaw = trim($_POST['maintenance_cost'] ?? '');
        $cost = ($costRaw !== '' && is_numeric($costRaw)) ? (float)$costRaw : null;
        $mDesc = $note !== '' ? $note : "Resolved complaint #{$id}: {$c['description']}";
        $insM = $pdo->prepare('INSERT INTO asset_maintenance (asset_id, complaint_id, description, cost, performed_by, performed_at) VALUES (?, ?, ?, ?, ?, ?)');
        $insM->execute([(int)$c['asset_id'], $id, $mDesc, $cost, $_SESSION['user']['name'], date('Y-m-d')]);
    }
}

header('Location: complaint.php?id=' . $id . '&updated=1');
exit;
