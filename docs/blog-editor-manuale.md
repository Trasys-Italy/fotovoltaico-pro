# Editor manuale Blog nel pannello operativo

Richiesta Antonio 2026-12-19: modificare manualmente i post del Blog dal backend
amministratore operativo.

## Dove si usa

Pannello operativo → sezione **Post** → elenco dei 12 articoli → **Modifica**.
Campi: titolo, descrizione, data, argomento, foto di copertina (percorso
`/foto/nome.webp` oppure URL https), testo alternativo foto, testo articolo in
Markdown. Pulsanti: **Anteprima**, **Salva bozza**, **Pubblica sul sito**,
**Ripristina e pubblica versione repository**. L'indirizzo dell'articolo non
cambia mai.

Permessi (RBAC esistente): bozza con `posts.manage`/`posts.draft`,
pubblicazione e ripristino con `posts.publish` (Amministratore Operativo).

## Come funziona

- Base articoli: `backend/blog-editor-posts.json`, generato dai Markdown di
  `src/content/blog` con `node scripts/blog-editor-manifest.mjs` (rigenerare
  quando cambiano gli articoli nel repository; argomenti e copertine di riserva
  in `src/data/blog-topics.json`, condivisi con l'indice Blog).
- Modifiche: override in `twc_blog_overrides`, storico completo di ogni
  salvataggio in `twc_blog_override_history` (audit e backup), eventi in
  `twc_security_audit`.
- Pubblicazione: riscrive le zone stabili della pagina statica dell'articolo
  (titolo, meta description, Open Graph, JSON-LD, data, corpo Markdown reso da
  `TpsMarkdown`) e la card nell'indice Blog (foto, argomento, data, filtri).
  Backup dei file in `<privato>/blog-editor-backup/`, scrittura atomica,
  verifica marker, rollback automatico se qualcosa non torna.
- Deploy: i file editor viaggiano con l'overlay workspaces di
  `scripts/publish-lead-capture.py` (trigger «Publish Fotovoltaico Pro CRM and
  SMM workspaces»).

## Limiti residui

- La pubblicazione da GitHub preserva l'HTML live degli articoli esistenti,
  quindi le modifiche all'articolo sopravvivono ai deploy. L'indice Blog viene
  invece rigenerato dal repository a ogni deploy: dopo un deploy la card torna
  ai dati del repository (l'articolo resta modificato); per riallinearla basta
  ripubblicare dall'editor, oppure riportare la modifica nel Markdown del
  repository e rigenerare il manifesto.
- Nuovi articoli e cancellazioni restano da repository: l'editor modifica i
  post esistenti, non crea slug nuovi.
- Upload foto non incluso: la copertina si sceglie fra le foto già sul sito
  (`/foto/*.webp`) o URL https.
- L'editor TPS completo (Decap, `backend/content/`) resta dietro marker privato
  non attivato: la sua pubblicazione pagine del Core non è verificata in
  produzione e non è stata accesa da questo intervento. Se il marker verrà
  attivato in futuro, la sezione Post mostrerà Decap al posto di questo editor.

## Rollback

- Singolo articolo: **Ripristina e pubblica versione repository** dall'editor,
  oppure ripristino manuale dai backup in `<privato>/blog-editor-backup/`.
- Intervento intero: revert della PR dell'editor e nuovo trigger workspaces;
  tabelle override e backup restano inerti.
