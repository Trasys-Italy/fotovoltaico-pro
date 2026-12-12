# Fotovoltaico Pro

Portale per aziende con blog, simulatore fotovoltaico e richiesta di consulenza. Astro genera le pagine in src, public contiene risorse statiche, backend gestisce gli account e i servizi PHP/MySQL. fcc-runtime contiene il configuratore riservato. Vedi [stato e indice](docs/README.md).

## Sviluppo

Usare Git, tar, shell POSIX, Node 22.14+ della serie 22 o Node 24, npm e PHP 8.4 con sodium, mbstring e pdo_mysql. Dalla radice del clone eseguire

```sh
npm run theme
npm ci
npm run check
npm run test:php
npm run preview
```

Il primo comando estrae solo il tema TPS alla revisione fissata in scripts/theme.sh. Ripeterlo se cambia la revisione. Per sviluppare usare npm run dev. Per la sola compilazione eseguire node scripts/prepare-photos.mjs e npm run build. La preview statica non esegue PHP. Non usare dati clienti, credenziali reali o file di configurazione di produzione nei test.

npm test verifica FCC e geometrie. npm run check aggiunge immagini, build locale in modalità produzione e verifica URL, canonical, robots e risorse della sitemap. Un errore indica il file o la pagina da correggere. npm run test:php controlla sintassi e regressioni rapide elencate in scripts/test-php.sh. La CI FVP quality esegue questi controlli separatamente. Test MySQL (lead-capture, staff-mysql e backup-mysql), browser, invio SMTP e ripristino richiedono ambienti isolati dedicati. I restanti test PHP specialistici si eseguono individualmente dopo verifica dei prerequisiti.

## Rilascio

Aprire PR sulla base operativa indicata nell'indice. Nessuno staging permanente. Verificare le prove e il pacchetto senza trasferimento. Prima di pubblicare ottenere approvazione separata, registrare SHA e ambito, salvare file e database e verificare la disponibilità del backup. In caso di regressione ripristinare il pacchetto precedente e valutare separatamente il ripristino dati per evitare di perdere nuovi lead.
