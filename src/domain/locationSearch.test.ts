import test from 'node:test';
import assert from 'node:assert/strict';
import {
  EMPTY_TERRITORIAL_FILTER,
  SP_DISTRITOS_OFICIAIS,
  SP_FAIXAS_CEP,
  SP_ZONAS_ORDENADAS,
  filterImoveisByLocation,
  getCascadingLocationOptions,
  parseCepQuery,
  resolveImovelLocation,
} from './locationSearch';
import { IMOVEIS_SEED } from '../data/properties';

test('base oficial de São Paulo contém exatamente 5 zonas, 31 subprefeituras, 96 distritos e 50 faixas de CEP', () => {
  assert.equal(SP_ZONAS_ORDENADAS.length, 5);
  assert.equal(SP_DISTRITOS_OFICIAIS.length, 96);

  const subprefeituras = new Set(SP_DISTRITOS_OFICIAIS.map((d) => d.subprefeitura));
  assert.equal(subprefeituras.size, 31);

  const distritosUnicos = new Set(SP_DISTRITOS_OFICIAIS.map((d) => d.distrito));
  assert.equal(distritosUnicos.size, 96);

  assert.equal(SP_FAIXAS_CEP.length, 50);
  for (const faixa of SP_FAIXAS_CEP) {
    assert.equal(faixa.inicioNum < faixa.fimNum, true, `Faixa inválida: ${faixa.id}`);
    assert.equal(faixa.bairros.length > 0, true, `Faixa sem bairros: ${faixa.id}`);
  }
});

test('parseCepQuery resolve CEP exato, sem hífen, prefixo e faixas com vários separadores', () => {
  const exact = parseCepQuery('04510-040');
  assert.ok(exact);
  assert.equal(exact.kind, 'exact');
  assert.equal(exact.minNum, 4510040);
  assert.equal(exact.maxNum, 4510040);
  assert.equal(exact.matchedRanges[0]?.inicio, '04500-000');
  assert.equal(exact.inferredZonas.includes('Zona Sul'), true);
  assert.equal(exact.inferredDistritos.includes('Itaim Bibi'), true);

  const exactNoDash = parseCepQuery('01421004');
  assert.ok(exactNoDash);
  assert.equal(exactNoDash.kind, 'exact');
  assert.equal(exactNoDash.minFormatted, '01421-004');
  // Cruzamento híbrido: CEP 014xx é Centro nos Correios e Zona Oeste (Jardim Paulista/Pinheiros) na Prefeitura
  assert.equal(exactNoDash.inferredZonas.includes('Centro'), true);
  assert.equal(exactNoDash.inferredZonas.includes('Zona Oeste'), true);

  const prefix = parseCepQuery('054');
  assert.ok(prefix);
  assert.equal(prefix.kind, 'prefix');
  assert.equal(prefix.minFormatted, '05400-000');
  assert.equal(prefix.maxFormatted, '05499-999');
  assert.equal(prefix.inferredDistritos.includes('Pinheiros'), true);

  const explicitRange = parseCepQuery('04500-000 a 04599-999');
  assert.ok(explicitRange);
  assert.equal(explicitRange.kind, 'range');
  assert.equal(explicitRange.minNum, 4500000);
  assert.equal(explicitRange.maxNum, 4599999);

  const reversedRange = parseCepQuery('04599999-04500000');
  assert.ok(reversedRange);
  assert.equal(reversedRange.kind, 'range');
  assert.equal(reversedRange.minNum, 4500000);
  assert.equal(reversedRange.maxNum, 4599999);

  assert.equal(parseCepQuery('Jardins'), null);
});

test('resolveImovelLocation cruza Prefeitura (Distrito/Subprefeitura/Zona) com Faixa de CEP sem perder resultados', () => {
  const jard = IMOVEIS_SEED.find((i) => i.bairro === 'Jardins');
  assert.ok(jard);
  const jardMeta = resolveImovelLocation(jard);
  assert.equal(jardMeta.distrito, 'Jardim Paulista');
  assert.equal(jardMeta.subprefeitura, 'Pinheiros');
  assert.equal(jardMeta.zonaOficial, 'Zona Oeste');
  assert.equal(jardMeta.zonaCep, 'Centro');
  assert.deepEqual(jardMeta.zonasMatch.sort(), ['Centro', 'Zona Oeste']);
  assert.equal(jardMeta.ruaPublica, 'Alameda Itu');

  const itaim = IMOVEIS_SEED.find((i) => i.bairro === 'Itaim Bibi');
  assert.ok(itaim);
  const itaimMeta = resolveImovelLocation(itaim);
  assert.equal(itaimMeta.distrito, 'Itaim Bibi');
  assert.equal(itaimMeta.zonaOficial, 'Zona Oeste');
  assert.equal(itaimMeta.zonaCep, 'Zona Sul');
  assert.equal(itaimMeta.faixaCep?.inicio, '04500-000');

  const mooca = IMOVEIS_SEED.find((i) => i.bairro === 'Mooca');
  assert.ok(mooca);
  const moocaMeta = resolveImovelLocation(mooca);
  assert.equal(moocaMeta.distrito, 'Moóca');
  assert.equal(moocaMeta.zonaOficial, 'Zona Leste');
  assert.equal(moocaMeta.zonaCep, 'Zona Leste');
});

test('filtragem em cascata e busca por Faixa de CEP, Rua (sem expor número), Zona e Distrito funcionam ponta a ponta', () => {
  // Faixa 04500-000 a 04599-999 -> Vila Nova Conceição (04510-040), Itaim Bibi (04534-003), Brooklin (04560-000)
  const faixa045 = filterImoveisByLocation(IMOVEIS_SEED, {
    ...EMPTY_TERRITORIAL_FILTER,
    cepInput: '04500-000 a 04599-999',
  });
  assert.equal(faixa045.items.length, 3);
  assert.deepEqual(
    faixa045.items.map((i) => i.bairro).sort(),
    ['Brooklin', 'Itaim Bibi', 'Vila Nova Conceição']
  );

  // CEP exato de rua sem imóvel exato naquela numeração expande automaticamente para a faixa 045xx
  const cepAproximado = filterImoveisByLocation(IMOVEIS_SEED, {
    ...EMPTY_TERRITORIAL_FILTER,
    cepInput: '04510-999',
  });
  assert.equal(cepAproximado.items.length, 3);
  assert.equal(cepAproximado.resolvedSummary.some((s) => s.includes('ampliado para faixa 04500-000 a 04599-999')), true);

  // Busca por Rua não casa número predial oculto (1140), mas encontra Alameda Itu
  const ruaAlameda = filterImoveisByLocation(IMOVEIS_SEED, {
    ...EMPTY_TERRITORIAL_FILTER,
    rua: 'Alameda Itu',
  });
  assert.equal(ruaAlameda.items.length, 1);
  assert.equal(ruaAlameda.items[0].bairro, 'Jardins');

  const numeroOculto = filterImoveisByLocation(IMOVEIS_SEED, {
    ...EMPTY_TERRITORIAL_FILTER,
    rua: '1140',
  });
  assert.equal(numeroOculto.items.length, 0);

  // Busca por Zona Norte -> Santana
  const zn = filterImoveisByLocation(IMOVEIS_SEED, {
    ...EMPTY_TERRITORIAL_FILTER,
    zona: 'Zona Norte',
  });
  assert.equal(zn.items.length, 1);
  assert.equal(zn.items[0].bairro, 'Santana');

  // Busca por Distrito Pinheiros -> Pinheiros + Vila Madalena
  const distPinheiros = filterImoveisByLocation(IMOVEIS_SEED, {
    ...EMPTY_TERRITORIAL_FILTER,
    distrito: 'Pinheiros',
  });
  assert.equal(distPinheiros.items.length, 2);
  assert.deepEqual(
    distPinheiros.items.map((i) => i.bairro).sort(),
    ['Pinheiros', 'Vila Madalena']
  );

  // Faixa sem imóveis no catálogo (Guaianazes 08400-000 a 08499-999) retorna sugestão de ampliar para Zona Leste
  const guaianazes = filterImoveisByLocation(IMOVEIS_SEED, {
    ...EMPTY_TERRITORIAL_FILTER,
    cepInput: '08400-000 a 08499-999',
  });
  assert.equal(guaianazes.items.length, 0);
  assert.equal(guaianazes.fallbackZonaSuggestion, 'Zona Leste');

  // Cascata de opções restringe distritos e bairros quando Zona = Zona Oeste
  const optsOeste = getCascadingLocationOptions(IMOVEIS_SEED, {
    ...EMPTY_TERRITORIAL_FILTER,
    estado: 'SP',
    cidade: 'São Paulo',
    zona: 'Zona Oeste',
  });
  assert.equal(optsOeste.isSaoPauloContext, true);
  assert.equal(optsOeste.distritos.length, 15);
  assert.equal(optsOeste.bairros.some((b) => b.value === 'Santana'), false);
  assert.equal(optsOeste.bairros.some((b) => b.value === 'Pinheiros'), true);
});
