<?php
declare(strict_types=1);
ini_set('display_errors', '0');
require_once __DIR__ . '/delivery.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');

function leadReply(int $status, array $body): never
{
    http_response_code($status);
    echo leadJson($body);
    exit;
}

$environment = webCoreRequireEnvironment();
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    leadReply(405, []);
}
if ($method === 'POST' && (
    ($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://' . webCoreHost($environment)
    || strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json'
)) leadReply(403, []);
if ($method === 'POST' && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 16384) leadReply(413, []);

try {
    [$db, $dir, $key] = leadServices($environment);
    leadSchema($db);
    $security = TpsSecurity::forInstall($dir, [webCoreHost($environment)]);
    $cookie = '__Host-fvp-lead';
    $session = $_COOKIE[$cookie] ?? '';
    if ($method === 'GET') {
        if (!is_string($session) || !preg_match('/^[a-f0-9]{64}$/D', $session)) $session = bin2hex(random_bytes(32));
        setcookie($cookie, $session, ['expires' => time() + 7200, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
        $nonce = time() . '.' . bin2hex(random_bytes(16));
        leadReply(200, [
            'csrf' => $nonce . '.' . hash_hmac('sha256', $nonce . '|' . $session, $key),
            'siteKey' => $security->publicSiteKey('smtp'), 'noticeVersion' => LEAD_NOTICE,
        ]);
    }

    $body = file_get_contents('php://input', false, null, 0, 16385);
    if ($body === false || strlen($body) > 16384) leadReply(413, []);
    try {
        $data = json_decode($body, true, 4, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        leadReply(400, []);
    }
    if (!is_array($data)) leadReply(400, []);
    $csrf = $data['csrf'] ?? '';
    if (!is_string($session) || !preg_match('/^[a-f0-9]{64}$/D', $session)
        || !is_string($csrf) || !preg_match('/^(\d{10})\.([a-f0-9]{32})\.([a-f0-9]{64})$/D', $csrf, $parts)
        || time() - (int)$parts[1] > 7200 || (int)$parts[1] > time()
        || !hash_equals(hash_hmac('sha256', $parts[1] . '.' . $parts[2] . '|' . $session, $key), $parts[3])) {
        leadReply(403, ['refresh' => true]);
    }
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $request = hash_hmac('sha256', $csrf, $key);
    $prior = $db->prepare('SELECT id FROM fvp_leads WHERE request_key = ?');
    $prior->execute([$request]);
    if ($prior->fetchColumn()) leadReply(200, ['accepted' => true, 'new' => false]);
    if (!leadLimit($db, $ip, $key)) {
        header('Retry-After: 900');
        leadReply(429, []);
    }
    if (($data['website_confirm'] ?? '') !== '' || time() - (int)$parts[1] < 2) leadReply(422, []);
    $fields = leadPayload($data);
    $token = $data['cf-turnstile-response'] ?? '';
    if (!is_string($token) || !$security->verify('smtp', $token, $ip)->allowed) {
        leadReply(422, ['challenge' => true]);
    }
    $origin = $data['source'] ?? '';
    $crmEnabled = false;
    try {
        $crmEnabled = leadCrmConfig($dir) !== null;
    } catch (Throwable $error) {
        error_log('FVP lead CRM settings: ' . get_class($error));
    }
    $test = $fields['company']['name'] === 'TEST Fotovoltaico Pro'
        && $fields['contact']['email'] === 'test@example.invalid';
    [$id, $new] = leadAccept($db, $fields, is_string($origin) ? $origin : '', $request, $key, $crmEnabled, $test, leadCampaign($data['campaign'] ?? null));
    try {
        leadDeliver($db, $id, 'smtp', $key, static function (array $payload, bool $isTest) use ($db, $dir, $key): string {
            leadEmail($payload, $isTest, leadSmtp($dir, $key), leadNotificationRecipient($db));
            return 'sent';
        });
    } catch (Throwable $error) {
        error_log('FVP lead notification: ' . get_class($error));
    }
    leadReply($new ? 201 : 200, ['accepted' => true, 'new' => $new && !$test]);
} catch (LeadInputError $error) {
    leadReply(422, ['fields' => $error->fields]);
} catch (Throwable $error) {
    error_log('FVP lead request: ' . get_class($error));
    leadReply(503, []);
}
