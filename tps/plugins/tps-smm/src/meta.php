<?php
declare(strict_types=1);

/**
 * Collegamento in sola lettura a Meta Business per la dashboard SMM.
 *
 * Legge campagne, metriche giornaliere e lead dei moduli nativi tramite la
 * Marketing/Graph API e trasferisce i lead nella coda CRM esistente
 * (fvp_leads, letta da /tcrm/). Nessuna scrittura verso Meta: la dashboard
 * non crea campagne e non può spendere budget.
 *
 * Il token vive solo nel file privato di configurazione letto dal worker CLI
 * (backend/tools/smm-meta-sync.php) e non viene mai salvato nel database,
 * mostrato nella dashboard o scritto nei log.
 */

const TPS_SMM_META_TABLES = [
    'twc_p_tps_smm_meta_campaigns',
    'twc_p_tps_smm_meta_daily',
    'twc_p_tps_smm_meta_leads',
    'twc_p_tps_smm_meta_sync',
];

/** Codici campagna censiti sul sito (allineati a leadCampaign()). */
const TPS_SMM_CAMPAIGN_CODES = [
    'li-bolletta', 'fb-autoconsumo', 'ig-tetto',
    'li-bolletta-ads', 'fb-autoconsumo-ads', 'ig-tetto-ads',
];

function tpsSmmMetaSchema(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS twc_p_tps_smm_meta_campaigns (
        campaign_id VARCHAR(32) CHARACTER SET ascii PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        status VARCHAR(32) CHARACTER SET ascii NOT NULL DEFAULT '',
        effective_status VARCHAR(32) CHARACTER SET ascii NOT NULL DEFAULT '',
        site_code VARCHAR(64) CHARACTER SET ascii NULL,
        daily_budget_cents BIGINT UNSIGNED NULL,
        lifetime_budget_cents BIGINT UNSIGNED NULL,
        currency CHAR(3) CHARACTER SET ascii NOT NULL DEFAULT 'EUR',
        updated_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS twc_p_tps_smm_meta_daily (
        day DATE NOT NULL,
        campaign_id VARCHAR(32) CHARACTER SET ascii NOT NULL,
        adset_id VARCHAR(32) CHARACTER SET ascii NOT NULL DEFAULT '',
        ad_id VARCHAR(32) CHARACTER SET ascii NOT NULL DEFAULT '',
        campaign_name VARCHAR(255) NOT NULL DEFAULT '',
        adset_name VARCHAR(255) NOT NULL DEFAULT '',
        ad_name VARCHAR(255) NOT NULL DEFAULT '',
        impressions BIGINT UNSIGNED NOT NULL DEFAULT 0,
        reach BIGINT UNSIGNED NOT NULL DEFAULT 0,
        clicks BIGINT UNSIGNED NOT NULL DEFAULT 0,
        spend_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
        meta_leads INT UNSIGNED NOT NULL DEFAULT 0,
        currency CHAR(3) CHARACTER SET ascii NOT NULL DEFAULT 'EUR',
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (day, campaign_id, adset_id, ad_id),
        KEY (campaign_id, day)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Solo identificativi tecnici e stato: nessun dato personale del lead.
    $db->exec("CREATE TABLE IF NOT EXISTS twc_p_tps_smm_meta_leads (
        provider_lead_id VARCHAR(32) CHARACTER SET ascii PRIMARY KEY,
        campaign_id VARCHAR(32) CHARACTER SET ascii NULL,
        form_id VARCHAR(32) CHARACTER SET ascii NULL,
        lead_id CHAR(36) CHARACTER SET ascii NULL,
        status VARCHAR(16) CHARACTER SET ascii NOT NULL,
        error VARCHAR(120) CHARACTER SET ascii NULL,
        created_time DATETIME NULL,
        updated_at DATETIME NOT NULL,
        KEY (status, updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS twc_p_tps_smm_meta_sync (
        id TINYINT UNSIGNED PRIMARY KEY,
        last_attempt DATETIME NULL,
        last_success DATETIME NULL,
        status VARCHAR(16) CHARACTER SET ascii NOT NULL DEFAULT 'never',
        error VARCHAR(120) CHARACTER SET ascii NULL,
        campaigns INT UNSIGNED NOT NULL DEFAULT 0,
        metric_rows INT UNSIGNED NOT NULL DEFAULT 0,
        leads_imported INT UNSIGNED NOT NULL DEFAULT 0,
        leads_duplicate INT UNSIGNED NOT NULL DEFAULT 0,
        leads_rejected INT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function tpsSmmMetaTablesExist(PDO $db): bool
{
    $names = implode(',', array_fill(0, count(TPS_SMM_META_TABLES), '?'));
    $query = $db->prepare("SELECT COUNT(*) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($names)");
    $query->execute(TPS_SMM_META_TABLES);
    return (int) $query->fetchColumn() === count(TPS_SMM_META_TABLES);
}

/**
 * Valida la configurazione privata. Restituisce solo i campi attesi.
 * Formato: access_token, ad_account_id, page_id, privacy_notice,
 * graph_version (opzionale), sync_days (opzionale),
 * campaign_map {id campagna Meta: codice sito}, form_ids (opzionale).
 */
function tpsSmmMetaConfig(array $raw): array
{
    $token = $raw['access_token'] ?? '';
    $account = preg_replace('/^act_/', '', (string) ($raw['ad_account_id'] ?? ''));
    $page = (string) ($raw['page_id'] ?? '');
    $notice = (string) ($raw['privacy_notice'] ?? '');
    $version = (string) ($raw['graph_version'] ?? 'v25.0');
    $days = filter_var($raw['sync_days'] ?? 90, FILTER_VALIDATE_INT);
    if (!is_string($token) || !preg_match('/^[A-Za-z0-9._~+\/-]{20,512}$/D', $token)
        || !preg_match('/^\d{5,32}$/D', $account)
        || !preg_match('/^\d{5,32}$/D', $page)
        || !preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', $notice)
        || !preg_match('/^v\d{1,3}\.\d{1,3}$/D', $version)
        || $days === false || $days < 1 || $days > 365) {
        throw new InvalidArgumentException('Configurazione Meta SMM non valida.');
    }
    $map = [];
    foreach ((array) ($raw['campaign_map'] ?? []) as $id => $code) {
        if (!preg_match('/^\d{5,32}$/D', (string) $id) || !in_array($code, TPS_SMM_CAMPAIGN_CODES, true)) {
            throw new InvalidArgumentException('Mappa campagne Meta SMM non valida.');
        }
        $map[(string) $id] = $code;
    }
    $forms = [];
    foreach ((array) ($raw['form_ids'] ?? []) as $form) {
        if (!preg_match('/^\d{5,32}$/D', (string) $form)) {
            throw new InvalidArgumentException('Moduli Meta SMM non validi.');
        }
        $forms[] = (string) $form;
    }
    $secret = $raw['app_secret'] ?? null;
    if ($secret !== null && (!is_string($secret) || !preg_match('/^[A-Za-z0-9]{16,128}$/D', $secret))) {
        throw new InvalidArgumentException('Configurazione Meta SMM non valida.');
    }
    return [
        'access_token' => $token, 'app_secret' => $secret,
        'ad_account_id' => $account, 'page_id' => $page,
        'privacy_notice' => $notice, 'graph_version' => $version, 'sync_days' => $days,
        'campaign_map' => $map, 'form_ids' => $forms,
        'crm_external' => ($raw['crm_external'] ?? false) === true,
    ];
}

/** Importo Meta in valuta (es. "12.34") -> centesimi interi. */
function tpsSmmMetaMoneyCents(mixed $value): int
{
    if (is_int($value)) return $value * 100;
    if (!is_string($value) && !is_float($value)) return 0;
    $text = trim((string) $value);
    if (!preg_match('/^\d+(?:\.\d{1,4})?$/D', $text)) return 0;
    [$units, $decimals] = array_pad(explode('.', $text, 2), 2, '');
    return (int) $units * 100 + (int) str_pad(substr($decimals, 0, 2), 2, '0')
        + ((int) substr($decimals . '00', 2, 1) >= 5 ? 1 : 0);
}

/**
 * Lead dichiarati da Meta nelle azioni Insights. Meta espone lo stesso
 * evento con più nomi: si prende il primo disponibile, mai la somma.
 */
function tpsSmmMetaLeadActions(mixed $actions): int
{
    if (!is_array($actions)) return 0;
    $found = [];
    foreach ($actions as $action) {
        if (is_array($action) && is_string($action['action_type'] ?? null)) {
            $found[$action['action_type']] = max(0, (int) ($action['value'] ?? 0));
        }
    }
    foreach (['onsite_conversion.lead_grouped', 'lead', 'offsite_conversion.fb_pixel_lead'] as $type) {
        if (isset($found[$type])) return $found[$type];
    }
    return 0;
}

/**
 * Codice campagna del sito per una campagna Meta: prima la mappa esplicita
 * in configurazione, poi un codice censito presente nel nome Meta
 * (es. "Bergamo energivore [fb-autoconsumo-ads]").
 */
function tpsSmmMetaCampaignCode(?string $campaignId, ?string $name, array $map): ?string
{
    if ($campaignId !== null && isset($map[$campaignId])) return $map[$campaignId];
    if ($name !== null) {
        // Prima i codici più lunghi: fb-autoconsumo-ads contiene fb-autoconsumo.
        $codes = TPS_SMM_CAMPAIGN_CODES;
        usort($codes, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
        foreach ($codes as $code) {
            if (str_contains(strtolower($name), $code)) return $code;
        }
    }
    return null;
}

/**
 * Converte field_data di un lead Meta nei campi attesi da leadPayload().
 * Riconosce i nomi standard Meta e le domande personalizzate in italiano.
 */
function tpsSmmMetaLeadFields(array $fieldData): array
{
    $aliases = [
        'company' => ['company_name', 'company', 'azienda', 'ragione_sociale', 'nome_azienda'],
        'municipality' => ['city', 'comune', 'citta', 'città', 'sede_operativa', 'comune_della_sede'],
        'province' => ['province', 'provincia', 'sigla_provincia'],
        'full_name' => ['full_name', 'nome_e_cognome', 'nome', 'referente'],
        'email' => ['email', 'e_mail', 'email_aziendale'],
        'phone' => ['phone_number', 'phone', 'telefono', 'cellulare', 'numero_di_telefono'],
        'role' => ['job_title', 'ruolo', 'ruolo_aziendale'],
        'vat_number' => ['vat_number', 'partita_iva', 'p_iva'],
        'sector' => ['sector', 'settore', 'settore_aziendale', 'tipologia_di_azienda'],
        'monthly_bill_range' => ['monthly_bill_range', 'bolletta_mensile', 'spesa_elettrica_mensile', 'consumo_elettrico'],
        'roof_availability' => ['roof_availability', 'tetto', 'superficie_tetto', 'proprieta_immobile', 'immobile'],
    ];
    $values = [];
    foreach ($fieldData as $field) {
        if (!is_array($field) || !is_string($field['name'] ?? null)) continue;
        $name = strtolower(trim($field['name']));
        $raw = $field['values'][0] ?? null;
        if (is_string($raw) && trim($raw) !== '') $values[$name] = trim($raw);
    }
    $input = [];
    foreach ($aliases as $target => $names) {
        foreach ($names as $name) {
            if (isset($values[$name])) { $input[$target] = $values[$name]; break; }
        }
    }
    if (isset($input['province'])) {
        // Accetta "BG" e "Bergamo (BG)"; la sigla resta obbligatoria.
        $input['province'] = preg_match('/\b([A-Za-z]{2})\b/', $input['province'], $m)
            ? strtoupper($m[1]) : $input['province'];
    }
    $sectors = [
        'industria' => 'industria', 'manifattura' => 'industria', 'metalmeccanica' => 'industria',
        'commercio' => 'commercio', 'grande_distribuzione' => 'commercio',
        'artigianato' => 'artigianato', 'agricoltura' => 'agricoltura',
        'logistica' => 'logistica', 'magazzino' => 'logistica', 'servizi' => 'servizi',
    ];
    if (isset($input['sector'])) {
        $sector = strtolower(str_replace([' ', '-'], '_', $input['sector']));
        $input['sector'] = $sectors[$sector] ?? (in_array($sector, $sectors, true) ? $sector : 'altro');
    }
    if (isset($input['monthly_bill_range'])) {
        $bill = strtolower(str_replace([' ', '.', '€'], ['', '', ''], $input['monthly_bill_range']));
        $input['monthly_bill_range'] = match (true) {
            in_array($bill, ['0_1000', '1000_3000', '3000_5000', '5000_10000', 'over_10000', 'unknown'], true) => $bill,
            str_contains($bill, 'oltre10000'), str_contains($bill, '>10000') => 'over_10000',
            str_contains($bill, '5000') && str_contains($bill, '10000') => '5000_10000',
            str_contains($bill, '3000') && str_contains($bill, '5000') => '3000_5000',
            str_contains($bill, '1000') && str_contains($bill, '3000') => '1000_3000',
            str_contains($bill, '1000') => '0_1000',
            default => 'unknown',
        };
    }
    if (isset($input['roof_availability'])) {
        $roof = strtolower($input['roof_availability']);
        $input['roof_availability'] = match (true) {
            in_array($roof, ['owned', 'leased', 'unknown'], true) => $roof,
            str_contains($roof, 'propri') => 'owned',
            str_contains($roof, 'affitt') || str_contains($roof, 'locaz') => 'leased',
            default => 'unknown',
        };
    }
    return $input;
}

function tpsSmmMetaUrl(array $config, string $path, array $query = []): string
{
    $url = 'https://graph.facebook.com/' . $config['graph_version'] . '/' . ltrim($path, '/');
    return $query === [] ? $url : $url . '?' . http_build_query($query);
}

/** Segue la paginazione Graph API; $get riceve un URL completo e restituisce il JSON decodificato. */
function tpsSmmMetaPages(callable $get, string $url, int $maxPages = 20): array
{
    $rows = [];
    for ($page = 0; $page < $maxPages && $url !== ''; $page++) {
        $response = $get($url);
        if (!is_array($response) || !isset($response['data']) || !is_array($response['data'])) {
            throw new RuntimeException('Risposta Meta non valida.');
        }
        $rows = [...$rows, ...$response['data']];
        $next = $response['paging']['next'] ?? '';
        $url = is_string($next) && str_starts_with($next, 'https://graph.facebook.com/') ? $next : '';
    }
    return $rows;
}

/**
 * Sincronizzazione completa: campagne, metriche giornaliere, lead nativi.
 * Idempotente: rieseguirla aggiorna le metriche e non duplica i lead.
 * Restituisce i contatori dell'esecuzione; gli errori sono registrati in
 * twc_p_tps_smm_meta_sync senza dettagli sensibili e poi rilanciati.
 */
function tpsSmmMetaSync(PDO $db, string $key, array $config, callable $get): array
{
    tpsSmmMetaSchema($db);
    $stats = ['campaigns' => 0, 'metric_rows' => 0, 'leads_imported' => 0,
        'leads_duplicate' => 0, 'leads_rejected' => 0];
    $db->exec("INSERT INTO twc_p_tps_smm_meta_sync (id, last_attempt, status)
        VALUES (1, UTC_TIMESTAMP(), 'running')
        ON DUPLICATE KEY UPDATE last_attempt=UTC_TIMESTAMP(), status='running', error=NULL");
    try {
        $account = $get(tpsSmmMetaUrl($config, 'act_' . $config['ad_account_id'], [
            'fields' => 'currency,timezone_name,account_status',
        ]));
        $currency = is_string($account['currency'] ?? null)
            && preg_match('/^[A-Z]{3}$/D', $account['currency']) ? $account['currency'] : 'EUR';

        $campaigns = tpsSmmMetaPages($get, tpsSmmMetaUrl($config,
            'act_' . $config['ad_account_id'] . '/campaigns', [
                'fields' => 'id,name,status,effective_status,daily_budget,lifetime_budget',
                'limit' => 100,
            ]));
        $upsertCampaign = $db->prepare('INSERT INTO twc_p_tps_smm_meta_campaigns
            (campaign_id,name,status,effective_status,site_code,daily_budget_cents,lifetime_budget_cents,currency,updated_at)
            VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE name=VALUES(name),status=VALUES(status),
                effective_status=VALUES(effective_status),site_code=VALUES(site_code),
                daily_budget_cents=VALUES(daily_budget_cents),
                lifetime_budget_cents=VALUES(lifetime_budget_cents),
                currency=VALUES(currency),updated_at=UTC_TIMESTAMP()');
        $campaignNames = [];
        foreach ($campaigns as $campaign) {
            $id = (string) ($campaign['id'] ?? '');
            if (!preg_match('/^\d{5,32}$/D', $id)) continue;
            $name = mb_substr((string) ($campaign['name'] ?? ''), 0, 255);
            $campaignNames[$id] = $name;
            $budget = static fn(string $field): ?int => isset($campaign[$field])
                && preg_match('/^\d+$/D', (string) $campaign[$field]) ? (int) $campaign[$field] : null;
            $upsertCampaign->execute([$id, $name,
                mb_substr((string) ($campaign['status'] ?? ''), 0, 32),
                mb_substr((string) ($campaign['effective_status'] ?? ''), 0, 32),
                tpsSmmMetaCampaignCode($id, $name, $config['campaign_map']),
                $budget('daily_budget'), $budget('lifetime_budget'), $currency]);
            $stats['campaigns']++;
        }

        $until = new DateTimeImmutable('now', new DateTimeZone('Europe/Rome'));
        $since = $until->modify('-' . ($config['sync_days'] - 1) . ' days');
        $insights = tpsSmmMetaPages($get, tpsSmmMetaUrl($config,
            'act_' . $config['ad_account_id'] . '/insights', [
                'level' => 'ad', 'time_increment' => 1,
                'time_range' => json_encode(['since' => $since->format('Y-m-d'),
                    'until' => $until->format('Y-m-d')], JSON_THROW_ON_ERROR),
                'fields' => 'campaign_id,campaign_name,adset_id,adset_name,ad_id,ad_name,'
                    . 'impressions,reach,clicks,spend,actions',
                'limit' => 500,
            ]));
        $upsertDaily = $db->prepare('INSERT INTO twc_p_tps_smm_meta_daily
            (day,campaign_id,adset_id,ad_id,campaign_name,adset_name,ad_name,
             impressions,reach,clicks,spend_cents,meta_leads,currency,updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE campaign_name=VALUES(campaign_name),
                adset_name=VALUES(adset_name),ad_name=VALUES(ad_name),
                impressions=VALUES(impressions),reach=VALUES(reach),clicks=VALUES(clicks),
                spend_cents=VALUES(spend_cents),meta_leads=VALUES(meta_leads),
                currency=VALUES(currency),updated_at=UTC_TIMESTAMP()');
        foreach ($insights as $row) {
            $campaignId = (string) ($row['campaign_id'] ?? '');
            $day = (string) ($row['date_start'] ?? '');
            if (!preg_match('/^\d{5,32}$/D', $campaignId)
                || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day)) continue;
            $upsertDaily->execute([$day, $campaignId,
                preg_match('/^\d{5,32}$/D', (string) ($row['adset_id'] ?? '')) ? $row['adset_id'] : '',
                preg_match('/^\d{5,32}$/D', (string) ($row['ad_id'] ?? '')) ? $row['ad_id'] : '',
                mb_substr((string) ($row['campaign_name'] ?? ''), 0, 255),
                mb_substr((string) ($row['adset_name'] ?? ''), 0, 255),
                mb_substr((string) ($row['ad_name'] ?? ''), 0, 255),
                max(0, (int) ($row['impressions'] ?? 0)), max(0, (int) ($row['reach'] ?? 0)),
                max(0, (int) ($row['clicks'] ?? 0)), tpsSmmMetaMoneyCents($row['spend'] ?? '0'),
                tpsSmmMetaLeadActions($row['actions'] ?? []), $currency]);
            $stats['metric_rows']++;
        }

        $formIds = $config['form_ids'];
        if ($formIds === []) {
            foreach (tpsSmmMetaPages($get, tpsSmmMetaUrl($config,
                $config['page_id'] . '/leadgen_forms', ['fields' => 'id,status', 'limit' => 100])) as $form) {
                if (preg_match('/^\d{5,32}$/D', (string) ($form['id'] ?? ''))) $formIds[] = (string) $form['id'];
            }
        }
        foreach ($formIds as $formId) {
            $leads = tpsSmmMetaPages($get, tpsSmmMetaUrl($config, $formId . '/leads', [
                'fields' => 'id,created_time,field_data,ad_id,ad_name,adset_id,adset_name,'
                    . 'campaign_id,campaign_name,form_id',
                'limit' => 100,
            ]));
            foreach ($leads as $lead) {
                tpsSmmMetaImportLead($db, $key, $config, $lead, $formId, $campaignNames, $stats);
            }
        }

        $db->prepare("UPDATE twc_p_tps_smm_meta_sync SET last_success=UTC_TIMESTAMP(),status='ok',
            error=NULL,campaigns=?,metric_rows=?,leads_imported=?,leads_duplicate=?,leads_rejected=?
            WHERE id=1")->execute([$stats['campaigns'], $stats['metric_rows'], $stats['leads_imported'],
            $stats['leads_duplicate'], $stats['leads_rejected']]);
        return $stats;
    } catch (Throwable $error) {
        $code = $error instanceof InvalidArgumentException ? 'config' : 'sync';
        $db->prepare("UPDATE twc_p_tps_smm_meta_sync SET status='error',error=? WHERE id=1")
            ->execute([$code . ':' . mb_substr($error::class, 0, 80)]);
        throw $error;
    }
}

/** Importa un lead nativo Meta nella coda CRM; aggiorna $stats. */
function tpsSmmMetaImportLead(PDO $db, string $key, array $config, array $lead,
    string $formId, array $campaignNames, array &$stats): void
{
    $providerId = (string) ($lead['id'] ?? '');
    if (!preg_match('/^\d{5,32}$/D', $providerId)) { $stats['leads_rejected']++; return; }
    $known = $db->prepare('SELECT status FROM twc_p_tps_smm_meta_leads WHERE provider_lead_id=?');
    $known->execute([$providerId]);
    $previous = $known->fetchColumn();
    if ($previous === 'imported' || $previous === 'duplicate') { $stats['leads_duplicate']++; return; }

    $campaignId = preg_match('/^\d{5,32}$/D', (string) ($lead['campaign_id'] ?? ''))
        ? (string) $lead['campaign_id'] : null;
    $created = null;
    try {
        $created = new DateTimeImmutable((string) ($lead['created_time'] ?? ''));
        if ($created > new DateTimeImmutable('now')) throw new InvalidArgumentException('future');
    } catch (Throwable) {
        $created = null;
    }
    $record = $db->prepare('INSERT INTO twc_p_tps_smm_meta_leads
        (provider_lead_id,campaign_id,form_id,lead_id,status,error,created_time,updated_at)
        VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE campaign_id=VALUES(campaign_id),form_id=VALUES(form_id),
            lead_id=VALUES(lead_id),status=VALUES(status),error=VALUES(error),
            created_time=VALUES(created_time),updated_at=UTC_TIMESTAMP()');
    try {
        if ($created === null) throw new InvalidArgumentException('created_time');
        $input = tpsSmmMetaLeadFields(is_array($lead['field_data'] ?? null) ? $lead['field_data'] : []);
        // Il modulo Meta raccoglie il consenso con l'informativa configurata.
        $input['privacy'] = 'yes';
        // Modulo minimo: azienda, referente, telefono. Qualificazione alla chiamata.
        $fields = leadPayload($input, true);
        $code = tpsSmmMetaCampaignCode($campaignId,
            (string) ($lead['campaign_name'] ?? $campaignNames[$campaignId] ?? ''),
            $config['campaign_map']);
        $campaign = $code !== null ? leadCampaign($code) : null;
        $request = hash_hmac('sha256', 'smm-native:meta:' . $providerId, $key);
        [$leadId, $new] = leadAccept($db, $fields, 'native_form', $request, $key,
            $config['crm_external'], false, $campaign, [
                'date' => $created->setTimezone(new DateTimeZone('UTC')),
                'notice' => $config['privacy_notice'],
            ]);
        $record->execute([$providerId, $campaignId, $formId, $leadId,
            $new ? 'imported' : 'duplicate', null,
            $created->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);
        $stats[$new ? 'leads_imported' : 'leads_duplicate']++;
    } catch (LeadInputError $error) {
        $record->execute([$providerId, $campaignId, $formId, null, 'rejected',
            'fields:' . mb_substr(implode(',', array_keys($error->fields)), 0, 100),
            $created?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);
        $stats['leads_rejected']++;
    } catch (InvalidArgumentException) {
        $record->execute([$providerId, $campaignId, $formId, null, 'rejected', 'invalid',
            $created?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);
        $stats['leads_rejected']++;
    }
}
