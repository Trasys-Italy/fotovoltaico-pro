<?php
declare(strict_types=1);
/**
 * Editor manuale dei post Blog nel pannello operativo (sezione Post).
 *
 * Perché non Decap: l'editor TPS completo esiste (backend/content/) ma è dietro
 * marker privato mai attivato e la pubblicazione pagine del Core (fase 2) non è
 * verificata in produzione. Questo editor è il percorso sicuro e verificabile:
 *
 * - base articoli: backend/blog-editor-posts.php, generato dai Markdown del
 *   repository (scripts/blog-editor-manifest.mjs);
 * - modifiche: override nel database (twc_blog_overrides) con storico completo
 *   di ogni salvataggio (twc_blog_override_history: audit e backup);
 * - pubblicazione: riscrive le zone stabili della pagina statica dell'articolo
 *   (titolo, meta, Open Graph, JSON-LD, data, corpo) e la card nell'indice
 *   Blog, con backup dei file nella cartella privata, scrittura atomica,
 *   verifica dei marker e rollback automatico in caso di errore.
 *   La pubblicazione da GitHub preserva l'HTML live degli articoli esistenti
 *   (scripts/publish-lead-capture.py), quindi le modifiche all'articolo
 *   sopravvivono ai deploy; l'indice viene rigenerato dal repository a ogni
 *   deploy, perciò dopo un deploy la card torna ai dati del repository finché
 *   non si ripubblica dall'editor (l'articolo resta modificato).
 * - slug e URL non cambiano mai: canonical e SEO restano quelli esistenti.
 * - corpo in Markdown reso da TpsMarkdown (backend/content/content-markdown.php),
 *   lo stesso renderer del Core: niente HTML libero, solo la foto di copertina
 *   locale /foto/*.webp con dimensioni esplicite.
 */
require_once __DIR__ . '/content/content-markdown.php';

function blogEditorManifest(): array
{
    $f = __DIR__ . '/blog-editor-posts.json';
    $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    $posts = [];
    foreach ((array)($d['posts'] ?? []) as $p) {
        if (is_array($p) && is_string($p['slug'] ?? null)) $posts[$p['slug']] = $p;
    }
    return $posts;
}

function blogEditorSchema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS twc_blog_overrides (slug VARCHAR(120) PRIMARY KEY, fields MEDIUMTEXT NOT NULL, status VARCHAR(16) NOT NULL, updated_by VARCHAR(64) NOT NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS twc_blog_override_history (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(120) NOT NULL, fields MEDIUMTEXT NOT NULL, status VARCHAR(16) NOT NULL, updated_by VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, INDEX idx_slug (slug)) ENGINE=InnoDB");
}

/** Override salvati: slug => [fields(array), status, updated_by, updated_at]. */
function blogEditorOverrides(PDO $pdo): array
{
    blogEditorSchema($pdo);
    $out = [];
    foreach ($pdo->query('SELECT slug, fields, status, updated_by, updated_at FROM twc_blog_overrides')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $fields = json_decode((string)$r['fields'], true);
        if (is_array($fields)) $out[(string)$r['slug']] = ['fields' => $fields, 'status' => (string)$r['status'], 'updated_by' => (string)$r['updated_by'], 'updated_at' => (string)$r['updated_at']];
    }
    return $out;
}

/** Campi effettivi di un articolo: override se presente, altrimenti base repository. */
function blogEditorFields(array $base, ?array $override): array
{
    $f = $override['fields'] ?? $base;
    return [
        'title' => (string)($f['title'] ?? $base['title']),
        'description' => (string)($f['description'] ?? $base['description']),
        'published' => (string)($f['published'] ?? $base['published']),
        'topic' => (string)($f['topic'] ?? $base['topic']),
        'cover' => (string)($f['cover'] ?? $base['cover']),
        'cover_alt' => (string)($f['cover_alt'] ?? $base['cover_alt'] ?? ''),
        'body' => (string)($f['body'] ?? $base['body']),
    ];
}

/** @return array{0:array,1:list<string>} campi normalizzati ed errori */
function blogEditorValidate(array $in): array
{
    $f = [
        'title' => trim((string)($in['title'] ?? '')),
        'description' => trim((string)($in['description'] ?? '')),
        'published' => trim((string)($in['published'] ?? '')),
        'topic' => trim((string)($in['topic'] ?? '')),
        'cover' => trim((string)($in['cover'] ?? '')),
        'cover_alt' => trim((string)($in['cover_alt'] ?? '')),
        'body' => trim(str_replace("\r\n", "\n", (string)($in['body'] ?? ''))),
    ];
    $errors = [];
    if ($f['title'] === '' || mb_strlen($f['title']) > 120) $errors[] = 'Titolo obbligatorio, massimo 120 caratteri.';
    if ($f['description'] === '' || mb_strlen($f['description']) > 200) $errors[] = 'Descrizione obbligatoria, massimo 200 caratteri.';
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $f['published']);
    if (!$date || $date->format('Y-m-d') !== $f['published']) $errors[] = 'Data non valida (formato AAAA-MM-GG).';
    if ($f['topic'] === '' || mb_strlen($f['topic']) > 60) $errors[] = 'Argomento obbligatorio, massimo 60 caratteri.';
    if (!preg_match('~^/foto/[a-z0-9][a-z0-9-]*\.(webp|jpg|jpeg|png)$~D', $f['cover'])
        && !preg_match('~^https://[^\s"\'<>]+$~D', $f['cover'])) {
        $errors[] = 'Foto di copertina: percorso locale /foto/nome.webp oppure URL https.';
    }
    if (mb_strlen($f['cover_alt']) > 200) $errors[] = 'Testo alternativo foto: massimo 200 caratteri.';
    if ($f['body'] === '' || strlen($f['body']) > 60000) $errors[] = 'Testo obbligatorio, massimo 60.000 caratteri.';
    if (preg_match('/<\s*(script|iframe|object|embed|form)\b/i', $f['body'])) $errors[] = 'Nel testo non sono ammessi script, iframe o form.';
    return [$f, $errors];
}

function blogEditorSave(PDO $pdo, string $slug, array $fields, string $status, string $username): void
{
    blogEditorSchema($pdo);
    $json = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('INSERT INTO twc_blog_override_history (slug, fields, status, updated_by, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())');
        $q->execute([$slug, $json, $status, $username]);
        $q = $pdo->prepare('INSERT INTO twc_blog_overrides (slug, fields, status, updated_by, updated_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE fields = VALUES(fields), status = VALUES(status), updated_by = VALUES(updated_by), updated_at = UTC_TIMESTAMP()');
        $q->execute([$slug, $json, $status, $username]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function blogEditorDateIt(string $ymd): string
{
    $months = [1 => 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);
    return $d ? ((int)$d->format('j')) . ' ' . $months[(int)$d->format('n')] . ' ' . $d->format('Y') : $ymd;
}

/**
 * Tasto «Contattami» vicino a «Compila il form» (Antonio 2026-12-19):
 * se nel corpo reso manca, lo aggiunge dopo il paragrafo del link con la
 * stessa destinazione tracciata. Idempotente.
 */
function blogEditorWhatsappLink(): string
{
    return '<p><a class="fvp-whatsapp" href="https://wa.me/393204715599" target="_blank" rel="noopener" '
        . 'aria-label="Scrivici su WhatsApp al numero 320 471 55 99">'
        . '<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20.5 11.6a8.6 8.6 0 0 1-12.8 7.5L3 20.5l1.4-4.6a8.6 8.6 0 1 1 16.1-4.3Z"/><path d="M8 7.6c-.7.4-.9 1.4-.6 2.4 1 3.2 3.6 5.3 6.6 5.8 1.1.2 2-.4 2.3-1.3l-2.5-1.6-1.1 1c-1.7-.7-2.8-1.8-3.5-3.4l.8-1.1-1.2-2Z"/></svg>'
        . '<span>WhatsApp <strong>320 471 55 99</strong></span></a></p>';
}

/** WhatsApp 320 471 55 99 accanto a «Contattami» (Antonio 2026-12-19). Idempotente. */
function blogEditorAddWhatsapp(string $html): string
{
    if (str_contains($html, 'wa.me/393204715599')) return $html;
    return (string)preg_replace(
        '~(<p\b[^>]*>\s*<a\b[^>]*class="[^"]*fvp-contattami[^"]*"[^>]*>Contattami</a>\s*</p>)~D',
        '$1' . "\n" . blogEditorWhatsappLink(),
        $html,
        1
    );
}

function blogEditorAddContattami(string $html): string
{
    if (str_contains($html, 'fvp-contattami')) return blogEditorAddWhatsapp($html);
    $out = (string)preg_replace_callback(
        '~<p\b[^>]*>(?:(?!</p>).)*?<a\b[^>]*href="(/richiedi-consulenza/[^"]*)"[^>]*>\s*[Cc]ompila il form\s*</a>(?:(?!</p>).)*?</p>~sD',
        static fn(array $m): string => $m[0] . "\n" . '<p><a class="fvp-lead-cta fvp-contattami" href="'
            . htmlspecialchars(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8') . '">Contattami</a></p>',
        $html
    );
    return blogEditorAddWhatsapp($out);
}

/** Markdown articolo -> HTML. La foto locale con alt descrittivo è ammessa come nel repository. */
function blogEditorRenderBody(string $md): string
{
    // Tasto «Contattami» già nel Markdown del repository: preservalo come la foto.
    $md = preg_replace_callback(
        '~^<p><a class="fvp-lead-cta fvp-contattami" href="(/richiedi-consulenza/\?[^"<>]*)">Contattami</a></p>$~mD',
        static fn(array $m): string => 'TPSBTN-' . base64_encode($m[1]),
        $md
    );
    $md = preg_replace_callback(
        '~^<p><a class="fvp-whatsapp" href="https://wa\.me/393204715599"[^<>]*>.*</a></p>$~mD',
        static fn(array $m): string => 'TPSWA-' . base64_encode('1'),
        $md
    );
    $md = preg_replace_callback(
        '~^<img src="(/foto/[a-z0-9-]+\.webp)" width="([1-9][0-9]{0,3})" height="([1-9][0-9]{0,3})" alt="([^"<>]*)" decoding="async">$~mD',
        static fn(array $m): string => '<img src="' . $m[1] . '" width="' . $m[2] . '" height="' . $m[3] . '" alt="" decoding="async">' . "\n\n" . 'TPSALT-' . base64_encode($m[4]),
        $md
    );
    $html = TpsMarkdown::render((string)$md);
    $html = preg_replace_callback(
        '~<img src="(/foto/[a-z0-9-]+\.webp)" width="([1-9][0-9]{0,3})" height="([1-9][0-9]{0,3})" alt="" decoding="async">\s*<p>TPSALT-([A-Za-z0-9+/=]+)</p>~D',
        static fn(array $m): string => '<img src="' . $m[1] . '" width="' . $m[2] . '" height="' . $m[3] . '" alt="' . htmlspecialchars((string)base64_decode($m[4]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" decoding="async">',
        $html
    );
    $html = preg_replace_callback(
        '~<p>TPSBTN-([A-Za-z0-9+/=]+)</p>~D',
        static fn(array $m): string => '<p><a class="fvp-lead-cta fvp-contattami" href="'
            . htmlspecialchars((string)base64_decode($m[1]), ENT_QUOTES, 'UTF-8') . '">Contattami</a></p>',
        (string)$html
    );
    $html = preg_replace_callback(
        '~<p>TPSWA-[A-Za-z0-9+/=]+</p>~D',
        static fn(array $m): string => blogEditorWhatsappLink(),
        (string)$html
    );
    return blogEditorAddContattami((string)$html);
}

function blogEditorReplaceOnce(string $html, string $pattern, string $replacement, string $what): string
{
    $out = preg_replace($pattern, $replacement, $html, 1, $count);
    if ($out === null || $count !== 1) throw new RuntimeException('zona non trovata nella pagina: ' . $what);
    return $out;
}

/** Riscrive le zone stabili della pagina articolo. Slug/canonical invariati. */
function blogEditorPatchArticle(string $html, string $slug, array $f): string
{
    $title = htmlspecialchars($f['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $desc = htmlspecialchars($f['description'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $coverAbs = str_starts_with($f['cover'], 'https://') ? $f['cover'] : 'https://fotovoltaicopro.it' . $f['cover'];
    $html = blogEditorReplaceOnce($html, '~<title>[^<]*</title>~D', '<title>' . $title . ' | Fotovoltaico Pro</title>', 'titolo scheda');
    $html = blogEditorReplaceOnce($html, '~<meta name="description" content="[^"]*">~D', '<meta name="description" content="' . $desc . '">', 'meta description');
    $html = blogEditorReplaceOnce($html, '~<meta property="og:title" content="[^"]*">~D', '<meta property="og:title" content="' . $title . ' | Fotovoltaico Pro">', 'og:title');
    $html = blogEditorReplaceOnce($html, '~<meta property="og:description" content="[^"]*">~D', '<meta property="og:description" content="' . $desc . '">', 'og:description');
    $html = blogEditorReplaceOnce($html, '~<meta property="og:image" content="[^"]*">~D', '<meta property="og:image" content="' . htmlspecialchars($coverAbs, ENT_QUOTES, 'UTF-8') . '">', 'og:image');
    $html = blogEditorReplaceOnce($html, '~(<h1 data-tps-f="title"[^>]*>)[^<]*(</h1>)~D', '${1}' . $title . '${2}', 'titolo articolo');
    $html = blogEditorReplaceOnce($html, '~<time datetime="[^"]*"([^>]*)>[^<]*</time>~D', '<time datetime="' . $f['published'] . 'T00:00:00.000Z"${1}>' . blogEditorDateIt($f['published']) . '</time>', 'data articolo');
    // JSON-LD Article: headline, description, datePublished, dateModified.
    $done = false;
    $html = (string)preg_replace_callback('~<script type="application/ld\+json">(.*?)</script>~sD', static function (array $m) use ($f, &$done): string {
        $data = json_decode($m[1], true);
        if (!is_array($data)) return $m[0];
        foreach ($data as $i => $entry) {
            if (is_array($entry) && ($entry['@type'] ?? '') === 'Article') {
                $data[$i]['headline'] = $f['title'];
                $data[$i]['description'] = $f['description'];
                $data[$i]['datePublished'] = $f['published'] . 'T00:00:00.000Z';
                $data[$i]['dateModified'] = gmdate('Y-m-d') . 'T00:00:00.000Z';
                $done = true;
            }
        }
        return '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
    }, $html, 1);
    if (!$done) throw new RuntimeException('zona non trovata nella pagina: JSON-LD Article');
    // Corpo: zona data-tps-md="body" fino alla zona blocchi.
    $bodyHtml = blogEditorRenderBody($f['body']);
    // La copertina scelta vince sulla prima foto del corpo.
    if (preg_match('~<img src="[^"]+"~D', $bodyHtml)) {
        $bodyHtml = (string)preg_replace('~<img src="[^"]+"([^>]*?)alt="[^"]*"~D',
            '<img src="' . htmlspecialchars($f['cover'], ENT_QUOTES, 'UTF-8') . '"${1}alt="' . htmlspecialchars($f['cover_alt'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"', $bodyHtml, 1);
    } else {
        $bodyHtml = '<img src="' . htmlspecialchars($f['cover'], ENT_QUOTES, 'UTF-8') . '" width="720" height="450" alt="'
            . htmlspecialchars($f['cover_alt'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" decoding="async">' . "\n" . $bodyHtml;
    }
    $html = blogEditorReplaceOnce($html, '~(<div data-tps-md="body"[^>]*>).*?(</div><div data-tps-blocks=)~sD',
        '${1}' . str_replace(['\\', '$'], ['\\\\', '\\$'], $bodyHtml) . "\n" . '${2}', 'corpo articolo');
    if (!str_contains($html, 'rel="canonical" href="https://fotovoltaicopro.it/blog/' . $slug . '/"')) {
        throw new RuntimeException('canonical inatteso: pubblicazione annullata');
    }
    return $html;
}

/** Aggiorna la card dell'articolo nell'indice Blog (filtri inclusi). */
function blogEditorPatchIndex(string $html, string $slug, array $f): string
{
    if (!preg_match_all('~<article class="blog-card"[^>]*>.*?</article>~sD', $html, $cards, PREG_OFFSET_CAPTURE)) {
        throw new RuntimeException('card non trovate nell\'indice Blog');
    }
    foreach ($cards[0] as [$card, $offset]) {
        if (!str_contains($card, 'href="/blog/' . $slug . '/"')) continue;
        $title = htmlspecialchars($f['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $desc = htmlspecialchars($f['description'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $topic = htmlspecialchars($f['topic'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $text = htmlspecialchars(mb_strtolower($f['title'] . ' ' . $f['description'] . ' ' . $f['topic']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        [$year, $month] = [(int)substr($f['published'], 0, 4), (int)substr($f['published'], 5, 2)];
        $new = $card;
        $new = blogEditorReplaceOnce($new, '~data-year="[0-9]+"~D', 'data-year="' . $year . '"', 'card anno');
        $new = blogEditorReplaceOnce($new, '~data-month="[0-9]+"~D', 'data-month="' . $month . '"', 'card mese');
        $new = blogEditorReplaceOnce($new, '~data-topic="[^"]*"~D', 'data-topic="' . $topic . '"', 'card argomento');
        $new = blogEditorReplaceOnce($new, '~data-text="[^"]*"~D', 'data-text="' . $text . '"', 'card ricerca');
        $new = blogEditorReplaceOnce($new, '~<img src="[^"]+" alt="[^"]*"~D',
            '<img src="' . htmlspecialchars($f['cover'], ENT_QUOTES, 'UTF-8') . '" alt="' . htmlspecialchars($f['cover_alt'] !== '' ? $f['cover_alt'] : $f['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"', 'card foto');
        $new = blogEditorReplaceOnce($new, '~(<span class="blog-topic"[^>]*>)[^<]*(</span>)~D', '${1}' . $topic . '${2}', 'card etichetta argomento');
        $new = blogEditorReplaceOnce($new, '~<time datetime="[^"]*"([^>]*)>[^<]*</time>~D',
            '<time datetime="' . $f['published'] . 'T00:00:00.000Z"${1}>' . blogEditorDateIt($f['published']) . '</time>', 'card data');
        $new = blogEditorReplaceOnce($new, '~(<h2[^>]*><a href="/blog/' . preg_quote($slug, '~') . '/"[^>]*>)[^<]*(</a></h2>)~D', '${1}' . $title . '${2}', 'card titolo');
        $new = blogEditorReplaceOnce($new, '~(</h2>\s*<p[^>]*>)[^<]*(</p>)~D', '${1}' . $desc . '${2}', 'card descrizione');
        return substr($html, 0, $offset) . $new . substr($html, $offset + strlen($card));
    }
    throw new RuntimeException('card dell\'articolo non trovata nell\'indice Blog');
}

/**
 * Pubblica articolo + card indice con backup privato, scrittura atomica,
 * verifica marker e rollback. $root è la document root del sito.
 */
function blogEditorPublishFiles(string $root, string $privateDir, string $slug, array $f): void
{
    $articlePath = $root . '/blog/' . $slug . '/index.html';
    $indexPath = $root . '/blog/index.html';
    foreach ([$articlePath, $indexPath] as $p) {
        if (!is_file($p) || is_link($p)) throw new RuntimeException('file del sito non trovato: ' . basename(dirname($p)) . '/' . basename($p));
    }
    $articleOld = (string)file_get_contents($articlePath);
    $indexOld = (string)file_get_contents($indexPath);
    $articleNew = blogEditorPatchArticle($articleOld, $slug, $f);
    $indexNew = blogEditorPatchIndex($indexOld, $slug, $f);
    $backupDir = rtrim($privateDir, '/') . '/blog-editor-backup';
    if (!is_dir($backupDir) && !@mkdir($backupDir, 0700, true) && !is_dir($backupDir)) throw new RuntimeException('cartella di backup non creabile');
    $stamp = gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3));
    foreach ([[$articlePath, $articleOld, 'articolo'], [$indexPath, $indexOld, 'indice']] as [$path, $old, $name]) {
        if (file_put_contents($backupDir . '/' . $slug . '-' . $name . '-' . $stamp . '.html', $old) === false) {
            throw new RuntimeException('backup non riuscito: pubblicazione annullata');
        }
    }
    $write = static function (string $path, string $content): void {
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $content) === false || !@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('scrittura non riuscita: ' . basename($path));
        }
        @chmod($path, 0644);
    };
    try {
        $write($articlePath, $articleNew);
        $write($indexPath, $indexNew);
        $checkArticle = (string)file_get_contents($articlePath);
        $checkIndex = (string)file_get_contents($indexPath);
        if (!str_contains($checkArticle, '<h1 data-tps-f="title"') || !str_contains($checkArticle, htmlspecialchars($f['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
            || !str_contains($checkIndex, 'id="blog-filters"') || !str_contains($checkIndex, 'href="/blog/' . $slug . '/"')) {
            throw new RuntimeException('verifica post-pubblicazione non superata');
        }
    } catch (Throwable $e) {
        $write($articlePath, $articleOld);
        $write($indexPath, $indexOld);
        throw new RuntimeException('pubblicazione annullata e ripristinata: ' . $e->getMessage());
    }
}

/** Gestione POST dell'editor. CSRF già verificato dal chiamante. Ritorna l'avviso da mostrare. */
function blogEditorHandlePost(PDO $pdo, string $privateDir, array $account, string $action): string
{
    $slug = (string)($_POST['slug'] ?? '');
    $posts = blogEditorManifest();
    if (!isset($posts[$slug])) return 'Articolo non riconosciuto.';
    $role = (string)$account['role_id'];
    $username = (string)$account['username'];
    if ($action === 'blog_restore') {
        if (!roleAllows($role, 'posts.publish')) return 'Non hai il permesso di pubblicare.';
        if (($_POST['confirm'] ?? '') !== 'yes') return 'Conferma il ripristino per continuare.';
        $fields = blogEditorFields($posts[$slug], null);
        blogEditorPublishFiles(dirname(__DIR__), $privateDir, $slug, $fields);
        blogEditorSave($pdo, $slug, $fields, 'published', $username);
        auditEvent($pdo, 'blog_editor_restore', 'success');
        return 'Versione del repository ripristinata e pubblicata: ' . $fields['title'];
    }
    [$fields, $errors] = blogEditorValidate($_POST);
    if ($errors) return 'Controlla i campi: ' . implode(' ', $errors);
    if ($action === 'blog_preview') {
        $_SESSION['blog_preview'] = ['slug' => $slug, 'fields' => $fields];
        return 'Anteprima aggiornata qui sotto. Non è ancora salvata né pubblicata.';
    }
    if ($action === 'blog_save_draft') {
        if (!roleAllows($role, 'posts.manage') && !roleAllows($role, 'posts.draft')) return 'Non hai il permesso di salvare bozze.';
        blogEditorSave($pdo, $slug, $fields, 'draft', $username);
        auditEvent($pdo, 'blog_editor_draft', 'success');
        return 'Bozza salvata. Il sito pubblico non è cambiato.';
    }
    if ($action === 'blog_publish') {
        if (!roleAllows($role, 'posts.publish')) return 'Non hai il permesso di pubblicare.';
        blogEditorPublishFiles(dirname(__DIR__), $privateDir, $slug, $fields);
        blogEditorSave($pdo, $slug, $fields, 'published', $username);
        unset($_SESSION['blog_preview']);
        auditEvent($pdo, 'blog_editor_publish', 'success');
        return 'Pubblicato sul sito: articolo e card nell\'indice Blog aggiornati.';
    }
    return 'Operazione non riconosciuta.';
}

/** Pannello sezione Post: elenco articoli oppure modulo di modifica con anteprima. */
function blogEditorPanel(PDO $pdo, array $account): string
{
    $posts = blogEditorManifest();
    if (!$posts) return '<section class="panel"><h2>Editor Blog</h2><p>Manifesto articoli non disponibile: rigenerare backend/blog-editor-posts.php dal repository.</p></section>';
    $overrides = blogEditorOverrides($pdo);
    $notice = (string)($_SESSION['blog_notice'] ?? '');
    unset($_SESSION['blog_notice']);
    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $out = '<section class="panel"><h2>Editor Blog — modifica manuale dei post</h2>';
    if ($notice !== '') $out .= '<p role="status">' . $h($notice) . '</p>';
    $slug = (string)($_GET['post'] ?? '');
    if (!isset($posts[$slug])) {
        $out .= '<p>Scegli un articolo da modificare. La bozza si salva nel pannello senza toccare il sito; la pubblicazione aggiorna subito articolo e indice Blog, con backup e storico di ogni versione.</p>'
            . '<div class="audit-scroll"><table><thead><tr><th>Articolo</th><th>Data</th><th>Argomento</th><th>Stato</th><th>Azioni</th></tr></thead><tbody>';
        foreach ($posts as $s => $base) {
            $ov = $overrides[$s] ?? null;
            $f = blogEditorFields($base, $ov);
            $state = $ov === null ? 'Versione repository' : ($ov['status'] === 'published' ? 'Pubblicato da editor' : 'Bozza salvata') . ' · ' . $ov['updated_at'] . ' UTC · ' . $ov['updated_by'];
            $out .= '<tr><td>' . $h($f['title']) . '</td><td>' . $h(blogEditorDateIt($f['published'])) . '</td><td>' . $h($f['topic']) . '</td><td>' . $h($state) . '</td>'
                . '<td><a href="?section=posts&amp;post=' . $h($s) . '">Modifica</a> · <a href="/blog/' . $h($s) . '/" target="_blank" rel="noopener">Vedi sul sito</a></td></tr>';
        }
        return $out . '</tbody></table></div></section>';
    }
    $base = $posts[$slug];
    $preview = $_SESSION['blog_preview'] ?? null;
    $f = is_array($preview) && ($preview['slug'] ?? '') === $slug && is_array($preview['fields'] ?? null)
        ? blogEditorFields($base, ['fields' => $preview['fields']])
        : blogEditorFields($base, $overrides[$slug] ?? null);
    $topics = array_values(array_unique(array_map(static fn(array $p): string => (string)$p['topic'], $posts)));
    sort($topics);
    $canPublish = roleAllows((string)$account['role_id'], 'posts.publish');
    $out .= '<p><a href="?section=posts">← Tutti gli articoli</a> · <a href="/blog/' . $h($slug) . '/" target="_blank" rel="noopener">Vedi sul sito</a></p>'
        . '<form method="post"><input type="hidden" name="csrf" value="' . $h((string)$_SESSION['csrf']) . '"><input type="hidden" name="slug" value="' . $h($slug) . '">'
        . '<label>Titolo<input required name="title" maxlength="120" value="' . $h($f['title']) . '"></label>'
        . '<label>Descrizione (anteprima e Google, max 200 caratteri)<textarea required name="description" maxlength="200" rows="2">' . $h($f['description']) . '</textarea></label>'
        . '<label>Data di pubblicazione<input required type="date" name="published" value="' . $h($f['published']) . '"></label>'
        . '<label>Argomento<input required name="topic" maxlength="60" list="blog-topics" value="' . $h($f['topic']) . '"></label>'
        . '<datalist id="blog-topics">' . implode('', array_map(static fn(string $t): string => '<option value="' . $h($t) . '">', $topics)) . '</datalist>'
        . '<label>Foto di copertina (percorso /foto/nome.webp oppure URL https)<input required name="cover" maxlength="300" value="' . $h($f['cover']) . '"></label>'
        . '<label>Testo alternativo foto<input name="cover_alt" maxlength="200" value="' . $h($f['cover_alt']) . '"></label>'
        . '<label>Testo articolo (Markdown)<textarea required name="body" rows="20">' . $h($f['body']) . '</textarea></label>'
        . '<p>L\'indirizzo dell\'articolo non cambia. Nel testo: ## per i titoli, **grassetto**, [testo](/blog/...) per i collegamenti.</p>'
        . '<button name="action" value="blog_preview">Anteprima</button> '
        . '<button name="action" value="blog_save_draft">Salva bozza</button> '
        . ($canPublish ? '<button name="action" value="blog_publish">Pubblica sul sito</button>' : '<span>Il tuo ruolo può salvare bozze, non pubblicare.</span>')
        . '</form>';
    if ($canPublish) {
        $out .= '<form method="post"><input type="hidden" name="csrf" value="' . $h((string)$_SESSION['csrf']) . '"><input type="hidden" name="slug" value="' . $h($slug) . '">'
            . '<label><input type="checkbox" name="confirm" value="yes" required> Confermo il ripristino della versione del repository</label> '
            . '<button name="action" value="blog_restore">Ripristina e pubblica versione repository</button></form>';
    }
    $out .= '<h3>Anteprima</h3><article><p>' . $h($f['topic']) . ' · ' . $h(blogEditorDateIt($f['published'])) . '</p>'
        . '<h2>' . $h($f['title']) . '</h2><p><em>' . $h($f['description']) . '</em></p>'
        . blogEditorRenderBody($f['body']) . '</article></section>';
    return $out;
}
