import test from 'node:test';
import assert from 'node:assert/strict';
import {
  calculateDistanceSphereMeters,
  filterImoveisByBounds,
  filterImoveisByRadius,
  fitGeoBoundsToPoints,
  formatDistanceBr,
  getNearestPois,
  getRadiusBounds,
  isWithinBounds,
  spreadOverlappingPins,
  zoomGeoBounds,
} from './geoSpatial';
import { IMOVEIS_SEED, POS_POIS_SEED } from '../data/properties';

test('MBRContains bounding box filtra corretamente imóveis dentro do polígono', () => {
  const jardimsBounds = {
    minLat: -23.575,
    maxLat: -23.555,
    minLng: -46.69,
    maxLng: -46.655,
  };

  assert.equal(isWithinBounds(-23.5656, -46.6649, jardimsBounds), true);
  assert.equal(isWithinBounds(-23.6085, -46.6878, jardimsBounds), false);

  const filtered = filterImoveisByBounds(IMOVEIS_SEED, jardimsBounds);
  assert.equal(filtered.some((i) => i.slug.includes('alameda-itu')), true);
  assert.equal(filtered.some((i) => i.slug.includes('brooklin')), false);
});

test('ST_Distance_Sphere calcula distância realista em metros entre imóvel e POI', () => {
  const vilaNova = IMOVEIS_SEED.find((i) => i.bairro === 'Vila Nova Conceição')!;
  const nearest = getNearestPois(vilaNova.latitude, vilaNova.longitude, POS_POIS_SEED, 2);

  assert.equal(nearest[0].poi.id, 'poi-ibirapuera');
  assert.equal(nearest[0].distanceMeters < 1500, true);

  const distZero = calculateDistanceSphereMeters(-23.56, -46.66, -23.56, -46.66);
  assert.equal(distZero, 0);
  assert.equal(formatDistanceBr(450), '450 m');
  assert.equal(formatDistanceBr(1850), '1,9 km');
});

test('zoomGeoBounds, fitGeoBoundsToPoints e spreadOverlappingPins evitam aglomeração de pinos', () => {
  const base = { minLat: -23.62, maxLat: -23.55, minLng: -46.70, maxLng: -46.64 };
  const zoomedIn = zoomGeoBounds(base, 0.6);
  const zoomedOut = zoomGeoBounds(base, 1.5);
  assert.equal(zoomedIn.maxLat - zoomedIn.minLat < base.maxLat - base.minLat, true);
  assert.equal(zoomedOut.maxLat - zoomedOut.minLat > base.maxLat - base.minLat, true);

  const fitted = fitGeoBoundsToPoints(IMOVEIS_SEED.slice(0, 6));
  for (const im of IMOVEIS_SEED.slice(0, 6)) {
    assert.equal(isWithinBounds(im.latitude, im.longitude, fitted), true);
  }

  const clustered = [
    { id: 1, x: 50, y: 40 },
    { id: 2, x: 50, y: 40 },
    { id: 3, x: 51, y: 41 },
  ];
  const spread = spreadOverlappingPins(clustered);
  const d12 = Math.hypot(spread[0].x - spread[1].x, spread[0].y - spread[1].y);
  const d13 = Math.hypot(spread[0].x - spread[2].x, spread[0].y - spread[2].y);
  assert.equal(d12 >= 7.5, true);
  assert.equal(d13 >= 7.5, true);
});

test('filterImoveisByRadius e getRadiusBounds filtram corretamente por 1km, 3km e 5km', () => {
  // Ponto central de teste: Alameda Itu, Jardins (-23.5656, -46.6649)
  const userLat = -23.5656;
  const userLng = -46.6649;

  const r1km = filterImoveisByRadius(IMOVEIS_SEED, userLat, userLng, 1000);
  const r3km = filterImoveisByRadius(IMOVEIS_SEED, userLat, userLng, 3000);
  const r5km = filterImoveisByRadius(IMOVEIS_SEED, userLat, userLng, 5000);

  // 1km deve conter menos ou igual a 3km, que deve conter menos ou igual a 5km
  assert.equal(r1km.length > 0, true);
  assert.equal(r3km.length >= r1km.length, true);
  assert.equal(r5km.length >= r3km.length, true);

  // Todos os itens retornados devem estar estritamente dentro do raio especificado
  for (const item of r1km) {
    assert.equal(item.distanceMeters <= 1000, true);
  }
  for (const item of r3km) {
    assert.equal(item.distanceMeters <= 3000, true);
  }
  for (const item of r5km) {
    assert.equal(item.distanceMeters <= 5000, true);
  }

  // Ordenação deve ser crescente por distância
  for (let i = 1; i < r3km.length; i++) {
    assert.equal(r3km[i].distanceMeters >= r3km[i - 1].distanceMeters, true);
  }

  // getRadiusBounds deve conter o ponto central e pontos dentro do raio
  const bounds1km = getRadiusBounds(userLat, userLng, 1000);
  assert.equal(isWithinBounds(userLat, userLng, bounds1km), true);
  for (const item of r1km) {
    assert.equal(isWithinBounds(item.imovel.latitude, item.imovel.longitude, bounds1km), true);
  }
});

