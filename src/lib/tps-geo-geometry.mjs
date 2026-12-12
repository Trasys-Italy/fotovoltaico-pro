// The drawing covers a roof-sized extent. Use local longitude/latitude for
// topology and the Maps geometry library for the geodesic surface.
function cross(a, b, c) {
  return (b.lng - a.lng) * (c.lat - a.lat) - (b.lat - a.lat) * (c.lng - a.lng);
}

function onSegment(a, b, p) {
  return cross(a, b, p) === 0 &&
    p.lng >= Math.min(a.lng, b.lng) && p.lng <= Math.max(a.lng, b.lng) &&
    p.lat >= Math.min(a.lat, b.lat) && p.lat <= Math.max(a.lat, b.lat);
}

function intersects(a, b, c, d) {
  return (cross(a, b, c) * cross(a, b, d) < 0 && cross(c, d, a) * cross(c, d, b) < 0) ||
    onSegment(a, b, c) || onSegment(a, b, d) || onSegment(c, d, a) || onSegment(c, d, b);
}

const edges = points => points.map((point, index) => [point, points[(index + 1) % points.length]]);

function contains(points, point) {
  return edges(points).reduce((inside, [a, b]) => {
    const crossesRay = (a.lat > point.lat) !== (b.lat > point.lat) &&
      point.lng < a.lng + (b.lng - a.lng) * (point.lat - a.lat) / (b.lat - a.lat);
    return crossesRay ? !inside : inside;
  }, false);
}

export function validRoof(points, existing) {
  if (points.length < 3 || new Set(points.map(p => `${p.lat},${p.lng}`)).size !== points.length) return false;
  const outline = edges(points);
  if (!points.slice(2).some(p => cross(points[0], points[1], p) !== 0)) return false;
  if (points.some((b, i) => {
    const a = points[(i + points.length - 1) % points.length];
    const c = points[(i + 1) % points.length];
    return onSegment(a, b, c) || onSegment(b, c, a);
  })) return false;
  if (outline.some(([a, b], i) => outline.some(([c, d], j) =>
    j > i + 1 && !(i === 0 && j === outline.length - 1) && intersects(a, b, c, d)))) return false;
  return !existing.some(other => contains(other, points[0]) || contains(points, other[0]) ||
    edges(other).some(([a, b]) => outline.some(([c, d]) => intersects(a, b, c, d))));
}

export function roofArea(points) {
  const rad = Math.PI / 180;
  const radius = 6371008.8;
  const integral = edges(points).reduce((sum, [a, b]) =>
    sum + (b.lng - a.lng) * rad * (Math.sin(a.lat * rad) + Math.sin(b.lat * rad)), 0);
  return Math.abs(integral) * radius ** 2 / 2;
}
