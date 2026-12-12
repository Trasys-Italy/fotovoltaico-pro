import fs from 'node:fs';
import assert from 'node:assert/strict';
const raw=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const rows=raw.map(x=>({code:x.codice,name:x.nome,province:x.sigla||x.provincia?.nome||'',region:x.regione?.nome||'',lat:x.coordinate?.lat??null,lon:x.coordinate?.lng??null}));
assert(rows.length>7800&&rows.length<8100);assert.equal(new Set(rows.map(r=>r.code)).size,rows.length);
for(const r of rows){assert.match(r.code,/^[0-9]{6}$/);assert(r.name&&r.region);if(r.lat!==null||r.lon!==null)assert(Number.isFinite(r.lat)&&Number.isFinite(r.lon)&&r.lat>=35&&r.lat<=48&&r.lon>=6&&r.lon<=19);}
rows.sort((a,b)=>a.name.localeCompare(b.name,'it'));fs.mkdirSync('fcc-release',{recursive:true});fs.writeFileSync('fcc-release/comuni-fsg-v1.json',JSON.stringify(rows));console.log('Municipalities:',rows.length,'with coordinates:',rows.filter(r=>r.lat!==null).length);
