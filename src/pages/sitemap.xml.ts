import type { APIRoute } from 'astro';
import { postsFor } from '@edomea/tps-theme/lib/content';
export const GET: APIRoute = async () => {const paths=['/','/blog/','/configuratore/','/privacy/','/richiedi-consulenza/','/seguici/',...(await postsFor('it')).filter(p=>!p.draft).map(p=>'/blog/'+p.id+'/')];return new Response('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'+paths.map(p=>'<url><loc>https://fotovoltaicopro.it'+p+'</loc></url>').join('')+'</urlset>',{headers:{'Content-Type':'application/xml; charset=utf-8'}});};
