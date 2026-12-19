<?php
declare(strict_types=1);
/** Test API di lettura Analytics/SEO: auth, metodi, parametri, busta, rotte sui dati aggregati (SQLite). */
require __DIR__ . '/../backend/analytics-api-core.php';
require __DIR__ . '/../tps/plugins/tps-seo-manager/src/Db.php';
require __DIR__ . '/../tps/plugins/tps-seo-manager/src/SiteHealth.php';
require __DIR__ . '/../tps/plugins/tps-seo-manager/src/Report.php';

function apiCheck(bool $valid, string $test): void
{
    if (!$valid) throw new RuntimeException($test);
}

$base = sys_get_temp_dir() . '/fvp-analytics-api-test-' . bin2hex(random_bytes(4));
$private = $base . '/private';
$pluginData = $private . '/plugin-data/tps-seo-manager';
mkdir($pluginData, 0700, true);
file_put_contents($pluginData . '/settings.json', json_encode(['property' => 'sc-domain:fotovoltaicopro.it']));
file_put_contents($pluginData . '/health.json', json_encode([
    'checked_at' => '2026-12-18 03:00:00', 'pages' => 20, 'urls' => ['https://fotovoltaicopro.it/'],
    'issues' => ['desc_missing' => [['url' => 'https://fotovoltaicopro.it/blog/', 'detail' => '']]],
    'counts' => ['desc_missing' => 1],
]));

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$table = static fn(string $n): string => 'twc_p_tps_seo_manager_' . $n;
TpsSeoDb::migrate1($pdo, $table);
TpsSeoDb::ensure2($pdo, $table);
$db = new TpsSeoDb($pdo, $table);
$db->put('daily', ['day' => '2026-12-17'], ['views' => 100, 'visitors' => 80]);
$db->put('daily', ['day' => '2026-12-18'], ['views' => 120, 'visitors' => 90]);
$db->put('sources', ['day' => '2026-12-18', 'channel' => 'Ricerca', 'source' => 'google'], ['views' => 60]);
$db->put('pages', ['day' => '2026-12-18', 'path' => '/blog/'], ['views' => 40, 'entries' => 25, 'search' => 20]);
$db->put('bots', ['day' => '2026-12-18', 'bot' => 'Google'], ['hits' => 30, 'pages' => 25, 's3xx' => 1, 's4xx' => 0, 's5xx' => 0]);
$db->put('gsc_days', ['day' => '2026-12-16'], ['clicks' => 10, 'impressions' => 200, 'position' => 8.5]);
$db->put('gsc_days', ['day' => '2026-12-17'], ['clicks' => 12, 'impressions' => 220, 'position' => 8.0]);
$pdo->exec("INSERT INTO twc_p_tps_seo_manager_gsc_rows (day,query,page,clicks,impressions,position) VALUES
    ('2026-12-17','fotovoltaico aziendale','https://fotovoltaicopro.it/blog/',5,100,7.5),
    ('2026-12-17','impianto fotovoltaico costi','https://fotovoltaicopro.it/blog/',2,80,12.0)");
$db->put('gsc_dims', ['day' => '2026-12-17', 'dim' => 'device', 'val' => 'MOBILE'], ['clicks' => 7, 'impressions' => 150, 'position' => 8.0]);
$db->put('gsc_index', ['uh' => sha1('https://fotovoltaicopro.it/')], [
    'url' => 'https://fotovoltaicopro.it/', 'verdict' => 'PASS', 'coverage' => 'Inviata e indicizzata',
    'last_crawl' => '2026-12-15', 'google_canonical' => 'https://fotovoltaicopro.it/', 'checked_at' => '2026-12-17 04:00:00',
]);
$db->put('bing_days', ['day' => '2026-12-17'], ['clicks' => 3, 'impressions' => 40]);
$pdo->exec("INSERT INTO twc_p_tps_seo_manager_psi (url,run_at,perf,seo,a11y,bp,lcp,cls,tbt,fcp,device)
    VALUES ('https://fotovoltaicopro.it/','2026-12-15 03:00:00',88,95,90,92,2.1,0.01,120,1.4,'mobile')");
$db->logRun('gsc', true, 'ok', '2026-12-18 03:10:00');

$now = (new DateTimeImmutable('2026-12-19 10:30:00', new DateTimeZone('Europe/Rome')))->getTimestamp();
$api = new TpsAnalyticsApi($pdo, $private, $pluginData);

// Senza chiave configurata: 503 not_configured, nessun dato.
$res = $api->handle('GET', ['route' => 'status'], null, '203.0.113.1', $now);
apiCheck($res['code'] === 503 && $res['body']['error']['code'] === 'not_configured', '503 senza chiave configurata');

// Metodo non GET: 405 anche senza autenticazione.
$res = $api->handle('POST', ['route' => 'status'], null, '203.0.113.1', $now);
apiCheck($res['code'] === 405 && $res['body']['error']['code'] === 'method_not_allowed', '405 metodo non GET');

// Chiave generata e salvata come hash, permessi 0600.
$key = TpsAnalyticsApi::generateKey();
TpsAnalyticsApi::saveKeys($private, [['id' => 'test0001', 'sha256' => hash('sha256', $key), 'created_at' => '2026-12-19T10:30:00+01:00']]);
apiCheck((fileperms(TpsAnalyticsApi::keyFile($private)) & 0777) === 0600, 'file chiave 0600');
apiCheck(!str_contains((string)file_get_contents(TpsAnalyticsApi::keyFile($private)), $key), 'chiave in chiaro non salvata');
$auth = 'Bearer ' . $key;

// Chiave assente o errata: 401 generico.
$res = $api->handle('GET', ['route' => 'status'], null, '203.0.113.2', $now);
apiCheck($res['code'] === 401 && $res['body']['error']['code'] === 'unauthorized', '401 senza chiave');
$res = $api->handle('GET', ['route' => 'status'], 'Bearer ' . str_repeat('x', 40), '203.0.113.2', $now);
apiCheck($res['code'] === 401, '401 chiave errata');

// Rotazione: seconda chiave valida, entrambe accettate.
$key2 = TpsAnalyticsApi::generateKey();
TpsAnalyticsApi::saveKeys($private, [
    ['id' => 'test0002', 'sha256' => hash('sha256', $key2), 'created_at' => '2026-12-19T10:31:00+01:00'],
    ['id' => 'test0001', 'sha256' => hash('sha256', $key), 'created_at' => '2026-12-19T10:30:00+01:00'],
]);
$auth = 'Bearer ' . $key2;
$res = $api->handle('GET', ['route' => 'status'], 'Bearer ' . $key, '203.0.113.3', $now);
apiCheck($res['code'] === 200, 'chiave precedente valida dopo rotazione');

// Status: fonti, freschezza, GA4 non configurato.
$res = $api->handle('GET', ['route' => 'status'], $auth, '203.0.113.3', $now);
apiCheck($res['code'] === 200 && $res['body']['data_status'] === 'complete', 'status ok');
$sources = $res['body']['rows']['sources'];
apiCheck($sources['search_console']['configured'] === true && $sources['search_console']['last_data_date'] === '2026-12-17', 'status GSC');
apiCheck($sources['google_analytics_4']['configured'] === false, 'status GA4 non configurato');
apiCheck($res['body']['rows']['last_runs'][0]['job'] === 'gsc', 'status ultimo run');

// Traffico con confronto periodo precedente.
$res = $api->handle('GET', ['route' => 'traffic', 'from' => '2026-12-17', 'to' => '2026-12-18', 'compare' => 'previous'], $auth, '203.0.113.3', $now);
apiCheck($res['code'] === 200 && $res['body']['totals']['views'] === 220 && $res['body']['totals']['search'] === 60, 'traffic totali');
apiCheck($res['body']['compare_period']['to'] === '2026-12-16' && $res['body']['rows']['top_pages'][0]['path'] === '/blog/', 'traffic confronto e pagine');

// Search Console: riepilogo, query, pagine, query di pagina.
$res = $api->handle('GET', ['route' => 'gsc-summary', 'from' => '2026-12-16', 'to' => '2026-12-18'], $auth, '203.0.113.3', $now);
apiCheck($res['body']['totals']['clicks'] === 22 && $res['body']['data_status'] === 'partial', 'gsc-summary totali e freschezza');
apiCheck($res['body']['property'] === 'sc-domain:fotovoltaicopro.it', 'gsc-summary proprietà');
$res = $api->handle('GET', ['route' => 'gsc-queries', 'from' => '2026-12-17', 'to' => '2026-12-17', 'limit' => '1'], $auth, '203.0.113.3', $now);
apiCheck(count($res['body']['rows']) === 1 && $res['body']['rows'][0]['key'] === 'fotovoltaico aziendale', 'gsc-queries limit');
$res = $api->handle('GET', ['route' => 'gsc-page-queries', 'page' => 'https://fotovoltaicopro.it/blog/', 'from' => '2026-12-17', 'to' => '2026-12-17'], $auth, '203.0.113.3', $now);
apiCheck(count($res['body']['rows']) === 2, 'gsc-page-queries');
$res = $api->handle('GET', ['route' => 'gsc-page-queries', 'from' => '2026-12-17', 'to' => '2026-12-17'], $auth, '203.0.113.3', $now);
apiCheck($res['code'] === 400, 'gsc-page-queries senza page 400');

// Indicizzazione, salute, crawler, Bing, PageSpeed, opportunità, GA4.
$res = $api->handle('GET', ['route' => 'indexing', 'url' => 'https://fotovoltaicopro.it/'], $auth, '203.0.113.3', $now);
apiCheck($res['body']['rows'][0]['verdict'] === 'PASS', 'indexing');
$res = $api->handle('GET', ['route' => 'indexing', 'url' => 'https://example.com/'], $auth, '203.0.113.3', $now);
apiCheck($res['code'] === 400, 'indexing url fuori dominio 400');
$res = $api->handle('GET', ['route' => 'health'], $auth, '203.0.113.3', $now);
apiCheck($res['body']['totals']['pages'] === 20 && isset($res['body']['totals']['score']['score']), 'health');
$res = $api->handle('GET', ['route' => 'crawlers', 'from' => '2026-12-18', 'to' => '2026-12-18'], $auth, '203.0.113.3', $now);
apiCheck($res['body']['rows']['bots'][0]['bot'] === 'Google' && $res['body']['rows']['bots'][0]['hits'] === 30, 'crawlers');
$res = $api->handle('GET', ['route' => 'bing', 'from' => '2026-12-17', 'to' => '2026-12-17'], $auth, '203.0.113.3', $now);
apiCheck($res['body']['totals']['clicks'] === 3, 'bing');
$res = $api->handle('GET', ['route' => 'pagespeed'], $auth, '203.0.113.3', $now);
apiCheck($res['body']['rows'][0]['perf'] === 88, 'pagespeed');
$res = $api->handle('GET', ['route' => 'opportunities', 'from' => '2026-12-17', 'to' => '2026-12-17'], $auth, '203.0.113.3', $now);
apiCheck($res['code'] === 200 && array_key_exists('striking_distance', $res['body']['rows']), 'opportunities');
$res = $api->handle('GET', ['route' => 'ga4-summary'], $auth, '203.0.113.3', $now);
apiCheck($res['code'] === 200 && $res['body']['data_status'] === 'not_configured', 'ga4 not_configured');

// Periodo vuoto: empty, nessun numero inventato.
$res = $api->handle('GET', ['route' => 'traffic', 'from' => '2025-01-01', 'to' => '2025-01-31'], $auth, '203.0.113.3', $now);
apiCheck($res['body']['data_status'] === 'empty' && $res['body']['totals']['views'] === 0, 'periodo vuoto');

// Parametri invalidi: 400 con codice stabile.
foreach ([
    ['route' => 'traffic', 'from' => '17/12/2026'],
    ['route' => 'traffic', 'from' => '2026-12-18', 'to' => '2026-12-17'],
    ['route' => 'traffic', 'from' => '2025-01-01', 'to' => '2026-12-31'],
    ['route' => 'traffic', 'limit' => '0'],
    ['route' => 'traffic', 'limit' => '1001'],
    ['route' => 'traffic', 'offset' => '-1'],
    ['route' => 'inesistente'],
    ['route' => 'pagespeed', 'device' => 'tablet'],
] as $q) {
    $res = $api->handle('GET', $q, $auth, '203.0.113.4', $now);
    apiCheck($res['code'] === 400 && $res['body']['error']['code'] === 'bad_request', '400 parametri ' . json_encode($q));
}

// Lockout: dopo 10 respinte lo stesso indirizzo resta fuori anche con chiave valida.
for ($i = 0; $i < 10; $i++) $api->handle('GET', ['route' => 'status'], 'Bearer ' . str_repeat('y', 40), '203.0.113.9', $now);
$res = $api->handle('GET', ['route' => 'status'], $auth, '203.0.113.9', $now);
apiCheck($res['code'] === 429 && $res['body']['error']['code'] === 'rate_limited', 'lockout dopo 10 respinte');

// Sola lettura: i dati non sono cambiati.
apiCheck((int)$pdo->query('SELECT SUM(views) FROM twc_p_tps_seo_manager_daily')->fetchColumn() === 220, 'nessuna scrittura sui dati');

// ------------------------------------------------------------ pannello tecnico: gestione chiave senza terminale
foreach (['AccessLog', 'SearchConsole', 'Providers', 'Manager', 'Ui'] as $f) {
    require __DIR__ . '/../tps/plugins/tps-seo-manager/src/' . $f . '.php';
}
require __DIR__ . '/../tps/plugins/tps-seo-manager/src/panels.php';
$_SESSION['csrf'] = 'csrf-test';
$manager = new TpsSeoManager($db, $pluginData, $base . '/backend/plugins/tps-seo-manager',
    static fn(): array => throw new RuntimeException('rete non attesa nei test'));

// La cartella privata del pannello coincide con quella letta dall'endpoint.
apiCheck(tpsSeoAnalyticsPrivateDir($manager) === $private, 'pannello: cartella privata ambiente');
apiCheck(count(tpsSeoAnalyticsKeys($manager) ?? []) === 2, 'pannello: stato chiavi esistenti');

// UI tecnica: riquadro API con stato e pulsanti, hash mai in pagina.
$html = tpsSeoTechnical($manager);
apiCheck(str_contains($html, 'API di lettura per Muse') && str_contains($html, 'Ruota la chiave API')
    && str_contains($html, 'Revoca le chiavi API') && str_contains($html, 'test0002'), 'pannello: riquadro chiave API');
apiCheck(!str_contains($html, hash('sha256', $key2)), 'pannello: hash non mostrato');
apiCheck(str_contains($html, 'name="csrf" value="csrf-test"') && str_contains($html, 'name="current_password"')
    && str_contains($html, 'name="otp"'), 'pannello: CSRF e riautenticazione nei form chiave');

// Generazione dal pannello (flusso reale Core: POST azione → notice di sessione →
// redirect 303 → GET pagina, con eventuale refresh): la chiave NON sta nel notice
// generico in cima alla pagina (consumato al primo render, fuori vista dal form),
// ma in uno slot di sessione dedicato renderizzato dentro il riquadro, visibile
// finché non viene chiusa o scade il TTL. Hash 0600, rotazione mantiene la precedente.
unset($_SESSION['seo_analytics_key_once']);
$msg = tpsSeoTechAction($manager, 'seo_analytics_key_generate', []);
apiCheck(!str_contains($msg, 'fvp_'), 'pannello: chiave fuori dal notice generico');
$panelKey = (string)($_SESSION['seo_analytics_key_once']['key'] ?? '');
apiCheck(preg_match('/^fvp_[A-Za-z0-9_-]{40,}$/D', $panelKey) === 1, 'pannello: chiave nello slot di sessione');
// GET dopo redirect: chiave visibile nel riquadro, campo readonly, ID distinto.
$html = tpsSeoTechnical($manager);
apiCheck(str_contains($html, 'Chiave API da copiare ora') && str_contains($html, 'value="' . $panelKey . '"')
    && str_contains($html, 'readonly') && str_contains($html, 'ID chiave (non è la chiave)'),
    'pannello: chiave visibile nel riquadro dopo redirect');
// Refresh accidentale entro TTL: la chiave è ancora visibile.
$html = tpsSeoTechnical($manager);
apiCheck(str_contains($html, 'value="' . $panelKey . '"'), 'pannello: chiave visibile dopo refresh');
// Scadenza TTL: slot rimosso, chiave non più in pagina.
$_SESSION['seo_analytics_key_once']['expires'] = time() - 1;
$html = tpsSeoTechnical($manager);
apiCheck(!str_contains($html, $panelKey) && !isset($_SESSION['seo_analytics_key_once']), 'pannello: chiave rimossa a TTL scaduto');
$keys = TpsAnalyticsApi::loadKeys($private);
apiCheck(count($keys) === 2 && hash_equals($keys[0]['sha256'], hash('sha256', $panelKey))
    && hash_equals($keys[1]['sha256'], hash('sha256', $key2)), 'pannello: rotazione con precedente valida');
apiCheck((fileperms(TpsAnalyticsApi::keyFile($private)) & 0777) === 0600, 'pannello: file chiave 0600');
apiCheck(!str_contains((string)file_get_contents(TpsAnalyticsApi::keyFile($private)), $panelKey), 'pannello: chiave in chiaro non salvata');
// La chiave non finisce in last-actions.json né in altri file del plugin.
apiCheck(!is_file($pluginData . '/last-actions.json')
    || !str_contains((string)file_get_contents($pluginData . '/last-actions.json'), $panelKey), 'pannello: chiave fuori da last-actions');
$res = $api->handle('GET', ['route' => 'status'], 'Bearer ' . $panelKey, '203.0.113.20', $now);
apiCheck($res['code'] === 200, 'pannello: chiave generata autentica endpoint');
$res = $api->handle('GET', ['route' => 'status'], 'Bearer ' . $key2, '203.0.113.20', $now);
apiCheck($res['code'] === 200, 'pannello: precedente ancora valida');
$res = $api->handle('GET', ['route' => 'status'], 'Bearer ' . $key, '203.0.113.20', $now);
apiCheck($res['code'] === 401, 'pannello: chiave più vecchia fuori rotazione');

// Revoca: senza conferma non succede nulla; con conferma endpoint torna 503.
$msg = tpsSeoTechAction($manager, 'seo_analytics_key_revoke', []);
apiCheck(str_contains($msg, 'non confermata') && TpsAnalyticsApi::loadKeys($private) !== [], 'pannello: revoca senza conferma');
$msg = tpsSeoTechAction($manager, 'seo_analytics_key_revoke', ['confirm' => 'yes']);
apiCheck(str_contains($msg, 'revocate') && TpsAnalyticsApi::loadKeys($private) === [], 'pannello: revoca chiavi');
$res = $api->handle('GET', ['route' => 'status'], 'Bearer ' . $panelKey, '203.0.113.21', $now);
apiCheck($res['code'] === 503 && $res['body']['error']['code'] === 'not_configured', 'pannello: dopo revoca 503');

// Generazione da zero dopo revoca (primo collegamento di Antonio) e chiusura esplicita.
$msg = tpsSeoTechAction($manager, 'seo_analytics_key_generate', []);
$panelKey2 = (string)($_SESSION['seo_analytics_key_once']['key'] ?? '');
apiCheck(preg_match('/^fvp_[A-Za-z0-9_-]{40,}$/D', $panelKey2) === 1
    && count(TpsAnalyticsApi::loadKeys($private)) === 1, 'pannello: prima generazione dopo revoca');
$html = tpsSeoTechnical($manager);
apiCheck(str_contains($html, '1 chiave/i attiva/e') && str_contains($html, 'value="' . $panelKey2 . '"'),
    'pannello: chiave visibile nel riquadro dopo generazione');
$msg = tpsSeoTechAction($manager, 'seo_analytics_key_dismiss', []);
$html = tpsSeoTechnical($manager);
apiCheck(!isset($_SESSION['seo_analytics_key_once']) && !str_contains($html, $panelKey2),
    'pannello: chiusura esplicita rimuove la chiave dalla pagina');

// Recapito header Authorization (cPanel PHP-FPM/CGI lo scarta prima di PHP):
// fallback REDIRECT_HTTP_AUTHORIZATION e header grezzi, priorita' a HTTP_*.
apiCheck(TpsAnalyticsApi::authorizationHeader(['HTTP_AUTHORIZATION' => 'Bearer aaa']) === 'Bearer aaa',
    'header: HTTP_AUTHORIZATION');
apiCheck(TpsAnalyticsApi::authorizationHeader(['REDIRECT_HTTP_AUTHORIZATION' => 'Bearer bbb']) === 'Bearer bbb',
    'header: fallback REDIRECT_HTTP_AUTHORIZATION');
apiCheck(TpsAnalyticsApi::authorizationHeader(['HTTP_AUTHORIZATION' => '', 'REDIRECT_HTTP_AUTHORIZATION' => 'Bearer ccc']) === 'Bearer ccc',
    'header: HTTP vuoto, usa REDIRECT');
apiCheck(TpsAnalyticsApi::authorizationHeader([], ['Authorization' => 'Bearer ddd']) === 'Bearer ddd',
    'header: getallheaders Authorization');
apiCheck(TpsAnalyticsApi::authorizationHeader([], ['authorization' => 'Bearer eee']) === 'Bearer eee',
    'header: apache_request_headers minuscolo');
apiCheck(TpsAnalyticsApi::authorizationHeader(['HTTP_AUTHORIZATION' => 'Bearer fff'], ['Authorization' => 'Bearer ggg']) === 'Bearer fff',
    'header: priorita a HTTP_AUTHORIZATION');
apiCheck(TpsAnalyticsApi::authorizationHeader([]) === '' && TpsAnalyticsApi::authorizationHeader([], null) === '',
    'header: assente resta vuoto');
// Il blocco .htaccess di passthrough deve esistere nel repository ed essere
// incluso nell'overlay di pubblicazione workspaces.
$htaccess = (string)file_get_contents(__DIR__ . '/../backend/.htaccess');
apiCheck(str_contains($htaccess, 'SetEnvIf Authorization') && str_contains($htaccess, 'E=HTTP_AUTHORIZATION'),
    'htaccess: blocco Authorization passthrough presente');
$publish = (string)file_get_contents(__DIR__ . '/../scripts/publish-lead-capture.py');
apiCheck(str_contains($publish, '"backend/.htaccess"') && str_contains($publish, 'merge_backend_htaccess'),
    'htaccess: incluso in overlay con merge non distruttivo');
// Il plugin SEO Manager deve arrivare in produzione con l'overlay workspaces,
// altrimenti il riquadro chiave PR #99 non si renderizza (notice vecchio).
apiCheck(str_contains($publish, 'backend/plugins/tps-seo-manager')
    && str_contains($publish, 'Copia la chiave'),
    'overlay: plugin SEO Manager incluso con controllo marker riquadro chiave');
$panels = (string)file_get_contents(__DIR__ . '/../tps/plugins/tps-seo-manager/src/panels.php');
apiCheck(str_contains($panels, 'Chiave API da copiare ora') && str_contains($panels, 'Copia la chiave')
    && !str_contains($panels, 'Copiala ORA'),
    'pannello: campo copia nel riquadro, chiave fuori dal notice generico');

echo "analytics-api: ok\n";
