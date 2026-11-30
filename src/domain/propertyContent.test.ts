import test from 'node:test';
import assert from 'node:assert/strict';
import {
  buildCompletePropertyFaq,
  buildCompleteUnitFaq,
  buildEnrichedDescription,
  buildPageLlmContent,
  buildSchemaStreetAddress,
  buildSeoDisplayTitle,
  buildUnitEnrichedDescription,
  buildUnitSeoDisplayTitle,
  buildUnitSlug,
  formatPublicAddress,
  getPublicEmpreendimentoUnits,
  maskPublicStreet,
  maskSensitiveAddressInText,
} from './propertyContent';
import { IMOVEIS_SEED, POS_POIS_SEED } from '../data/properties';

test('maskPublicStreet remove número da rua e apto/unidade preservando ruas com datas ou números próprios', () => {
  assert.equal(maskPublicStreet('Alameda Itu, 1140'), 'Alameda Itu');
  assert.equal(maskPublicStreet('Avenida Horácio Lafer, 430'), 'Avenida Horácio Lafer');
  assert.equal(maskPublicStreet('Rua Domingos Leme, 420 - Apto 81'), 'Rua Domingos Leme');
  assert.equal(maskPublicStreet('Rua Joaquim Floriano, nº 880, Conj. 42'), 'Rua Joaquim Floriano');
  assert.equal(maskPublicStreet('Rua Oscar Freire 1234 Ap 52'), 'Rua Oscar Freire');
  assert.equal(maskPublicStreet('Rua 24 de Maio, 188'), 'Rua 24 de Maio');
  assert.equal(maskPublicStreet('Av. 9 de Julho, 4120 - Bloco B - Unidade 104'), 'Av. 9 de Julho');
  assert.equal(maskPublicStreet('Rua'), '');
});

test('maskSensitiveAddressInText oculta números de rua e apto sem apagar metragens ou dormitórios', () => {
  const masked = maskSensitiveAddressInText(
    'Apartamento de 184 m² com 3 dormitórios na Alameda Itu, 1140, Apto 82 e unidade 104.'
  );
  assert.equal(masked.includes('1140'), false);
  assert.equal(masked.includes('Apto 82'), false);
  assert.equal(masked.includes('unidade 104'), false);
  assert.equal(masked.includes('184 m²'), true);
  assert.equal(masked.includes('3 dormitórios'), true);
  assert.equal(masked.includes('Alameda Itu'), true);
});

test('buildSeoDisplayTitle altera o título sem expor o nome original do empreendimento nem número da rua', () => {
  const vizcayaSample = {
    ...IMOVEIS_SEED[0],
    titulo: 'Vizcaya',
    logradouro: 'Avenida Horácio Lafer, 430 - Apto 12',
    bairro: 'Itaim Bibi',
    areaMin: 541,
    areaMax: 541,
    suitesMin: 4,
    dormitoriosMin: 4,
    dormitoriosMax: 4,
  };
  const seoTitle = buildSeoDisplayTitle(vizcayaSample);
  assert.equal(seoTitle.includes('Vizcaya'), false);
  assert.equal(seoTitle.includes('430'), false);
  assert.equal(seoTitle.includes('12'), false);
  assert.equal(seoTitle.includes('Itaim Bibi'), true);
  assert.equal(seoTitle.includes('541 m²'), true);
  assert.equal(seoTitle.includes('4 suítes'), true);
});

test('buildEnrichedDescription completa a descrição e mantém o título original ao final sem número de rua ou apto', () => {
  const sample = {
    ...IMOVEIS_SEED[0],
    logradouro: 'Alameda Itu, 1140 - Apto 81',
  };
  const desc = buildEnrichedDescription(sample, POS_POIS_SEED);
  assert.equal(desc.length > 220, true);
  assert.equal(desc.endsWith('Título original do empreendimento: Residencial Alameda Itu.'), true);
  assert.equal(desc.includes('1140'), false);
  assert.equal(desc.includes('Apto 81'), false);
  assert.equal(desc.includes('Alameda Itu'), true);
  assert.equal(formatPublicAddress(sample).includes('1140'), false);
  assert.equal(formatPublicAddress(sample).includes('Apto 81'), false);
  assert.equal(buildSchemaStreetAddress(sample), 'Alameda Itu, 1140 - Apto 81');
});

test('getPublicEmpreendimentoUnits ordena por preço e remove codigoInterno/número de unidade para exibição ao cliente', () => {
  for (const im of IMOVEIS_SEED) {
    const units = getPublicEmpreendimentoUnits(im);
    assert.equal(units.length >= 2, true, `${im.slug} precisa de múltiplas unidades no empreendimento`);
    for (let i = 1; i < units.length; i += 1) {
      assert.equal(
        (units[i - 1].preco || Number.MAX_SAFE_INTEGER) <= (units[i].preco || Number.MAX_SAFE_INTEGER),
        true
      );
    }
    for (const unit of units) {
      assert.equal('codigoInterno' in unit, false);
      assert.equal(/Apto\s+\d+|Unidade\s+\d+/i.test(unit.tipologiaNome), false);
    }
  }
});

test('buildCompletePropertyFaq gera de 6 a 8 perguntas e respostas ricas sem vazar número de rua ou apto', () => {
  for (const im of IMOVEIS_SEED) {
    const faq = buildCompletePropertyFaq(im, POS_POIS_SEED);
    assert.equal(faq.length >= 6 && faq.length <= 8, true, `${im.slug} teve ${faq.length} FAQs`);
    const joined = faq.map((f) => `${f.pergunta} ${f.resposta}`).join(' ');
    assert.equal(/\b(?:Apto|Unidade)\s+\d+/i.test(joined), false);
    assert.equal(joined.includes('1140'), false);
    assert.equal(joined.includes('430'), false);
  }
});

test('buildPageLlmContent gera conteúdo curado para / (catalog), /mapa (map), /imovel (property) e unidade individual (unit)', () => {
  const catalogLlm = buildPageLlmContent('catalog', { imoveis: IMOVEIS_SEED, bairro: 'todos' });
  assert.equal(catalogLlm.route, 'catalog');
  assert.equal(catalogLlm.headline.length > 20, true);
  assert.equal(catalogLlm.keywords.length >= 3, true);

  const mapLlm = buildPageLlmContent('map', {
    imoveis: IMOVEIS_SEED,
    pois: POS_POIS_SEED,
    activePoi: POS_POIS_SEED[0],
    visibleCount: IMOVEIS_SEED.length,
  });
  assert.equal(mapLlm.route, 'map');
  assert.equal(mapLlm.headline.includes(String(IMOVEIS_SEED.length)), true);

  const propLlm = buildPageLlmContent('property', {
    imovel: IMOVEIS_SEED[0],
    pois: POS_POIS_SEED,
  });
  assert.equal(propLlm.route, 'property');
  assert.equal(propLlm.summary.includes('1140'), false);
  assert.equal(propLlm.summary.includes('Apto 81'), false);

  const sampleUnits = getPublicEmpreendimentoUnits(IMOVEIS_SEED[0]);
  const unitLlm = buildPageLlmContent('unit', {
    imovel: IMOVEIS_SEED[0],
    unit: sampleUnits[0],
    pois: POS_POIS_SEED,
  });
  assert.equal(unitLlm.route, 'unit');
  assert.equal(unitLlm.eyebrow.includes('Página Individual'), true);
  assert.equal(unitLlm.marketInsight.includes('/m²'), true);
  assert.equal(unitLlm.summary.includes('1140'), false);
});

test('buildUnitSlug gera slugs únicos por metragem/id mesmo quando unidades compartilham o mesmo título e sem vazar codigoInterno', () => {
  const identicalTitleUnits = [
    { id: 'c1', tipologiaNome: 'Casa em Condomínio', areaPrivativa: 1061, dormitorios: 5, suites: 5, vagas: 5, preco: 35479800, statusUnidade: 'disponivel' as const, tipologia: 'casa' as const },
    { id: 'c2', tipologiaNome: 'Casa em Condomínio', areaPrivativa: 1138, dormitorios: 5, suites: 5, vagas: 5, preco: 35479800, statusUnidade: 'disponivel' as const, tipologia: 'casa' as const },
    { id: 'c3', tipologiaNome: 'Casa em Condomínio', areaPrivativa: 1197, dormitorios: 5, suites: 5, vagas: 5, preco: 35479800, statusUnidade: 'disponivel' as const, tipologia: 'casa' as const },
  ];
  const slugs = identicalTitleUnits.map((u) => buildUnitSlug(u));
  assert.equal(new Set(slugs).size, 3);
  assert.equal(slugs[0].includes('1061m2'), true);
  assert.equal(slugs[1].includes('1138m2'), true);
  assert.equal(slugs[2].includes('1197m2'), true);

  for (const im of IMOVEIS_SEED) {
    const units = getPublicEmpreendimentoUnits(im);
    const unitSlugs = units.map((u) => buildUnitSlug(u));
    assert.equal(new Set(unitSlugs).size, units.length, `Slug duplicado em ${im.slug}`);
  }
});

test('buildUnitSeoDisplayTitle, buildUnitEnrichedDescription e buildCompleteUnitFaq detalham cada imóvel individualmente com R$/m² e privacidade', () => {
  const imovel = {
    ...IMOVEIS_SEED[0],
    logradouro: 'Alameda Itu, 1140 - Apto 81',
  };
  const units = getPublicEmpreendimentoUnits(imovel);
  const unit = units[0];

  const title = buildUnitSeoDisplayTitle(imovel, unit);
  assert.equal(title.includes(`${Math.round(unit.areaPrivativa)} m²`), true);
  assert.equal(title.includes(imovel.bairro), true);
  assert.equal(title.includes('1140'), false);

  const desc = buildUnitEnrichedDescription(imovel, unit, POS_POIS_SEED);
  assert.equal(desc.includes(`${Math.round(unit.areaPrivativa)} m²`), true);
  assert.equal(desc.includes('/m²'), true);
  assert.equal(desc.includes('1140'), false);
  assert.equal(desc.includes('Apto 81'), false);

  const faq = buildCompleteUnitFaq(imovel, unit, POS_POIS_SEED);
  assert.equal(faq.length >= 6, true);
  const joined = faq.map((f) => `${f.pergunta} ${f.resposta}`).join(' ');
  assert.equal(joined.includes(`${Math.round(unit.areaPrivativa)} m²`), true);
  assert.equal(joined.includes('1140'), false);
  assert.equal(joined.includes('Apto 81'), false);
});
