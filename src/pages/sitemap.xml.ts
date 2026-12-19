import type { APIRoute } from 'astro';
import { postsFor } from '@edomea/tps-theme/lib/content';
export const GET: APIRoute = async () => {
  const posts = (await postsFor('it')).filter(p => !p.draft);
  const day = (d: Date) => d.toISOString().slice(0, 10);
  const latest = posts.reduce((a, p) => (p.published > a ? p.published : a), new Date(0));
  const entries: [string, string?][] = [
    ['/'], ['/blog/', day(latest)], ['/configuratore/'], ['/privacy/'], ['/richiedi-consulenza/'], ['/seguici/'],
    ...posts.map(p => ['/blog/' + p.id + '/', day(p.published)] as [string, string]),
  ];
  const xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
    + entries.map(([path, lastmod]) => '<url><loc>https://fotovoltaicopro.it' + path + '</loc>' + (lastmod ? '<lastmod>' + lastmod + '</lastmod>' : '') + '</url>').join('')
    + '</urlset>';
  return new Response(xml, { headers: { 'Content-Type': 'application/xml; charset=utf-8' } });
};
