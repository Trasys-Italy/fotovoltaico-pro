## 6 dicembre 2026 · Adozione componenti dal Developer Master

- Base `7f45c0f` su `feature/fvp-tps-core-adoption`. Master `f4fcbd4` su `edomea/upakk/main`.
- Import dei gruppi ufficiali Editor, immagini, Runtime, strumenti di manutenzione e tre plugin. Controllo dell'integrità Security già presente. Assemblaggio dei plugin protetti nell'overlay FTPS, con manifest ufficiali e senza configurazioni uPakk.
- Verificati corrispondenza inventario, 96 scenari FCC, profili weekend, casi prudenziali e geometria. La pipeline di adozione contiene i controlli PHP e non pubblica.
- Nessuna modifica al Developer Master, merge o deploy. Ripresa dal collegamento del pannello e dalla prova di migrazione non distruttiva delle identità.

## 6 dicembre 2026 · Candidato di rilascio per collaudo FTPS

- Base `8005485` sul branch di adozione, uPakk `f4fcbd4`. La CI della base è passata (run 47620840887).
- Esteso il workflow editor al branch di adozione. Build, seed, validazione dell'archivio per commit, verifica degli hash per ogni plugin e preflight staging in sola lettura. Il workflow di installazione precedente mantiene il proprio SHA fissato.
- Nessun deploy e nessuna modifica a configurazioni o database dei server.
