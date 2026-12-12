import assert from 'node:assert/strict';
import { chromium } from 'playwright';

const base = process.env.TPS_GEO_TEST_URL || 'http://127.0.0.1:8765';
const browser = await chromium.launch();
try {
  const page = await browser.newPage({ viewport: { width: 900, height: 900 } });
  let addressRequests = 0;
  let imageryRequests = 0;
  let lombardiaRequests = 0;
  await page.route('https://photon.komoot.io/**', async route => {
    addressRequests += 1;
    const query = new URL(route.request().url()).searchParams.get('q');
    const address = query.includes('Bergamo')
      ? ['Piazza Vecchia', 'Bergamo', 'Lombardia', 9.6625, 45.7038]
      : query.includes('Verona')
        ? ['Piazza Bra', 'Verona', 'Veneto', 10.994, 45.438]
        : ['Piazza Matteotti', 'Imola', 'Emilia-Romagna', 11.713, 44.353];
    const [street, city, state, lng, lat] = address;
    await route.fulfill({ json: { features: [{
      geometry: { coordinates: [lng, lat] },
      properties: { street, housenumber: '1', city, state, countrycode: 'IT' },
    }] } });
  });
  const tile = {
    contentType: 'image/png',
    body: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1sAAAAASUVORK5CYII=', 'base64'),
  };
  await page.route('https://servizigis.regione.emilia-romagna.it/**', route => {
    imageryRequests += 1;
    return route.fulfill(tile);
  });
  await page.route('https://www.cartografia.servizirl.it/**', route => {
    lombardiaRequests += 1;
    assert.equal(new URL(route.request().url()).searchParams.get('layers'), '0');
    return route.fulfill(tile);
  });
  await page.goto(base + '/configuratore/');
  for (const [name, value] of Object.entries({
    f1: 65000, f2: 35000, f3: 20000, billF1: 5000, billF2: 3000, billF3: 2000, billTotal: 3050,
  })) await page.locator(`[name=${name}]`).fill(String(value));
  await page.locator('#public-next').click();
  assert.equal(addressRequests + imageryRequests, 0);
  await page.locator('[data-geo-start]').click();
  await page.locator('[data-geo-search]').fill('Piazza Matteotti, Imola');
  await page.getByRole('button', { name: 'Piazza Matteotti 1, Imola' }).click();
  assert((await page.locator('[data-geo-earth]').getAttribute('href')).includes('44.353%2C11.713'));
  await page.locator('[data-geo-draw]').click();
  const map = page.locator('[data-geo-map]');
  for (const [x, y] of [[85, 100], [150, 100], [150, 180], [85, 180]]) {
    await map.click({ position: { x, y } });
  }
  await page.locator('[data-geo-confirm]').click();
  await page.locator('[data-geo-percent]').fill('75');
  await page.locator('[data-geo-apply]').click();
  assert(Number(await page.locator('[name=area]').inputValue()) > 100);
  assert.equal(addressRequests, 1);
  assert(imageryRequests > 0);
  await page.locator('[data-geo-search]').fill('Piazza Vecchia, Bergamo');
  await page.getByRole('button', { name: 'Piazza Vecchia 1, Bergamo' }).click();
  await page.locator('[data-geo-draw]').click();
  assert(lombardiaRequests > 0);
  const imageryBeforeFallback = imageryRequests + lombardiaRequests;
  await page.locator('[data-geo-search]').fill('Piazza Bra, Verona');
  await page.getByRole('button', { name: 'Piazza Bra 1, Verona' }).click();
  assert(await page.locator('[data-geo-map]').isHidden());
  assert((await page.locator('[data-geo-earth]').getAttribute('href')).includes('45.438%2C10.994'));
  assert.equal(imageryRequests + lombardiaRequests, imageryBeforeFallback);
  assert.equal(addressRequests, 3);
  console.log('TPS Geo regional orthophotos and Google Earth fallback passed');
} finally {
  await browser.close();
}
