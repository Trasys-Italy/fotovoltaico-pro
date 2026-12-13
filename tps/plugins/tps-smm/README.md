# TPS Social Media Management

Plugin TPS Runtime API 1. Registra il servizio `tps-smm.workspace`, utilizzato dal gateway protetto TPS. La dashboard `/smm/` mostra a colpo d'occhio andamento delle campagne Meta, spesa, lead acquisiti, lead qualificati, appuntamenti e costi per lead/qualificato/appuntamento, aggregando lead del sito, moduli nativi Meta e inserimento manuale. Gli appuntamenti derivano dallo storico CRM e sono contati al massimo una volta per lead. L'interfaccia espone solo aggregati, mai recapiti.

La sincronizzazione con Meta Business è in sola lettura e avviene fuori dalla pagina, con il worker CLI `backend/tools/smm-meta-sync.php`: campagne e metriche giornaliere finiscono nelle tabelle `twc_p_tps_smm_meta_*`, i lead dei moduli nativi vengono trasferiti automaticamente nella coda CRM (`fvp_leads`, area `/tcrm/`) in modo idempotente. La dashboard non crea campagne e non può spendere budget: contenuti e promozioni si preparano e si attivano fuori dalla dashboard.

Richiede un host con autenticazione TPS, accesso al database Lead Capture e contratto di lettura cifrata equivalente a Fotovoltaico Pro. L'aggancio alla pagina e i permessi risiedono nell'adattatore del progetto. Configurazione Meta, permessi, cron e collaudo: `docs/smm-meta-dashboard.md`.
