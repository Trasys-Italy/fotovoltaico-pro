<?php
declare(strict_types=1);

require_once __DIR__ . '/meta.php';

function fvpSmmPage(PDO $pdo, string $key, array $account): void
{
    $facebookAds = ($_GET['canale'] ?? null) === 'facebook-ads';
    $rows = [];
    $total = 0;
    $qualified = 0;
    $appointments = 0;
    $crmStates = ['synced' => 0, 'pending' => 0, 'failed' => 0, 'disabled' => 0];
    $history = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('twc_p_tps_tcrm_history','fvp_crm_history')
        ORDER BY TABLE_NAME DESC LIMIT 1")->fetchColumn();
    $days = filter_var($_GET['periodo'] ?? 30, FILTER_VALIDATE_INT);
    if (!in_array($days, [7, 30, 90], true)) $days = 30;
    $appointment = $history ? "EXISTS (
            SELECT 1 FROM $history h WHERE h.lead_id=l.id AND h.appointment_at IS NOT NULL
        )" : "0";
    $query = $pdo->query("SELECT l.payload, l.commercial_state, l.crm_state,
        $appointment AS has_appointment
        FROM fvp_leads l WHERE l.is_test=0 AND l.created_at >= UTC_TIMESTAMP() - INTERVAL $days DAY");
    while ($record = $query->fetch(PDO::FETCH_ASSOC)) {
        $data = leadDecode($record['payload'], $key);
        $campaign = $data['campaign']['code'] ?? 'Senza campagna';
        if ($facebookAds && (($data['campaign']['channel'] ?? null) !== 'facebook'
            || ($data['campaign']['medium'] ?? null) !== 'paid')) continue;
        $rows[$campaign] ??= ['leads' => 0, 'native' => 0, 'manual' => 0,
            'qualified' => 0, 'appointments' => 0];
        ++$rows[$campaign]['leads'];
        $rows[$campaign]['native'] += (int) (($data['source_page'] ?? '') === 'native_form');
        $rows[$campaign]['manual'] += (int) str_starts_with($data['source_page'] ?? '', 'manual_');
        $isQualified = in_array($record['commercial_state'],
            ['qualificato', 'appuntamento', 'chiuso_vinto'], true);
        $rows[$campaign]['qualified'] += (int) $isQualified;
        $rows[$campaign]['appointments'] += (int) $record['has_appointment'];
        $qualified += (int) $isQualified;
        $appointments += (int) $record['has_appointment'];
        if (isset($crmStates[$record['crm_state']])) $crmStates[$record['crm_state']]++;
        ++$total;
    }
    ksort($rows);

    // Dati Meta sincronizzati dal worker CLI; assenti finché non è configurato.
    $metaSync = null;
    $metaTotals = ['spend_cents' => 0, 'impressions' => 0, 'reach' => 0,
        'clicks' => 0, 'meta_leads' => 0, 'currency' => 'EUR'];
    $metaCampaigns = [];
    $metaLeadStates = ['imported' => 0, 'duplicate' => 0, 'rejected' => 0];
    if (tpsSmmMetaTablesExist($pdo)) {
        $metaSync = $pdo->query('SELECT * FROM twc_p_tps_smm_meta_sync WHERE id=1')
            ->fetch(PDO::FETCH_ASSOC) ?: null;
        $since = 'UTC_DATE() - INTERVAL ' . ($days - 1) . ' DAY';
        $totals = $pdo->query("SELECT COALESCE(SUM(spend_cents),0) spend_cents,
                COALESCE(SUM(impressions),0) impressions, COALESCE(SUM(reach),0) reach,
                COALESCE(SUM(clicks),0) clicks, COALESCE(SUM(meta_leads),0) meta_leads,
                COALESCE(MAX(currency),'EUR') currency
            FROM twc_p_tps_smm_meta_daily WHERE day >= $since")->fetch(PDO::FETCH_ASSOC);
        if ($totals) {
            foreach (['spend_cents', 'impressions', 'reach', 'clicks', 'meta_leads'] as $field) {
                $metaTotals[$field] = (int) $totals[$field];
            }
            $metaTotals['currency'] = (string) $totals['currency'];
        }
        $metaCampaigns = $pdo->query("SELECT c.campaign_id, c.name, c.effective_status,
                c.site_code, c.daily_budget_cents, c.currency,
                COALESCE(SUM(d.spend_cents),0) spend_cents,
                COALESCE(SUM(d.impressions),0) impressions,
                COALESCE(SUM(d.clicks),0) clicks,
                COALESCE(SUM(d.meta_leads),0) meta_leads
            FROM twc_p_tps_smm_meta_campaigns c
            LEFT JOIN twc_p_tps_smm_meta_daily d ON d.campaign_id=c.campaign_id
                AND d.day >= $since
            GROUP BY c.campaign_id, c.name, c.effective_status, c.site_code,
                c.daily_budget_cents, c.currency
            ORDER BY spend_cents DESC, c.name")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($pdo->query('SELECT status, COUNT(*) total FROM twc_p_tps_smm_meta_leads
            GROUP BY status') as $state) {
            if (isset($metaLeadStates[$state['status']])) {
                $metaLeadStates[$state['status']] = (int) $state['total'];
            }
        }
    }
    require __DIR__ . '/view.php';
}
