<?php

function notify(PDO $pdo, int $user_id, string $message, ?int $complaint_id = null, string $type = 'info'): void {
    $st = $pdo->prepare('INSERT INTO notifications (user_id, complaint_id, type, message) VALUES (?, ?, ?, ?)');
    $st->execute([$user_id, $complaint_id, $type, $message]);
}

function notify_admins(PDO $pdo, string $message, ?int $complaint_id = null, string $type = 'info'): void {
    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1")->fetchAll();
    foreach ($admins as $admin) {
        notify($pdo, (int)$admin['id'], $message, $complaint_id, $type);
    }
}

function get_unread_notification_count(PDO $pdo, int $user_id): int {
    $st = $pdo->prepare('SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0');
    $st->execute([$user_id]);
    return (int)$st->fetch()['c'];
}

function check_overdue_complaints(PDO $pdo): void {
    static $checked = false;
    if ($checked || ($_SESSION['user']['role'] ?? '') !== 'admin') {
        return;
    }
    $checked = true;
    $sla = SLA_HOURS;
    $sql = "SELECT c.id, c.category, c.location, c.priority, c.created_at
            FROM complaints c
            WHERE c.status != 'Resolved'
              AND NOW() > DATE_ADD(
                    c.created_at,
                    INTERVAL CASE c.priority
                        WHEN 'Critical' THEN ?
                        WHEN 'High' THEN ?
                        WHEN 'Medium' THEN ?
                        ELSE ?
                    END HOUR
                  )
              AND NOT EXISTS (
                    SELECT 1 FROM notifications n
                    WHERE n.complaint_id = c.id AND n.type = 'overdue'
                  )";
    $st = $pdo->prepare($sql);
    $st->execute([
        (int)($sla['Critical'] ?? 24),
        (int)($sla['High'] ?? 48),
        (int)($sla['Medium'] ?? 96),
        (int)($sla['Low'] ?? 168),
    ]);
    $overdue = $st->fetchAll();
    foreach ($overdue as $c) {
        $hours = (int)($sla[$c['priority']] ?? 96);
        $msg = "Overdue ({$c['priority']} · {$hours}h SLA): Complaint #{$c['id']} ({$c['category']} at {$c['location']}) is still {$c['priority']} priority and unresolved.";
        notify_admins($pdo, $msg, (int)$c['id'], 'overdue');
    }
}
