<?php
declare(strict_types=1);

const TPS_TCRM_NATIVE_COLUMNS = [
    'campaign', 'provider_lead_id', 'submitted_at', 'privacy_notice', 'privacy',
    'company', 'municipality', 'province', 'full_name', 'email', 'phone',
];

function tpsTcrmNativeImport(PDO $db, string $key, $csv): array
{
    $header = fgetcsv($csv, 0, ',', '"', '');
    if (is_array($header)) $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
    if ($header !== TPS_TCRM_NATIVE_COLUMNS) throw new InvalidArgumentException('Intestazione CSV non valida.');
    $rows = [];
    $line = 1;
    while (($values = fgetcsv($csv, 0, ',', '"', '')) !== false) {
        ++$line;
        if ($values === [null]) continue;
        if (count($rows) >= 500) throw new InvalidArgumentException('Il file può contenere al massimo 500 richieste.');
        try {
            if (count($values) !== count(TPS_TCRM_NATIVE_COLUMNS)) throw new InvalidArgumentException();
            $raw = array_combine(TPS_TCRM_NATIVE_COLUMNS, $values);
            $campaign = leadCampaign($raw['campaign']);
            if (($campaign['medium'] ?? '') !== 'paid' ||
                !preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $raw['provider_lead_id']) ||
                !preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', $raw['privacy_notice']) ||
                !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D', $raw['submitted_at'])) {
                throw new InvalidArgumentException();
            }
            $submitted = new DateTimeImmutable($raw['submitted_at']);
            if (DateTimeImmutable::getLastErrors() !== false || $submitted > new DateTimeImmutable('now')) {
                throw new InvalidArgumentException();
            }
            $fields = leadPayload($raw);
            $provider = in_array($campaign['channel'], ['facebook','instagram'], true) ? 'meta' : $campaign['channel'];
            $request = hash_hmac('sha256', 'smm-native:' . $provider . ':' . $raw['provider_lead_id'], $key);
            $rows[] = [$fields, $request, $campaign, [
                'date' => $submitted->setTimezone(new DateTimeZone('UTC')), 'notice' => $raw['privacy_notice'],
            ]];
        } catch (InvalidArgumentException|LeadInputError|DateMalformedStringException) {
            throw new InvalidArgumentException('Riga ' . $line . ' non valida. Nessuna richiesta importata.');
        }
    }
    if ($rows === []) throw new InvalidArgumentException('Il file non contiene richieste.');
    $added = 0;
    foreach ($rows as [$fields, $request, $campaign, $acquisition]) {
        [, $new] = leadAccept($db, $fields, 'native_form', $request, $key, false, false, $campaign, $acquisition);
        $added += (int) $new;
    }
    return [$added, count($rows) - $added];
}
