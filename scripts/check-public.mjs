import assert from 'node:assert/strict';
import {readFileSync, statSync} from 'node:fs';

const site = 'https://fotovoltaicopro.it';
const read = path => readFileSync('dist' + path, 'utf8');
const pages = [...read('/sitemap.xml').matchAll(/<loc>(.*?)<\/loc>/g)].map(m => m[1]);
assert.equal(new Set(pages).size, pages.length);
for (const path of ['/', '/configuratore/', '/blog/', '/richiedi-consulenza/', '/privacy/'])
  assert(pages.includes(site + path), path);
assert(read('/robots.txt').includes('Sitemap: ' + site + '/sitemap.xml'));

function check(ref, base) {
  const {origin, pathname} = new URL(ref, base);
  if (origin !== site) return;
  const file = pathname === '/fcc/index.php' ? 'fcc-runtime/index.php'
    : 'dist' + pathname + (pathname.endsWith('/') ? 'index.html' : '');
  const info = statSync(file, {throwIfNoEntry:false});
  assert(info?.isFile() && info.size, base + ' → ' + ref);
}
for (const url of pages) {
  assert(url.startsWith(site + '/') && url.endsWith('/') && !url.startsWith(site + '/fcc/'), url);
  const html = read(new URL(url).pathname + 'index.html');
  assert(html.includes('rel="canonical" href="' + url + '"'), url);
  for (const match of html.matchAll(/\s(?:href|src)="([^"]+)"|property="og:image" content="([^"]+)"/g))
    check(match[1] || match[2], url);
}
for (const icon of JSON.parse(read('/site.webmanifest')).icons) check(icon.src, site);
console.log(pages.length + ' public pages checked');
