# Progetto operativo Trasys CRM e Social Media Management

## Punto di partenza

La release 1cdb073 offre accesso TPS condiviso, consultazione di richieste acquisite, stati, assegnazioni, appuntamenti, storico essenziale e conteggi per campagna. Le aree sono `/tcrm/` e `/smm/`. Il prototipo Krayin della PR #66 ha dimostrato l'ingresso idempotente e le letture social con dati simulati. La release operativa usa il database nativo di Fotovoltaico Pro. Il progetto prosegue nello stesso stack con i lead già acquisiti come fonte primaria.

## Flusso commerciale in /tcrm/

1. Coda richieste con filtri per stato, assegnazione, periodo e campagna. Rendere distinguibili i lead nuovi, quelli da assegnare e i follow-up scaduti.
2. Scheda lead con riepilogo form, azienda e contatto, origine, stato, assegnatario e storico. La ricerca per azienda e referente deve rispettare il perimetro del ruolo e la cifratura del dato.
3. Gestione delle attività: telefonata, email, follow-up, appuntamento in sede ed esito. Mostrare prossima attività e autore della modifica. Estendere lo storico con note operative protette e mantenere i dati precedenti leggibili.
4. Vista agenda per attività e appuntamenti. Il backoffice riassegna con traccia dell'operazione, il commerciale opera sui lead correntemente assegnati. Distinguere appuntamento fissato, svolto, cancellato e riprogrammato.
5. Vista responsabile con quantità e tempi di presa in carico per stato, oltre ai lead senza prossima azione.

## Campagne e consuntivo in /smm/

1. Dashboard con selezione del periodo, provenienza, richieste, lead qualificati, appuntamenti e risultati per campagna. La prima revisione aggiunge periodi 7/30/90 giorni e il numero di richieste con appuntamento nella coorte, contando ciascun lead una sola volta.
2. Registro campagne con codice del sito, canale, obiettivo, area geografica, date, budget previsto e stato. Collegare al registro i codici esistenti senza perdere le attribuzioni storiche. Collegare istanze Meta soltanto quando gli account aziendali saranno pronti.
3. Importazione giornaliera di spesa, impression e clic con aggiornamento idempotente. Preparare import dati sintetici e controllo di duplicati prima del collegamento in sola lettura agli account. Indicare periodo, valuta, ultimo aggiornamento e dati mancanti.
4. Confronto tra spesa e risultato: costo per lead, costo per lead qualificato, costo per appuntamento. Evitare uno zero fittizio in assenza di spesa osservata o di conversioni. SMM presenta aggregati e applica i permessi lato server senza esporre recapiti.
5. Test social separato dal rilascio software. Tetto 5 € complessivi, Bergamo + 15 km come primo bacino, una campagna Facebook orientata ai contatti come ipotesi iniziale. Profili creati insieme. Verificare offerta, addebito e importo effettivi prima di attivare qualsiasi spesa.

## Sequenza e criteri di collaudo

| Incremento | Consegna prevista | Verifica di accettazione |
|---|---|---|
| A | Filtri CRM e primi dati di conversione SMM | I filtri mantengono l'isolamento tra commerciali. Un appuntamento contribuisce una volta alla campagna e al periodo di acquisizione. |
| B | Scheda lead, attività e agenda | Un lead storico e un lead nuovo percorrono qualifica, assegnazione, richiamo, appuntamento e chiusura. Riassegnazione e accesso diretto rispettano i ruoli. |
| C | Registro campagne, budget e import | Il budget è indipendente dalla spesa. Reimportare il medesimo giorno non raddoppia i dati. Report e import sono collaudati con dati sintetici. |
| D | Connettori e verifica operativa | Gli account reali restituiscono metriche per campagna e data. I totali sono confrontati con Ads Manager. Il funnel viene verificato prima di attivare il budget. |

Controlli trasversali: sessione TPS condivisa, revoca e logout, autorizzazioni a livello di singolo lead, form pubblico compatibile, schermate utilizzabili su mobile, importazioni isolate, verifiche GitHub prima delle release LIVE. Le utenze nominative vengono invitate quando sono disponibili i destinatari.

## Primi ingressi del funnel

- Form di Fotovoltaico Pro: richiesta diretta nella coda CRM, con attribuzione alla campagna quando il link contiene un codice censito.
- Moduli nativi delle campagne: import CSV normalizzato in `/tcrm/` riservato ad AO e Backoffice. Intestazione: `campaign,provider_lead_id,submitted_at,privacy_notice,privacy,company,municipality,province,full_name,email,phone`. Usare un codice pubblicitario censito, la data originale in ISO 8601 con offset, il riferimento all’informativa di origine e la conferma della richiesta di ricontatto. Il file viene validato prima di scrivere. Se l'archivio diventa indisponibile a metà di un import, ripetere lo stesso file: gli identificativi della piattaforma già acquisiti vengono riconosciuti.
- I due ingressi confluiscono nelle stesse assegnazioni, storico e aggregazioni. L'import CSV alimenta direttamente il CRM e non notifica nuovamente ciascun contatto. L'acquisizione automatica resta subordinata agli account social, alle autorizzazioni e al collaudo con le rispettive piattaforme.
