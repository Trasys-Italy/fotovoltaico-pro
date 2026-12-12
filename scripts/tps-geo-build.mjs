import fs from 'node:fs/promises';
import { build } from 'esbuild';

await fs.mkdir('dist/tps-geo', { recursive: true });
await build({
  entryPoints: ['src/lib/tps-geo-roof.mjs'],
  bundle: true,
  minify: true,
  format: 'esm',
  outfile: 'dist/tps-geo/roof.js',
});
await fs.copyFile('node_modules/leaflet/dist/leaflet.css', 'dist/tps-geo/leaflet.css');
await fs.copyFile('node_modules/leaflet/LICENSE', 'dist/tps-geo/leaflet-license.txt');
await fs.cp('node_modules/leaflet/dist/images', 'dist/tps-geo/images', { recursive: true });
