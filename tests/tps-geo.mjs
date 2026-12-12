import assert from 'node:assert/strict';
import { roofArea, validRoof } from '../src/lib/tps-geo-geometry.mjs';

const polygon = (...coords) => coords.map(([lng, lat]) => ({ lng, lat }));
const roof = polygon([1, 1], [4, 1], [4, 4], [1, 4]);
assert(validRoof(roof, []));
assert(!validRoof(polygon([1, 1], [4, 4], [1, 4], [4, 1]), []));
assert(!validRoof(polygon([1, 1], [2, 2], [3, 3]), []));
assert(!validRoof(polygon([1, 1], [4, 1], [4, 4], [1, 1]), []));
assert(!validRoof(polygon([2, 2], [3, 2], [3, 3], [2, 3]), [roof]));
assert(!validRoof(polygon([3, 0], [5, 0], [5, 2], [3, 2]), [roof]));
assert(validRoof(polygon([5, 1], [6, 1], [6, 2], [5, 2]), [roof]));
assert(Math.abs(roofArea(polygon([9, 45], [9.001, 45], [9.001, 45.001], [9, 45.001])) - 8742.8) < 10);
console.log('TPS Geo geometry checks passed');
