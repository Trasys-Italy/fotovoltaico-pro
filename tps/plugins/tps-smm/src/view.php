<?php if (!defined('FVP_WORKSPACE') || !isset($rows, $account)) { http_response_code(404); exit; } ?>
<nav aria-label="Canali di acquisizione">
<a href="?periodo=<?= $days ?>"<?= !$facebookAds ? ' aria-current="page"' : '' ?>>Tutti i canali</a>
 · <a href="?canale=facebook-ads&amp;periodo=<?= $days ?>"<?= $facebookAds ? ' aria-current="page"' : '' ?>>Facebook Ads</a>
</nav>
<?php if ($facebookAds): ?>
<section aria-labelledby="facebook-ads-heading">
<h2 id="facebook-ads-heading">Facebook Ads</h2>
<p>Campagna test per richieste di consulenza da aziende della provincia di Bergamo.</p>
<p>Budget totale pianificato <strong>5,00 €</strong>. Obiettivo della campagna <strong>contatti</strong>.</p>
<p><a href="https://adsmanager.facebook.com/">Apri Gestione inserzioni Meta</a> ·
<a href="/richiedi-consulenza/?campagna=fb-autoconsumo-ads">Apri il form con attribuzione Facebook Ads</a></p>
<p>L’importo speso, il costo per contatto e la stima Meta sono disponibili dopo il collegamento dell’account pubblicitario.</p>
</section>
<?php endif; ?>
<form method="get" class="workspace-filters">
<?php if ($facebookAds): ?><input type="hidden" name="canale" value="facebook-ads"><?php endif; ?>
<label>Periodo
<select name="periodo">
<?php foreach ([7, 30, 90] as $choice): ?><option value="<?= $choice ?>"<?= $days === $choice ? ' selected' : '' ?>>Ultimi <?= $choice ?> giorni</option><?php endforeach; ?>
</select></label><button>Mostra risultati</button>
</form>
<p>Richieste acquisite negli ultimi <?= $days ?> giorni: <strong><?= $total ?></strong></p>
<?php if (!$facebookAds): ?>
<p>Budget complessivo pianificato per il test: <strong>5,00 €</strong></p>
<p>I dati di spesa degli account social sono in attesa di collegamento.</p>
<?php endif; ?>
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
