<?php
declare(strict_types=1);

const FVP_LEAD_ORIGINS = [
    'web' => 'Web', 'facebook' => 'Facebook', 'instagram' => 'Instagram',
    'cold_call' => 'Cold Call', 'agent' => 'Agente',
];

function tpsTcrmLeadOrigin(array $lead): string
{
    $entry = $lead['source_page'] ?? '';
    if (str_starts_with($entry, 'manual_')) return FVP_LEAD_ORIGINS[substr($entry, 7)] ?? 'Manuale';
    $channel = $lead['campaign']['channel'] ?? '';
    return FVP_LEAD_ORIGINS[$channel] ?? ($channel === 'linkedin' ? 'LinkedIn' : 'Web');
}

function tpsTcrmManualLead(PDO $db, string $key, array $account, array $input): bool
{
    if (!tpsTcrmCanAssign($account)) throw new DomainException();
    $origin = $input['origin'] ?? '';
    $nonce = $input['request_id'] ?? '';
    $notice = $input['privacy_notice'] ?? '';
    if (!is_string($origin) || !isset(FVP_LEAD_ORIGINS[$origin]) ||
        !is_string($nonce) || !preg_match('/^[a-f0-9]{32}$/D', $nonce) ||
        !is_string($notice) || !preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', $notice)) {
        throw new InvalidArgumentException('Indica la fonte e il riferimento all’informativa.');
    }
    $agentId = null;
    if ($origin === 'agent') {
        $agentId = filter_var($input['agent'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $agent = $agentId ? operationalFind($db, $agentId) : null;
        if (!$agent || !staffEnabled($agent) || $agent['role_id'] !== 'crm_agent') {
            throw new InvalidArgumentException('Seleziona un agente attivo censito nel Core.');
        }
    }

    $fields = leadPayload($input);
    $referents = $input['referents'] ?? [];
    if (!is_array($referents) || count($referents) > 3) {
        throw new InvalidArgumentException('Sono ammessi al massimo tre referenti aggiuntivi.');
    }
    $fields['referents'] = [];
    foreach ($referents as $referent) {
        if (!is_array($referent)) throw new InvalidArgumentException('Referente aggiuntivo non valido.');
        $contact = array_intersect_key($referent, array_flip(['full_name', 'email', 'phone', 'role']));
        if (array_filter($contact, static fn($value): bool => $value !== '') === []) continue;
        $fields['referents'][] = leadPayload(array_replace($input, [
            'full_name'=>'', 'email'=>'', 'phone'=>'', 'role'=>'',
        ], $contact))['contact'];
    }
    $request = hash_hmac('sha256', 'crm-manual:' . $account['id'] . ':' . $nonce, $key);
    [, $created] = leadAccept($db, $fields, 'direct', $request, $key, false, false, null, [
        'date' => new DateTimeImmutable('now', new DateTimeZone('UTC')),
        'notice' => $notice, 'entry' => 'manual_' . $origin, 'operator_id' => (int) $account['id'],
        'agent_id' => $agentId,
    ]);
    return $created;
}
