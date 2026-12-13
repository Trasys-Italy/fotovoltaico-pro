<?php
declare(strict_types=1);
/**
 * Sincronizzazione Meta -> dashboard SMM e CRM (solo lettura da Meta).
 *
 *   php backend/tools/smm-meta-sync.php [--env=staging|production] [--status]
 *
 * Configurazione privata (0600, fuori dal webroot): meta-smm.json nella
 * cartella privata dell'ambiente, con access_token dell'utente di sistema,
 * ad_account_id, page_id e privacy_notice. Vedi docs/smm-meta-dashboard.md.
 * Senza file di configurazione esce con codice 3 senza toccare il database.
 * Consigliato in cron ogni ora; la sincronizzazione è idempotente.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/lead-capture/delivery.php';
// Repository: tps/plugins/tps-smm. Pacchetto pubblicato: backend/plugins/tps-smm.
$metaPlugin = dirname(__DIR__) . '/plugins/tps-smm/src/meta.php';
if (!is_file($metaPlugin)) $metaPlugin = dirname(__DIR__, 2) . '/tps/plugins/tps-smm/src/meta.php';
require_once $metaPlugin;

$env = 'production';
$statusOnly = false;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--env=(staging|production)$/D', $arg, $m)) $env = $m[1];
    elseif ($arg === '--status') $statusOnly = true;
    else exit(2);
}

try {
    [$db, $dir, $key] = leadServices($env);
    leadSchema($db);
    if ($statusOnly) {
        if (!tpsSmmMetaTablesExist($db)) {
            echo "SMM Meta: tabelle non ancora create.\n";
            exit(0);
        }
        $row = $db->query('SELECT status,last_attempt,last_success,campaigns,metric_rows,
            leads_imported,leads_duplicate,leads_rejected FROM twc_p_tps_smm_meta_sync WHERE id=1')
            ->fetch(PDO::FETCH_ASSOC);
        echo 'SMM Meta: ' . leadJson($row ?: ['status' => 'never']) . PHP_EOL;
        exit(0);
    }

    $configFile = $dir . '/meta-smm.json';
    if (!file_exists($configFile) && !is_link($configFile)) {
        fwrite(STDERR, "SMM Meta: configurazione privata assente (meta-smm.json).\n");
        exit(3);
    }
    $raw = json_decode(bkpPrivate($configFile), true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($raw)) throw new InvalidArgumentException('Configurazione Meta SMM non valida.');
    // Se il CRM esterno è configurato, i nuovi lead Meta entrano subito in coda.
    $raw['crm_external'] = leadCrmConfig($dir) !== null;
    $config = tpsSmmMetaConfig($raw);

    if (!leadLock($db, 'fvp:smm-meta-sync', 0)) {
        echo "SMM Meta: sincronizzazione già in corso.\n";
        exit(0);
    }
    try {
        $get = static function (string $url) use ($config): array {
            if (!str_starts_with($url, 'https://graph.facebook.com/')) {
                throw new RuntimeException('Destinazione Meta non valida.');
            }
            $handle = curl_init($url);
            try {
                $headers = ['Authorization: Bearer ' . $config['access_token'], 'Accept: application/json'];
                curl_setopt_array($handle, [
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_PROXY => '', CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 30,
                    CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
                ]);
                $body = curl_exec($handle);
                $code = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
                if ($body === false) throw new RuntimeException('Trasporto Meta non riuscito.');
                $data = json_decode((string) $body, true, 32, JSON_THROW_ON_ERROR);
                if ($code < 200 || $code >= 300 || !is_array($data) || isset($data['error'])) {
                    // Mai registrare il corpo dell'errore: può contenere riferimenti al token.
                    $metaCode = is_array($data['error'] ?? null) ? (int) ($data['error']['code'] ?? 0) : 0;
                    throw new RuntimeException('Meta HTTP ' . $code . ' codice ' . $metaCode);
                }
                return $data;
            } finally {
                curl_close($handle);
            }
        };
        if ($config['app_secret'] !== null) {
            $proof = hash_hmac('sha256', $config['access_token'], $config['app_secret']);
            $inner = $get;
            $get = static fn(string $url): array => $inner(
                $url . (str_contains($url, '?') ? '&' : '?') . 'appsecret_proof=' . $proof);
        }
        $stats = tpsSmmMetaSync($db, $key, $config, $get);
        echo 'SMM Meta: ' . leadJson($stats) . PHP_EOL;
    } finally {
        leadUnlock($db, 'fvp:smm-meta-sync');
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'SMM Meta: ' . $error::class . ' ' . mb_substr($error->getMessage(), 0, 160) . PHP_EOL);
    exit(1);
}
