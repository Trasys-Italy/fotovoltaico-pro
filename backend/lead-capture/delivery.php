<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function leadEmail(array $payload, bool $test, array $smtp, string $recipient): void
{
    $lines = [
        $test ? 'Notifica di prova del CRM.' : 'È disponibile un nuovo contatto in Trasys CRM.',
        'Codice: ' . $payload['external_id'],
        'Data: ' . $payload['created_at'],
        'Origine: ' . $payload['source_page'],
        'Campagna: ' . ($payload['campaign']['code'] ?? 'non attribuita'),
        'Apri Trasys CRM: https://fotovoltaicopro.it/tcrm/',
    ];
    smtpSendText($smtp, $recipient, ($test ? '[TEST] ' : '') . 'Fotovoltaico Pro - Nuovo lead', implode("\n", $lines));
}

function leadCrmPost(array $config, array $payload): int
{
    $host = parse_url($config['url'], PHP_URL_HOST);
    $ips = gethostbynamel($host);
    if (!$ips || array_filter($ips, static fn(string $ip): bool => !smtpPublicIp($ip))) {
        throw new RuntimeException('lead CRM destination');
    }
    $handle = curl_init($config['url']);
    try {
        curl_setopt_array($handle, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROXY => '',
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4, CURLOPT_RESOLVE => [$host . ':443:' . $ips[0]],
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $config['token'], 'Content-Type: application/json',
                'Idempotency-Key: ' . $payload['external_id'],
            ],
            CURLOPT_POSTFIELDS => leadJson($payload),
            CURLOPT_WRITEFUNCTION => static fn($handle, string $chunk): int => strlen($chunk),
        ]);
        if (curl_exec($handle) === false) throw new RuntimeException('lead CRM transport');
        return (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    } finally {
        curl_close($handle);
    }
}

function leadCrmOutcome(int $code): string
{
    if ($code >= 200 && $code < 300) return 'synced';
    return $code === 429 || $code >= 500 ? 'pending' : 'failed';
}

function leadDeliver(PDO $db, string $id, string $channel, string $key, callable $send): ?string
{
    if (!in_array($channel, ['smtp', 'crm'], true)) throw new InvalidArgumentException('delivery channel');
    $lock = 'fvp:' . $channel . ':' . $id;
    if (!leadLock($db, $lock, 0)) return null;
    try {
        $query = $db->prepare("SELECT payload, is_test, {$channel}_state state, {$channel}_attempts attempts,
            ({$channel}_next IS NULL OR {$channel}_next <= UTC_TIMESTAMP()) due FROM fvp_leads WHERE id = ?");
        $query->execute([$id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['state'] !== 'pending' || !$row['due']) return $row['state'] ?? null;

        $attempt = (int)$row['attempts'] + 1;
        $next = gmdate('Y-m-d H:i:s', time() + 300 * 2 ** min($attempt - 1, 4));
        $state = $attempt >= 5 ? 'failed' : 'pending';
        // Write the attempt before making the outbound call so a crashed worker cannot retry immediately.
        $db->prepare("UPDATE fvp_leads SET {$channel}_state=?, {$channel}_attempts=?, {$channel}_next=? WHERE id=?")
            ->execute([$state, $attempt, $next, $id]);
        try {
            $result = $send(leadDecode($row['payload'], $key), (bool)$row['is_test']);
            $state = $result === 'pending' && $attempt >= 5 ? 'failed' : $result;
        } catch (Throwable $error) {
            error_log('FVP lead delivery ' . $channel . ': ' . ($channel === 'smtp' ? smtpSafeError($error) : get_class($error)));
        }
        $db->prepare("UPDATE fvp_leads SET {$channel}_state=?, {$channel}_next=? WHERE id=?")
            ->execute([$state, $state === 'pending' ? $next : null, $id]);
        return $state;
    } finally {
        leadUnlock($db, $lock);
    }
}
