# Dashboard SMM: campagne Meta, lead e trasferimento al CRM

La dashboard `/smm/` è il centro di controllo delle attività pubblicitarie social di Fotovoltaico Pro. Non sostituisce Meta Business e non crea campagne: i contenuti si sviluppano e si pubblicano su Instagram e Facebook, le promozioni si attivano in Meta, la dashboard raccoglie andamento e lead e li trasferisce al CRM.

## Cosa mostra

Per periodo 7/30/90 giorni: spesa Meta, impression, copertura, clic, CTR, CPC, lead dichiarati da Meta, lead nel CRM, lead qualificati, lead con appuntamento, costo per lead, per lead qualificato e per appuntamento. Sotto: tabella campagne Meta (stato, budget giornaliero, spesa, metriche, codice campagna del sito) e tabella richieste per codice campagna con origine (form sito, modulo Meta, manuale), qualificati e appuntamenti. In testa lo stato dell'ultima sincronizzazione e gli eventuali lead Meta da verificare.

## Come arrivano i dati

`backend/tools/smm-meta-sync.php` (CLI, consigliato ogni ora in cron) legge da Meta, in sola lettura:

1. campagne dell'account pubblicitario e loro stato/budget;
2. metriche giornaliere per inserzione (ultimi `sync_days` giorni, predefinito 90), salvate in modo idempotente per giorno/campagna/gruppo/inserzione;
3. lead dei moduli nativi della Pagina, trasferiti nella coda CRM `fvp_leads` (visibili in `/tcrm/`) con attribuzione campagna e riferimento all'informativa. La deduplicazione usa l'identificativo Meta del lead: rieseguire la sincronizzazione non crea doppioni. Se il CRM esterno è configurato (`lead-crm.json`), i nuovi lead entrano anche nella sua coda di invio.

Nelle tabelle SMM restano solo metriche e identificativi tecnici: i dati personali stanno unicamente nel payload cifrato del lead. Un lead Meta con dati incompleti (campi obbligatori mancanti) non entra nel CRM e viene conteggiato come "da verificare" in dashboard; correggendo il modulo, la sincronizzazione successiva lo riprova.

## Attribuzione campagna

Ogni campagna Meta va collegata a un codice censito del sito (`fb-autoconsumo-ads`, `ig-tetto-ads`, ...), in due modi: includendo il codice nel nome della campagna Meta, es. `Bergamo-Brescia energivore [fb-autoconsumo-ads]`, oppure con `campaign_map` nella configurazione privata. Senza collegamento il lead entra comunque nel CRM, ma senza attribuzione.

## Configurazione Meta (una tantum, titolare)

1. App Meta di tipo Business collegata al portfolio Trasys srl, con prodotto Marketing API.
2. Utente di sistema nel portfolio, con assegnati: account pubblicitario (lettura), Pagina Facebook Fotovoltaico Pro e profilo Instagram.
3. Token dell'utente di sistema con permessi `ads_read`, `leads_retrieval`, `pages_read_engagement` e `business_management`. Per gli account propri basta lo Standard Access; l'Advanced Access con verifica aziendale serve solo per account di terzi.
4. File privato `meta-smm.json` (permessi 0600) nella cartella privata dell'ambiente, mai nel repository e mai in chat:

```json
{
  "access_token": "TOKEN_UTENTE_DI_SISTEMA",
  "ad_account_id": "ID_ACCOUNT_PUBBLICITARIO",
  "page_id": "ID_PAGINA_FACEBOOK",
  "privacy_notice": "meta-informativa-1",
  "graph_version": "v25.0",
  "sync_days": 90,
  "campaign_map": {}
}
```

Campi opzionali: `app_secret` (abilita `appsecret_proof`), `form_ids` (limita i moduli lead da leggere; senza, vengono letti tutti i moduli della Pagina).

5. Cron orario sullo stesso account cPanel del sito:

```text
php /percorso-webroot/backend/tools/smm-meta-sync.php
```

Verifica senza sincronizzare: `php backend/tools/smm-meta-sync.php --status`. Senza file di configurazione il worker esce con codice 3 e non tocca il database.

## Modulo lead Meta

Il modulo raccoglie solo l'essenziale per il ricontatto: ragione sociale,
nome del referente, telefono, con informativa e richiesta di ricontatto.
Niente domande di qualificazione nel modulo: spesa elettrica, tetto e
proprietà dell'immobile si chiariscono alla chiamata, che è a caldo perché
il lead ha chiesto di essere ricontattato. Comune, provincia ed email sono
facoltativi per i lead del modulo nativo e vengono accettati se presenti.

## Collaudo prima della spesa

1. Sincronizzazione su staging o con campagna in pausa: confronto di spesa, impression, clic e lead con Gestione inserzioni per lo stesso periodo.
2. Lead di prova dal modulo Meta: deve comparire in `/tcrm/` una sola volta anche dopo due sincronizzazioni.
3. Controllo in dashboard di costi per lead e stato sincronizzazione; solo dopo si attiva il budget approvato.

## Deploy in produzione

Il deploy avviene da GitHub: la pubblicazione delle aree CRM/SMM
(`scripts/publish-lead-capture.py --workspaces`, innescata dal messaggio di
commit censito nel workflow `fvp-production-package`) installa via FTPS anche
il plugin `tps-smm` e il worker `backend/tools/smm-meta-sync.php`, con
readback e rollback. La configurazione privata `meta-smm.json` resta fuori
dal repository e dal webroot, nella cartella privata dell'ambiente.
