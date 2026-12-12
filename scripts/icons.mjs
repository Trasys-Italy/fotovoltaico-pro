import sharp from 'sharp';
import {writeFile} from 'node:fs/promises';

const render = size => sharp('public/favicon.svg').resize(size, size).png().toBuffer();
const png = await render(32);
await writeFile('public/favicon-32.png', png);
await writeFile('public/apple-touch-icon.png', await render(180));

// Single PNG entry in an ICO container.
const header = Buffer.from([0,0,1,0,1,0,32,32,0,0,1,0,32,0,0,0,0,0,22,0,0,0]);
header.writeUInt32LE(png.length, 14);
await writeFile('public/favicon.ico', Buffer.concat([header, png]));
