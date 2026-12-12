<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/lead-capture/delivery.php';

function check(bool $valid, string $test): void
{
    if (!$valid) throw new RuntimeException($test);
}

$input = [
    'company' => 'TEST Fotovoltaico Pro', 'full_name' => 'Referente Test',
    'municipality' => 'Bergamo', 'province' => 'bg', 'email' => 'test@example.invalid',
    'phone' => '+39 000 0000000', 'vat_number' => '00123000000',
    'privacy' => 'yes', 'sector' => 'industria', 'notes' => "Nota\nsintetica",
];
$fields = leadPayload($input);
check(leadCampaign('li-bolletta-ads') === ['code'=>'li-bolletta-ads', 'channel'=>'linkedin', 'medium'=>'paid'], 'campaign mapping');
check(leadCampaign('test@example.invalid') === null && leadCampaign(['li-bolletta']) === null, 'reject arbitrary attribution');
check($fields['company']['vat_number'] === '00123000000', 'VAT zeroes');
check($fields['company']['province'] === 'BG', 'province normalization');
check($fields['contact']['role'] === null, 'optional role');
check(preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', leadUuid()) === 1, 'UUID');
foreach (['email' => "a@example.invalid\r\nBcc: x", 'privacy' => '', 'province' => 'B1', 'sector' => [],
    'phone' => 'abc', 'notes' => str_repeat('è', 1001), 'company' => ''] as $name => $bad) {
    try {
        leadPayload(array_replace($input, [$name => $bad]));
        throw new RuntimeException('missed validation: ' . $name);
    } catch (LeadInputError $error) {
        check(isset($error->fields[$name]), 'invalid field ' . $name);
    }
}
foreach ([201 => 'synced', 429 => 'pending', 503 => 'pending', 400 => 'failed', 302 => 'failed'] as $status => $expected) {
    check(leadCrmOutcome($status) === $expected, 'CRM status ' . $status);
}

if (getenv('LEAD_TEST_DSN')) {
    $db = new PDO(getenv('LEAD_TEST_DSN'), 'lead_test', 'lead_test', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    check($db->query('SELECT DATABASE()')->fetchColumn() === 'lead_test', 'isolated DB');
    leadSchema($db);
    check(leadNotificationRecipient($db) === LEAD_RECIPIENT, 'default notification recipient');
    leadSaveNotificationRecipient($db, 'avvisi@example.invalid');
    check(leadNotificationRecipient($db) === 'avvisi@example.invalid', 'custom notification recipient');
    try {
        leadSaveNotificationRecipient($db, "a@example.invalid\r\nBcc: altro@example.invalid");
        throw new RuntimeException('invalid notification address accepted');
    } catch (InvalidArgumentException $expected) {
        check(leadNotificationRecipient($db) === 'avvisi@example.invalid', 'invalid recipient does not overwrite');
    }
    $key = random_bytes(32);
    $request = bin2hex(random_bytes(32));
    [$id, $new] = leadAccept($db, $fields, 'fcc', $request, $key, false, true, leadCampaign('li-bolletta'));
    check($new, 'stored');
    check(leadAccept($db, $fields, 'fcc', $request, $key, false) === [$id, false], 'request replay');
    check(leadAccept($db, $fields, 'homepage', bin2hex(random_bytes(32)), $key, false) === [$id, false], 'payload deduplication');
    $query = $db->prepare('SELECT * FROM fvp_leads WHERE id=?');
    $query->execute([$id]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    check($row['crm_state'] === 'disabled' && (int)$row['is_test'] === 1, 'test lead CRM exclusion');
    check(!str_contains($row['payload'], $input['email']), 'encrypted payload');
    check(leadDecode($row['payload'], $key)['campaign']['code'] === 'li-bolletta', 'campaign persistence');
    check(leadDecode($row['payload'], $key)['privacy']['notice_version'] === LEAD_NOTICE, 'privacy version');
    $fail = static function (): never { throw new RuntimeException('synthetic SMTP failure'); };
    check(leadDeliver($db, $id, 'smtp', $key, $fail) === 'pending', 'retry scheduled');
    check(leadDeliver($db, $id, 'smtp', $key, static fn() => 'sent') === 'pending', 'backoff enforced');
    $db->prepare('UPDATE fvp_leads SET smtp_next=NULL WHERE id=?')->execute([$id]);
    check(leadDeliver($db, $id, 'smtp', $key, static fn(array $p, bool $test) => $test && $p['external_id'] === $id ? 'sent' : 'failed') === 'sent', 'SMTP mock retry');
    check(leadDeliver($db, $id, 'smtp', $key, static fn() => 'failed') === 'sent', 'sent once');
    $crmFields = $fields;
    $crmFields['company']['name'] = 'TEST CRM isolato';
    [$crmId] = leadAccept($db, $crmFields, 'homepage', bin2hex(random_bytes(32)), $key, true);
    $mock = static function (array $body) use ($crmId): string {
        check($body['external_id'] === $crmId && $body['schema_version'] === '1.0', 'CRM idempotency key and schema');
        check($body['company']['municipality'] === 'Bergamo' && $body['contact']['email'] === 'test@example.invalid', 'CRM mapping');
        return leadCrmOutcome(201);
    };
    check(leadDeliver($db, $crmId, 'crm', $key, $mock) === 'synced', 'CRM queue with mock');
    for ($i = 1; $i <= 9; $i++) check(leadLimit($db, '192.0.2.1', $key) === ($i <= 8), 'rate limit');
    echo "Persistence, deduplication, delivery and rate-limit tests passed.\n";
}
echo "Validation and CRM response tests passed.\n";
