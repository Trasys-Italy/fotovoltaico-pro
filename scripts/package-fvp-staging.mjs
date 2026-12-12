// Transitional staging overlay only, not a clean install or a production release.
import fs from 'node:fs/promises';
import path from 'node:path';
import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
import {execFileSync} from 'node:child_process';
const out='fvp-staging-package';
await fs.rm(out,{recursive:true,force:true});
await fs.mkdir(out+'/public',{recursive:true});
const copy=async(src,dst)=>{await fs.mkdir(path.dirname(dst),{recursive:true});await fs.copyFile(src,dst)};
const walk=async dir=>{let files=[];for(const e of await fs.readdir(dir,{withFileTypes:true})){const p=dir+'/'+e.name;if(e.isSymbolicLink())throw Error('symlink '+p);if(e.isDirectory())files.push(...await walk(p));else if(e.isFile())files.push(p);}return files.sort()};
for(const f of await walk('dist')){
 const rel=f.slice(5);
 if(rel.startsWith('backend/')||rel==='fcc/index.html'||rel==='fcc/entry.html')continue;
 assert(!/\.(?:php|json|txt|xml|html|js|css|svg|webp|png|jpg|jpeg|woff2?|ico|map|gif|avif|pdf|webmanifest)$/i.test(rel)||!/(?:^|\/)(?:config\.php|\.env|app\.key|activation\.token|fcc-access\.hash)$/.test(rel));
 await copy(f,out+'/public/'+rel);
}
const explicit=['backend/site.php','backend/site-config.php','backend/image-variants.php','backend/plugin-runtime.php','backend/fcc-access-core.php','backend/fcc-catalog.php','backend/rbac-core.php','backend/operational-auth.php','backend/operational-view.php'];
for(const f of explicit)await copy(f,out+'/public/'+f);
for(const root of ['backend/content','backend/content-schemas','backend/editor']){
 for(const f of await walk(root))await copy(f,out+'/public/'+f);
}
const pluginRoot = out + '/public/backend/plugins';
for (const id of ['tps-image-optimizer', 'tps-newsletter-social', 'tps-seo-manager', 'tps-tcrm', 'tps-smm']) {
 const source = 'tps/plugins/' + id;
 for (const file of await walk(source)) {
  const relative = file.slice(source.length + 1);
  if (relative.startsWith('tests/') || relative.endsWith('.md')) continue;
  await copy(file, pluginRoot + '/' + id + '/' + relative);
 }
 assert.match(await fs.readFile(pluginRoot + '/' + id + '/.htaccess', 'utf8'), /Require all denied/);
}
execFileSync('python3', ['scripts/plugin-files-manifest.py', pluginRoot], {stdio: 'inherit'});
for(const f of await walk('fcc-runtime')){
 const rel=f.slice('fcc-runtime/'.length);
 if(rel==='entry.html')continue;
 assert(rel==='.htaccess'||/^[a-z0-9-]+\.php$/.test(rel));
 await copy(f,out+'/public/fcc/'+rel);
}
for(const f of ['comuni-fsg-v1.json','comuni-license-v1.txt'])await copy('fcc-release/'+f,out+'/public/fcc/'+f);
await copy('/tmp/pages-index.json',out+'/public/backend/content-schemas/pages-index.json');
await copy('/tmp/content-seed.json',out+'/content-seed.json');
await fs.writeFile(out+'/public/backend/content/.htaccess','Require all denied\n');
await fs.writeFile(out+'/public/version-candidate.txt',process.env.GITHUB_SHA+'\n');
assert(!(await fs.stat(out+'/public/fcc/index.html').catch(()=>null)));
assert((await fs.readFile(out+'/public/fcc/.htaccess','utf8')).includes('Require all denied'));
assert((await fs.readFile(out+'/public/fcc/fcc-app.inc.php','utf8')).startsWith('<?php if (!defined("FCC_APP_RENDER")'));
const files=await walk(out);
const manifest=[];
for(const f of files){assert(!/(?:^|\/)(?:\.env|config\.php|app\.key|activation\.token|fcc-access\.hash|[^/]+\.(?:sql|sqlite|pem|key|bak))$/i.test(f));const buf=await fs.readFile(f);manifest.push({path:f.slice(out.length+1),bytes:buf.length,sha256:createHash('sha256').update(buf).digest('hex')})}
await fs.writeFile(out+'/manifest.json',JSON.stringify({kind:'staging-overlay-only',commit:process.env.GITHUB_SHA,files:manifest},null,2)+'\n');
console.log('Verified overlay:',manifest.length,'files');
