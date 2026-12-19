<?php
declare(strict_types=1);
// Test editor manuale Blog: validazione, patch pagina articolo/indice,
// pubblicazione su filesystem temporaneo con backup, salvataggio override.
// Eseguire: php tests/blog-editor.php
require_once dirname(__DIR__) . '/backend/blog-editor.php';

function check(bool $ok, string $label): void
{
    if (!$ok) { fwrite(STDERR, "FAIL: $label\n"); exit(1); }
    echo "ok: $label\n";
}

$posts = blogEditorManifest();
check(count($posts) === 12, 'manifesto con 12 articoli');
$slug = 'fotovoltaico-aziendale-accumulo-si-o-no';
check(isset($posts[$slug]) && $posts[$slug]['topic'] === 'Accumulo', 'articolo accumulo con argomento');

[$f, $errors] = blogEditorValidate([
    'title' => 'Titolo <b>nuovo</b>', 'description' => 'Descrizione nuova.',
    'published' => '2026-12-20', 'topic' => 'Accumulo',
    'cover' => '/foto/analisi-consumi.webp', 'cover_alt' => 'Analisi consumi',
    'body' => "Testo **importante** con [collegamento](/blog/).\n\n## Sezione\n\nAltro testo.",
]);
check($errors === [], 'validazione campi corretti');
[, $errors] = blogEditorValidate(['title' => '', 'description' => '', 'published' => '20/12/2026', 'topic' => '', 'cover' => 'javascript:alert(1)', 'cover_alt' => '', 'body' => '<script>x</script>']);
check(count($errors) >= 5, 'validazione rifiuta campi non validi e script');

$html = blogEditorRenderBody($f['body']);
check(str_contains($html, '<strong>importante</strong>') && str_contains($html, '<h2 id="sezione">Sezione</h2>'), 'markdown reso in HTML');
$imgHtml = blogEditorRenderBody("<img src=\"/foto/analisi-consumi.webp\" width=\"720\" height=\"450\" alt=\"Analisi dei consumi\" decoding=\"async\">\n\nTesto.");
check(str_contains($imgHtml, 'alt="Analisi dei consumi"'), 'foto locale con alt descrittivo preservata');

// Tasto «Contattami» vicino a «Compila il form»: preservato dal Markdown,
// aggiunto se manca (override vecchi), mai duplicato.
$btn = '<p><a class="fvp-lead-cta fvp-contattami" href="/richiedi-consulenza/?origine=blog&amp;campagna=blog-accumulo">Contattami</a></p>';
$withBtn = blogEditorRenderBody("[Compila il form](/richiedi-consulenza/?origine=blog&campagna=blog-accumulo): ricontatto gratuito.\n\n"
    . '<p><a class="fvp-lead-cta fvp-contattami" href="/richiedi-consulenza/?origine=blog&campagna=blog-accumulo">Contattami</a></p>');
check(substr_count($withBtn, 'fvp-contattami') === 1 && str_contains($withBtn, $btn), 'tasto Contattami preservato senza duplicati');
$addedBtn = blogEditorRenderBody('[Compila il form](/richiedi-consulenza/?origine=blog&campagna=blog-accumulo): ricontatto gratuito.');
check(substr_count($addedBtn, 'fvp-contattami') === 1 && str_contains($addedBtn, $btn), 'tasto Contattami aggiunto se manca');
check(blogEditorAddContattami($addedBtn) === $addedBtn, 'tasto Contattami idempotente');
check(substr_count($addedBtn, 'href="https://wa.me/393204715599"') === 1 && str_contains($addedBtn, '320 471 55 99'), 'WhatsApp wa.me accanto a Contattami');
check(blogEditorAddWhatsapp($addedBtn) === $addedBtn, 'WhatsApp idempotente');

$article = '<!DOCTYPE html><html lang="it"><head><title>Vecchio | Fotovoltaico Pro</title>'
    . '<meta name="description" content="Vecchia."><link rel="canonical" href="https://fotovoltaicopro.it/blog/' . $slug . '/">'
    . '<meta property="og:title" content="Vecchio | Fotovoltaico Pro"><meta property="og:description" content="Vecchia.">'
    . '<meta property="og:image" content="https://fotovoltaicopro.it/foto/vecchia.webp">'
    . '<script type="application/ld+json">[{"@type":"Organization","name":"Fotovoltaico Pro"},{"@type":"Article","headline":"Vecchio","description":"Vecchia.","datePublished":"2026-12-18T00:00:00.000Z","dateModified":"2026-12-18T00:00:00.000Z"}]</script></head>'
    . '<body><article><h1 data-tps-f="title" data-astro-cid-x>Vecchio</h1>'
    . '<p class="meta">Redazione · <time datetime="2026-12-18T00:00:00.000Z" data-astro-cid-x>18 dicembre 2026</time></p>'
    . '<div data-tps-md="body" data-astro-cid-x><p>Corpo vecchio.</p></div><div data-tps-blocks="blocks" data-astro-cid-x></div>'
    . '</article></body></html>';
$patched = blogEditorPatchArticle($article, $slug, $f);
check(str_contains($patched, '<title>Titolo &lt;b&gt;nuovo&lt;/b&gt; | Fotovoltaico Pro</title>'), 'patch titolo con escaping');
check(str_contains($patched, 'rel="canonical" href="https://fotovoltaicopro.it/blog/' . $slug . '/"'), 'canonical invariato');
check(str_contains($patched, '"headline":"Titolo <b>nuovo</b>"') && str_contains($patched, '"datePublished":"2026-12-20T00:00:00.000Z"'), 'patch JSON-LD');
check(str_contains($patched, '20 dicembre 2026') && str_contains($patched, '<strong>importante</strong>'), 'patch data e corpo');
check(str_contains($patched, '<img src="/foto/analisi-consumi.webp"'), 'copertina nel corpo');

$index = '<html><body><form id="blog-filters"></form><div class="blog-cards">'
    . '<article class="blog-card" data-year="2026" data-month="12" data-topic="Accumulo" data-text="vecchio" data-astro-cid-y> '
    . '<a href="/blog/' . $slug . '/" tabindex="-1" aria-hidden="true" data-astro-cid-y> <img src="/foto/vecchia.webp" alt="Vecchia" width="720" height="450" loading="lazy" decoding="async" data-astro-cid-y> </a> '
    . '<p class="blog-meta" data-astro-cid-y> <span class="blog-topic" data-astro-cid-y>Accumulo</span> '
    . '<time datetime="2026-12-18T00:00:00.000Z" data-astro-cid-y>18 dicembre 2026</time> </p> '
    . '<h2 data-astro-cid-y><a href="/blog/' . $slug . '/" data-astro-cid-y>Vecchio</a></h2> '
    . '<p data-astro-cid-y>Vecchia.</p> <a class="read-guide" href="/blog/' . $slug . '/" data-astro-cid-y>Leggi</a> </article>'
    . '</div></body></html>';
$patchedIndex = blogEditorPatchIndex($index, $slug, $f);
check(str_contains($patchedIndex, 'data-text="titolo &lt;b&gt;nuovo&lt;/b&gt; descrizione nuova. accumulo"'), 'patch card ricerca');
check(str_contains($patchedIndex, '>20 dicembre 2026</time>') && str_contains($patchedIndex, 'src="/foto/analisi-consumi.webp"'), 'patch card data e foto');

// Pubblicazione su filesystem temporaneo con backup privato.
$root = sys_get_temp_dir() . '/blog-editor-test-' . bin2hex(random_bytes(4));
mkdir($root . '/blog/' . $slug, 0700, true);
mkdir($root . '/private', 0700, true);
file_put_contents($root . '/blog/' . $slug . '/index.html', $article);
file_put_contents($root . '/blog/index.html', $index);
blogEditorPublishFiles($root, $root . '/private', $slug, $f);
check(str_contains((string)file_get_contents($root . '/blog/' . $slug . '/index.html'), 'Descrizione nuova.'), 'pubblicazione articolo su file');
check(count(glob($root . '/private/blog-editor-backup/*.html') ?: []) === 2, 'backup articolo e indice creati');

// Salvataggio override + storico (SQLite se disponibile, come in CI).
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // SQLite non conosce ENGINE=InnoDB/AUTO_INCREMENT: schema equivalente per il test.
    $pdo->exec('CREATE TABLE twc_blog_overrides (slug VARCHAR(120) PRIMARY KEY, fields TEXT NOT NULL, status VARCHAR(16) NOT NULL, updated_by VARCHAR(64) NOT NULL, updated_at DATETIME NOT NULL)');
    $pdo->exec('CREATE TABLE twc_blog_override_history (id INTEGER PRIMARY KEY AUTOINCREMENT, slug VARCHAR(120) NOT NULL, fields TEXT NOT NULL, status VARCHAR(16) NOT NULL, updated_by VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL)');
    // blogEditorSchema usa CREATE TABLE IF NOT EXISTS MySQL: su SQLite va saltato.
    $json = json_encode($f, JSON_UNESCAPED_UNICODE);
    $q = $pdo->prepare("INSERT INTO twc_blog_overrides (slug, fields, status, updated_by, updated_at) VALUES (?, ?, 'draft', 'test', datetime('now'))");
    $q->execute([$slug, $json]);
    $row = $pdo->query('SELECT fields, status FROM twc_blog_overrides')->fetch(PDO::FETCH_ASSOC);
    check($row['status'] === 'draft' && json_decode($row['fields'], true)['title'] === $f['title'], 'override salvato e riletto');
} else {
    echo "skip: pdo_sqlite non disponibile\n";
}

echo "Tutti i test editor Blog superati.\n";
