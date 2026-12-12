# Ingresso Fotovoltaico Pro per Trasys CRM

Prototipo per una futura installazione Krayin dedicata. I file in questa directory restano fuori dalla document root di Fotovoltaico Pro.

- Copiare il controller in `app/Http/Controllers/`, il file di configurazione in `config/` e la migrazione in `database/migrations/`.
- Nel file `routes/api.php` dell'installazione Krayin, registrare `Route::post('/v1/leads', \\App\\Http\\Controllers\\LeadIntakeController::class)->middleware('throttle:60,1');`.
- Impostare nel secret store un token casuale dedicato e gli identificativi della pipeline, del primo stadio, del referente, del tipo e della fonte.
- Usare un database dedicato e la document root `public/` di Laravel. Configurare il backup del database e della chiave applicativa. Verificare che Krayin riconosca HTTPS anche dietro eventuale proxy.
- Prima della produzione collaudare un invio sintetico nuovo, il reinvio con lo stesso identificativo e un conflitto. Accertare che il lead sia visibile alla squadra commerciale e che eliminazione, retention e backup coprano anche l'archivio cifrato di acquisizione.
- Configurare l'adapter di Fotovoltaico Pro solo dopo la verifica. La coda contiene anche le richieste precedenti alla configurazione.

## Cruscotto

Copiare `FunnelDashboardController.php` in `app/Http/Controllers/`, `trasys-funnel.blade.php` in `resources/views/` e la seconda migrazione in `database/migrations/`. Registrare in `routes/web.php` la route `Route::get('/trasys/funnel', \\App\\Http\\Controllers\\FunnelDashboardController::class)->middleware('auth:user');`. Il controller limita la visualizzazione all’utente CRM configurato come titolare del funnel.

Il cruscotto aggrega i lead acquisiti dal sito negli ultimi 30 giorni. La tabella pubblicitaria attende l'import per giorno e codice campagna. I dati monetari sono in centesimi di EUR e devono essere già normalizzati. Il codice del sito identifica un solo insieme di metriche per giorno. Importare una fotografia giornaliera tramite upsert per evitare doppi conteggi. Le integrazioni automatiche Meta e LinkedIn vanno collaudate con gli account autorizzati.

Per il primo collaudo usare `php artisan trasys:funnel-import /percorso/privato/metriche.csv` dopo aver copiato il comando in `app/Console/Commands/`. L'intestazione è `campaign_code,day,impressions,clicks,spend_cents`. Usare un unico totale per giorno UTC e codice, con valuta EUR. Il comando valida tutto il file prima di aggiornare le righe e non modifica gli account pubblicitari.

## Lettura API in sola lettura

Copiare `SyncFunnelMetrics.php` in `app/Console/Commands/`. Configurare lato server versioni API abilitate, credenziali di sola lettura e identificativi campagna in `trasys-intake.php`. Per LinkedIn usare un account confermato in EUR. Per Meta collaudare un account in EUR con giorno di reporting UTC prima di confrontare i totali con i lead UTC. Eseguire `php artisan trasys:funnel-sync meta YYYY-MM-DD` o `php artisan trasys:funnel-sync linkedin YYYY-MM-DD` per un giorno concluso. Le sincronizzazioni scrivono soltanto nel database CRM. Un report assente lascia il dato indisponibile. Gli account reali richiedono un collaudo con i permessi e la versione effettivamente assegnati.

## Budget pianificato

Copiare `SetFunnelBudget.php` in `app/Console/Commands/` e anche la terza migrazione in `database/migrations/`. Impostare il budget di pianificazione con `php artisan trasys:funnel-budget codice YYYY-MM-DD YYYY-MM-DD centesimi`. Il cruscotto mostra il budget con le date che lo delimitano accanto alla spesa del periodo del report. Non attiva campagne e non modifica il budget negli account Meta o LinkedIn.

Il costo per appuntamento usa come denominatore i lead della coorte con almeno un'attività Krayin `meeting` pianificata. Più incontri sullo stesso lead valgono una conversione. Le richieste importate in ritardo restano nella coorte del giorno di compilazione.
