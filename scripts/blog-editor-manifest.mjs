#!/usr/bin/env node
// Genera backend/blog-editor-posts.php dai Markdown di src/content/blog:
// è la base dell'editor manuale nel pannello operativo (backend/blog-editor.php).
// Rigenerare quando cambiano gli articoli nel repository:
//   node scripts/blog-editor-manifest.mjs
// Le modifiche fatte dall'editor vivono nel database (override) e nella pagina
// statica pubblicata; questo manifesto resta la versione del repository.
import { readFileSync, writeFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

const root = new URL('..', import.meta.url).pathname;
const topics = JSON.parse(readFileSync(join(root, 'src/data/blog-topics.json'), 'utf8'));

const unquote = (v) => {
  v = v.trim();
  if ((v.startsWith('"') && v.endsWith('"')) || (v.startsWith("'") && v.endsWith("'"))) {
    try { return JSON.parse(v.replace(/^'/, '"').replace(/'$/, '"')); } catch { return v.slice(1, -1); }
  }
  return v;
};

const posts = readdirSync(join(root, 'src/content/blog'))
  .filter((f) => f.endsWith('.md'))
  .sort()
  .map((file) => {
    const slug = file.replace(/\.md$/, '');
    const raw = readFileSync(join(root, 'src/content/blog', file), 'utf8');
    const m = raw.match(/^---\n([\s\S]*?)\n---\n?([\s\S]*)$/);
    if (!m) throw new Error(`frontmatter mancante: ${file}`);
    const fm = {};
    for (const line of m[1].split('\n')) {
      const kv = line.match(/^([a-z_]+):\s*(.*)$/);
      if (kv) fm[kv[1]] = unquote(kv[2]);
    }
    const body = m[2].trim();
    const img = body.match(/<img\s+[^>]*src="([^"]+)"[^>]*>/);
    const cover = img ? img[1] : (topics.coverFallback[slug]?.src ?? topics.defaultCover);
    const coverAlt = img ? (img[0].match(/alt="([^"]*)"/)?.[1] ?? '') : (topics.coverFallback[slug]?.alt ?? '');
    return {
      slug,
      title: fm.title ?? slug,
      description: fm.description ?? '',
      published: (fm.published ?? '').slice(0, 10),
      author: fm.author ?? 'Redazione Fotovoltaico Pro',
      topic: topics.topics[slug] ?? topics.defaultTopic,
      cover,
      cover_alt: coverAlt,
      body,
    };
  })
  .sort((a, b) => b.published.localeCompare(a.published) || a.slug.localeCompare(b.slug));

const out = { generated_from: 'src/content/blog', posts };
// File PHP (non JSON): eseguito dal server, non leggibile via web.
const b64 = Buffer.from(JSON.stringify(out), 'utf8').toString('base64').replace(/.{1,100}/g, '$&\n');
writeFileSync(join(root, 'backend/blog-editor-posts.php'),
  `<?php\n// Generato da scripts/blog-editor-manifest.mjs dai Markdown di src/content/blog. Non modificare a mano.\nreturn json_decode(base64_decode(\n'${b64.replace(/\n/g, "' .\n'")}'), true);\n`);
console.log(`blog-editor-posts.php: ${posts.length} articoli`);
