# Modifiche Muse — Fotovoltaico Pro (riepilogo per revisione e riporto su master)

- **Data documento:** 2026-12-19
- **Repository:** `Trasys-it/fotovoltaico-pro`
- **Autore modifiche:** Muse (agente), su richiesta/deroga di Antonio
- **Destinatario:** ChatGPT Work / revisore, per visionare le modifiche e riportarle sul repository master (`main`)
- **Branch operativo (baseline di fatto):** `feature/fvp-twc-cutover` — head al momento dell'aggiornamento: `c33f75453f` (trigger pubblicazione workspaces, dopo merge PR #104 `6d87135e9b` e trigger lead capture `bef0197430`)
- **Branch master:** `main` — head rilevata: `b31a6b17e6` «Install seo-autopilot for Codex (#59)»

> Tutti i dati di PR, branch, commit e file qui sotto sono stati verificati su GitHub il 2026-12-19 (API pull request + lista commit del branch operativo). Lo stato «live» è quello verificato in produzione nelle sessioni di lavoro; dove la verifica live non è stata completata è scritto esplicitamente «non verificato».

## Avvertenza sulla baseline (leggere prima del riporto su master)

`main` e `feature/fvp-twc-cutover` sono **divergenti da tempo**: su `main` è presente essenzialmente la homepage e l'installazione SEO Autopilot (#59), mentre il sito pubblicato, il backend TPS, i plugin e tutte le modifiche elencate qui vivono su `feature/fvp-twc-cutover`. La decisione se `feature/fvp-twc-cutover` sia la baseline ufficiale da riallineare a `main` è **ancora aperta** (in attesa di conferma di Antonio dal 2026-12-12).

Conseguenze per il riporto su master:

1. **Non fare cherry-pick cieco delle singole PR su `main`**: la maggior parte dipende da file che su `main` non esistono o sono in versione diversa (backend TPS, plugin `tps-*`, `scripts/publish-lead-capture.py`, struttura blog Astro). Il riporto sensato è il **merge (o fast-forward) dell'intero `feature/fvp-twc-cutover` in `main`**, dopo revisione, oppure un branch di integrazione dedicato.
2. **Conflitti attesi** in caso di merge verso `main`: workflow `.github/workflows/*` (modificati anche manualmente da Antonio in GitHub web il 2026-12-18: assert articoli blog 9→12), `src/tps.config.ts`, `scripts/publish-lead-capture.py` (toccato da quasi tutte le PR Muse e da altri lavori), plugin `tps-seo-manager`.
3. **Pubblicazione produzione**: avviene da `feature/fvp-twc-cutover` tramite workflow GitHub Actions + FTPS, innescata da commit con messaggio esatto («Publish TPS Lead Capture to Fotovoltaico Pro production» / «Publish Fotovoltaico Pro CRM and SMM workspaces») che toccano path inclusi nel filtro `paths` del workflow. Un commit trigger vuoto **non** fa partire la pubblicazione (lezione PR #92). Se si riallinea `main`, vanno aggiornati trigger e filtro path di conseguenza.
4. **Segreti**: nessun segreto è nel repository. Token Meta SMM (`meta-smm.json`) e hash chiave Analytics API vivono in cartella privata fuori webroot sul server (0600), mai in chat né in repo. Non vanno riportati né ricreati dal codice.

## Indice rapido

| PR | Titolo | Branch | Merge su `feature/fvp-twc-cutover` | Stato live |
|----|--------|--------|-----------------------------------|------------|
| [#82](https://github.com/Trasys-it/fotovoltaico-pro/pull/82) | SMM: dashboard Meta con lead automatici nel CRM | `feature/smm-meta-dashboard` | `0733c84ec6` (2026-12-13) | In produzione; sync Meta bloccata lato Meta (vedi §1) |
| [#83](https://github.com/Trasys-it/fotovoltaico-pro/pull/83) | SMM Meta: deploy produzione via GitHub FTPS | `feature/smm-meta-deploy` | `5b7fbc4805` (2026-12-13) | In produzione |
| [#84](https://github.com/Trasys-it/fotovoltaico-pro/pull/84) | SMM Meta: modulo lead minimo | `feature/smm-lead-minimo` | `3837fcf83b` (2026-12-14) | In produzione |
| [#87](https://github.com/Trasys-it/fotovoltaico-pro/pull/87) | Blog: 3 articoli approvati (9→12) e pagina Seguici | `feature/blog-area` | `ef2cac4d2e` (2026-12-18) | Live e verificato |
| [#88](https://github.com/Trasys-it/fotovoltaico-pro/pull/88) | Menu: Approfondimenti diventa Blog | `feature/menu-blog-label` | `3dc7f7a843` (2026-12-19) | Live e verificato |
| [#89](https://github.com/Trasys-it/fotovoltaico-pro/pull/89) | Seguici: card uniche e icone social | `feature/seguici-card-uniche` | `f57a5d7733` (2026-12-19) | Live e verificato |
| [#90](https://github.com/Trasys-it/fotovoltaico-pro/pull/90) | Analytics: API di lettura sola lettura | `feature/analytics-readonly-api` | `5d76d65c0f` (2026-12-19) | Live; prima chiamata `status` riuscita 2026-12-19 |
| [#91](https://github.com/Trasys-it/fotovoltaico-pro/pull/91) | Blog: foto sulle card e filtri anno/mese/argomento | `feature/blog-foto-filtri` | `5b074c748b` (2026-12-19) | Live e verificato (dopo PR #92/#93) |
| [#92](https://github.com/Trasys-it/fotovoltaico-pro/pull/92) | Publish: verifica live indice blog | `feature/blog-index-publish` | `d7bca27864` (2026-12-19) | In produzione (script) |
| [#93](https://github.com/Trasys-it/fotovoltaico-pro/pull/93) | Publish: niente CTA duplicata header blog | `feature/blog-cta-dedupe` | `e08145bcc4` (2026-12-19) | Live e verificato |
| [#94](https://github.com/Trasys-it/fotovoltaico-pro/pull/94) | Editor manuale Blog nel pannello operativo | `feature/blog-editor-manuale` | `372184d637` (2026-12-19) | Live; schermata autenticata da verificare da Antonio |
| [#95](https://github.com/Trasys-it/fotovoltaico-pro/pull/95) | Analytics: gestione chiave API nel pannello SEO Manager | `feature/analytics-api-key-panel` | `434b190d0d` (2026-12-19) | Live e verificato |
| [#96](https://github.com/Trasys-it/fotovoltaico-pro/pull/96) | Editor Blog: manifesto non leggibile via web | `feature/blog-editor-manuale` | `e4e307e290` (2026-12-19) | Live e verificato |
| [#97](https://github.com/Trasys-it/fotovoltaico-pro/pull/97) | Blog: revisione articoli e copertine (prima versione) | `feature/blog-revisione-foto` | **Non mergiata** (chiusa, sostituita da #98) | — |
| [#98](https://github.com/Trasys-it/fotovoltaico-pro/pull/98) | Blog: revisione editoriale 12 articoli e copertine uniche | `feature/blog-revisione-foto-v2` | `5ffdfbfe3b` (2026-12-19) | Live e verificato (con #100) |
| [#99](https://github.com/Trasys-it/fotovoltaico-pro/pull/99) | SEO Manager: chiave API visibile con TTL sessione | `fix/analytics-key-display` | `ce95e445ee` (2026-12-19) | Live (con #101) |
| [#100](https://github.com/Trasys-it/fotovoltaico-pro/pull/100) | Publish: ripubblica articoli revisione blog | `feature/blog-revisione-publish-fix` | `7e2e2e11b7` (2026-12-19) | In produzione (script) |
| [#101](https://github.com/Trasys-it/fotovoltaico-pro/pull/101) | Analytics API: passthrough Authorization cPanel e overlay plugin | `fix/analytics-auth-header` | `d21fb7464f` (2026-12-19) | Live; baseline Analytics prodotta |
| [#102](https://github.com/Trasys-it/fotovoltaico-pro/pull/102) | Publish: rimuove eccezione una tantum revisione blog | `feature/blog-revisione-refresh-cleanup` | `a7847df9d5` (2026-12-19) | In produzione (script) |
| [#103](https://github.com/Trasys-it/fotovoltaico-pro/pull/103) | Tasto Contattami vicino a Compila il form | `feature/contattami-compila-form` | `f71fa38a26` (2026-12-19) | **Non live**: pubblicazione fallita con rollback, fix in PR #105 |
| [#104](https://github.com/Trasys-it/fotovoltaico-pro/pull/104) | SEO: indicizzazione articoli, salute sito, correzione foto Google | `feature/seo-health-photo-fix` | `6d87135e9b` (2026-12-19) | Mergiata e pubblicata (trigger lead capture `bef0197430` e workspaces `c33f75453f` del 2026-12-19 sera) |
| [#105](https://github.com/Trasys-it/fotovoltaico-pro/pull/105) | Fix marker pubblicazione tasto Contattami | `fix/contattami-marker-live` | **Aperta**, CI verde (verify/public/backend) | In attesa di merge + pubblicazione |

Tutte le PR mergiate hanno avuto CI verde (`verify`, `public`, `backend`; `seo` dove applicabile). I job `publish-*` risultano `skipped` sulle PR: la pubblicazione parte solo dai commit trigger sul branch operativo.

---

## 1. SMM — dashboard Meta, deploy, modulo lead minimo (PR #82, #83, #84)

Perimetro Muse da accordo 2026-12-14: Muse sviluppa SMM; TCRM/TPS Core/integrazioni/sicurezza/deploy/collaudo generale restano a ChatGPT Work.

### PR #82 — Dashboard SMM Meta con lead automatici nel CRM
- Branch `feature/smm-meta-dashboard`, merge `0733c84ec6` (2026-12-13).
- File: `tps/plugins/tps-smm/` (`twc-plugin.json`, `src/plugin.php`, `src/meta.php`, `src/view.php`, `src/workspace.php`, `README.md`), `backend/tools/smm-meta-sync.php`, `backend/operational-workspaces.css`, `docs/smm-meta-dashboard.md`, `tests/smm-meta.php`, `scripts/test-php.sh`.
- Contenuto: sincronizzazione Meta in sola lettura (campagne, metriche giornaliere per inserzione, idempotente), import automatico lead moduli nativi Meta nella coda CRM `fvp_leads` (`/tcrm/`) con attribuzione campagna e deduplicazione su ID Meta. La dashboard non crea campagne e non spende budget.
- Stato live: plugin e worker in produzione; cron cPanel `7 * * * *` attivo dal 2026-12-14.
- **Blocco noto (non di codice):** la sincronizzazione fallisce lato Meta (log 2026-12-18: HTTP 403 codice 200) perché l'app Meta «Fotovoltaico Pro SMM» non è pubblicata, le autorizzazioni sono solo «Pronta per il test» e l'azienda Trasys srl non è verificata. Assegnazioni utente di sistema e account pubblicitario risultano corretti. Non dichiarare la sync funzionante finché un run non va a buon fine e il lead non è verificato una sola volta in `/tcrm/`.
- Da completare quando TCRM esporrà l'interfaccia dati commerciali: contratti, fatturato, CAC, ROAS lato SMM.

### PR #83 — Deploy SMM via GitHub FTPS
- Branch `feature/smm-meta-deploy`, merge `5b7fbc4805` (2026-12-13).
- File: `scripts/publish-lead-capture.py`.
- Contenuto: overlay `--workspaces` esteso a plugin `tps-smm` e worker `smm-meta-sync.php`, con verifica manifest, readback FTPS e rollback. La configurazione privata `meta-smm.json` non transita da repo né webroot.

### PR #84 — Modulo lead Meta minimo
- Branch `feature/smm-lead-minimo`, merge `3837fcf83b` (2026-12-14).
- File: `backend/lead-capture/core.php`, `tps/plugins/tps-smm/src/meta.php`, `docs/smm-meta-dashboard.md`, `scripts/publish-lead-capture.py`, `tests/smm-meta.php`.
- Contenuto: decisione Antonio — modulo nativo Meta solo azienda/referente/telefono (+ privacy); qualificazione alla chiamata a caldo. `leadPayload()` con modalità `minimal` solo per import Meta; form sito invariato.
- **Attenzione revisore:** tocca `backend/lead-capture/core.php` (perimetro condiviso): verificare compatibilità con eventuali modifiche TCRM/Core successive.

## 2. Area Blog e pagina Seguici (PR #87)

- Branch `feature/blog-area`, merge `ef2cac4d2e` (2026-12-18). Deroga esplicita Antonio 2026-12-18 a sviluppare l'area blog.
- Scoperta chiave: l'area blog esisteva già sul branch operativo (indice `/blog/`, 9 articoli in `src/content/blog/`, template con canonical/OG/Twitter/JSON-LD/sitemap). I 3 articoli approvati sono stati integrati nella struttura esistente, senza duplicazioni.
- File: `src/content/blog/fotovoltaico-aziendale-prima-capisci-poi-scegli.md`, `src/content/blog/5-domande-prima-di-un-preventivo-fotovoltaico.md`, `src/content/blog/fotovoltaico-aziendale-accumulo-si-o-no.md`, `src/pages/seguici/index.astro`, `src/data/social-posts.ts`, `src/pages/sitemap.xml.ts`, `src/pages/richiedi-consulenza/index.astro`, `src/tps.config.ts`, `backend/lead-capture/core.php`, `scripts/publish-lead-capture.py`, workflow `.github/workflows/fvp-production-package.yml`, `fvp-validation-package.yml`, `tps-editor-check.yml`.
- Workflow: tre assert `collections.blog.length == 9` bloccavano la CI con 12 articoli. L'integrazione GitHub di Muse **non può modificare i file workflow** (403): le tre righe (9→12) le ha modificate Antonio personalmente in GitHub web il 2026-12-18. Nel riporto su master questi file vanno trattati con cura (conflitto probabile).
- Stato live: blog e Seguici online e verificati la sera del 2026-12-18; 12 articoli, CTA al form con provenienza tracciata.
- Rischi/limiti: articoli brevi di orientamento (punteggi qualità editoriale 90–92/100), da espandere con esempi/dati reali.

## 3. Menu «Blog» (PR #88) e Seguici card uniche/icone (PR #89)

### PR #88 — Menu Approfondimenti → Blog
- Branch `feature/menu-blog-label`, merge `3dc7f7a843` (2026-12-19). File: `src/tps.config.ts` (1 riga).
- Etichetta menu/footer «Blog», URL invariato `/blog/`. Live e verificato.

### PR #89 — Seguici: card uniche e icone social
- Branch `feature/seguici-card-uniche`, merge `f57a5d7733` (2026-12-19).
- File: `src/data/social-posts.ts`, `src/pages/seguici/index.astro`.
- Regola Antonio: stesso contenuto su più social riportato una sola volta, didascalia «Pubblicato su Instagram e Facebook», collegamenti come icone social cliccabili (SVG accessibili, nessun embed con tracking). 3 card uniche (Post 2, reel, Post 1); Post 3 escluso finché non è online (post rimandati a data da destinarsi dal 2026-12-19).
- Live e verificato il 2026-12-19.

## 4. Analytics API di lettura (PR #90) e pannello chiave (PR #95, #99, #101)

Deroga esplicita Antonio 2026-12-19 a sviluppare l'API di lettura FVP nel perimetro TPS/Core. Contesto: il connettore diretto Muse–Google non è configurabile (endpoint OAuth su domini diversi); si è scelto l'endpoint FVP in sola lettura che espone i dati già raccolti da TPS SEO Manager.

### PR #90 — Endpoint read-only
- Branch `feature/analytics-readonly-api`, merge `5d76d65c0f` (2026-12-19).
- File: `backend/analytics-api.php`, `backend/analytics-api-core.php`, `backend/tools/analytics-api-key.php`, `docs/analytics-readonly-api.md`, `tests/analytics-api.php`, `scripts/publish-lead-capture.py`, `scripts/test-php.sh`.
- Rotte `GET /backend/analytics-api.php?route=...`: status, traffico (log Apache), Search Console, indicizzazione, salute, crawler, Bing, PageSpeed, opportunità, parole chiave. `ga4-summary` risponde `not_configured` (GA4 non è fonte del plugin; esistenza proprietà GA4 da confermare).
- Sicurezza: solo GET (405 altrimenti), chiave Bearer con hash SHA-256 in file privato fuori webroot (0600), `hash_equals`, 401 generico, 503 `not_configured` senza chiave, lockout anti-abuso modello `promote-api.php`, nessuna scrittura, nessun dato personale/lead.
- Live verificato: senza chiave risponde 503 `not_configured` come atteso.

### PR #95 — Gestione chiave nel pannello tecnico SEO Manager
- Branch `feature/analytics-api-key-panel`, merge `434b190d0d` (2026-12-19).
- File: `tps/plugins/tps-seo-manager/src/panels.php`, `src/plugin.php`, `docs/analytics-readonly-api.md`, `tests/analytics-api.php`, `scripts/publish-lead-capture.py`.
- Antonio non ha terminale cPanel: riquadro «API di lettura per Muse» con genera/ruota/revoca, permesso `seo.configure`, CSRF, riautenticazione password + Authenticator, chiave mostrata una sola volta, lato server solo hash. Overlay publish esteso al plugin SEO Manager completo.

### PR #99 — Chiave visibile nel riquadro con TTL di sessione
- Branch `fix/analytics-key-display`, merge `ce95e445ee` (2026-12-19).
- File: `tps/plugins/tps-seo-manager/src/panels.php`, `src/plugin.php`, `docs/analytics-readonly-api.md`, `tests/analytics-api.php`.
- Bug: la chiave generata finiva nel notice generico in cima alla pagina e si perdeva. Correzione: slot di sessione server-side (TTL 10 minuti, chiusura esplicita, pulizia a revoca/logout), chiave nel riquadro con pulsante copia, ID etichettato come non-chiave. Mai in URL/log/audit.

### PR #101 — Passthrough Authorization cPanel e overlay plugin
- Branch `fix/analytics-auth-header`, merge `d21fb7464f` (2026-12-19).
- File: `backend/.htaccess` (nuovo), `backend/analytics-api.php`, `backend/analytics-api-core.php`, `docs/analytics-readonly-api.md`, `tests/analytics-api.php`, `scripts/publish-lead-capture.py`.
- Cause dei 401 con chiave corretta: (1) cPanel PHP-FPM/CGI scarta `Authorization` prima di PHP → blocco marcato in `backend/.htaccess` (`SetEnvIf`/Rewrite `E=HTTP_AUTHORIZATION`/`CGIPassAuth`), unito in pubblicazione all'eventuale `.htaccess` live senza sovrascrivere regole esistenti; endpoint legge anche `REDIRECT_HTTP_AUTHORIZATION` e header grezzi. (2) Overlay workspaces non installava `tps-seo-manager` in produzione → overlay corretto con controllo marker.
- **Attenzione revisore:** `backend/.htaccess` è un punto sensibile su hosting cPanel: nel riporto su master verificare che il blocco marcato resti idempotente e non confligga con regole Core/TCRM.
- Stato live: prima chiamata `status` riuscita il 2026-12-19; baseline Analytics/SEO prodotta (raccolta dal 2026-11-30: ~272 viste/195 visitatori da log, Search Console 3 clic/21 impressioni, salute 42/100, PageSpeed mobile home 100, Bing 0). Backlog SEO proposto e in parte eseguito con PR #104.

## 5. Blog: foto card e filtri (PR #91, #92, #93)

### PR #91 — Foto sulle card e filtri anno/mese/argomento
- Branch `feature/blog-foto-filtri`, merge `5b074c748b` (2026-12-19). File: `src/pages/blog/index.astro`.
- Indice `/blog/` riscritto in locale (prima componente tema senza foto): card con foto di copertina, filtri client-side senza dipendenze — anno (default anno corrente), mese (tutti di default), argomento, ricerca testo — conteggio risultati con `aria-live`, stato vuoto, reset, layout mobile. SEO/canonical/OG dal layout Base, CTA form con provenienza `campagna=blog-indice`.
- Nota: al momento della PR gli argomenti erano mappati in pagina (frontmatter senza categorie); poi condivisi in `src/data/blog-topics.json` con PR #94.

### PR #92 — Marker live indice blog nel publish script
- Branch `feature/blog-index-publish`, merge `d7bca27864` (2026-12-19). File: `scripts/publish-lead-capture.py`.
- Causa mancata pubblicazione PR #91: commit trigger vuoto `943ab64` + filtro `paths` del workflow → run mai partita. Aggiunti marker HTTP live su `/blog/` (titolo Blog, `id="blog-filters"`, `id="filter-year"`, classi `blog-cards`/`blog-card`): una pubblicazione che non aggiorna l'indice fallisce con rollback invece di passare inosservata.

### PR #93 — Niente CTA duplicata in header blog
- Branch `feature/blog-cta-dedupe`, merge `e08145bcc4` (2026-12-19). File: `scripts/publish-lead-capture.py`.
- Causa: CTA già nella nav del tema (`tps.config.ts`) e `add_editorial_navigation` ne iniettava una seconda nelle pagine blog (controllo su markup esatto invece che su href). Correzione: se `origine=topbar` è già presente non inietta e rimuove il duplicato già iniettato negli articoli preservati live.
- Stato live (PR #91–#93): verificato il 2026-12-19 pomeriggio — titolo «Blog», 12 card con foto, filtri con anno corrente preselezionato, una sola CTA in header.

## 6. Editor manuale post Blog (PR #94, #96)

Richiesta/deroga Antonio 2026-12-19: editor nel backend amministratore operativo per modifica manuale dei post.

### PR #94 — Editor manuale nel pannello operativo
- Branch `feature/blog-editor-manuale`, merge `372184d637` (2026-12-19).
- File: `backend/blog-editor.php`, `backend/blog-editor-posts.json` (poi sostituito, vedi #96), `backend/operational-auth.php`, `scripts/blog-editor-manifest.mjs`, `src/data/blog-topics.json`, `src/pages/blog/index.astro`, `docs/blog-editor-manuale.md`, `tests/blog-editor.php`, `scripts/publish-lead-capture.py`.
- Contesto: esiste già un editor TPS completo (Decap, `backend/content/`) dietro marker privato `tps-editor-enabled` mai attivato, con pubblicazione pagine Core (fase 2) non verificata in produzione. Non è stato toccato; l'editor manuale è stato implementato nel perimetro esistente.
- Funzioni: sezione **Post** del pannello operativo (RBAC `posts.*`): elenco 12 articoli con stato (repository/bozza/pubblicato da editor), modifica titolo/descrizione/data/argomento/copertina (percorso `/foto/*.webp` o URL https) + alt/testo Markdown, anteprima, salva bozza, pubblica sul sito, ripristina versione repository.
- Architettura: manifesto generato dai Markdown (`scripts/blog-editor-manifest.mjs`); override DB `twc_blog_overrides` + storico `twc_blog_override_history` (audit/backup) + eventi `twc_security_audit`; CSRF; permessi bozza `posts.manage`/`posts.draft`, pubblicazione `posts.publish`. Pubblicazione immediata riscrive le zone stabili della pagina statica articolo (title, meta, OG, JSON-LD, data, corpo da `TpsMarkdown`, niente HTML libero/script) e la card indice, con backup in cartella privata `blog-editor-backup/`, scrittura atomica, verifica marker, rollback automatico. Slug/canonical mai cambiati.
- **Attenzione revisore:** tocca `backend/operational-auth.php` (perimetro Core): verificare integrazione RBAC. Se in futuro si attiva il marker Decap, la sezione Post mostrerà Decap al posto di questo editor: decidere quale editor resta canonico.

### PR #96 — Manifesto articoli non leggibile via web
- Branch `feature/blog-editor-manuale`, merge `e4e307e290` (2026-12-19).
- File: `backend/blog-editor-posts.php` (nuovo), `backend/blog-editor-posts.json` (stub vuoto), `backend/blog-editor.php`, `scripts/blog-editor-manifest.mjs`, `docs/blog-editor-manuale.md`, `scripts/publish-lead-capture.py`.
- Il manifesto passa da JSON pubblico a file PHP eseguito dal server (nessun output via web); la copia JSON live viene sovrascritta da stub vuoto in pubblicazione.
- Stato live: pubblicato e verificato (stub JSON live, manifesto PHP senza output, `/blog/` 200 con filtri, articolo invariato, `/backend/?section=posts` 200 su login senza bypass 2FA). **Schermata autenticata dell'editor da verificare da Antonio al primo accesso.**
- Limiti residui: niente nuovi articoli/cancellazioni né upload foto dall'editor; dopo un deploy da GitHub la card indice torna ai dati del repository finché non si ripubblica dall'editor o si riporta la modifica nel Markdown + rigenerazione manifesto (le pagine articolo modificate sopravvivono perché la pubblicazione le preserva — vedi §7).

## 7. Revisione articoli e foto Blog (PR #97 chiusa, #98, #100, #102)

### PR #97 — prima versione, non mergiata
- Branch `feature/blog-revisione-foto`, chiusa senza merge: sostituita da #98 per conflitto sul manifesto editor dopo PR #96. **Non riportare su master.**

### PR #98 — Revisione editoriale 12 articoli e copertine uniche
- Branch `feature/blog-revisione-foto-v2`, merge `5ffdfbfe3b` (2026-12-19).
- File: tutti i 12 Markdown in `src/content/blog/`, `scripts/prepare-photos.mjs`, `scripts/publish-lead-capture.py`, `backend/blog-editor-posts.php` (manifesto rigenerato).
- Contenuto: rilettura completa dei 12 articoli; nessun errore numerico (PVGIS 50 kWp rieseguito: 63.277,7 kWh/anno; esempi economici ricalcolati; link GSE/MIMIT ricontrollati). Correzioni: affermazione non vera sul carosello accumulo già pubblicato (Post 3 non online), «azzerare l'investimento» con PPA/noleggio, data fonti incoerente in Incentivi, frase duplicata in Carbon footprint, introduzioni duplicate, sigla CER e fasce ARERA spiegate. Foto: 12 copertine uniche e pertinenti (prima 4 duplicate, alt vuoti su 8 articoli, articolo 50 kWp senza foto; 6 nuove Pexels licenza libera via `prepare-photos.mjs`; sostituite su richiesta Antonio le due foto con calcolatrici). Publish script esteso a caricare `dist/foto/*.webp`.

### PR #100 — Ripubblica articoli revisione (eccezione una tantum)
- Branch `feature/blog-revisione-publish-fix`, merge `7e2e2e11b7` (2026-12-19). File: `scripts/publish-lead-capture.py`.
- La pubblicazione preserva le pagine articolo live per proteggere le modifiche dell'editor manuale: introdotta eccezione una tantum con lista dei 12 articoli della revisione approvata. Guardia asset esistenti limitata a `_astro/` con hash: le foto in `foto/` hanno nomi stabili e devono potersi aggiornare.

### PR #102 — Rimozione eccezione una tantum
- Branch `feature/blog-revisione-refresh-cleanup`, merge `a7847df9d5` (2026-12-19). File: `scripts/publish-lead-capture.py`.
- Revisione pubblicata e verificata live (PR #98 + #100): rimossa la lista refresh, torna la protezione normale dei contenuti editor sulle pagine articolo.
- **Nota per il revisore:** il meccanismo «pagine articolo preservate in pubblicazione» è il punto di attrito principale tra contenuti da repository ed editor manuale: qualsiasi futura modifica agli articoli da repo richiede eccezione esplicita o ripubblicazione da editor, altrimenti non arriva live (ma indice e foto sì).

## 8. Tasto «Contattami» (PR #103 + fix PR #105 aperta)

### PR #103 — Tasto Contattami vicino a «Compila il form»
- Branch `feature/contattami-compila-form`, merge `f71fa38a26` (2026-12-19).
- File: `src/pages/blog/index.astro`, `src/pages/seguici/index.astro`, 3 Markdown articolo, `src/styles/lead-capture.css`, `backend/blog-editor.php`, `backend/blog-editor-posts.php` (manifesto rigenerato), `scripts/publish-lead-capture.py`, `tests/blog-editor.php`.
- Occorrenze «Compila il form» trovate: 5 (indice Blog, Seguici, 3 articoli nuovi). Nessuna in home/configuratore/privacy/altre pagine: nessun tasto aggiunto a vuoto. Tasto «Contattami» subito dopo il link, classe `fvp-lead-cta` + `fvp-contattami`, stessa destinazione `/richiedi-consulenza/` con `origine`/`campagna` invariati. Iniezione idempotente nel publish script per le pagine articolo live preservate; editor manuale preserva/aggiunge il tasto.
- **Stato live: NON online.** Verifica visiva 2026-12-19 20:03: tasto assente su Blog, Seguici e articolo accumulo. Causa: i marker HTTP di verifica pretendevano parametri `campagna` del repository (`blog-accumulo`, `seguici-social`), mentre le pagine live preservate hanno href reali diversi (`campagna=<slug>`, `campagna=seguici`); check fallito → rollback dell'intera pubblicazione.

### PR #105 — Fix marker su href reali live (aperta)
- Branch `fix/contattami-marker-live`, head `18702fc3f2`, base `feature/fvp-twc-cutover`, CI verde (verify/public/backend) al momento della stesura. File: `scripts/publish-lead-capture.py`.
- Marker ora sul tasto `fvp-contattami` con href richiesta consulenza; simulazione iniezione su HTML tipo-live superata, idempotente.
- **Da fare:** merge PR #105, trigger pubblicazione (commit che tocca `scripts/publish-lead-capture.py` con messaggio esatto), verifica live tasto = 1 per pagina su Blog/Seguici/3 articoli con href corretto. Finché non è fatto, il tasto Contattami non è in produzione e non va dichiarato attivo.

## 9. SEO: indicizzazione, salute sito, correzione foto (PR #104)

- Branch `feature/seo-health-photo-fix`, merge `6d87135e9b` (2026-12-19). Backlog SEO approvato da Antonio 2026-12-19, dalla baseline Analytics (§4).
- File: `scripts/publish-lead-capture.py`, `scripts/test-php.sh`, 9 Markdown articolo, `src/pages/privacy.astro`, `src/pages/sitemap.xml.ts`, plugin `tps/plugins/tps-image-optimizer/` (`src/Fixer.php`, `src/Optimizer.php`, `src/panels.php`, `src/plugin.php`, `tests/PluginTest.php`), plugin `tps/plugins/tps-seo-manager/` (`src/Manager.php`, `src/SiteHealth.php`, `tests/PluginTest.php`).
- Contenuto: link interni verso i 3 articoli nuovi (uno quasi orfano), `lastmod` in sitemap; salute sito: falso positivo hreflang en/pl corretto (sito monolingua), titoli lunghi accorciati, meta privacy allungata; plugin Foto: pulsante «Correggi errore» per errore, correzione automatica preabilitata secondo parametri Google (alt, width/height, LCP eager+fetchpriority, lazy, variante WebP ridimensionata/compressa, originali intatti, registro `fixes.json`), overlay workspaces installa il plugin con marker; test PHP estesi ai plugin SEO/Foto.
- **Attenzione revisore:** tocca due plugin TPS (`tps-seo-manager`, `tps-image-optimizer`) e `scripts/test-php.sh`: verificare compatibilità con il perimetro Core/plugin di ChatGPT Work. Thin content non riscritti: da valutare con Antonio.
- Stato live: mergiata il 2026-12-19 19:05 UTC e **pubblicata** la sera stessa (trigger lead capture `bef0197430` 20:38 UTC e workspaces `c33f75453f` 20:43 UTC sul branch operativo).

## 10. Cosa riportare su master e in che ordine (proposta)

1. **Decisione baseline** (Antonio): confermare `feature/fvp-twc-cutover` come baseline ufficiale. Senza questa decisione il riporto su `main` resta ambiguo.
2. **Prima chiudere l'aperto sul branch operativo:** merge + pubblicazione + verifica live PR #105 (Contattami, ancora aperta al 2026-12-19 sera); verifica schermata autenticata editor da Antonio. PR #104 (SEO/foto) mergiata e pubblicata.
3. **Riporto su `main` come merge dell'intero branch operativo** (non cherry-pick delle singole PR), con revisione mirata sui punti sensibili:
   - `.github/workflows/*` (assert blog, trigger pubblicazione, filtro `paths`);
   - `scripts/publish-lead-capture.py` (overlay, marker live, iniezioni, preservazione articoli, rollback);
   - `backend/.htaccess`, `backend/operational-auth.php`, `backend/lead-capture/core.php`;
   - plugin `tps-smm`, `tps-seo-manager`, `tps-image-optimizer`;
   - tabelle DB nuove: `twc_blog_overrides`, `twc_blog_override_history` (create dal codice editor; verificare migrazioni/seed nel perimetro Core).
4. **Non riportare:** PR #97 (chiusa, sostituita da #98); segreti/configurazioni private server (`meta-smm.json`, hash chiave Analytics) che non sono in repo.
5. **Dopo il riporto:** aggiornare trigger di pubblicazione se cambia il branch di deploy; rieseguire CI completa; ripubblicare e verificare live home, `/blog/`, un articolo, `/seguici/`, pannello operativo (sezioni Post, SEO Manager, SMM), endpoint Analytics senza chiave (503 atteso) e con chiave (status ok).
6. **Punti aperti non di codice:** sync SMM bloccata lato Meta (app non pubblicata, azienda Trasys srl non verificata); proprietà GA4 da confermare; Post 3 social approvato ma non pubblicato e post rimandati a data da destinarsi; campagna lead rimandata a gennaio 2027 (metodo di pagamento e budget di Antonio).

## 11. Lavori in corso in altre chat (non in questo documento)

- **WhatsApp / pulsante contatto:** lavoro in corso in un'altra chat al 2026-12-19 sera; branch, PR e stato live da aggiungere a questo documento quando chiusi, prima del riporto su master.
- **Tasto Contattami:** PR #105 ancora aperta (vedi §8); merge e pubblicazione in rilancio con Antonio presente.

## 12. Documenti collegati nel repository

- `docs/smm-meta-dashboard.md` — dashboard SMM (PR #82, aggiornata #84)
- `docs/analytics-readonly-api.md` — API Analytics di lettura e gestione chiave (PR #90, #95, #99, #101)
- `docs/blog-editor-manuale.md` — editor manuale Blog: uso, architettura, limiti (PR #94, #96)
- Questo documento: `docs/modifiche-claude-2026-12-19.md`

## 13. Allineamento SEO Manager al core 0.6.1 + audit email (20/12/2026)

- Su richiesta di Antonio («fai entrambe le cose»): plugin `tps-seo-manager`
  riallineato da 0.5.3 a `Trasys-Italy/upakk` 0.6.1, con audit giornaliero
  via email dalle 01:00 Europe/Rome all'Amministratore tecnico via
  `$tps->mailAdmin()`, accessi totali hits e OAuth Search Console.
- Overlay locali preservati: API di lettura Analytics/SEO con chiave dal
  pannello, default lingue `it`, guardia dominio sui rapporti importati,
  endpoint `backend/analytics-api.php` invariato.
- Runtime Core portato dal master: `mail()` 1.6 + `mailAdmin()` 1.7 in
  `backend/plugin-runtime.php`, `backend/smtp-core.php` e
  `backend/core-crypto.php` allineati (index.php usa il file condiviso),
  `backend/seo-oauth-return.php` aggiunto, cron con require crypto/SMTP.
- Pubblicazione: merge sul branch operativo + commit trigger esatto
  «Publish TPS Lead Capture to Fotovoltaico Pro production» se richiesto
  dal workflow; nessuna email di prova inviata da Muse, prima email delle
  01:00 e pannello autenticato verificati da Antonio.
- Rollback: revert della PR di allineamento sul branch operativo e nuova
  pubblicazione con trigger; tabelle hits nuove restano innocue.

- Merge allineamento SEO Manager 0.6.1: PR #109, merge `da51ecc` sul branch operativo; pubblicazione con commit trigger.


## 14. Articolo blog «Il valore del tetto sta nel profilo di consumo» (21/12/2026)

- Testo approvato da Antonio il 2026-12-21 («Approvo il testo: pubblica
  l'articolo»), qualità editoriale 92/100, fonti primarie GSE/ARERA/PVGIS e
  caso Würth attribuito e delimitato. Assorbe il brief pendente «Quanto
  consuma la tua azienda?», da non scrivere come articolo separato.
- File: nuovo `src/content/blog/valore-tetto-profilo-di-consumo.md` (13°
  articolo), argomento «Profilo di consumo» in `src/data/blog-topics.json`,
  copertina `/foto/blog-profilo-consumo.webp` generata in build da Pexels
  8783541 (licenza libera, verificata visivamente) tramite
  `scripts/prepare-photos.mjs`, manifesto editor rigenerato
  (`backend/blog-editor-posts.php`), conteggi articoli aggiornati a 13 in
  test e workflow.
- CTA unica al form con provenienza `blog-profilo-consumo`, senza blocco
  WhatsApp come approvato: `scripts/publish-lead-capture.py` non inietta
  WhatsApp in questa pagina e verifica live articolo, card indice,
  copertina, provenienza CTA e sitemap, con rollback se mancano.
- Base: head operativa `a82c556`, dopo merge e trigger pubblicazione
  PR #110 (approfondimento thin approvato); nessuna modifica a quei
  contenuti.
