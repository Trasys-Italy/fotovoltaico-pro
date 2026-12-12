<?php if (!defined('FVP_WORKSPACE') || !isset($rows, $account)) { http_response_code(404); exit; } ?>
<p>Richieste aziendali</p>
<?php if ($canManageNotifications): ?>
<details>
<summary>Opzioni · Notifiche lead</summary>
<form method="post" action="<?= e($pageUrl($page)) ?>" class="workspace-filters">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
<label>Email per le notifiche dei lead
<input type="email" name="notification_email" value="<?= e($notificationEmail) ?>" required maxlength="254">
</label>
<button name="action" value="save_notifications">Salva destinatario</button>
<button name="action" value="test_notification" formnovalidate>Prova sul destinatario salvato</button>
</form>
<p>Avvisi accettati dal server email: <?= (int) ($notificationStates['sent'] ?? 0) ?>.
In attesa: <?= (int) ($notificationStates['pending'] ?? 0) ?>.
Non riusciti: <?= (int) ($notificationStates['failed'] ?? 0) ?>.</p>
</details>
<?php endif; ?>
<?php if ($canAssign): ?>
<details>
<summary>Nuovo lead aziendale</summary>
<form method="post" action="<?= e($pageUrl($page)) ?>" class="workspace-filters">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
<input type="hidden" name="request_id" value="<?= bin2hex(random_bytes(16)) ?>">
<fieldset><legend>Azienda</legend>
<label>Ragione sociale <input name="company" required maxlength="140"></label>
<label>Partita IVA <input name="vat_number" maxlength="24"></label>
<label>Comune <input name="municipality" required maxlength="100"></label>
<label>Provincia <input name="province" required minlength="2" maxlength="2"></label>
</fieldset>
<fieldset><legend>Referente principale</legend>
<label>Nome e cognome <input name="full_name" required maxlength="120"></label>
<label>Ruolo <input name="role" maxlength="100"></label>
<label>Email <input type="email" name="email" required maxlength="254"></label>
<label>Telefono <input type="tel" name="phone" required maxlength="40"></label>
</fieldset>
<fieldset><legend>Origine della richiesta</legend>
<label>Fonte <select name="origin" required><option value="">Seleziona</option>
<?php foreach (FVP_LEAD_ORIGINS as $id=>$label): ?><option value="<?= e($id) ?>"><?= e($label) ?></option><?php endforeach; ?>
</select></label>
<label>Agente Core, se fonte Agente <select name="agent"><option value="">Seleziona</option>
<?php foreach ($agents as $id=>$name): ?><option value="<?= $id ?>"><?= e($name) ?></option><?php endforeach; ?>
</select></label>
<label>Riferimento all’informativa <input name="privacy_notice" required maxlength="64" pattern="[A-Za-z0-9._:\-]+"></label>
<label><span><input type="checkbox" name="privacy" value="yes" required> Confermo che informativa e origine della richiesta sono documentate</span></label>
</fieldset>
<?php for ($ref = 0; $ref < 3; ++$ref): ?>
<details><summary>Referente aggiuntivo <?= $ref + 1 ?></summary>
<label>Nome e cognome <input name="referents[<?= $ref ?>][full_name]" maxlength="120"></label>
<label>Ruolo <input name="referents[<?= $ref ?>][role]" maxlength="100"></label>
<label>Email <input type="email" name="referents[<?= $ref ?>][email]" maxlength="254"></label>
<label>Telefono <input type="tel" name="referents[<?= $ref ?>][phone]" maxlength="40"></label>
</details>
<?php endfor; ?>
<label>Note <textarea name="notes" maxlength="1000"></textarea></label>
<button name="action" value="create_manual">Salva lead</button>
</form>
</details>
<details>
<summary>Importa richieste da una campagna</summary>
<form method="post" enctype="multipart/form-data" action="<?= e($pageUrl($page)) ?>" class="workspace-filters">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
<label>File CSV delle richieste <input type="file" name="leads" accept=".csv,text/csv" required></label>
<button name="action" value="import_native">Importa</button>
</form>
<p>Intestazione: <code>campaign,provider_lead_id,submitted_at,privacy_notice,privacy,company,municipality,province,full_name,email,phone</code>.</p>
<p>Usa il codice campagna già censito, la data originale in formato ISO 8601 con fuso orario e il riferimento all’informativa mostrata. La colonna privacy vale yes solo per le richieste di ricontatto documentate.</p>
</details>
<?php endif; ?>
<form method="get" class="workspace-filters">
<label>Stato
<select name="stato">
<option value="">Tutti gli stati</option>
<?php foreach (TPS_TCRM_STATES as $status => $label): ?>
<option value="<?= e($status) ?>"<?= $status === $filters['stato'] ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
</select></label>
<?php if ($canAssign): ?>
<label>Assegnazione
<select name="assegnazione">
<option value="">Tutte le richieste</option>
<option value="libero"<?= $filters['assegnazione'] === 'libero' ? ' selected' : '' ?>>Da assegnare</option>
<option value="assegnato"<?= $filters['assegnazione'] === 'assegnato' ? ' selected' : '' ?>>Assegnate</option>
</select></label>
<?php endif; ?>
<label>Ingresso
<select name="ingresso">
<option value="">Tutti gli ingressi</option>
<option value="manuale"<?= $filters['ingresso'] === 'manuale' ? ' selected' : '' ?>>Inserimento manuale</option>
<option value="sito"<?= $filters['ingresso'] === 'sito' ? ' selected' : '' ?>>Form del sito</option>
<option value="campagna"<?= $filters['ingresso'] === 'campagna' ? ' selected' : '' ?>>Modulo della campagna</option>
</select></label>
<button>Applica filtri</button><a href="/tcrm/">Azzera filtri</a>
</form>
<?php if (is_string($notice)): ?><p role="status"><?= e($notice) ?></p><?php endif; ?>
<?php if ($rows === []): ?>
<p>Nessuna richiesta in questa pagina.</p>
<?php else: ?>
<?php foreach ($rows as [$lead, $record, $events]): ?>
<article>
<h2><?= e($lead['company']['name']) ?></h2>
<p><?= e($lead['company']['municipality']) ?> (<?= e($lead['company']['province']) ?>) · <?= e(TPS_TCRM_STATES[$record['commercial_state']] ?? $record['commercial_state']) ?></p>
<dl>
<dt>Referente</dt><dd><?= e($lead['contact']['full_name']) ?></dd>
<dt>Email</dt><dd><?= e($lead['contact']['email']) ?></dd>
<dt>Telefono</dt><dd><?= e($lead['contact']['phone']) ?></dd>
<dt>Fonte</dt><dd><?= e(tpsTcrmLeadOrigin($lead)) ?></dd>
<?php if (!empty($lead['acquisition']['agent_id'])):
$agent = operationalFind($pdo, (int) $lead['acquisition']['agent_id']); ?>
<dt>Agente</dt><dd><?= e($agent['username'] ?? 'Agente Core #' . (int) $lead['acquisition']['agent_id']) ?></dd>
<?php endif; ?>
<?php if (!empty($lead['acquisition']['operator_id'])):
$operator = operationalFind($pdo, (int) $lead['acquisition']['operator_id']); ?>
<dt>Inserito da</dt><dd><?= e($operator['username'] ?? 'Operatore Core #' . (int) $lead['acquisition']['operator_id']) ?></dd>
<?php endif; ?>
<?php foreach ($lead['referents'] ?? [] as $referent): ?>
<dt>Altro referente</dt><dd><?= e($referent['full_name']) ?> · <?= e($referent['email']) ?> · <?= e($referent['phone']) ?></dd>
<?php endforeach; ?>
<dt>Campagna</dt><dd><?= e($lead['campaign']['code'] ?? 'Senza campagna') ?></dd>
<dt>Richiesta ricevuta</dt><dd><?= e($lead['created_at']) ?></dd>
<?php if (!empty($lead['notes'])): ?><dt>Note</dt><dd><?= e($lead['notes']) ?></dd><?php endif; ?>
</dl>
<form method="post" action="<?= e($pageUrl($page)) ?>">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
<input type="hidden" name="lead" value="<?= e($record['id']) ?>">
<label>Stato
<select name="state">
<?php foreach (TPS_TCRM_STATES as $status => $label): ?>
<option value="<?= e($status) ?>"<?= $status === $record['commercial_state'] ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
</select></label>
<?php if ($canAssign): ?>
<label>Commerciale
<select name="assigned">
<option value="0">Da assegnare</option>
<?php foreach ($staff as $id => $name): ?>
<option value="<?= $id ?>"<?= $id === (int) $record['account_id'] ? ' selected' : '' ?>><?= e($name) ?></option>
<?php endforeach; ?>
</select></label>
<?php endif; ?>
<label>Appuntamento in sede (ora italiana)
<input type="datetime-local" name="appointment" value="<?= e(!empty($events[0]['appointment_at']) ? (new DateTimeImmutable($events[0]['appointment_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Rome'))->format('Y-m-d\TH:i') : '') ?>"></label>
<button>Salva aggiornamento</button>
</form>
<?php if ($events !== []): ?>
<details>
<summary>Ultimi aggiornamenti</summary>
<ul>
<?php foreach ($events as $event): ?>
<li><?= e($event['created_at']) ?> UTC · <?= e(TPS_TCRM_STATES[$event['state']] ?? $event['state']) ?>
<?php if ($event['assigned_account'] !== null): ?> · Assegnato al commerciale #<?= (int) $event['assigned_account'] ?><?php endif; ?>
<?php if ($event['appointment_at'] !== null): ?> · Visita <?= e((new DateTimeImmutable($event['appointment_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Rome'))->format('d/m/Y H:i')) ?><?php endif; ?></li>
<?php endforeach; ?>
</ul>
</details>
<?php endif; ?>
</article>
<?php endforeach; ?>
<?php endif; ?>
<nav aria-label="Pagine delle richieste">
<?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>">Pagina precedente</a><?php endif; ?>
<?php if ($more): ?><a href="<?= e($pageUrl($page + 1)) ?>">Pagina successiva</a><?php endif; ?>
</nav>
