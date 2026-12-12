# Funnel social B2B di Fotovoltaico Pro

Il percorso è comune al sito e a tutti i canali social.

1. Acquisizione. Ragione sociale, nome del referente, telefono, email aziendale, comune e provincia della sede operativa, con presa visione dell’informativa e richiesta di ricontatto. Anche gli eventuali moduli nativi delle campagne usano questi stessi dati.
2. Ricontatto. Dal CRM il commerciale chiama il referente, verifica l’interesse e, se opportuno, fissa un appuntamento in sede.
3. Visita. Si verificano bolletta, consumi annui, potenza del contatore e superficie utile della copertura per valutare la fattibilità e il potenziale risparmio.

La notifica via email affianca la coda CRM.

## Bozze dei post

### LinkedIn · Partire dalla bolletta

Quanta energia consuma la tua azienda nelle ore in cui un impianto fotovoltaico può produrre? È da questa domanda che parte una valutazione utile. Analizziamo i consumi e gli spazi disponibili per stimare quanta elettricità solare potresti usare direttamente e come potrebbe cambiare la bolletta. Richiedi un primo contatto. Se ci sono i presupposti, organizziamo un appuntamento presso la tua sede.

https://fotovoltaicopro.it/richiedi-consulenza/?campagna=li-bolletta

### Facebook · Usare l’energia dove serve

Macchinari, illuminazione e climatizzazione possono consumare energia proprio nelle ore in cui splende il sole. Produrre elettricità da fonte rinnovabile e usarla in azienda può ridurre gli acquisti dalla rete. Il risultato dipende da come e quando consumi. Lasciaci i recapiti aziendali per una prima valutazione.

https://fotovoltaicopro.it/richiedi-consulenza/?campagna=fb-autoconsumo

### Instagram · Un tetto da valutare

Dal tetto alla tua attività. Un impianto fotovoltaico può produrre energia rinnovabile per gli usi della tua impresa. Quanto puoi risparmiare dipende dai consumi, dagli orari e dalle caratteristiche della copertura. Hai una sede aziendale da valutare? Apri il link e chiedi di essere ricontattato.

https://fotovoltaicopro.it/richiedi-consulenza/?campagna=ig-tetto

Per Instagram usare il collegamento in bio o il link della storia. Per l’eventuale pubblicità aggiungere il suffisso `-ads` al codice della campagna e usare il relativo link nell’annuncio.

## Misurazione

LinkedIn parte come ipotesi per raggiungere ruoli decisionali. Facebook e Instagram sono il confronto. Pilot indicativo di 30 giorni, 600 € complessivi da approvare, con 300 € per LinkedIn e 300 € complessivi per Meta. Valutare lead qualificati e appuntamenti, insieme a spesa e clic. Le piattaforme determinano impostazioni, minimi e addebiti effettivi nei rispettivi account. Il piano non autorizza spesa.

Il sito registra il codice della campagna nel lead salvato e lo include nel payload di Trasys CRM. I link usano esclusivamente codici censiti. I lead già raccolti o senza codice restano acquisibili. Il codice rappresenta il link di ingresso, non una conferma di attribuzione del social.

Nel CRM usare l'identificativo stabile del lead per importare anche l'arretrato evitando doppioni. Tenere le metriche pubblicitarie in una tabella separata per piattaforma, account, campagna e giorno, con valuta e timestamp di aggiornamento. Collegare ogni codice del sito alla campagna corrispondente. Misurare costo per lead qualificato e per appuntamento fissato sui lead acquisiti nel periodo, distinguendo dati mancanti, assenza di spesa e zero conversioni.

## Fonti tecniche

- [Krayin](https://github.com/krayin/laravel-crm) e [API](https://github.com/krayin/rest-api)
- [EspoCRM API](https://docs.espocrm.com/development/api/) e [Twenty](https://github.com/twentyhq/twenty)
- [Meta Insights API](https://developers.facebook.com/docs/marketing-api/insights/) e [LinkedIn Marketing API](https://learn.microsoft.com/en-us/linkedin/marketing/)
- [Airbyte Facebook Marketing](https://github.com/airbytehq/airbyte/blob/master/docs/integrations/sources/facebook-marketing.md) come riferimento per importazioni incrementali.
