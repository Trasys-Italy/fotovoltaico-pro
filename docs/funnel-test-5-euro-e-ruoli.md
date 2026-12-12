# Test social da 5 € e accessi operativi

## Test locale

Budget autorizzato 5 € complessivi, con durata e minimo da verificare in Meta Ads Manager una volta disponibili i profili. Usare un unico gruppo di inserzioni e un solo annuncio, sul tema autoconsumo. Una prima ipotesi territoriale è il raggio di 15 km dal centro di Bergamo, che comprende Bergamo, Dalmine, Stezzano, Seriate, Grassobbio e Orio al Serio. Impostare il raggio disponibile nell'interfaccia e verificare la mappa. Il testo parla a imprenditori e responsabili di sedi operative con consumi diurni. Il modulo aziendale qualifica le richieste. La localizzazione della persona secondo Meta è distinta dalla sede dichiarata nel form.

Partire in Meta Ads Manager con obiettivo Contatti, verificando l'opzione di conversione sul sito e l'evento su salvataggio effettivo del lead. Verificare anche la base di misurazione e le relative impostazioni privacy prima di attivare eventi Meta. Se il sito non è ancora misurabile, la variante da collaudare è Contatti con modulo istantaneo, dopo aver verificato il recapito dei lead in Trasys CRM. Per ora Facebook e Instagram condividono il test Meta, e LinkedIn resta organico. Per attribuzione separata usare il codice coerente con il posizionamento; per il test iniziale si può scegliere il solo placement Facebook e il link già censito `?campagna=fb-autoconsumo-ads`.

Prima di avviare verificare evento di addebito e importo totale, inclusi eventuali oneri applicabili. La scelta dell'obiettivo Contatti ottimizza la delivery per il risultato. Il costo per lead è il rapporto fra spesa e contatti effettivi. Se Meta addebita sulle impression, il costo può maturare senza un lead. Se il tetto di 5 € non è ammesso, tenere il test organico e registrare il minimo effettivo. Zero lead è compatibile con il budget.

| Scenario illustrativo | Costo per clic ipotizzato | Clic stimati con 5 € | Conversione ipotizzata | Lead attesi |
|---|---:|---:|---:|---:|
| Prudente | 2,00 € | 2–3 | 3% | 0,08 |
| Intermedio | 1,00 € | 5 | 5% | 0,25 |
| Favorevole | 0,50 € | 10 | 8% | 0,80 |

Valori illustrativi. Le frazioni esprimono una media teorica, non frazioni di richieste reali. Consuntivo: spesa, clic al sito, richieste salvate, richieste aziendali qualificabili, appuntamenti. Il costo per lead resta indefinito con zero lead.

## Integrazione e accessi

Su fotovoltaicopro.it, pubblicare due aree riservate autonome: `/tcrm/` per Trasys CRM e `/smm/` per Social Media Management. L’AO si autentica una volta tramite il login TPS. Dopo l’accesso può passare tra le due aree tramite link reciproci e raggiungerle dal pannello AO. Il backend resta il punto di autenticazione e gestione utenti. Chi apre un’area senza sessione valida viene rimandato al login e, dopo l’accesso, torna alla destinazione richiesta. Le destinazioni di rientro devono essere locali e ammesse esplicitamente.

Il cookie TPS attuale è limitato a `/backend/`. Adeguare lo scope al dominio con percorso `/`, rimuovere esplicitamente il vecchio cookie emesso su `/backend/` e verificare la transizione anche con browser che conservano la vecchia sessione. Conservare Secure, HttpOnly, SameSite, scadenze, revoca e verifica dei permessi lato server. Logout e revoca valgono per entrambe le aree. Il prototipo Krayin è collaudato con la propria identità locale e richiede adattamento al login TPS. I permessi esistenti sono `crm.manage` per AO, `marketing.manage` per Marketing e `crm.leads` per Commerciale. Verificare accessi diretti, navigazione tra le aree, diniego per ruolo e uscita condivisa prima del rilascio.

| Profilo | Social Management | CRM |
|---|---|---|
| AO | Campagne, connettori, report e budget | Accesso operativo, utenti, assegnazioni |
| Social Media Manager | Campagne e dati aggregati, senza recapiti | Nessun accesso |
| Backoffice | Nessun accesso predefinito | Qualifica, assegna e riassegna lead |
| Commerciale | Nessun accesso predefinito | Solo lead assegnati e relative attività |

Seconda fase: attivare ruoli distinti dal backend, con verifica della proprietà del lead anche per accessi diretti e scritture. Registrare assegnazioni e riassegnazioni. L'endpoint di acquisizione usa una credenziale applicativa dedicata, distinta dagli account umani.

## Passaggio da fare insieme

Creare una Pagina Facebook Fotovoltaico Pro e il profilo professionale Instagram, associati a un portfolio aziendale sotto controllo Trasys. Associare l'account pubblicitario durante la sessione condivisa e verificare l'intestatario. LinkedIn come pagina aziendale per il lavoro organico. Nessuna pubblicazione o attivazione di annunci effettuata in questa fase.

- [Meta budget e programmazione](https://en-gb.facebook.com/business/m/small-business/am-advertiser-success-center/ad-creation/budget-and-schedule)
- [Meta eventi di addebito](https://developers.secure.facebook.com/docs/graph-api/reference/ad-campaign/)
- [LinkedIn soglie di budget](https://business.linkedin.com/advertise/ads/best-practices/maximize-your-budget)
