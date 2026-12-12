<?php
declare(strict_types=1);

function fvpSmmPage(PDO $pdo, string $key, array $account): void
{
    $facebookAds = ($_GET['canale'] ?? null) === 'facebook-ads';
    $rows = [];
    $total = 0;
    $history = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('twc_p_tps_tcrm_history','fvp_crm_history')
        ORDER BY TABLE_NAME DESC LIMIT 1")->fetchColumn();
    $days = filter_var($_GET['periodo'] ?? 30, FILTER_VALIDATE_INT);
    if (!in_array($days, [7, 30, 90], true)) $days = 30;
    $appointment = $history ? "EXISTS (
            SELECT 1 FROM $history h WHERE h.lead_id=l.id AND h.appointment_at IS NOT NULL
        )" : "0";
    $query = $pdo->query("SELECT l.payload, $appointment AS has_appointment
        FROM fvp_leads l WHERE l.is_test=0 AND l.created_at >= UTC_TIMESTAMP() - INTERVAL $days DAY");
    while ($record = $query->fetch(PDO::FETCH_ASSOC)) {
        $data = leadDecode($record['payload'], $key);
        $campaign = $data['campaign']['code'] ?? 'Senza campagna';
        if ($facebookAds && (($data['campaign']['channel'] ?? null) !== 'facebook'
            || ($data['campaign']['medium'] ?? null) !== 'paid')) continue;
        $rows[$campaign] ??= ['leads' => 0, 'native' => 0, 'manual' => 0, 'appointments' => 0];
        ++$rows[$campaign]['leads'];
        $rows[$campaign]['native'] += (int) (($data['source_page'] ?? '') === 'native_form');
        $rows[$campaign]['manual'] += (int) str_starts_with($data['source_page'] ?? '', 'manual_');
        $rows[$campaign]['appointments'] += (int) $record['has_appointment'];
        ++$total;
    }
    ksort($rows);
    require __DIR__ . '/view.php';
}
