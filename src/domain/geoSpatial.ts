import type { GeoBounds, Imovel, PosPoi } from './types';

const EARTH_RADIUS_METERS = 6_371_000;

function toRad(deg: number): number {
  return (deg * Math.PI) / 180;
}

/**
 * Equivale ao ST_Distance_Sphere(POINT(lng1, lat1), POINT(lng2, lat2)) do MariaDB 10.11.
 */
export function calculateDistanceSphereMeters(
  lat1: number,
  lng1: number,
  lat2: number,
  lng2: number
): number {
  const dLat = toRad(lat2 - lat1);
  const dLng = toRad(lng2 - lng1);
  const a =
    Math.sin(dLat / 2) * Math.sin(dLat / 2) +
    Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
  const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  return Math.round(EARTH_RADIUS_METERS * c);
}

/**
 * Equivale ao filtro espacial MBRContains(POLYGON(...), coordenadas) do MariaDB 10.11.
 */
export function isWithinBounds(lat: number, lng: number, bounds: GeoBounds): boolean {
  return (
    lat >= bounds.minLat &&
    lat <= bounds.maxLat &&
    lng >= bounds.minLng &&
    lng <= bounds.maxLng
  );
}

export function filterImoveisByBounds(imoveis: Imovel[], bounds: GeoBounds): Imovel[] {
  return imoveis.filter((item) => isWithinBounds(item.latitude, item.longitude, bounds));
}

export interface PoiWithDistance {
  poi: PosPoi;
  distanceMeters: number;
}

export function getNearestPois(
  lat: number,
  lng: number,
  pois: PosPoi[],
  limit = 4
): PoiWithDistance[] {
  return pois
    .map((poi) => ({
      poi,
      distanceMeters: calculateDistanceSphereMeters(lat, lng, poi.latitude, poi.longitude),
    }))
    .sort((a, b) => a.distanceMeters - b.distanceMeters)
    .slice(0, limit);
}

export function formatDistanceBr(meters: number): string {
  if (meters < 1000) {
    return `${meters} m`;
  }
  return `${(meters / 1000).toFixed(1).replace('.', ',')} km`;
}

export function zoomGeoBounds(bounds: GeoBounds, factor: number): GeoBounds {
  const cLat = (bounds.minLat + bounds.maxLat) / 2;
  const cLng = (bounds.minLng + bounds.maxLng) / 2;
  const rawLatSpan = (bounds.maxLat - bounds.minLat) * factor;
  const rawLngSpan = (bounds.maxLng - bounds.minLng) * factor;
  const latSpan = Math.min(0.45, Math.max(0.005, rawLatSpan));
  const lngSpan = Math.min(0.55, Math.max(0.006, rawLngSpan));
  return {
    minLat: cLat - latSpan / 2,
    maxLat: cLat + latSpan / 2,
    minLng: cLng - lngSpan / 2,
    maxLng: cLng + lngSpan / 2,
  };
}

export function panGeoBounds(bounds: GeoBounds, deltaLat: number, deltaLng: number): GeoBounds {
  return {
    minLat: bounds.minLat + deltaLat,
    maxLat: bounds.maxLat + deltaLat,
    minLng: bounds.minLng + deltaLng,
    maxLng: bounds.maxLng + deltaLng,
  };
}

export function fitGeoBoundsToPoints(
  points: Array<{ latitude: number; longitude: number }>,
  minSpan = 0.022,
  paddingRatio = 0.24
): GeoBounds {
  if (points.length === 0) {
    return { minLat: -23.62, maxLat: -23.545, minLng: -46.702, maxLng: -46.638 };
  }
  let minLat = points[0].latitude;
  let maxLat = points[0].latitude;
  let minLng = points[0].longitude;
  let maxLng = points[0].longitude;
  for (const pt of points) {
    if (pt.latitude < minLat) minLat = pt.latitude;
    if (pt.latitude > maxLat) maxLat = pt.latitude;
    if (pt.longitude < minLng) minLng = pt.longitude;
    if (pt.longitude > maxLng) maxLng = pt.longitude;
  }
  const latSpan = Math.max(minSpan, maxLat - minLat);
  const lngSpan = Math.max(minSpan * 1.2, maxLng - minLng);
  const cLat = (minLat + maxLat) / 2;
  const cLng = (minLng + maxLng) / 2;
  const padLat = (latSpan * (1 + paddingRatio)) / 2;
  const padLng = (lngSpan * (1 + paddingRatio)) / 2;
  return {
    minLat: cLat - padLat,
    maxLat: cLat + padLat,
    minLng: cLng - padLng,
    maxLng: cLng + padLng,
  };
}

export function spreadOverlappingPins<T extends { x: number; y: number; fixed?: boolean }>(
  pins: T[],
  options?: { minDx?: number; minDy?: number; xMin?: number; xMax?: number; yMin?: number; yMax?: number }
): T[] {
  const minDx = options?.minDx ?? 12.5;
  const minDy = options?.minDy ?? 8.5;
  const xMin = options?.xMin ?? 8;
  const xMax = options?.xMax ?? 92;
  const yMin = options?.yMin ?? 14;
  const yMax = options?.yMax ?? 66;

  const out = pins.map((p) => ({
    ...p,
    x: p.fixed ? p.x : Math.min(xMax, Math.max(xMin, p.x)),
    y: p.fixed ? p.y : Math.min(yMax, Math.max(yMin, p.y)),
  }));

  for (let iter = 0; iter < 20; iter++) {
    let moved = false;
    for (let i = 0; i < out.length; i++) {
      for (let j = i + 1; j < out.length; j++) {
        if (out[i].fixed && out[j].fixed) continue;
        let dx = out[j].x - out[i].x;
        let dy = out[j].y - out[i].y;
        if (Math.abs(dx) < 0.01 && Math.abs(dy) < 0.01) {
          const angle = ((j * 137.5) % 360) * (Math.PI / 180);
          dx = Math.cos(angle) * 0.5;
          dy = Math.sin(angle) * 0.5;
        }
        const ox = minDx - Math.abs(dx);
        const oy = minDy - Math.abs(dy);
        if (ox > 0 && oy > 0) {
          moved = true;
          const iFixed = Boolean(out[i].fixed);
          const jFixed = Boolean(out[j].fixed);
          if (ox < oy) {
            const stepX = (ox + 0.3) * (dx >= 0 ? 1 : -1);
            if (iFixed) {
              out[j].x = Math.min(xMax, Math.max(xMin, out[j].x + stepX));
            } else if (jFixed) {
              out[i].x = Math.min(xMax, Math.max(xMin, out[i].x - stepX));
            } else {
              out[i].x = Math.min(xMax, Math.max(xMin, out[i].x - stepX / 2));
              out[j].x = Math.min(xMax, Math.max(xMin, out[j].x + stepX / 2));
            }
          } else {
            const stepY = (oy + 0.3) * (dy >= 0 ? 1 : -1);
            if (iFixed) {
              out[j].y = Math.min(yMax, Math.max(yMin, out[j].y + stepY));
            } else if (jFixed) {
              out[i].y = Math.min(yMax, Math.max(yMin, out[i].y - stepY));
            } else {
              out[i].y = Math.min(yMax, Math.max(yMin, out[i].y - stepY / 2));
              out[j].y = Math.min(yMax, Math.max(yMin, out[j].y + stepY / 2));
            }
          }
        }
      }
    }
    if (!moved) break;
  }
  return out;
}

export interface ImovelRadiusMatch {
  imovel: Imovel;
  distanceMeters: number;
}

export function filterImoveisByRadius(
  imoveis: Imovel[],
  centerLat: number,
  centerLng: number,
  radiusMeters: number
): ImovelRadiusMatch[] {
  return imoveis
    .map((imovel) => ({
      imovel,
      distanceMeters: calculateDistanceSphereMeters(
        centerLat,
        centerLng,
        imovel.latitude,
        imovel.longitude
      ),
    }))
    .filter((item) => item.distanceMeters <= radiusMeters)
    .sort((a, b) => a.distanceMeters - b.distanceMeters);
}

export function getRadiusBounds(
  centerLat: number,
  centerLng: number,
  radiusMeters: number,
  paddingRatio = 0.28
): GeoBounds {
  const effectiveRadius = radiusMeters * (1 + paddingRatio);
  const latDelta = effectiveRadius / 111_320;
  const cosLat = Math.cos(toRad(centerLat));
  const lngDelta = effectiveRadius / (111_320 * Math.max(0.2, cosLat));
  return {
    minLat: centerLat - latDelta,
    maxLat: centerLat + latDelta,
    minLng: centerLng - lngDelta,
    maxLng: centerLng + lngDelta,
  };
}

