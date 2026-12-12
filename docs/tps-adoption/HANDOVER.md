# Adozione TPS Core in Fotovoltaico Pro

- Master verificato: `edomea/upakk@f4fcbd4c335b92e7afe107160de6b4440d3aa924`.
- Branch di lavoro: `feature/fvp-tps-core-adoption`, base `7f45c0f38a2442a560f28fcdc443e487279c1871`.
- Baseline staging: `ab09070fb2b0a1695825cb9d9eb01173fb019a82`.

## Componenti adottati

L'Editor e l'archivio contenuti usano i sorgenti ufficiali con il contratto delle varianti immagini. Runtime, Plugin Manager, sessioni plugin, TPS Release, strumenti di cron, contenuti e copia delle identità sono allineati byte per byte ai gruppi dichiarati in `core-inventory.json`. La CI controlla gli hash rispetto al commit Master fissato.

Newsletter e Social 0.2.0, SEO Manager 0.5.3 e Image Optimizer 0.1.0 sono in `tps/plugins/`. L'overlay FTPS include questi tre plugin in `backend/plugins/` con protezione Apache e manifest generati dallo script ufficiale. Il pacchetto contiene sorgenti, asset e manifest di runtime. TPS Security 1.0.1 è già identico al Master nella cartella usata dall'adattatore Fotovoltaico Pro. L'assemblaggio non scrive stati di attivazione, configurazioni o pianificazioni.

L'inventario complessivo rileva 96 file identici, 23 differenti e 37 mancanti. Il perimetro di 156 file include moduli opzionali del Master e componenti aggiunti da questo passaggio. I file differenti o mancanti non fanno parte dei gruppi dichiarati identici.

## Verifiche e ripresa

- In locale sono passati il confronto con gli hash Master, i 96 scenari commerciali FCC, i profili weekend, i casi prudenziali e i controlli geometrici.
- La CI del branch esegue lint PHP e test dei plugin, di RBAC, dell'accesso FCC e dell'isolamento degli ambienti. La configurazione adottata non contiene job di deploy.
- La migrazione di utenti, sessioni, chiavi MFA e tabelle `fvp_` richiede un backup persistente, un ripristino di prova e verifica dello strumento identità su un ambiente isolato. L'ingresso legacy continua a gestire l'accesso FCC.
- Prima della pubblicazione occorre collegare l'intero pannello al runtime ufficiale, preservando ruoli e permessi, integrare impostazioni Newsletter, SEO e modelli Photo locali, verificare import e pubblicazione Editor e collaudare TPS Release con FTPS. Nessun cron, invio, indicizzazione, migrazione o deploy è stato avviato.
- Riferimenti storici: [checkpoint precedente](../HANDOVER-FVP-WOW-K-2026-12-06.md) e [registro di adozione](DEVELOPMENT-LOG.md).

## Candidato FTPS per il collaudo

La pipeline `tps-editor-check.yml` assembla anche il branch di adozione, verifica manifest, commit, file protetti e impronte interne dei tre plugin, poi esegue il preflight FTPS dello staging in sola lettura. Il pacchetto è un overlay per collaudo. Il rilascio del backend in produzione richiede un pacchetto compatibile con le identità e le configurazioni di produzione, oltre alla prova documentata di backup e ripristino.

## Collegamento Google Drive dal pannello Backup

Il branch espone la configurazione OAuth del Core attraverso il pannello tecnico Fotovoltaico Pro. L'adattatore usa le impostazioni cifrate esistenti, verifica permessi, CSRF, password e Authenticator e riutilizza il callback ufficiale. Il comando di backup resta da integrare dopo aver verificato la copertura delle tabelle legacy `fvp_` e del relativo ripristino. Il rilascio del pannello su staging va effettuato con i file del ramo di adozione.
