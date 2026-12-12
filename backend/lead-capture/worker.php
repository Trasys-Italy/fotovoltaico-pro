<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/delivery.php';

try {
    [$db, $dir, $key] = leadServices('production');
    leadSchema($db);
    $command = $argv[1] ?? 'run';
    if ($command === 'status') {
        foreach ($db->query('SELECT smtp_state, crm_state, is_test, COUNT(*) total
            FROM fvp_leads GROUP BY smtp_state, crm_state, is_test') as $row) {
            echo leadJson(array_intersect_key($row, array_flip(['smtp_state', 'crm_state', 'is_test', 'total']))) . PHP_EOL;
        }
        exit;
    }
    if ($command === 'retry') {
        $channel = $argv[2] ?? '';
        $id = $argv[3] ?? '';
        if (!in_array($channel, ['smtp', 'crm'], true) || !preg_match('/^[0-9a-f-]{36}$/D', $id)) exit(2);
        $db->prepare("UPDATE fvp_leads SET {$channel}_state='pending', {$channel}_attempts=0, {$channel}_next=NULL
            WHERE id=? AND {$channel}_state='failed'")->execute([$id]);
        exit;
    }
    if ($command !== 'run') exit(2);

    $smtpIds = $db->query("SELECT id FROM fvp_leads WHERE smtp_state='pending'
        AND (smtp_next IS NULL OR smtp_next <= UTC_TIMESTAMP()) ORDER BY created_at LIMIT 10")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($smtpIds as $id) {
        leadDeliver($db, $id, 'smtp', $key, static function (array $payload, bool $test) use ($db, $dir, $key): string {
            leadEmail($payload, $test, leadSmtp($dir, $key), leadNotificationRecipient($db));
            return 'sent';
        });
    }
    $crm = leadCrmConfig($dir);
    if ($crm === null) exit;
    $db->exec("UPDATE fvp_leads SET crm_state='pending' WHERE crm_state='disabled' AND is_test=0 LIMIT 100");
    $crmIds = $db->query("SELECT id FROM fvp_leads WHERE crm_state='pending'
        AND (crm_next IS NULL OR crm_next <= UTC_TIMESTAMP()) ORDER BY created_at LIMIT 10")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($crmIds as $id) {
        leadDeliver($db, $id, 'crm', $key, static fn(array $payload): string => leadCrmOutcome(leadCrmPost($crm, $payload)));
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'TPS Lead Capture: ' . get_class($error) . PHP_EOL);
    exit(1);
}
