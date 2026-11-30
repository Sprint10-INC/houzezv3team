import type { Corretor, Imovel, PosPoi, UnidadeImovel } from './types';
import {
  buildCompletePropertyFaq,
  buildCompleteUnitFaq,
  buildEnrichedDescription,
  buildSchemaStreetAddress,
  buildSeoDisplayTitle,
  buildUnitEnrichedDescription,
  buildUnitSeoDisplayTitle,
  buildUnitSlug,
  maskSensitiveAddressInText,
} from './propertyContent';

export interface SchemaValidationReport {
  valid: boolean;
  warnings: string[];
  errors: string[];
  entityCount: number;
  graph: Record<string, unknown>;
}

function buildAgentEntity(corretor: Corretor, url: string, cidade = 'São Paulo'): Record<string, unknown> {
  const agent: Record<string, unknown> = {
    '@type': 'RealEstateAgent',
    '@id': `https://v2.houzez.com.br/#agent-${corretor.creciNormalizado}`,
    name: corretor.nome,
    identifier: corretor.creciExibicao,
    url,
    areaServed: {
      '@type': 'City',
      name: cidade,
    },
  };
  if (corretor.email) {
    agent.email = corretor.email;
  }
  return agent;
}

export function buildPropertySchemaGraph(
  imovel: Imovel,
  corretor: Corretor,
  baseUrl = 'https://v2.houzez.com.br',
  pois: PosPoi[] = [],
  routeType: 'imovel' | 'empreendimento' = 'imovel'
): Record<string, unknown> {
  const canonicalUrl = `${baseUrl}/${routeType}/${imovel.slug}`;
  const residenceType = imovel.tipologia === 'casa' ? 'SingleFamilyResidence' : 'Apartment';
  const seoTitle = buildSeoDisplayTitle(imovel);
  const fullDesc = buildEnrichedDescription(imovel, pois);
  const completeFaq = buildCompletePropertyFaq(imovel, pois);

  const images = imovel.fotos.map((f) => ({
    '@type': 'ImageObject',
    url: f.url.startsWith('http') ? f.url : `${baseUrl}${f.url}`,
    caption: maskSensitiveAddressInText(f.alt),
  }));

  const unidades = imovel.unidades && imovel.unidades.length > 0 ? imovel.unidades : [];
  const pricedUnits = unidades.filter((u) => u.preco >= 1000);
  const lowPrice =
    pricedUnits.length > 0
      ? Math.min(...pricedUnits.map((u) => u.preco))
      : imovel.precoMin;
  const highPrice =
    pricedUnits.length > 0
      ? Math.max(...pricedUnits.map((u) => u.preco), imovel.precoMax)
      : Math.max(imovel.precoMin, imovel.precoMax);

  const unitOffers = unidades.map((u) => {
    const unitUrl = `${baseUrl}/imovel/${imovel.slug}/${buildUnitSlug(u)}`;
    return {
      '@type': 'Offer',
      name: u.codigoInterno ? `${u.tipologiaNome} (${u.codigoInterno})` : u.tipologiaNome,
      price: (u.preco >= 1000 ? u.preco : imovel.precoMin).toFixed(2),
      priceCurrency: 'BRL',
      availability:
        u.statusUnidade === 'vendido'
          ? 'https://schema.org/OutOfStock'
          : u.statusUnidade === 'reservado'
            ? 'https://schema.org/LimitedAvailability'
            : 'https://schema.org/InStock',
      url: unitUrl,
    };
  });

  const offersBlock: Record<string, unknown> =
    unitOffers.length > 1
      ? {
          '@type': 'AggregateOffer',
          lowPrice: lowPrice.toFixed(2),
          highPrice: highPrice.toFixed(2),
          priceCurrency: 'BRL',
          offerCount: unitOffers.length,
          availability: 'https://schema.org/InStock',
          offers: unitOffers,
        }
      : {
          '@type': 'Offer',
          price: imovel.precoMin.toFixed(2),
          priceCurrency: 'BRL',
          availability: 'https://schema.org/InStock',
          url: unitOffers[0]?.url ?? canonicalUrl,
        };

  const amenities = (imovel.blocosLlm?.diferenciais || [])
    .map((d) => maskSensitiveAddressInText(d))
    .filter(Boolean)
    .map((name) => ({
      '@type': 'LocationFeatureSpecification',
      name,
      value: true,
    }));

  const containsPlace = unidades.map((u) => ({
    '@type': u.tipologia === 'casa' ? 'SingleFamilyResidence' : 'Apartment',
    name: u.codigoInterno ? `${u.tipologiaNome} (${u.codigoInterno})` : u.tipologiaNome,
    url: `${baseUrl}/imovel/${imovel.slug}/${buildUnitSlug(u)}`,
    numberOfRooms: u.dormitorios,
    numberOfBedrooms: u.dormitorios,
    numberOfBathroomsTotal: Math.max(1, u.suites),
    floorSize: {
      '@type': 'QuantitativeValue',
      value: u.areaPrivativa,
      unitCode: 'MTK',
    },
  }));

  const residenceEntity: Record<string, unknown> = {
    '@type': residenceType,
    '@id': `${canonicalUrl}#residence`,
    name: seoTitle,
    numberOfRooms: imovel.dormitoriosMin,
    numberOfBedrooms: imovel.dormitoriosMin,
    numberOfBathroomsTotal: Math.max(1, imovel.suitesMin),
    floorSize: {
      '@type': 'QuantitativeValue',
      value: imovel.areaMin,
      minValue: imovel.areaMin,
      maxValue: Math.max(imovel.areaMin, imovel.areaMax),
      unitCode: 'MTK',
    },
    address: {
      '@type': 'PostalAddress',
      streetAddress: buildSchemaStreetAddress(imovel),
      addressLocality: imovel.cidade,
      addressRegion: imovel.estado,
      postalCode: imovel.cep,
      addressCountry: 'BR',
    },
    geo: {
      '@type': 'GeoCoordinates',
      latitude: imovel.latitude,
      longitude: imovel.longitude,
    },
    image: images,
  };

  if (amenities.length > 0) {
    residenceEntity.amenityFeature = amenities;
  }
  if (containsPlace.length > 0) {
    residenceEntity.containsPlace = containsPlace;
  }

  const graph: Record<string, unknown>[] = [
    {
      '@type': 'WebPage',
      '@id': `${canonicalUrl}#webpage`,
      url: canonicalUrl,
      name: `${seoTitle}, ${imovel.cidade} · Houzez V2`,
      description: fullDesc,
      inLanguage: 'pt-BR',
      isPartOf: { '@id': `${baseUrl}/#website` },
      mainEntity: { '@id': `${canonicalUrl}#listing` },
      breadcrumb: { '@id': `${canonicalUrl}#breadcrumb` },
      ...(images[0] ? { primaryImageOfPage: images[0] } : {}),
    },
    {
      '@type': 'RealEstateListing',
      '@id': `${canonicalUrl}#listing`,
      name: seoTitle,
      description: fullDesc,
      url: canonicalUrl,
      datePosted: imovel.criadoEm.slice(0, 10),
      offers: offersBlock,
      mainEntity: { '@id': `${canonicalUrl}#residence` },
      provider: { '@id': `${baseUrl}/#agent-${corretor.creciNormalizado}` },
    },
    residenceEntity,
    {
      '@type': 'BreadcrumbList',
      '@id': `${canonicalUrl}#breadcrumb`,
      itemListElement: [
        { '@type': 'ListItem', position: 1, name: 'Início', item: `${baseUrl}/` },
        {
          '@type': 'ListItem',
          position: 2,
          name: imovel.bairro,
          item: `${baseUrl}/?bairro=${encodeURIComponent(imovel.bairro)}`,
        },
        { '@type': 'ListItem', position: 3, name: seoTitle, item: canonicalUrl },
      ],
    },
    buildAgentEntity(corretor, canonicalUrl, imovel.cidade),
    {
      '@type': 'FAQPage',
      '@id': `${canonicalUrl}#faq`,
      mainEntity: completeFaq.map((item) => ({
        '@type': 'Question',
        name: item.pergunta,
        acceptedAnswer: {
          '@type': 'Answer',
          text: item.resposta,
        },
      })),
    },
  ];

  return {
    '@context': 'https://schema.org',
    '@graph': graph,
  };
}

/**
 * Gera JSON-LD @graph dedicado à página individual de um imóvel/unidade (/imovel/{slug}/{unitSlug}),
 * vinculando o imóvel ao empreendimento pai via containedInPlace e BreadcrumbList de 4 níveis.
 */
export function buildUnitSchemaGraph(
  imovel: Imovel,
  unit: Omit<UnidadeImovel, 'codigoInterno'>,
  corretor: Corretor,
  baseUrl = 'https://v2.houzez.com.br',
  pois: PosPoi[] = []
): Record<string, unknown> {
  const unitSlug = buildUnitSlug(unit);
  const canonicalUrl = `${baseUrl}/imovel/${imovel.slug}/${unitSlug}`;
  const parentUrl = `${baseUrl}/empreendimento/${imovel.slug}`;
  const parentTitle = buildSeoDisplayTitle(imovel);
  const unitTitle = buildUnitSeoDisplayTitle(imovel, unit);
  const unitDesc = buildUnitEnrichedDescription(imovel, unit, pois);
  const unitFaq = buildCompleteUnitFaq(imovel, unit, pois);
  const residenceType = unit.tipologia === 'casa' ? 'SingleFamilyResidence' : 'Apartment';
  const unitPrice = unit.preco >= 1000 ? unit.preco : imovel.precoMin;

  const images = imovel.fotos.map((f) => ({
    '@type': 'ImageObject',
    url: f.url.startsWith('http') ? f.url : `${baseUrl}${f.url}`,
    caption: maskSensitiveAddressInText(f.alt),
  }));

  const amenities = (imovel.blocosLlm?.diferenciais || [])
    .map((d) => maskSensitiveAddressInText(d))
    .filter(Boolean)
    .map((name) => ({
      '@type': 'LocationFeatureSpecification',
      name,
      value: true,
    }));

  const residenceEntity: Record<string, unknown> = {
    '@type': residenceType,
    '@id': `${canonicalUrl}#residence`,
    name: unitTitle,
    numberOfRooms: Math.max(1, unit.dormitorios),
    numberOfBedrooms: Math.max(1, unit.dormitorios),
    numberOfBathroomsTotal: Math.max(1, unit.suites),
    floorSize: {
      '@type': 'QuantitativeValue',
      value: Number((unit.areaPrivativa || imovel.areaMin).toFixed(2)),
      unitCode: 'MTK',
    },
    containedInPlace: {
      '@type': 'ApartmentComplex',
      '@id': `${parentUrl}#residence`,
      name: parentTitle,
      url: parentUrl,
    },
    address: {
      '@type': 'PostalAddress',
      streetAddress: buildSchemaStreetAddress(imovel),
      addressLocality: imovel.cidade,
      addressRegion: imovel.estado,
      postalCode: imovel.cep,
      addressCountry: 'BR',
    },
    geo: {
      '@type': 'GeoCoordinates',
      latitude: imovel.latitude,
      longitude: imovel.longitude,
    },
    image: images,
  };
  if (amenities.length > 0) {
    residenceEntity.amenityFeature = amenities;
  }

  const graph: Record<string, unknown>[] = [
    {
      '@type': 'WebPage',
      '@id': `${canonicalUrl}#webpage`,
      url: canonicalUrl,
      name: `${unitTitle}, ${imovel.cidade} · Houzez V2`,
      description: unitDesc,
      inLanguage: 'pt-BR',
      isPartOf: { '@id': `${parentUrl}#webpage` },
      mainEntity: { '@id': `${canonicalUrl}#listing` },
      breadcrumb: { '@id': `${canonicalUrl}#breadcrumb` },
      ...(images[0] ? { primaryImageOfPage: images[0] } : {}),
    },
    {
      '@type': 'RealEstateListing',
      '@id': `${canonicalUrl}#listing`,
      name: unitTitle,
      description: unitDesc,
      url: canonicalUrl,
      datePosted: imovel.criadoEm.slice(0, 10),
      offers: {
        '@type': 'Offer',
        name: unit.tipologiaNome,
        price: unitPrice.toFixed(2),
        priceCurrency: 'BRL',
        availability:
          unit.statusUnidade === 'vendido'
            ? 'https://schema.org/OutOfStock'
            : unit.statusUnidade === 'reservado'
              ? 'https://schema.org/LimitedAvailability'
              : 'https://schema.org/InStock',
        url: canonicalUrl,
      },
      mainEntity: { '@id': `${canonicalUrl}#residence` },
      provider: { '@id': `${baseUrl}/#agent-${corretor.creciNormalizado}` },
    },
    residenceEntity,
    {
      '@type': 'BreadcrumbList',
      '@id': `${canonicalUrl}#breadcrumb`,
      itemListElement: [
        { '@type': 'ListItem', position: 1, name: 'Início', item: `${baseUrl}/` },
        {
          '@type': 'ListItem',
          position: 2,
          name: imovel.bairro,
          item: `${baseUrl}/?bairro=${encodeURIComponent(imovel.bairro)}`,
        },
        { '@type': 'ListItem', position: 3, name: parentTitle, item: parentUrl },
        { '@type': 'ListItem', position: 4, name: unitTitle, item: canonicalUrl },
      ],
    },
    buildAgentEntity(corretor, canonicalUrl, imovel.cidade),
    {
      '@type': 'FAQPage',
      '@id': `${canonicalUrl}#faq`,
      mainEntity: unitFaq.map((item) => ({
        '@type': 'Question',
        name: item.pergunta,
        acceptedAnswer: {
          '@type': 'Answer',
          text: item.resposta,
        },
      })),
    },
  ];

  return {
    '@context': 'https://schema.org',
    '@graph': graph,
  };
}

export function buildCatalogSchemaGraph(
  imoveis: Imovel[],
  corretor: Corretor,
  baseUrl = 'https://v2.houzez.com.br',
  page = 1
): Record<string, unknown> {
  const pageUrl = page > 1 ? `${baseUrl}/?pagina=${page}` : `${baseUrl}/`;
  return {
    '@context': 'https://schema.org',
    '@graph': [
      {
        '@type': 'WebSite',
        '@id': `${baseUrl}/#website`,
        url: `${baseUrl}/`,
        name: 'Houzez V2 · Curadoria Imobiliária',
        inLanguage: 'pt-BR',
        potentialAction: {
          '@type': 'SearchAction',
          target: `${baseUrl}/?q={search_term_string}`,
          'query-input': 'required name=search_term_string',
        },
      },
      {
        '@type': 'CollectionPage',
        '@id': `${pageUrl}#collection`,
        url: pageUrl,
        name: 'Catálogo de Empreendimentos e Imóveis Selecionados · Houzez V2',
        description: `Catálogo com ${imoveis.length} imóveis e empreendimentos selecionados em São Paulo com atendimento direto por CRECI.`,
        isPartOf: { '@id': `${baseUrl}/#website` },
        mainEntity: { '@id': `${pageUrl}#itemlist` },
      },
      {
        '@type': 'ItemList',
        '@id': `${pageUrl}#itemlist`,
        numberOfItems: imoveis.length,
        itemListElement: imoveis.slice(0, 12).map((im, idx) => ({
          '@type': 'ListItem',
          position: idx + 1,
          url: `${baseUrl}/imovel/${im.slug}`,
          name: buildSeoDisplayTitle(im),
        })),
      },
      buildAgentEntity(corretor, pageUrl),
    ],
  };
}

export function buildMapSchemaGraph(
  imoveis: Imovel[],
  pois: PosPoi[],
  corretor: Corretor,
  baseUrl = 'https://v2.houzez.com.br'
): Record<string, unknown> {
  const mapUrl = `${baseUrl}/mapa`;
  return {
    '@context': 'https://schema.org',
    '@graph': [
      {
        '@type': 'WebPage',
        '@id': `${mapUrl}#webpage`,
        url: mapUrl,
        name: 'Mapa POS Interativo · Busca Espacial em Metros · Houzez V2',
        description: `Mapa espacial com ${imoveis.length} imóveis georreferenciados e ${pois.length} pontos de interesse (POIs) ordenados por distância em metros.`,
        inLanguage: 'pt-BR',
      },
      {
        '@type': 'CollectionPage',
        '@id': `${mapUrl}#collection`,
        url: mapUrl,
        name: 'Imóveis Georreferenciados no Mapa POS',
        about: pois.map((p) => ({
          '@type': 'Place',
          name: p.nome,
          geo: {
            '@type': 'GeoCoordinates',
            latitude: p.latitude,
            longitude: p.longitude,
          },
        })),
        mainEntity: {
          '@type': 'ItemList',
          numberOfItems: imoveis.length,
          itemListElement: imoveis.slice(0, 15).map((im, idx) => ({
            '@type': 'ListItem',
            position: idx + 1,
            url: `${baseUrl}/imovel/${im.slug}`,
            name: buildSeoDisplayTitle(im),
          })),
        },
      },
      buildAgentEntity(corretor, mapUrl),
    ],
  };
}

export function validatePropertySchema(
  imovel: Imovel,
  corretor: Corretor,
  baseUrl = 'https://v2.houzez.com.br',
  pois: PosPoi[] = []
): SchemaValidationReport {
  const graphDoc = buildPropertySchemaGraph(imovel, corretor, baseUrl, pois);
  const graph = (graphDoc['@graph'] as Record<string, unknown>[]) || [];
  const errors: string[] = [];
  const warnings: string[] = [];

  const webPage = graph.find((e) => e['@type'] === 'WebPage');
  if (!webPage) {
    errors.push('WebPage ausente no @graph.');
  }

  const listing = graph.find((e) => e['@type'] === 'RealEstateListing');
  if (!listing) {
    errors.push('RealEstateListing ausente no @graph.');
  } else {
    const offers = listing['offers'] as Record<string, unknown> | undefined;
    if (!offers || offers['priceCurrency'] !== 'BRL') {
      errors.push('Offers precisa de priceCurrency = BRL.');
    } else if (offers['@type'] === 'AggregateOffer') {
      if (Number(offers['lowPrice']) <= 0 || Number(offers['offerCount']) < 1) {
        errors.push('AggregateOffer precisa de lowPrice > 0 e offerCount >= 1.');
      }
    } else if (Number(offers['price']) <= 0) {
      errors.push('Offer precisa de price > 0.');
    }
    if (!listing['datePosted']) {
      warnings.push('datePosted ausente em RealEstateListing.');
    }
  }

  const residence = graph.find(
    (e) => e['@type'] === 'Apartment' || e['@type'] === 'SingleFamilyResidence'
  );
  if (!residence) {
    errors.push('Entidade Apartment/SingleFamilyResidence ausente.');
  } else {
    const addr = residence['address'] as Record<string, unknown> | undefined;
    const geo = residence['geo'] as Record<string, unknown> | undefined;
    const imgs = residence['image'] as unknown[] | undefined;
    const amenities = residence['amenityFeature'] as unknown[] | undefined;
    if (!addr?.['streetAddress'] || !addr?.['postalCode'] || !addr?.['addressLocality']) {
      warnings.push('PostalAddress incompleto (streetAddress, addressLocality ou postalCode).');
    }
    if (typeof geo?.['latitude'] !== 'number' || typeof geo?.['longitude'] !== 'number') {
      errors.push('GeoCoordinates inválido.');
    }
    if (!imgs || imgs.length === 0) {
      warnings.push('Nenhuma ImageObject vinculada ao imóvel.');
    }
    if (!amenities || amenities.length === 0) {
      warnings.push('amenityFeature ausente em Apartment/SingleFamilyResidence.');
    }
  }

  const faq = graph.find((e) => e['@type'] === 'FAQPage');
  const faqMain = faq?.['mainEntity'] as unknown[] | undefined;
  if (!faq || !faqMain || faqMain.length < 6) {
    errors.push('FAQPage precisa de pelo menos 6 perguntas e respostas completas.');
  }

  const agent = graph.find((e) => e['@type'] === 'RealEstateAgent');
  if (!agent || !agent['identifier']) {
    warnings.push('RealEstateAgent sem CRECI/identifier.');
  }
  if (agent && 'telephone' in agent) {
    errors.push('RealEstateAgent não deve expor telephone para CTA Ligar Agora.');
  }

  return {
    valid: errors.length === 0 && warnings.length === 0,
    warnings,
    errors,
    entityCount: graph.length,
    graph: graphDoc,
  };
}

export function validateUnitSchema(
  imovel: Imovel,
  unit: Omit<UnidadeImovel, 'codigoInterno'>,
  corretor: Corretor,
  baseUrl = 'https://v2.houzez.com.br',
  pois: PosPoi[] = []
): SchemaValidationReport {
  const graphDoc = buildUnitSchemaGraph(imovel, unit, corretor, baseUrl, pois);
  const graph = (graphDoc['@graph'] as Record<string, unknown>[]) || [];
  const errors: string[] = [];
  const warnings: string[] = [];

  const listing = graph.find((e) => e['@type'] === 'RealEstateListing');
  const offers = listing?.['offers'] as Record<string, unknown> | undefined;
  if (!listing || !offers || offers['@type'] !== 'Offer' || offers['priceCurrency'] !== 'BRL') {
    errors.push('RealEstateListing da unidade precisa de Offer individual em BRL.');
  }
  const residence = graph.find(
    (e) => e['@type'] === 'Apartment' || e['@type'] === 'SingleFamilyResidence'
  );
  if (!residence || !residence['containedInPlace']) {
    errors.push('Entidade da unidade precisa referenciar containedInPlace do empreendimento.');
  }
  const breadcrumb = graph.find((e) => e['@type'] === 'BreadcrumbList');
  const crumbs = breadcrumb?.['itemListElement'] as unknown[] | undefined;
  if (!crumbs || crumbs.length < 4) {
    errors.push('BreadcrumbList da unidade precisa de 4 níveis (Início -> Bairro -> Empreendimento -> Unidade).');
  }
  const faq = graph.find((e) => e['@type'] === 'FAQPage');
  const faqMain = faq?.['mainEntity'] as unknown[] | undefined;
  if (!faq || !faqMain || faqMain.length < 6) {
    errors.push('FAQPage da unidade precisa de pelo menos 6 perguntas.');
  }
  const agent = graph.find((e) => e['@type'] === 'RealEstateAgent');
  if (agent && 'telephone' in agent) {
    errors.push('RealEstateAgent não deve expor telephone.');
  }

  return {
    valid: errors.length === 0 && warnings.length === 0,
    warnings,
    errors,
    entityCount: graph.length,
    graph: graphDoc,
  };
}

