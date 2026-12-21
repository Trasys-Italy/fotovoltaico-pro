import sharp from 'sharp';
import {mkdir,writeFile,readFile,copyFile} from 'node:fs/promises';
const photos = [
  {
    "name": "fvp-hero-approvata-v2",
    "id": 29512491
  },
  {
    "name": "moduli-fotovoltaici",
    "id": 9799739
  },
  {
    "name": "analisi-consumi",
    "id": 8441821
  },
  {
    "name": "dimensionamento",
    "id": 35691079
  },
  {
    "name": "ambiente",
    "id": 35501729
  },
  {
    "name": "investimenti",
    "id": 8730981
  },
  {
    "name": "installazione",
    "id": 14613940
  },
  {
    "name": "analisi-economica-v2",
    "id": 8068819
  },
  // Copertine blog aggiunte il 2026-12-19 (revisione editoriale):
  // una foto pertinente per articolo, licenza libera Pexels.
  { "name": "blog-accumulo", "id": 39057093, "crop": [0.24, 0.10, 0.60, 0.30] },
  { "name": "blog-preventivo", "id": 7688182 },
  { "name": "blog-carbon-footprint", "id": 9034223 },
  { "name": "blog-come-funziona", "id": 11645013 },
  { "name": "blog-risparmio", "id": 1267329 },
  { "name": "blog-analisi-economica", "id": 6930597 },
  // Copertina articolo profilo di consumo (2026-12-21), Pexels 8783541.
  { "name": "blog-profilo-consumo", "id": 8783541 }
];
await mkdir('public/foto',{recursive:true});
for (const [i,p] of photos.entries()) {
 const width=i===0?1200:720, height=i===0?931:450;
 const url='https://images.pexels.com/photos/'+p.id+'/pexels-photo-'+p.id+'.jpeg?auto=compress&cs=tinysrgb&w='+width;
 const input=i===0?await readFile('assets/fvp-hero-approvata.webp'):await (async()=>{const res=await fetch(url,{signal:AbortSignal.timeout(30000)});if(!res.ok) throw Error('Photo '+p.id+': HTTP '+res.status);return Buffer.from(await res.arrayBuffer());})();
 const budget=i===0?350000:180000;
 // Ritaglio opzionale in frazioni [left, top, width, height] della sorgente,
 // per escludere marchi di terzi presenti nella foto originale.
 let source=input;
 if (p.crop) {
  const meta=await sharp(input).metadata();
  const [cl,ct,cw,ch]=p.crop;
  source=await sharp(input).extract({
   left:Math.round(meta.width*cl), top:Math.round(meta.height*ct),
   width:Math.round(meta.width*cw), height:Math.round(meta.height*ch),
  }).toBuffer();
 }
 let buf;
 for(const scale of [1]) {
  for(const quality of [77,68,59,50,42,34,26,18]) {
   buf=await sharp(source).rotate().resize(Math.round(width*scale),Math.round(height*scale),{fit:'cover'}).webp({quality,effort:5}).toBuffer();
   if(buf.length<=budget) break;
  }
  if(buf.length<=budget) break;
 }
 if(buf.length>budget) throw Error('Image exceeds budget after adaptive compression: '+p.name);
 await writeFile('public/foto/'+p.name+'.webp',buf);
 console.log(p.name,buf.length);
 for(const w of (i===0?[480,800]:[360])) {
  const h=Math.round(w*height/width);
  const variant=await sharp(buf).resize(w,h).webp({quality:72}).toBuffer();
  if(variant.length>budget) throw Error('Variant exceeds budget: '+p.name);
  await writeFile('public/foto/'+p.name+'-'+w+'.webp',variant);
 }
}

// Preserve historical OG image and existing external references.
for (const suffix of ['', '-480', '-800']) {
  await copyFile('public/foto/fvp-hero-approvata-v2'+suffix+'.webp','public/foto/impianto-industriale'+suffix+'.webp');
}
