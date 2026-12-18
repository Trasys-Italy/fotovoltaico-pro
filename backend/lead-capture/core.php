<?php
declare(strict_types=1);

const LEAD_NOTICE = 'lead-1.0';
const LEAD_RECIPIENT = 'crm@fotovoltaicopro.it';
const LEAD_SOURCES = ['homepage', 'topbar', 'fcc', 'blog', 'direct'];
const LEAD_OPTIONS = [
    'sector' => ['industria', 'commercio', 'artigianato', 'agricoltura', 'logistica', 'servizi', 'altro'],
    'monthly_bill_range' => ['0_1000', '1000_3000', '3000_5000', '5000_10000', 'over_10000', 'unknown'],
    'roof_availability' => ['owned', 'leased', 'unknown'],
    'preferred_contact_time' => ['indifferente', '09_12', '12_14', '14_18'],
];

final class LeadInputError extends RuntimeException
{
    public function __construct(public readonly array $fields)
    {
        parent::__construct('Dati da verificare');
    }
}

function leadPayload(array $input, bool $minimal = false): array
{
    // $minimal: modulo nativo Meta con soli azienda, referente e telefono;
    // qualificazione (bolletta, tetto, proprieta) avviene alla chiamata.
    // Comune, provincia ed email restano facoltativi solo in questo caso.
    $errors = [];
    $text = static function (string $name, int $max, bool $required = false) use ($input, &$errors): ?string {
        $raw = $input[$name] ?? '';
        if (!is_string($raw) || strlen($raw) > $max * 4 || !mb_check_encoding($raw, 'UTF-8')) {
            $errors[$name] = 'Controlla questo campo.';
            return null;
        }
        $value = trim($raw);
        $controls = $name === 'notes' ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (mb_strlen($value) > $max || preg_match($controls, $raw) || ($required && $value === '')) {
            $errors[$name] = $value === '' ? 'Compila questo campo.' : 'Controlla formato e lunghezza.';
        }
        return $value === '' ? null : $value;
    };
    $choices = [];
    foreach (LEAD_OPTIONS as $name => $values) {
        $choices[$name] = $text($name, 24);
        if ($choices[$name] !== null && !in_array($choices[$name], $values, true)) {
            $errors[$name] = 'Seleziona un’opzione valida.';
        }
    }
    $company = [
        'name' => $text('company', 140, true),
        'vat_number' => $text('vat_number', 24),
        'sector' => $choices['sector'],
        'municipality' => $text('municipality', 100, !$minimal),
        'province' => strtoupper($text('province', 2, !$minimal) ?? ''),
    ];
    $contact = [
        'full_name' => $text('full_name', 120, true),
        'role' => $text('role', 100),
        'phone' => $text('phone', 40, true),
        'email' => $text('email', 254, !$minimal),
        'preferred_contact_time' => $choices['preferred_contact_time'],
    ];
    $notes = $text('notes', 1000);
    if ($company['province'] !== '' && !preg_match('/^[A-Z]{2}$/D', $company['province'])) $errors['province'] = 'Indica la sigla di due lettere.';
    if ($contact['email'] !== null && !filter_var($contact['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Inserisci un indirizzo email valido.';
    if ($contact['phone'] !== null && (!preg_match('/^\+?[0-9(). \/-]+$/D', $contact['phone'])
        || !preg_match('/^\d{6,18}$/D', preg_replace('/\D/', '', $contact['phone'])))) {
        $errors['phone'] = 'Inserisci un numero di telefono valido.';
    }
    if (($input['privacy'] ?? '') !== 'yes') $errors['privacy'] = 'Conferma la lettura dell’informativa e la richiesta di ricontatto.';
    if ($errors !== []) throw new LeadInputError($errors);
    return [
        'company' => $company, 'contact' => $contact,
        'energy' => ['monthly_bill_range' => $choices['monthly_bill_range'], 'roof_availability' => $choices['roof_availability']],
        'notes' => $notes,
    ];
}

function leadUuid(): string
{
    $hex = bin2hex(random_bytes(16));
    $hex[12] = '4';
    $hex[16] = dechex((hexdec($hex[16]) & 3) | 8);
    return vsprintf('%s-%s-%s-%s-%s', [
        substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20),
    ]);
}

function leadJson(array $value): string
{
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function leadSchema(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS fvp_leads (
        id CHAR(36) CHARACTER SET ascii PRIMARY KEY,
        created_at DATETIME NOT NULL,
        source_page VARCHAR(16) NOT NULL,
        payload MEDIUMBLOB NOT NULL,
        fingerprint CHAR(64) CHARACTER SET ascii NOT NULL,
        request_key CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
        commercial_state VARCHAR(24) NOT NULL DEFAULT 'nuovo',
        smtp_state VARCHAR(16) NOT NULL DEFAULT 'pending',
        smtp_attempts INT UNSIGNED NOT NULL DEFAULT 0,
        smtp_next DATETIME NULL,
        crm_state VARCHAR(16) NOT NULL DEFAULT 'disabled',
        crm_attempts INT UNSIGNED NOT NULL DEFAULT 0,
        crm_next DATETIME NULL,
        is_test TINYINT(1) NOT NULL DEFAULT 0,
        KEY (fingerprint, created_at), KEY (smtp_state, smtp_next), KEY (crm_state, crm_next)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS fvp_lead_limits (
        bucket CHAR(64) CHARACTER SET ascii PRIMARY KEY,
        expires_at DATETIME NOT NULL, hits INT UNSIGNED NOT NULL, KEY (expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS fvp_lead_notifications (
        id TINYINT UNSIGNED PRIMARY KEY, recipient VARCHAR(254) CHARACTER SET ascii NOT NULL
    ) ENGINE=InnoDB");
}

function leadNotificationRecipient(PDO $db): string
{
    return $db->query('SELECT recipient FROM fvp_lead_notifications WHERE id=1')->fetchColumn() ?: LEAD_RECIPIENT;
}

function leadSaveNotificationRecipient(PDO $db, mixed $input): void
{
    $recipient = is_string($input) ? trim($input, ' ') : '';
    if (strlen($recipient) > 254 || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Inserisci un indirizzo email valido.');
    }
    $db->prepare('INSERT INTO fvp_lead_notifications (id, recipient) VALUES (1, ?)
        ON DUPLICATE KEY UPDATE recipient=?')->execute([$recipient, $recipient]);

}

function leadLock(PDO $db, string $name, int $seconds): bool
{
    $query = $db->prepare('SELECT GET_LOCK(?, ?)');
    $query->execute([$name, $seconds]);
    return (int)$query->fetchColumn() === 1;
}

function leadUnlock(PDO $db, string $name): void
{
    $db->prepare('DO RELEASE_LOCK(?)')->execute([$name]);
}

function leadLimit(PDO $db, string $ip, string $key): bool
{
    $slot = intdiv(time(), 900);
    $bucket = hash_hmac('sha256', $slot . '|' . $ip, $key);
    $db->exec('DELETE FROM fvp_lead_limits WHERE expires_at < UTC_TIMESTAMP() LIMIT 200');
    $query = $db->prepare('INSERT INTO fvp_lead_limits VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1');
    $query->execute([$bucket, gmdate('Y-m-d H:i:s', ($slot + 1) * 900)]);
    $query = $db->prepare('SELECT hits FROM fvp_lead_limits WHERE bucket = ?');
    $query->execute([$bucket]);
    return (int)$query->fetchColumn() <= 8;
}

/**
 * Campaigns are public codes controlled by Fotovoltaico Pro.
 * Never persist arbitrary URL values or platform visitor identifiers.
 */
function leadCampaign(mixed $code): ?array
{
    if (!is_string($code)) return null;
    $channels = [
        'li-bolletta' => ['linkedin', 'organic'],
        'fb-autoconsumo' => ['facebook', 'organic'],
        'ig-tetto' => ['instagram', 'organic'],
        'li-bolletta-ads' => ['linkedin', 'paid'],
        'fb-autoconsumo-ads' => ['facebook', 'paid'],
        'ig-tetto-ads' => ['instagram', 'paid'],
        'blog-prima-capisci' => ['blog', 'organic'],
        'blog-5-domande' => ['blog', 'organic'],
        'blog-accumulo' => ['blog', 'organic'],
    ];
    if (!isset($channels[$code])) return null;
    [$channel, $medium] = $channels[$code];
    return ['code' => $code, 'channel' => $channel, 'medium' => $medium];
}

function leadAccept(PDO $db, array $fields, string $source, string $request, string $key, bool $crm, bool $test = false, ?array $campaign = null, ?array $acquisition = null): array
{
    $fingerprint = hash_hmac('sha256', $acquisition === null ? leadJson($fields) : 'native:' . $request, $key);
    $lock = 'fvp:lead:' . substr($fingerprint, 0, 48);
    if (!leadLock($db, $lock, 5)) throw new RuntimeException('lead contention');
    try {
        $query = $db->prepare('SELECT id FROM fvp_leads WHERE request_key = ? OR
            (fingerprint = ? AND created_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE) LIMIT 1');
        $query->execute([$request, $fingerprint]);
        $existing = $query->fetchColumn();
        if (is_string($existing)) return [$existing, false];

        $id = leadUuid();
        $now = $acquisition['date'] ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $date = $now->format(DATE_ATOM);
        $payload = [
            'schema_version' => '1.0', 'external_id' => $id, 'source' => 'fotovoltaicopro.it',
            'source_page' => in_array($source, LEAD_SOURCES, true) ? $source : 'direct', 'created_at' => $date,
            ...$fields,
            'privacy' => ['notice_version' => LEAD_NOTICE, 'acknowledged_at' => $date],
        ];
        if ($campaign !== null) $payload['campaign'] = $campaign;
        if ($acquisition !== null) {
            $payload['source_page'] = $acquisition['entry'] ?? 'native_form';
            $payload['privacy'] = ['notice_version' => $acquisition['notice'],
                'acknowledged_at' => isset($acquisition['operator_id']) ? null : $date];
            if (isset($acquisition['operator_id'])) {
                $payload['acquisition'] = ['operator_id' => $acquisition['operator_id'],
                    'agent_id' => $acquisition['agent_id'] ?? null];
            }
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $encrypted = $nonce . sodium_crypto_secretbox(leadJson($payload), $nonce, $key);
        $query = $db->prepare('INSERT INTO fvp_leads
            (id, created_at, source_page, payload, fingerprint, request_key, crm_state, is_test, smtp_state) VALUES (?,?,?,?,?,?,?,?,?)');
        try {
            $query->execute([$id, $now->format('Y-m-d H:i:s'), $payload['source_page'], $encrypted, $fingerprint, $request, $crm && !$test ? 'pending' : 'disabled', (int)$test, 'pending']);
        } catch (PDOException $error) {
            if ((int)($error->errorInfo[1] ?? 0) !== 1062) throw $error;
            $query = $db->prepare('SELECT id FROM fvp_leads WHERE request_key = ?');
            $query->execute([$request]);
            $existing = $query->fetchColumn();
            if (!is_string($existing)) throw $error;
            return [$existing, false];
        }
        return [$id, true];
    } finally {
        leadUnlock($db, $lock);
    }
}

function leadDecode(string $cipher, string $key): array
{
    $size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
    $plain = sodium_crypto_secretbox_open(substr($cipher, $size), substr($cipher, 0, $size), $key);
    if ($plain === false) throw new RuntimeException('lead payload');
    return json_decode($plain, true, 16, JSON_THROW_ON_ERROR);
}
