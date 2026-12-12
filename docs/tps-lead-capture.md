# TPS Lead Capture 1.0.0

Il form pubblico è in `/richiedi-consulenza/`. Il modulo usa il database TPS di produzione, la chiave di istanza, l’SMTP esistente e la configurazione Turnstile del servizio SMTP. I recapiti sono cifrati nella tabella `fvp_leads`. Identificativo, data, provenienza e stati tecnici/commerciali consentono il recupero operativo. Il sistema antispam applica anche un limite temporaneo, un campo esca, un token vincolato al browser e la deduplicazione.

## Notifiche in Trasys CRM

In /tcrm/ l’Amministratore Operativo può cambiare l’indirizzo in **Opzioni · Notifiche lead** e inviare una prova al destinatario salvato. Il valore iniziale è crm@fotovoltaicopro.it. Gli avvisi puntano al CRM e non includono i recapiti del referente. Le notifiche di nuovi inserimenti da sito, import campagne e registrazione manuale usano la stessa coda. La schermata mostra gli avvisi in attesa, non riusciti e accettati dal server SMTP. L’accettazione SMTP va distinta dalla ricezione nella casella.

## Operazioni su hosting

Eseguire con il PHP CLI corrispondente al sito e sotto il medesimo account cPanel. Configurare il comando `php /percorso-webroot/backend/lead-capture/worker.php run` ogni 5 minuti. Il worker usa un blocco per lead e canale, con un massimo di cinque tentativi e attese crescenti. Usare `status` per contare i lead per stato senza stampare recapiti, e `retry smtp <uuid>` o `retry crm <uuid>` per rimettere in coda gli errori definitivi dopo averne corretto la causa. Prima di ritentare SMTP dopo una risposta incerta, verificare la casella destinataria per evitare doppioni.

Il flusso di collaudo usa ragione sociale `TEST Fotovoltaico Pro` ed email `test@example.invalid`. Il record resta marcato come test, è escluso da CRM ed eventi di conversione, e la notifica è marcata `[TEST]`. Confermare la ricezione nella casella CRM separatamente dallo stato SMTP `sent`.

## Trasys CRM

Il connettore si attiva quando il worker trova `lead-crm.json` nella directory privata TPS di produzione con permessi `0600`. La configurazione contiene i campi `url` (destinazione HTTPS pubblica terminante in `/api/v1/leads`) e `token` (segreto Bearer). Ratificare il contratto con il team CRM prima di configurare l’endpoint. Archiviare il file solo sul server, fuori dalla document root.

Il worker invia il JSON schema 1.0 del lead e usa `external_id` come header `Idempotency-Key`. Risposte 2xx confermano la sincronizzazione, 429/5xx e timeout vengono ritentati, gli altri codici richiedono correzione e replay autorizzato. La coda conserva le richieste anche quando il CRM è disattivato. Rimuovere il file privato di configurazione sospende gli invii.

Il form emette eventi DOM con la sola origine ammessa. Il sito pubblico usa un avviso per strumenti tecnici. Collegare un servizio Analytics solo tramite il consenso vigente, conservando l’evento di conversione legato al primo salvataggio.

## Rilascio e ripristino

Il workflow di produzione assembla il pacchetto già usato per il sito e pubblica il solo overlay Lead Capture dopo i test. L’overlay verifica via FTPS e HTTPS. In caso di errore ripristina i file precedenti. Per un rollback successivo, ripristinare il pacchetto pubblico precedente per le stesse pagine e rimuovere i collegamenti al form prima di disattivare l’endpoint. Conservare la tabella e la coda per gestire le richieste già ricevute.
