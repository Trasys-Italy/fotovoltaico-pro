<?php
declare(strict_types=1);
require __DIR__ . '/../backend/lead-capture/core.php';
require __DIR__ . '/../tps/plugins/tps-smm/src/meta.php';

function smmCheck(bool $valid, string $test): void
{
    if (!$valid) throw new RuntimeException($test);
}

smmCheck(tpsSmmMetaMoneyCents('12.34') === 1234, 'Money cents');
smmCheck(tpsSmmMetaMoneyCents('0.005') === 1, 'Money rounding');
smmCheck(tpsSmmMetaMoneyCents('abc') === 0, 'Money invalid');
smmCheck(tpsSmmMetaLeadActions([
    ['action_type' => 'lead', 'value' => '3'],
    ['action_type' => 'onsite_conversion.lead_grouped', 'value' => '3'],
]) === 3, 'Lead actions not double counted');
smmCheck(tpsSmmMetaCampaignCode('123456789', 'Bergamo [fb-autoconsumo-ads]', [])
    === 'fb-autoconsumo-ads', 'Campaign code from name');
smmCheck(tpsSmmMetaCampaignCode('123456789', 'Nome libero', ['123456789' => 'ig-tetto-ads'])
    === 'ig-tetto-ads', 'Campaign code from map');
smmCheck(tpsSmmMetaCampaignCode(null, 'Nome libero', []) === null, 'Campaign code absent');

$fields = tpsSmmMetaLeadFields([
    ['name' => 'company_name', 'values' => ['Azienda Sintetica S.r.l.']],
    ['name' => 'city', 'values' => ['Seriate']],
    ['name' => 'province', 'values' => ['Bergamo (BG)']],
    ['name' => 'full_name', 'values' => ['Referente Test']],
    ['name' => 'email', 'values' => ['demo@example.invalid']],
    ['name' => 'phone_number', 'values' => ['+39 035 000000']],
    ['name' => 'settore_aziendale', 'values' => ['Metalmeccanica']],
    ['name' => 'bolletta_mensile', 'values' => ['3.000-5.000 €']],
    ['name' => 'proprieta_immobile', 'values' => ['Immobile di proprietà']],
]);
smmCheck($fields['province'] === 'BG' && $fields['sector'] === 'industria'
    && $fields['monthly_bill_range'] === '3000_5000'
    && $fields['roof_availability'] === 'owned', 'Meta lead field mapping');
$payload = leadPayload($fields + ['privacy' => 'yes']);
smmCheck($payload['company']['name'] === 'Azienda Sintetica S.r.l.', 'Mapped lead validates');

// Modulo minimo Meta: soli azienda, referente e telefono.
$minimal = leadPayload(tpsSmmMetaLeadFields([
    ['name' => 'company_name', 'values' => ['Azienda Minima S.r.l.']],
    ['name' => 'full_name', 'values' => ['Referente Minimo']],
    ['name' => 'phone_number', 'values' => ['+39 333 0000000']],
]) + ['privacy' => 'yes'], true);
smmCheck($minimal['company']['municipality'] === null
    && $minimal['contact']['email'] === null, 'Minimal Meta lead validates');
try {
    leadPayload(['company' => 'Senza Telefono S.r.l.', 'full_name' => 'Referente',
        'privacy' => 'yes'], true);
    throw new RuntimeException('Accepted minimal lead without phone');
} catch (LeadInputError) {
}

$config = tpsSmmMetaConfig([
    'access_token' => str_repeat('a', 32), 'ad_account_id' => 'act_123456789',
    'page_id' => '987654321', 'privacy_notice' => 'meta-informativa-1',
]);
smmCheck($config['ad_account_id'] === '123456789' && $config['sync_days'] === 90, 'Config normalization');
try {
    tpsSmmMetaConfig(['access_token' => 'short', 'ad_account_id' => '1',
        'page_id' => '2', 'privacy_notice' => 'x']);
    throw new RuntimeException('Accepted invalid Meta config');
} catch (InvalidArgumentException) {
}
echo "SMM Meta mapping, money, campaign codes and config OK.\n";

if (!getenv('LEAD_TEST_DSN')) exit;
$db = new PDO(getenv('LEAD_TEST_DSN'), 'lead_test', 'lead_test',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
smmCheck($db->query('SELECT DATABASE()')->fetchColumn() === 'lead_test', 'Isolated database');
leadSchema($db);
$key = random_bytes(32);
$providerLead = (string) random_int(100000000, 999999999);
$leadRow = [
    'id' => $providerLead, 'created_time' => gmdate('Y-m-d\TH:i:s+00:00', time() - 3600),
    'campaign_id' => '123456789', 'campaign_name' => 'Bergamo energivore [fb-autoconsumo-ads]',
    'form_id' => '555555555',
    'field_data' => [
        ['name' => 'company_name', 'values' => ['Azienda Sintetica S.r.l.']],
        ['name' => 'city', 'values' => ['Seriate']],
        ['name' => 'province', 'values' => ['BG']],
        ['name' => 'full_name', 'values' => ['Referente Test']],
        ['name' => 'email', 'values' => ['demo@example.invalid']],
        ['name' => 'phone_number', 'values' => ['035000000']],
    ],
];
$get = static function (string $url) use ($leadRow): array {
    if (str_contains($url, '/insights')) return ['data' => [[
        'date_start' => gmdate('Y-m-d'), 'campaign_id' => '123456789',
        'campaign_name' => 'Bergamo energivore [fb-autoconsumo-ads]',
        'adset_id' => '222222222', 'adset_name' => 'Bergamo provincia',
        'ad_id' => '333333333', 'ad_name' => 'Reel presentazione',
        'impressions' => '1000', 'reach' => '800', 'clicks' => '25', 'spend' => '12.34',
        'actions' => [['action_type' => 'onsite_conversion.lead_grouped', 'value' => '1']],
    ]]];
    if (str_contains($url, '/campaigns')) return ['data' => [[
        'id' => '123456789', 'name' => 'Bergamo energivore [fb-autoconsumo-ads]',
        'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'daily_budget' => '2000',
    ]]];
    if (str_contains($url, '/leadgen_forms')) return ['data' => [['id' => '555555555', 'status' => 'ACTIVE']]];
    if (str_contains($url, '/leads')) return ['data' => [$leadRow]];
    return ['currency' => 'EUR', 'timezone_name' => 'Europe/Rome', 'account_status' => 1];
};
$stats = tpsSmmMetaSync($db, $key, $config, $get);
smmCheck($stats === ['campaigns' => 1, 'metric_rows' => 1, 'leads_imported' => 1,
    'leads_duplicate' => 0, 'leads_rejected' => 0], 'First Meta sync');
$again = tpsSmmMetaSync($db, $key, $config, $get);
smmCheck($again['leads_imported'] === 0 && $again['leads_duplicate'] === 1, 'Sync idempotent');
smmCheck((int) $db->query('SELECT spend_cents FROM twc_p_tps_smm_meta_daily')->fetchColumn() === 1234,
    'Daily spend stored in cents');
$row = $db->query("SELECT payload, commercial_state FROM fvp_leads WHERE source_page='native_form'")
    ->fetch(PDO::FETCH_ASSOC);
$record = leadDecode($row['payload'], $key);
smmCheck($row['commercial_state'] === 'nuovo'
    && $record['campaign']['code'] === 'fb-autoconsumo-ads'
    && $record['privacy']['notice_version'] === 'meta-informativa-1',
    'Meta lead transferred to CRM queue');
echo "SMM Meta sync, idempotency and CRM transfer OK.\n";
