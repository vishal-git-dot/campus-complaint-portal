<?php
require_once __DIR__ . '/../config.php';

function evaluate_asset_replacement(array $asset, int $recent_complaints): array {
    $reasons = [];
    $threshold = (int)ASSET_REPLACEMENT_COMPLAINT_THRESHOLD;
    $days = (int)ASSET_REPLACEMENT_DAYS;

    if ($recent_complaints >= $threshold) {
        $reasons[] = "{$recent_complaints} complaints in last {$days} days (threshold: {$threshold})";
    }

    if (!empty($asset['purchase_date']) && (int)$asset['expected_life_years'] > 0) {
        try {
            $purchase = new DateTime($asset['purchase_date']);
            $now = new DateTime('today');
            if ($purchase <= $now) {
                $ageYears = $purchase->diff($now)->days / 365.25;
                if ($ageYears > (float)$asset['expected_life_years']) {
                    $reasons[] = sprintf('Age %.1f yrs exceeds %d yr expected life', $ageYears, (int)$asset['expected_life_years']);
                }
            }
        } catch (Throwable $e) {
            // Ignore invalid date strings
        }
    }

    return $reasons;
}

function get_assets_with_stats(PDO $pdo, string $q = '', string $type = '', string $status = ''): array {
    $days = (int)ASSET_REPLACEMENT_DAYS;
    $sql = "SELECT a.*,
                   (SELECT COUNT(*) FROM complaints c WHERE c.asset_id = a.id) AS total_complaints,
                   (SELECT COUNT(*) FROM complaints c WHERE c.asset_id = a.id AND c.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)) AS recent_complaints
            FROM assets a
            WHERE 1=1";
    $args = [$days];

    if ($q !== '') {
        $sql .= ' AND (a.asset_tag LIKE ? OR a.name LIKE ? OR a.location LIKE ?)';
        $like = "%$q%";
        $args[] = $like;
        $args[] = $like;
        $args[] = $like;
    }
    if ($type !== '') {
        $sql .= ' AND a.type = ?';
        $args[] = $type;
    }
    if ($status !== '') {
        $sql .= ' AND a.status = ?';
        $args[] = $status;
    }

    $sql .= ' ORDER BY a.created_at DESC, a.id DESC';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    $rows = $st->fetchAll();

    foreach ($rows as &$row) {
        $row['replacement_reasons'] = evaluate_asset_replacement($row, (int)$row['recent_complaints']);
        $row['needs_replacement'] = count($row['replacement_reasons']) > 0;
    }
    unset($row);

    return $rows;
}

function get_assets_needing_replacement(PDO $pdo): array {
    $all = get_assets_with_stats($pdo);
    return array_values(array_filter($all, static fn($a) => $a['needs_replacement']));
}
