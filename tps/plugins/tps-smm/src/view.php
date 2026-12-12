<?php if (!defined('FVP_WORKSPACE') || !isset($rows, $account)) { http_response_code(404); exit; } ?>
<form method="get" class="workspace-filters">
<label>Periodo
<select name="periodo">
<?php foreach ([7, 30, 90] as $choice): ?><option value="<?= $choice ?>"<?= $days === $choice ? ' selected' : '' ?>>Ultimi <?= $choice ?> giorni</option><?php endforeach; ?>
</select></label><button>Mostra risultati</button>
</form>
<p>Richieste acquisite negli ultimi <?= $days ?> giorni: <strong><?= $total ?></strong></p>
<p>Budget complessivo pianificato per il test: <strong>5,00 €</strong></p>
<p>I dati di spesa degli account social sono in attesa di collegamento.</p>
<?php if ($rows === []): ?>
<p>Nessuna richiesta nel periodo.</p>
<?php else: ?>
<table>
<caption>Richieste per campagna</caption>
<thead><tr><th scope="col">Campagna</th><th scope="col">Form del sito</th><th scope="col">Modulo della campagna</th><th scope="col">Manuale</th><th scope="col">Lead con appuntamento</th></tr></thead>
<tbody>
<?php foreach ($rows as $campaign => $metrics): ?>
<tr><th scope="row"><?= e((string) $campaign) ?></th><td><?= $metrics['leads'] - $metrics['native'] - $metrics['manual'] ?></td><td><?= $metrics['native'] ?></td><td><?= $metrics['manual'] ?></td><td><?= $metrics['appointments'] ?></td></tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>
