# TPS Trasys CRM

Plugin TPS Runtime API 1. Gestisce richieste, acquisizione manuale, import campagne, assegnazioni e storico. Le fonti supportate per i lead manuali sono Web, Facebook, Instagram, Cold Call e Agente. Operatore e agente sono identificati da ID Core. I referenti aziendali sono dati del lead, cifrati con la chiave del modulo Lead Capture.

Il plugin usa il servizio `tps-tcrm.workspace` dal gateway protetto TPS. Richiede il gateway Fotovoltaico Pro e il contratto Lead Capture `leadAccept/leadDecode` per l'archivio condiviso. Un progetto destinatario deve fornire un adattatore equivalente e i permessi CRM; il pacchetto da solo non registra URL pubblici. I ruoli sono nel Core host. Migrazione 1 crea le tabelle `twc_p_tps_tcrm_assignment` e `twc_p_tps_tcrm_history` e copia i dati dalle tabelle precedenti, se presenti.

Per la transizione LIVE, installare i manifest e il gateway verificati e attivare i plugin dalla Dashboard Tecnica con il flusso TPS. Fermare le scritture sul vecchio gateway prima di migrare, per evitare aggiornamenti divergenti. Verificare conteggi e apertura di un lead storico prima di riaprire l'operatività. Conservare le tabelle sorgenti per il recupero. Non ripristinare il vecchio gateway dopo nuove scritture senza riconciliare assegnazioni e storico.
