# Stato operativo del 12 dicembre 2026

Il riferimento per le modifiche applicative è feature/fvp-twc-cutover a 0734bf5. main a b31a6b1 è il ramo predefinito arretrato. Il workflow pubblica anche per singole aree. Il commit della homepage non certifica l'intero LIVE. Registrare per ogni futura pubblicazione SHA, area, run e risultato del collaudo.

## Indice

- [Avvio e controlli](../README.md), [sicurezza](../SECURITY.md), [pacchetto](../.github/workflows/fvp-production-package.yml) e [controlli PR](../.github/workflows/fvp-quality.yml) sono i riferimenti operativi.
- [Sitemap](../src/pages/sitemap.xml.ts) copre home, blog, nove articoli alla data della verifica, configuratore, privacy e richiesta consulenza. FCC è riservato.
- Tutti gli altri documenti di fase, roadmap e handover di questa directory sono riferimenti storici da confrontare con il codice. Le procedure staging e collaudo permanente sono superate.

## Integrazioni

Riallineare main con una PR dedicata che conserva SEO Autopilot e il workflow più recente del cutover. Verificare prima i controlli su entrambi i rami. Il manutentore controlla protezioni e check obbligatori prima di cambiare la base delle PR.

- #38 superata da #40 e successive correzioni staff. #48 contiene preferenze lingua assenti dalla base, da portare separatamente con test accesso e profilo.
- #56 resta bozza per collaudo Editor e link. #64 riguarda la fotografia SEO storica, da aggiornare dopo il riallineamento.
- #70 richiede risoluzione dei conflitti e test su dati sintetici. Mantenere il plugin TCRM esistente durante la valutazione. #66 resta prototipo isolato fino alla decisione sul CRM e alla prova completa.
- #71 richiede controlli di accesso e attribuzione lead prima del merge. Nessuna pubblicazione automatica delle campagne.
