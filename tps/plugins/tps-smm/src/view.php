<?php if (!defined('FVP_WORKSPACE') || !isset($rows, $account)) { http_response_code(404); exit; }
$money = static fn(int $cents, string $currency = 'EUR'): string =>
    number_format($cents / 100, 2, ',', '.') . ' ' . ($currency === 'EUR' ? '€' : $currency);
$number = static fn(int $value): string => number_format($value, 0, ',', '.');
$ratio = static fn(?float $value, int $decimals = 2): string => $value === null
    ? '—' : number_format($value, $decimals, ',', '.');
$spend = $metaTotals['spend_cents'];
$costPer = static fn(int $count): ?float => $count > 0 && $spend > 0 ? $spend / 100 / $count : null;
$statusLabels = ['ACTIVE' => 'Attiva', 'PAUSED' => 'In pausa', 'DELETED' => 'Eliminata',
    'ARCHIVED' => 'Archiviata', 'IN_PROCESS' => 'In elaborazione',
    'WITH_ISSUES' => 'Con problemi', 'DISAPPROVED' => 'Respinta',
    'PENDING_REVIEW' => 'In revisione', 'PREAPPROVED' => 'Preapprovata'];
$syncAt = null;
if (!empty($metaSync['last_success'])) {
    $syncAt = (new DateTimeImmutable($metaSync['last_success'], new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Europe/Rome'))->format('d/m/Y H:i');
}
?>
<nav aria-label="Canali di acquisizione">
<a href="?periodo=<?= $days ?>"<?= !$facebookAds ? ' aria-current="page"' : '' ?>>Tutti i canali</a>
 · <a href="?canale=facebook-ads&amp;periodo=<?= $days ?>"<?= $facebookAds ? ' aria-current="page"' : '' ?>>Facebook Ads</a>
</nav>

<form method="get" class="workspace-filters">
<?php if ($facebookAds): ?><input type="hidden" name="canale" value="facebook-ads"><?php endif; ?>
<label>Periodo
<select name="periodo">
<?php foreach ([7, 30, 90] as $choice): ?><option value="<?= $choice ?>"<?= $days === $choice ? ' selected' : '' ?>>Ultimi <?= $choice ?> giorni</option><?php endforeach; ?>
</select></label><button>Mostra risultati</button>
</form>

<section aria-labelledby="smm-kpi-heading">
<h2 id="smm-kpi-heading">Andamento campagne e lead</h2>
<?php if ($metaSync === null): ?>
<p>Collegamento Meta non ancora attivo: spesa e metriche appariranno dopo la prima
sincronizzazione dell’account pubblicitario. I lead qui sotto sono quelli già nel CRM.</p>
<?php elseif (($metaSync['status'] ?? '') === 'error'): ?>
<p role="alert">Ultima sincronizzazione Meta non riuscita<?= $syncAt ? ' (ultimo successo ' . e($syncAt) . ')' : '' ?>.
I dati mostrati possono non essere aggiornati.</p>
<?php elseif ($syncAt): ?>
<p>Dati Meta aggiornati al <?= e($syncAt) ?>.</p>
<?php endif; ?>
<div class="metrics">
<section class="panel metric"><h3>Spesa Meta</h3><strong><?= e($money($spend, $metaTotals['currency'])) ?></strong>
<p><?= $number($metaTotals['impressions']) ?> impression · <?= $number($metaTotals['clicks']) ?> clic</p></section>
<section class="panel metric"><h3>Lead nel CRM</h3><strong><?= $number($total) ?></strong>
<p><?= $number($metaTotals['meta_leads']) ?> dichiarati da Meta nel periodo</p></section>
<section class="panel metric"><h3>Lead qualificati</h3><strong><?= $number($qualified) ?></strong>
<p><?= $number($appointments) ?> con appuntamento</p></section>
<section class="panel metric"><h3>Costo per lead</h3>
<strong><?= $costPer($total) === null ? '—' : e($money((int) round($costPer($total) * 100), $metaTotals['currency'])) ?></strong>
<p>Qualificato: <?= $costPer($qualified) === null ? '—' : e($money((int) round($costPer($qualified) * 100), $metaTotals['currency'])) ?>
· Appuntamento: <?= $costPer($appointments) === null ? '—' : e($money((int) round($costPer($appointments) * 100), $metaTotals['currency'])) ?></p></section>
</div>
<p>CTR <?= $ratio($metaTotals['impressions'] > 0 ? $metaTotals['clicks'] / $metaTotals['impressions'] * 100 : null) ?>%
· CPC <?= $metaTotals['clicks'] > 0 && $spend > 0 ? e($money((int) round($spend / $metaTotals['clicks']), $metaTotals['currency'])) : '—' ?>
· Copertura <?= $number($metaTotals['reach']) ?></p>
</section>

<section aria-labelledby="smm-meta-heading">
<h2 id="smm-meta-heading">Campagne Meta</h2>
<?php if ($metaCampaigns === []): ?>
<p>Nessuna campagna Meta sincronizzata. Le promozioni si attivano in Meta Business;
qui compaiono andamento, spesa e lead appena la sincronizzazione è configurata.</p>
<?php else: ?>
<div class="audit-scroll"><table>
<caption>Campagne Meta negli ultimi <?= $days ?> giorni</caption>
<thead><tr><th scope="col">Campagna</th><th scope="col">Stato</th><th scope="col">Budget/giorno</th>
<th scope="col">Spesa</th><th scope="col">Impression</th><th scope="col">Clic</th>
<th scope="col">Lead Meta</th><th scope="col">Costo/lead</th><th scope="col">Codice sito</th></tr></thead>
<tbody>
<?php foreach ($metaCampaigns as $campaign): ?>
<tr><th scope="row"><?= e((string) $campaign['name']) ?></th>
<td><?= e($statusLabels[$campaign['effective_status']] ?? (string) $campaign['effective_status']) ?></td>
<td><?= $campaign['daily_budget_cents'] === null ? '—' : e($money((int) $campaign['daily_budget_cents'], (string) $campaign['currency'])) ?></td>
<td><?= e($money((int) $campaign['spend_cents'], (string) $campaign['currency'])) ?></td>
<td><?= $number((int) $campaign['impressions']) ?></td>
<td><?= $number((int) $campaign['clicks']) ?></td>
<td><?= $number((int) $campaign['meta_leads']) ?></td>
<td><?= (int) $campaign['meta_leads'] > 0 && (int) $campaign['spend_cents'] > 0
    ? e($money((int) round($campaign['spend_cents'] / $campaign['meta_leads']), (string) $campaign['currency'])) : '—' ?></td>
<td><?= e((string) ($campaign['site_code'] ?? 'da collegare')) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<p><a href="https://adsmanager.facebook.com/">Apri Gestione inserzioni Meta</a> ·
<a href="/richiedi-consulenza/?campagna=fb-autoconsumo-ads">Form con attribuzione Facebook Ads</a></p>
</section>

<section aria-labelledby="smm-leads-heading">
<h2 id="smm-leads-heading">Lead acquisiti e trasferimento al CRM</h2>
<p>Lead dei moduli Meta trasferiti automaticamente al CRM: <strong><?= $number($metaLeadStates['imported']) ?></strong>
<?php if ($metaLeadStates['rejected'] > 0): ?>
· <strong><?= $number($metaLeadStates['rejected']) ?></strong> da verificare (dati incompleti nel modulo Meta)
<?php endif; ?>
· Nel periodo: <?= $number($crmStates['synced']) ?> sincronizzati con il CRM esterno,
<?= $number($crmStates['pending']) ?> in coda, <?= $number($crmStates['failed']) ?> con errore.
Tutti i lead accettati sono comunque già nella coda di <a href="/tcrm/">Trasys CRM</a>.</p>
<?php if ($rows === []): ?>
<p>Nessuna richiesta nel periodo.</p>
<?php else: ?>
<div class="audit-scroll"><table>
<caption>Richieste per campagna negli ultimi <?= $days ?> giorni</caption>
<thead><tr><th scope="col">Campagna</th><th scope="col">Lead</th><th scope="col">Form del sito</th>
<th scope="col">Modulo Meta</th><th scope="col">Manuale</th><th scope="col">Qualificati</th>
<th scope="col">Con appuntamento</th></tr></thead>
<tbody>
<?php foreach ($rows as $campaign => $metrics): ?>
<tr><th scope="row"><?= e((string) $campaign) ?></th><td><?= $metrics['leads'] ?></td>
<td><?= $metrics['leads'] - $metrics['native'] - $metrics['manual'] ?></td>
<td><?= $metrics['native'] ?></td><td><?= $metrics['manual'] ?></td>
<td><?= $metrics['qualified'] ?></td><td><?= $metrics['appointments'] ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</section>
