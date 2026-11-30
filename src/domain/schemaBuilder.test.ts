import test from 'node:test';
import assert from 'node:assert/strict';
import {
  buildCatalogSchemaGraph,
  buildMapSchemaGraph,
  buildPropertySchemaGraph,
  validatePropertySchema,
  validateUnitSchema,
} from './schemaBuilder';
import { buildUnitSlug, getPublicEmpreendimentoUnits } from './propertyContent';
import { CORRETORES_SEED, IMOVEIS_SEED, POS_POIS_SEED } from '../data/properties';

test('gera JSON-LD @graph completo sem avisos ou erros no Rich Results para todos os imóveis', () => {
  const broker = CORRETORES_SEED[0];

  for (const imovel of IMOVEIS_SEED) {
    const report = validatePropertySchema(imovel, broker, 'https://v2.houzez.com.br', POS_POIS_SEED);
    assert.equal(report.errors.length, 0, `Erros inesperados em ${imovel.slug}: ${report.errors.join('; ')}`);
    assert.equal(report.warnings.length, 0, `Avisos inesperados em ${imovel.slug}: ${report.warnings.join('; ')}`);
    assert.equal(report.valid, true);
    assert.equal(report.entityCount, 6);

    const graph = report.graph['@graph'] as Record<string, unknown>[];
    const webPage = graph.find((e) => e['@type'] === 'WebPage');
    assert.ok(webPage);

    const residence = graph.find((e) => e['@type'] === 'Apartment' || e['@type'] === 'SingleFamilyResidence');
    const addr = residence?.['address'] as Record<string, unknown> | undefined;
    assert.equal(addr?.['streetAddress'], imovel.logradouro);
    assert.ok(Array.isArray(residence?.['amenityFeature']) && (residence?.['amenityFeature'] as unknown[]).length > 0);
    const containsPlace = residence?.['containsPlace'] as Record<string, unknown>[] | undefined;
    assert.ok(Array.isArray(containsPlace) && containsPlace.length >= 2);
    assert.equal(String(containsPlace[0]?.['url'] || '').includes(`/imovel/${imovel.slug}/`), true);

    const listing = graph.find((e) => e['@type'] === 'RealEstateListing');
    assert.equal(
      String(listing?.['description'] || '').endsWith(`Título original do empreendimento: ${imovel.titulo}.`),
      true
    );
    const offers = listing?.['offers'] as Record<string, unknown> | undefined;
    assert.equal(offers?.['@type'], 'AggregateOffer');
    const subOffers = offers?.['offers'] as Record<string, unknown>[] | undefined;
    assert.ok(Array.isArray(subOffers) && subOffers.length >= 2);
    assert.equal(String(subOffers[0]?.['url'] || '').includes(`/imovel/${imovel.slug}/`), true);

    const agent = graph.find((e) => e['@type'] === 'RealEstateAgent');
    assert.equal(agent?.['email'], broker.email);
    assert.equal('telephone' in (agent || {}), false);

    const faq = graph.find((e) => e['@type'] === 'FAQPage');
    const mainEntity = faq?.['mainEntity'] as unknown[] | undefined;
    assert.equal((mainEntity?.length || 0) >= 6, true);
  }
});

test('validateUnitSchema gera @graph completo para página individual /imovel/{slug}/{unitSlug} com containedInPlace e Breadcrumb 4 níveis', () => {
  const broker = CORRETORES_SEED[0];
  const imovel = IMOVEIS_SEED[0];
  const units = getPublicEmpreendimentoUnits(imovel);
  for (const unit of units) {
    const unitSlug = buildUnitSlug(unit);
    const report = validateUnitSchema(imovel, unit, broker, 'https://v2.houzez.com.br', POS_POIS_SEED);
    assert.equal(report.errors.length, 0, `Erros na unidade ${unitSlug}: ${report.errors.join('; ')}`);
    assert.equal(report.warnings.length, 0, `Avisos na unidade ${unitSlug}: ${report.warnings.join('; ')}`);
    assert.equal(report.valid, true);
    assert.equal(report.entityCount, 6);

    const graph = report.graph['@graph'] as Record<string, unknown>[];
    const webPage = graph.find((e) => e['@type'] === 'WebPage');
    assert.equal(webPage?.['url'], `https://v2.houzez.com.br/imovel/${imovel.slug}/${unitSlug}`);

    const listing = graph.find((e) => e['@type'] === 'RealEstateListing');
    const offer = listing?.['offers'] as Record<string, unknown> | undefined;
    assert.equal(offer?.['@type'], 'Offer');
    assert.equal(offer?.['url'], `https://v2.houzez.com.br/imovel/${imovel.slug}/${unitSlug}`);

    const residence = graph.find((e) => e['@type'] === 'Apartment' || e['@type'] === 'SingleFamilyResidence');
    const contained = residence?.['containedInPlace'] as Record<string, unknown> | undefined;
    assert.equal(contained?.['url'], `https://v2.houzez.com.br/empreendimento/${imovel.slug}`);

    const breadcrumb = graph.find((e) => e['@type'] === 'BreadcrumbList');
    const crumbs = breadcrumb?.['itemListElement'] as unknown[] | undefined;
    assert.equal(crumbs?.length, 4);

    const agent = graph.find((e) => e['@type'] === 'RealEstateAgent');
    assert.equal('telephone' in (agent || {}), false);
  }
});

test('buildPropertySchemaGraph suporta rota canônica /empreendimento/{slug}', () => {
  const broker = CORRETORES_SEED[0];
  const graphDoc = buildPropertySchemaGraph(
    IMOVEIS_SEED[0],
    broker,
    'https://v2.houzez.com.br',
    POS_POIS_SEED,
    'empreendimento'
  );
  const graph = graphDoc['@graph'] as Record<string, unknown>[];
  const webPage = graph.find((e) => e['@type'] === 'WebPage');
  assert.equal(webPage?.['url'], `https://v2.houzez.com.br/empreendimento/${IMOVEIS_SEED[0].slug}`);
});

test('buildCatalogSchemaGraph e buildMapSchemaGraph geram @graph completo para / e /mapa', () => {
  const broker = CORRETORES_SEED[0];
  const catalogGraph = buildCatalogSchemaGraph(IMOVEIS_SEED, broker)['@graph'] as Record<string, unknown>[];
  assert.equal(Boolean(catalogGraph.find((e) => e['@type'] === 'WebSite')), true);
  assert.equal(Boolean(catalogGraph.find((e) => e['@type'] === 'CollectionPage')), true);
  assert.equal(Boolean(catalogGraph.find((e) => e['@type'] === 'ItemList')), true);
  assert.equal(Boolean(catalogGraph.find((e) => e['@type'] === 'RealEstateAgent')), true);

  const mapGraph = buildMapSchemaGraph(IMOVEIS_SEED, POS_POIS_SEED, broker)['@graph'] as Record<string, unknown>[];
  assert.equal(Boolean(mapGraph.find((e) => e['@type'] === 'WebPage')), true);
  assert.equal(Boolean(mapGraph.find((e) => e['@type'] === 'CollectionPage')), true);
  assert.equal(Boolean(mapGraph.find((e) => e['@type'] === 'RealEstateAgent')), true);
});
