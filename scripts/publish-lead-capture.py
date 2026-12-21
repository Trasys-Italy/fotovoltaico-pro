"""Install only the Lead Capture overlay over the existing production FTPS account.

The workspaces overlay also installs the SMM Meta plugin, sync worker,
minimal native-lead validation, the read-only Analytics/SEO API for Muse
(key visible in the SEO Manager panel box, PR #99; deploy retry after FTPS failure)
and the manual Blog editor in the operational panel, Post section
(blog editorial revision and covers, PR #98), the SEO Manager plugin
(API key copy box, PR #99) and the Authorization passthrough .htaccess
for the read-only Analytics API on cPanel PHP-FPM (PR #101) and the
«Contattami» button next to every «Compila il form» link (PR #103),
also preserved by the manual Blog editor on article republish
(retry after unverified live state), plus SEO health/indexing fixes and
the Foto plugin fix button with pre-enabled Google auto-correction (PR #104,
workspaces overlay publish), plus WhatsApp 320 471 55 99 (wa.me) next to
«Contattami» and in the footer social list; site stays Italian only
(hreflang it, English later) (PR #106, Antonio 2026-12-19 22:02), also in the body of
richiedi-consulenza next to the form (PR #108, Antonio 2026-12-19 23:14),
plus the thin-content deepening approved by Antonio (PR #110,
2026-12-21; publish trigger).
"""
import hashlib
import io
import json
import os
import re
import ssl
import socket
import sys
import subprocess
from tempfile import TemporaryDirectory
from ftplib import FTP_TLS, error_perm
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import HTTPRedirectHandler, build_opener, urlopen

HOST = "fotovoltaicopro.it"
VERSION = "lead-1.0"


def live(path):
    with urlopen(f"https://{HOST}/{path}?release={os.environ['GITHUB_RUN_ID']}", timeout=25) as response:
        return response.read()


def add_editorial_navigation(page, css, name):
    link = b'<li><a href="/richiedi-consulenza/?origine=topbar">Richiedi una consulenza</a></li>'
    href = b'/richiedi-consulenza/?origine=topbar'
    if href in page:
        # La CTA è già nella nav del tema (tps.config): non iniettarne una
        # seconda. Rimuovi eventuali duplicati iniettati in pubblicazioni
        # precedenti, tenendo la CTA originale del tema (PR #93).
        if page.count(href) > 1 and link in page:
            page = page.replace(link, b"", 1)
        return page
    page, count = re.subn(
        rb'(<nav\b[^>]*id="menu-principale"[^>]*>\s*<ul\b[^>]*>.*?)(</ul>)',
        lambda match: match[1] + link + match[2], page, count=1, flags=re.S,
    )
    if count != 1 or page.count(b"</head>") != 1:
        raise ValueError("Unexpected navigation markup in " + name)
    return page.replace(b"</head>", b"<style>" + css + b"</style></head>", 1)


COMPILA_FORM = re.compile(
    rb'<p\b[^>]*>(?:(?!</p>).)*?<a\b[^>]*href="(?P<href>/richiedi-consulenza/[^"]*)"[^>]*>'
    rb'\s*[Cc]ompila il form\s*</a>(?:(?!</p>).)*?</p>',
    re.S,
)


def add_contattami_button(page, name):
    """Tasto «Contattami» vicino a ogni link «Compila il form» (Antonio 2026-12-19).

    Idempotente: se dopo il paragrafo c'e' gia' un tasto fvp-contattami prima
    del prossimo «Compila il form», non duplica. Serve anche alle pagine
    articolo live preservate, che non vengono rigenerate dalla build.
    """
    matches = list(COMPILA_FORM.finditer(page))
    if not matches:
        return page
    out = []
    cursor = 0
    for index, match in enumerate(matches):
        following_end = matches[index + 1].start() if index + 1 < len(matches) else len(page)
        out.append(page[cursor:match.end()])
        if b"fvp-contattami" not in page[match.end():following_end]:
            button = (b'\n<p><a class="fvp-lead-cta fvp-contattami" href="' + match.group("href")
                      + b'">Contattami</a></p>')
            out.append(button)
        cursor = match.end()
    out.append(page[cursor:])
    return b"".join(out)



WHATSAPP_HREF = b"https://wa.me/393204715599"
WHATSAPP_SVG = (b'<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="20" height="20" '
                b'fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" '
                b'stroke-linejoin="round"><path d="M20.5 11.6a8.6 8.6 0 0 1-12.8 7.5L3 20.5l1.4-4.6'
                b'a8.6 8.6 0 1 1 16.1-4.3Z"/><path d="M8 7.6c-.7.4-.9 1.4-.6 2.4 1 3.2 3.6 5.3 6.6 '
                b'5.8 1.1.2 2-.4 2.3-1.3l-2.5-1.6-1.1 1c-1.7-.7-2.8-1.8-3.5-3.4l.8-1.1-1.2-2Z"/></svg>')
WHATSAPP_LINK = (b'<a class="fvp-whatsapp" href="' + WHATSAPP_HREF + b'" target="_blank" rel="noopener" '
                 b'aria-label="Scrivici su WhatsApp al numero 320 471 55 99">' + WHATSAPP_SVG +
                 b'<span>WhatsApp <strong>320 471 55 99</strong></span></a>')
CONTATTAMI_P = re.compile(rb'<p\b[^>]*>\s*<a\b[^>]*class="[^"]*fvp-contattami[^"]*"[^>]*>Contattami</a>\s*</p>')


def add_whatsapp_link(page, name):
    """WhatsApp 320 471 55 99 (Antonio 2026-12-19): icona cliccabile wa.me.

    Vicino al tasto «Contattami» quando c'e'; altrimenti nella lista social
    del footer. Idempotente: se wa.me e' gia' in pagina non duplica.
    Eccezione richiedi-consulenza (Antonio 2026-12-19 23:14): il numero va
    anche nel corpo pagina vicino al form, quindi con una sola occorrenza
    (quella nel corpo, dal sorgente) si aggiunge comunque quella nel footer.
    """
    if name == "blog/valore-tetto-profilo-di-consumo/index.html":
        # Articolo approvato da Antonio con CTA unica al form, senza WhatsApp.
        return page
    if name == "richiedi-consulenza/index.html":
        if page.count(WHATSAPP_HREF) >= 2:
            return page
        page, count = re.subn(rb'(<ul\b[^>]*class="[^"]*up-social[^"]*"[^>]*>)',
                              lambda m: m.group(1) + b"<li>" + WHATSAPP_LINK + b"</li>", page, count=1)
        return page
    if WHATSAPP_HREF in page:
        return page
    page, count = CONTATTAMI_P.subn(lambda m: m.group(0) + b"\n<p>" + WHATSAPP_LINK + b"</p>", page, count=1)
    if count:
        return page
    page, count = re.subn(rb'(<ul\b[^>]*class="[^"]*up-social[^"]*"[^>]*>)',
                          lambda m: m.group(1) + b"<li>" + WHATSAPP_LINK + b"</li>", page, count=1)
    return page


def ensure_lead_css(page, css, name):
    """Stili Contattami/WhatsApp in pagina anche se la nav li ha gia' (PR #93)."""
    if (b"fvp-contattami" in page or b"fvp-whatsapp" in page) and b".fvp-whatsapp" not in page \
            and page.count(b"</head>") == 1:
        return page.replace(b"</head>", b"<style>" + css + b"</style></head>", 1)
    return page

HTACCESS_MARKER = b"# BEGIN FVP analytics Authorization passthrough"


def merge_backend_htaccess(existing, block):
    """Unisce il blocco Authorization passthrough all'.htaccess live.

    Non sovrascrive mai regole esistenti in produzione (handler PHP cPanel,
    sicurezza backend): se il blocco c'e' gia', il file live resta com'e'.
    """
    if existing is None:
        return block
    if HTACCESS_MARKER in existing:
        return existing
    separator = b"" if existing.endswith(b"\n") else b"\n"
    return existing + separator + b"\n" + block


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def verify_workspace(area):
    opener = build_opener(NoRedirect())
    try:
        opener.open(f"https://{HOST}/{area}/?release={os.environ['GITHUB_RUN_ID']}", timeout=25).close()
    except HTTPError as error:
        with error:
            if (error.code == 303 and error.headers.get("Location") == f"/backend/?ritorno={area}"
                    and "no-store" in error.headers.get("Cache-Control", "")
                    and "noindex" in error.headers.get("X-Robots-Tag", "")):
                return
    raise RuntimeError(f"Anonymous access gate failed for /{area}/")


def install(root, form_only=False, workspaces=False, funnels=False, catalog=False, notifications=False, staff_smtp=False, smm_meta=False):
    host, user = os.environ["FTP_SERVER"], os.environ["FTP_USERNAME"]
    if (host, user) != ("ns800.seeoux.com", f"deploy-production@{HOST}"):
        raise ValueError("Unexpected production FTPS destination")

    added_pages = ["richiedi-consulenza/index.html", "seguici/index.html"]
    blog = ["blog/index.html", *sorted(path.relative_to(root).as_posix() for path in (root / "blog").glob("*/index.html"))]
    pages = ["privacy/index.html", "configuratore/index.html", *blog, "sitemap.xml", "index.html"]
    if form_only:
        blog = []
        pages = []
    backend = [f"backend/lead-capture/{name}.php" for name in ("core", "bootstrap", "delivery", "worker", "submit")]
    files = sorted((root / "_astro").glob("*"))
    assets = [path.relative_to(root).as_posix() for path in files if path.is_file()]
    # Foto del sito (copertine blog incluse): senza questo passaggio le nuove
    # immagini in dist/foto non raggiungono la produzione.
    assets += [path.relative_to(root).as_posix()
               for path in sorted((root / "foto").glob("*.webp")) if path.is_file()]
    directories = ("backend/lead-capture", "richiedi-consulenza", "seguici", "blog", "foto",
                   *(name.rsplit("/", 1)[0] for name in blog if name != "blog/index.html"))
    if workspaces or funnels:
        directories = ("tcrm", "smm", "backend/content")
        blog, pages, assets, added_pages = [], [], [], []
        backend = [
            "backend/operational-workspaces.php", "backend/operational-workspace-view.php",
            "backend/operational-workspaces.css", "backend/rbac-core.php",
            "backend/operational-view.php", "backend/operational-auth.php",
            "backend/index.php", "tcrm/index.php", "smm/index.php",
            # Editor manuale Blog nel pannello operativo (sezione Post):
            # manifesto articoli dal repository + renderer Markdown del Core.
            "backend/blog-editor.php", "backend/blog-editor-posts.php",
            # Sovrascrive la copia JSON della prima pubblicazione (contenuti pubblici, non piu usata).
            "backend/blog-editor-posts.json",
            "backend/content/content-markdown.php",
        ]
        if workspaces:
            # Include la dashboard SMM Meta: plugin e worker di sincronizzazione.
            # La configurazione privata meta-smm.json resta fuori da qui.
            plugin_root = root / "backend/plugins/tps-smm"
            if not (plugin_root / ".twc-files.json").is_file():
                raise RuntimeError("SMM plugin integrity manifest missing")
            plugin_assets = [path.relative_to(root).as_posix() for path in sorted(plugin_root.rglob("*")) if path.is_file()]
            # Include anche il plugin SEO Manager: senza, il pannello tecnico
            # in produzione resta alla versione vecchia (chiave API solo nel
            # notice generico, niente campo/pulsante Copia: PR #99 mai arrivata).
            seo_root = root / "backend/plugins/tps-seo-manager"
            if not (seo_root / ".twc-files.json").is_file():
                raise RuntimeError("SEO Manager plugin integrity manifest missing")
            seo_assets = [path.relative_to(root).as_posix() for path in sorted(seo_root.rglob("*")) if path.is_file()]
            panels = (seo_root / "src/panels.php").read_bytes()
            if b"Copia la chiave" not in panels or b"Chiave API da copiare ora" not in panels:
                raise RuntimeError("SEO Manager panel in package lacks the API key copy box")
            # Include anche il plugin Foto: senza, il pannello tecnico non ha
            # il pulsante «Correggi errore» né la correzione automatica Google.
            img_root = root / "backend/plugins/tps-image-optimizer"
            if not (img_root / ".twc-files.json").is_file():
                raise RuntimeError("Image Optimizer plugin integrity manifest missing")
            img_assets = [path.relative_to(root).as_posix() for path in sorted(img_root.rglob("*")) if path.is_file()]
            img_panels = (img_root / "src/panels.php").read_bytes()
            if b"Correggi errore" not in img_panels or b"Correzione automatica" not in img_panels:
                raise RuntimeError("Image Optimizer panel in package lacks the fix button / auto-fix")
            if not (img_root / "src/Fixer.php").is_file():
                raise RuntimeError("Image Optimizer package lacks Fixer.php")
            plugin_assets = [*plugin_assets, *seo_assets, *img_assets, "backend/image-variants.php"]
            directories = tuple(dict.fromkeys([*directories, "backend/tools",
                                               *[str(Path(name).parent) for name in plugin_assets]]))
            backend = sorted([*backend, *plugin_assets, "backend/tools/smm-meta-sync.php",
                             "backend/lead-capture/core.php",
                             # API di lettura Analytics/SEO per Muse (sola lettura,
                             # chiave privata fuori dal webroot: docs/analytics-readonly-api.md).
                             "backend/analytics-api.php", "backend/analytics-api-core.php",
                             "backend/tools/analytics-api-key.php",
                             # Passthrough Authorization per PHP-FPM/CGI cPanel:
                             # unito in pubblicazione all'.htaccess live.
                             "backend/.htaccess"],
                             key=lambda name: name.endswith("/twc-plugin.json"))
    if funnels:
        directories = ()
        backend = [
            "backend/lead-capture/core.php", "backend/operational-lead-import.php",
            "backend/operational-workspaces.css", "backend/operational-workspace-view.php",
            "backend/operational-workspaces.php",
        ]
    if catalog:
        directories = ("backend/plugins/tps-tcrm", "backend/plugins/tps-smm")
        blog, pages, assets, added_pages, backend = [], [], [], [], []
        plugin_assets = []
        for directory in directories:
            plugin_root = root / directory
            if not (plugin_root / ".twc-files.json").is_file():
                raise RuntimeError("Plugin integrity manifest missing for " + directory)
            plugin_assets.extend(path.relative_to(root).as_posix() for path in sorted(plugin_root.rglob("*")) if path.is_file())
        directories = tuple(dict.fromkeys([*directories, *[str(Path(name).parent) for name in plugin_assets]]))
        backend = sorted(plugin_assets, key=lambda name: name.endswith("/twc-plugin.json"))
    if notifications:
        directories = ()
        blog, pages, assets, added_pages = [], [], [], []
        backend += ["backend/operational-workspaces.php", "backend/operational-workspace-view.php"]
        backend += sorted(path.relative_to(root).as_posix()
                          for path in (root / "backend/plugins/tps-tcrm").rglob("*") if path.is_file())
        if "backend/plugins/tps-tcrm/.twc-files.json" not in backend:
            raise RuntimeError("TCRM integrity manifest missing")
    if staff_smtp:
        directories = ()
        blog, pages, assets, added_pages = [], [], [], []
        backend = ["backend/smtp-core.php", "backend/staff-management.php"]
    if smm_meta:
        # Dashboard SMM Meta: plugin, worker CLI e CSS. La configurazione
        # privata meta-smm.json non transita mai da qui: resta fuori dal
        # webroot e fuori dal repository.
        blog, pages, assets, added_pages = [], [], [], []
        plugin_root = root / "backend/plugins/tps-smm"
        if not (plugin_root / ".twc-files.json").is_file():
            raise RuntimeError("SMM plugin integrity manifest missing")
        plugin_assets = [path.relative_to(root).as_posix() for path in sorted(plugin_root.rglob("*")) if path.is_file()]
        directories = tuple(dict.fromkeys(["backend/tools", *[str(Path(name).parent) for name in plugin_assets]]))
        backend = sorted([*plugin_assets, "backend/tools/smm-meta-sync.php",
                          "backend/operational-workspaces.css"],
                         key=lambda name: name.endswith("/twc-plugin.json"))
    changes = {name: (root / name).read_bytes() for name in [*assets, *backend, *added_pages, *pages]}
    if workspaces:
        for name in ("backend/operational-workspace-view.php", "backend/operational-workspaces.php", "smm/index.php", "tcrm/index.php"):
            source = Path(name) if name.startswith("backend/") else Path("public") / name
            if changes[name] != source.read_bytes():
                raise RuntimeError(f"Workspace package differs from tested source: {name}")
    if not (workspaces or funnels or catalog or notifications or staff_smtp or smm_meta) and not form_only and (b'fvp-home-20261208' not in changes["index.html"] or b'Come leggere la stima del risparmio' not in changes["configuratore/index.html"]):
        raise ValueError("Homepage or calculator regression in package")

    with FTP_TLS(context=ssl.create_default_context(), timeout=30) as ftp:
        try:
            ftp.connect(host)
        except socket.gaierror:
            if not (notifications or staff_smtp):
                raise
            ftp.connect("46.254.34.89")
            # Preserve SNI and verify the configured hostname before login.
            ftp.host = host
        ftp.auth()
        ftp.login(user, os.environ["FTP_PASSWORD"])
        ftp.prot_p()

        def read(name, optional=False):
            result = io.BytesIO()
            try:
                ftp.retrbinary("RETR " + name, result.write)
            except error_perm as error:
                if optional and str(error).startswith("550 "):
                    return None
                raise
            return result.getvalue()

        for directory in directories:
            try:
                ftp.mkd(directory)
            except error_perm:
                saved = ftp.pwd()
                ftp.cwd(directory)
                ftp.cwd(saved)

        def replace(name, value):
            temp = name + ".lead-" + os.environ["GITHUB_RUN_ID"]
            try:
                ftp.storbinary("STOR " + temp, io.BytesIO(value))
                if read(temp) != value:
                    raise RuntimeError("FTPS readback mismatch for " + name)
                ftp.rename(temp, name)
            except Exception:
                try:
                    ftp.delete(temp)
                except error_perm:
                    pass
                raise

        backup = {name: read(name, (name not in pages or name.startswith("blog/")) and not staff_smtp) for name in changes}
        if workspaces and "backend/.htaccess" in changes:
            changes["backend/.htaccess"] = merge_backend_htaccess(
                backup["backend/.htaccess"], changes["backend/.htaccess"])
        if not (workspaces or funnels or catalog or notifications or staff_smtp or smm_meta) and not form_only and b'fvp-home-20261208' not in backup["index.html"]:
            raise ValueError("Unexpected live homepage version")
        if notifications:
            expected_legacy = {'backend/operational-workspaces.php': 'f24d578b9cf735079b8bc59864990ac92e967af0e1dda32ac0407eb40867b03b', 'backend/operational-workspace-view.php': '29e48d4052c9ab9d1dff217d94398d91abffdbcd376b9f40100e9a20610c35e4'}
            previous = {name: backup[name] for name in expected_legacy}
            gateway = "backend/operational-workspaces.php"
            template = "backend/operational-workspace-view.php"
            native_before = changes[gateway].replace(b"'/lead-capture/delivery.php'", b"'/lead-capture/core.php'")
            if previous[gateway] in (native_before, changes[gateway]) and previous[template] == changes[template]:
                # Use the packaged native gateway and the updated plugin.
                pass
            elif all(value is not None and hashlib.sha256(value).hexdigest() == expected_legacy[name]
                     for name, value in previous.items()):
                patch = Path("scripts/fvp-notifications-legacy.patch").resolve()
                with TemporaryDirectory() as work:
                    for name, value in previous.items():
                        path = Path(work) / name
                        path.parent.mkdir(parents=True, exist_ok=True)
                        path.write_bytes(value)
                    subprocess.run(["patch", "--batch", "--fuzz=0", "-p1", "-i", str(patch)], cwd=work, check=True)
                    for name in previous:
                        path = Path(work) / name
                        subprocess.run(["php", "-l", str(path)], check=True)
                        changes[name] = path.read_bytes()
            else:
                raise RuntimeError("Unrecognised live CRM gateway; no files changed")
        # Keep editorial content already published from the TPS editor for
        # existing articles; the index and articles not live yet come from
        # the verified build so new posts are listed and reachable.
        # Eccezione (approfondimento thin 2026-12-21, contenuti approvati da
        # Antonio prima della pubblicazione): per gli slug in
        # REPO_ARTICLE_SLUGS vince la versione del repository, altrimenti
        # l'approfondimento non arriverebbe mai online. Gli override
        # dell'editor per questi articoli vengono sostituiti.
        REPO_ARTICLE_SLUGS = {
            "5-domande-prima-di-un-preventivo-fotovoltaico",
            "ambiente-e-decarbonizzazione",
            "aspetti-tecnici-e-realizzazione",
            "carbon-footprint-esg",
            "come-funziona-il-fotovoltaico",
            "fotovoltaico-50-kwp-capannone",
            "fotovoltaico-aziendale-accumulo-si-o-no",
            "fotovoltaico-aziendale-prima-capisci-poi-scegli",
            "incentivi-e-investimenti",
            "risparmio-e-autoconsumo",
            "scegliere-impianto",
        }
        css = Path("src/styles/lead-capture.css").read_bytes()
        for name in blog:
            slug = name.removeprefix("blog/").removesuffix("/index.html")
            if backup[name] is not None and name != "blog/index.html" and slug not in REPO_ARTICLE_SLUGS:
                changes[name] = add_editorial_navigation(backup[name], css, name)
            else:
                changes[name] = add_editorial_navigation(changes[name], css, name)
        # Tasto «Contattami» vicino a «Compila il form» su tutte le pagine
        # HTML pubblicate (home, blog, articoli preservati, Seguici, ecc.).
        for name in [*pages, *added_pages]:
            if name.endswith(".html"):
                changes[name] = add_contattami_button(changes[name], name)
                changes[name] = add_whatsapp_link(changes[name], name)
                changes[name] = ensure_lead_css(changes[name], css, name)
        touched = []
        try:
            for name, value in changes.items():
                if backup[name] == value:
                    continue
                # Solo gli asset _astro con hash devono essere nuovi: le foto
                # in foto/ hanno nomi stabili e vanno aggiornate se cambiano.
                if name.startswith("_astro/") and backup[name] is not None:
                    raise ValueError("Unexpected existing hashed asset " + name)
                replace(name, value)
                touched.append(name)
                if read(name) != value:
                    raise RuntimeError("FTPS verification failed for " + name)
                if not (workspaces or funnels or catalog or notifications or staff_smtp or smm_meta) and name == backend[-1]:
                    readiness = json.loads(live(name))
                    if readiness.get("noticeVersion") != VERSION or not readiness.get("csrf"):
                        raise RuntimeError("Lead Capture storage readiness failed")
            public_checks = [
                ("", b"origine=homepage"), ("privacy/", b'id="lead-capture"'),
                ("configuratore/", b"origine=fcc"), ("richiedi-consulenza/", b'id="lead-form"'),
                ("sitemap.xml", b"richiedi-consulenza/"), ("blog/", b"origine=topbar"),
                # Indice blog nuovo (PR #91): titolo, filtri e foto card devono
                # essere live, altrimenti la pubblicazione non è andata a buon fine.
                # Nota: il trigger di pubblicazione deve toccare un path del
                # workflow, un commit vuoto non fa partire la run.
                ("blog/", b"<title>Blog fotovoltaico aziendale | Fotovoltaico Pro</title>"),
                ("blog/", b'id="blog-filters"'), ("blog/", b'id="filter-year"'),
                ("blog/", b'class="blog-cards"'), ("blog/", b'class="blog-card"'),
                # Tasto «Contattami» vicino a «Compila il form» (2026-12-19).
                # Marker sul tasto, non sul parametro campagna: le pagine
                # articolo live preservate hanno href reali diversi da quelli
                # del repository (es. campagna=<slug> sull'accumulo,
                # campagna=seguici su Seguici) e l'iniezione copia l'href
                # esistente; pretendere i valori del repository faceva
                # fallire il check HTTP e scattare il rollback di tutto.
                ("blog/", b'fvp-contattami" href="/richiedi-consulenza/'),
                ("seguici/", b'fvp-contattami" href="/richiedi-consulenza/'),
                ("blog/fotovoltaico-aziendale-prima-capisci-poi-scegli/", b'fvp-contattami" href="/richiedi-consulenza/'),
                ("blog/5-domande-prima-di-un-preventivo-fotovoltaico/", b'fvp-contattami" href="/richiedi-consulenza/'),
                ("blog/fotovoltaico-aziendale-accumulo-si-o-no/", b'fvp-contattami" href="/richiedi-consulenza/'),
                # WhatsApp 320 471 55 99 cliccabile wa.me (Antonio 2026-12-19).
                ("", b'href="https://wa.me/393204715599"'),
                ("blog/", b'href="https://wa.me/393204715599"'),
                ("seguici/", b'href="https://wa.me/393204715599"'),
                ("configuratore/", b'href="https://wa.me/393204715599"'),
                ("blog/fotovoltaico-aziendale-prima-capisci-poi-scegli/", b'href="https://wa.me/393204715599"'),
                ("blog/5-domande-prima-di-un-preventivo-fotovoltaico/", b'href="https://wa.me/393204715599"'),
                ("blog/fotovoltaico-aziendale-accumulo-si-o-no/", b'href="https://wa.me/393204715599"'),
                # WhatsApp anche nel corpo di richiedi-consulenza, vicino al
                # form, non solo nel footer (Antonio 2026-12-19 23:14).
                ("richiedi-consulenza/", b'fvp-whatsapp-consulenza" href="https://wa.me/393204715599"'),
                # Articolo profilo di consumo approvato e pubblicato il 2026-12-21.
                ("blog/", b'/blog/valore-tetto-profilo-di-consumo/'),
                ("blog/", b'/foto/blog-profilo-consumo.webp'),
                ("blog/valore-tetto-profilo-di-consumo/", "Il valore del tetto sta nel profilo di consumo".encode()),
                ("blog/valore-tetto-profilo-di-consumo/", b'campagna=blog-profilo-consumo'),
                ("sitemap.xml", b'https://fotovoltaicopro.it/blog/valore-tetto-profilo-di-consumo/'),
            ]
            if form_only:
                public_checks = [("richiedi-consulenza/", b'id="lead-form"')]
            if workspaces or funnels:
                public_checks = []
                for area in ("tcrm", "smm"):
                    verify_workspace(area)
            if notifications:
                verify_workspace("tcrm")
                readiness = json.loads(live("backend/lead-capture/submit.php"))
                if readiness.get("noticeVersion") != VERSION or not readiness.get("csrf"):
                    raise RuntimeError("Lead Capture storage readiness failed")
                public_checks = []
            if staff_smtp:
                public_checks = [("backend/", b'name="csrf"')]
            if catalog:
                public_checks = [("backend/", b'name="csrf"')]
            if smm_meta:
                public_checks = []
                verify_workspace("smm")
            if funnels:
                readiness = json.loads(live("backend/lead-capture/submit.php"))
                if readiness.get("noticeVersion") != VERSION or not readiness.get("csrf"):
                    raise RuntimeError("Lead Capture storage readiness failed")
            for path, marker in public_checks:
                if marker not in live(path):
                    raise RuntimeError("Production HTTP check failed for /" + path)
        except Exception:
            for name in reversed(touched):
                try:
                    if backup[name] is None:
                        ftp.delete(name)
                    else:
                        replace(name, backup[name])
                except Exception:
                    print("::error::Rollback failed for " + name, file=sys.stderr)
            raise
    print("Production overlay and HTTP checks passed.")


if __name__ == "__main__":
    install(Path(sys.argv[1]), form_only="--form-only" in sys.argv[2:], workspaces="--workspaces" in sys.argv[2:], funnels="--funnels" in sys.argv[2:], catalog="--plugin-catalog" in sys.argv[2:], notifications="--notifications" in sys.argv[2:], staff_smtp="--staff-smtp" in sys.argv[2:], smm_meta="--smm-meta" in sys.argv[2:])
