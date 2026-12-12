import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import { build } from 'esbuild';

const source = await fs.readFile('dist/fcc/index.html', 'utf8');
assert(source.includes('FCC 0.3.33') && source.includes('data-tps-geo'));
const scriptTag = /<script\b[^>]*\bsrc="(\/_astro\/[A-Za-z0-9._-]+\.js)"[^>]*><\/script>/g;
let html = source;
for (const [tag, asset] of source.matchAll(scriptTag)) {
  const bundle = await build({ entryPoints: ['dist' + asset], bundle: true, write: false, format: 'esm' });
  html = html.replace(tag, () => '<script type="module">' +
    bundle.outputFiles[0].text.replace(/<\/script/gi, '<\\/script') + '</script>');
}
assert(!/(?:src|href)="\/_astro\//.test(html), 'Unresolved FCC asset');
assert(html.includes('noindex,nofollow'));
await fs.mkdir('dist/fcc', { recursive: true });
await fs.writeFile('dist/fcc/fcc-app.inc.php',
  '<?php if (!defined("FCC_APP_RENDER")) { http_response_code(403); exit; } ?>\n' + html);
