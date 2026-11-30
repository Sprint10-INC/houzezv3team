<?php
declare(strict_types=1);

/**
 * Sub-rotina: Schema JSON-LD Completo (@graph) para todas as rotas:
 * - / (Catálogo): WebSite + CollectionPage + ItemList + RealEstateAgent
 * - /mapa (Mapa POS): WebPage + CollectionPage + Place[] + RealEstateAgent
 * - /imovel/{slug} e /empreendimento/{slug}: WebPage + RealEstateListing (datePosted, AggregateOffer/Offer)
 *   + Apartment/SingleFamilyResidence (floorSize, numberOfRooms, numberOfBedrooms, numberOfBathroomsTotal,
 *     amenityFeature, image ImageObject[], containsPlace, PostalAddress completo com número/apto, GeoCoordinates)
 *   + BreadcrumbList + RealEstateAgent + FAQPage completo (>= 6 perguntas)
 */

function hz_build_agent_schema(array $brokerCtx, string $url, string $cidade = 'São Paulo'): array {
    $agent = [
        '@type' => 'RealEstateAgent',
        '@id' => 'https://v2.houzez.com.br/#agent-' . ($brokerCtx['brokerCreciNorm'] ?? '231640F'),
        'name' => $brokerCtx['brokerName'] ?? 'Ricardo José Berardinelli',
        'identifier' => $brokerCtx['brokerCreci'] ?? 'CRECI 231640-F',
        'url' => $url,
        'areaServed' => ['@type' => 'City', 'name' => $cidade],
    ];
    if (!empty($brokerCtx['brokerEmail'])) {
        $agent['email'] = $brokerCtx['brokerEmail'];
    }
    return $agent;
}

function hz_build_catalog_schema(string $baseUrl, string $pageUrl, array $imoveis, int $totalImoveis, array $brokerCtx): string {
    $items = [];
    foreach (array_slice($imoveis, 0, 12) as $idx => $it) {
        $items[] = [
            '@type' => 'ListItem',
            'position' => $idx + 1,
            'url' => $baseUrl . '/imovel/' . $it['slug'],
            'name' => hz_seo_title($it),
        ];
    }
    $graph = [
        [
            '@type' => 'WebSite',
            '@id' => $baseUrl . '/#website',
            'url' => $baseUrl . '/',
            'name' => 'Houzez V2 · Curadoria Imobiliária',
            'inLanguage' => 'pt-BR',
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => $baseUrl . '/?q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
        ],
        [
            '@type' => 'CollectionPage',
            '@id' => $pageUrl . '#collection',
            'url' => $pageUrl,
            'name' => 'Catálogo de Empreendimentos e Imóveis Selecionados · Houzez V2',
            'description' => "Catálogo imobiliário com {$totalImoveis} empreendimentos e unidades mapeadas em São Paulo com atendimento direto por CRECI.",
            'isPartOf' => ['@id' => $baseUrl . '/#website'],
            'mainEntity' => ['@id' => $pageUrl . '#itemlist'],
        ],
        [
            '@type' => 'ItemList',
            '@id' => $pageUrl . '#itemlist',
            'numberOfItems' => $totalImoveis,
            'itemListElement' => $items,
        ],
        hz_build_agent_schema($brokerCtx, $pageUrl),
    ];
    return (string) json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function hz_build_map_schema(string $baseUrl, array $pois, array $brokerCtx): string {
    $mapUrl = $baseUrl . '/mapa';
    $aboutPlaces = [];
    foreach ($pois as $p) {
        $aboutPlaces[] = [
            '@type' => 'Place',
            'name' => $p['nome'],
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => (float) $p['lat'],
                'longitude' => (float) $p['lng'],
            ],
        ];
    }
    $graph = [
        [
            '@type' => 'WebPage',
            '@id' => $mapUrl . '#webpage',
            'url' => $mapUrl,
            'name' => 'Mapa POS Interativo · Busca Espacial em Metros · Houzez V2',
            'description' => 'Explore imóveis e empreendimentos por distância real em metros (ST_Distance_Sphere) no Mapa POS.',
            'inLanguage' => 'pt-BR',
        ],
        [
            '@type' => 'CollectionPage',
            '@id' => $mapUrl . '#collection',
            'url' => $mapUrl,
            'name' => 'Imóveis Georreferenciados no Mapa POS',
            'about' => $aboutPlaces,
        ],
        hz_build_agent_schema($brokerCtx, $mapUrl),
    ];
    return (string) json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function hz_build_property_schema(
    string $baseUrl,
    string $canonical,
    array $im,
    array $fotosRows,
    array $diferenciais,
    array $faqList,
    array $unidades,
    array $brokerCtx,
    string $seoTitle,
    string $fullDescription
): string {
    $residenceType = (($im['tipologia'] ?? '') === 'casa') ? 'SingleFamilyResidence' : 'Apartment';
    $images = [];
    foreach ($fotosRows as $idx => $f) {
        $u = (string) ($f['url_original'] ?? '');
        if ($u === '') continue;
        $images[] = [
            '@type' => 'ImageObject',
            'url' => str_starts_with($u, 'http') ? $u : ($baseUrl . $u),
            'caption' => hz_mask_address_text((string) ($f['alt_text'] ?? ($seoTitle . ' — Foto ' . ($idx + 1)))),
        ];
    }

    $unitOffers = [];
    $containsPlace = [];
    $unitPrices = [];
    foreach ($unidades as $u) {
        $uPrice = (float) ($u['preco'] ?? 0);
        if ($uPrice >= 1000) {
            $unitPrices[] = $uPrice;
        }
        $uStatus = (string) ($u['status_unidade'] ?? 'disponivel');
        $avail = $uStatus === 'vendido'
            ? 'https://schema.org/OutOfStock'
            : ($uStatus === 'reservado' ? 'https://schema.org/LimitedAvailability' : 'https://schema.org/InStock');
        $uName = trim((string) ($u['tipologia_nome'] ?? 'Unidade'));
        $uInternal = trim((string) ($u['codigo_interno'] ?? ''));
        $schemaUnitName = $uInternal !== '' ? "{$uName} ({$uInternal})" : $uName;
        $uUrl = $baseUrl . '/imovel/' . $im['slug'] . '/' . hz_unit_slug($u);

        $offerItem = [
            '@type' => 'Offer',
            'name' => $schemaUnitName,
            'priceCurrency' => 'BRL',
            'availability' => $avail,
            'url' => $uUrl,
        ];
        if ($uPrice >= 1000) {
            $offerItem['price'] = number_format($uPrice, 2, '.', '');
        }
        $unitOffers[] = $offerItem;

        $containsPlace[] = [
            '@type' => (($u['tipologia'] ?? '') === 'casa') ? 'SingleFamilyResidence' : 'Apartment',
            'name' => $schemaUnitName,
            'url' => $uUrl,
            'numberOfRooms' => max(1, (int) ($u['dormitorios'] ?? 1)),
            'numberOfBedrooms' => max(1, (int) ($u['dormitorios'] ?? 1)),
            'numberOfBathroomsTotal' => max(1, (int) ($u['suites'] ?? 1)),
            'floorSize' => [
                '@type' => 'QuantitativeValue',
                'value' => round((float) ($u['area_privativa'] ?? $im['area_min'] ?? 0), 2),
                'unitCode' => 'MTK',
            ],
        ];
    }

    $pMin = (float) ($im['preco_min'] ?? 0);
    $pMax = (float) ($im['preco_max'] ?? $pMin);
    if (count($unitOffers) > 1 && !empty($unitPrices)) {
        $offersBlock = [
            '@type' => 'AggregateOffer',
            'lowPrice' => number_format(min($unitPrices), 2, '.', ''),
            'highPrice' => number_format(max(max($unitPrices), $pMax), 2, '.', ''),
            'priceCurrency' => 'BRL',
            'offerCount' => count($unitOffers),
            'availability' => 'https://schema.org/InStock',
            'offers' => $unitOffers,
        ];
    } else {
        $offersBlock = [
            '@type' => 'Offer',
            'priceCurrency' => 'BRL',
            'availability' => 'https://schema.org/InStock',
            'url' => $canonical,
        ];
        if ($pMin >= 1000) {
            $offersBlock['price'] = number_format($pMin, 2, '.', '');
        }
    }

    $amenities = [];
    foreach ($diferenciais as $dif) {
        $amenities[] = [
            '@type' => 'LocationFeatureSpecification',
            'name' => $dif,
            'value' => true,
        ];
    }

    $aMin = (float) ($im['area_min'] ?? 0);
    $aMax = max($aMin, (float) ($im['area_max'] ?? $aMin));
    $dMin = max(1, (int) ($im['dormitorios_min'] ?? 1));
    $suites = max(1, (int) ($im['suites_min'] ?? 1));
    $datePosted = substr((string) ($im['criado_em'] ?? gmdate('Y-m-d')), 0, 10);

    $residence = [
        '@type' => $residenceType,
        '@id' => $canonical . '#residence',
        'name' => $seoTitle,
        'numberOfRooms' => $dMin,
        'numberOfBedrooms' => $dMin,
        'numberOfBathroomsTotal' => $suites,
        'floorSize' => [
            '@type' => 'QuantitativeValue',
            'value' => round($aMin, 2),
            'minValue' => round($aMin, 2),
            'maxValue' => round($aMax, 2),
            'unitCode' => 'MTK',
        ],
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => $im['logradouro'] ?: $im['bairro'],
            'addressLocality' => $im['cidade'],
            'addressRegion' => $im['estado'] ?: 'SP',
            'postalCode' => $im['cep'] ?: '01400-000',
            'addressCountry' => 'BR',
        ],
        'geo' => [
            '@type' => 'GeoCoordinates',
            'latitude' => (float) $im['latitude'],
            'longitude' => (float) $im['longitude'],
        ],
    ];
    if (!empty($images)) {
        $residence['image'] = $images;
    }
    if (!empty($amenities)) {
        $residence['amenityFeature'] = $amenities;
    }
    if (!empty($containsPlace)) {
        $residence['containsPlace'] = $containsPlace;
    }

    $webPage = [
        '@type' => 'WebPage',
        '@id' => $canonical . '#webpage',
        'url' => $canonical,
        'name' => $seoTitle . ', ' . ($im['cidade'] ?? 'São Paulo') . ' · Houzez V2',
        'description' => $fullDescription,
        'inLanguage' => 'pt-BR',
        'isPartOf' => ['@id' => $baseUrl . '/#website'],
        'mainEntity' => ['@id' => $canonical . '#listing'],
        'breadcrumb' => ['@id' => $canonical . '#breadcrumb'],
    ];
    if (!empty($images[0])) {
        $webPage['primaryImageOfPage'] = $images[0];
    }

    $agent = hz_build_agent_schema($brokerCtx, $canonical, (string) ($im['cidade'] ?? 'São Paulo'));

    $graph = [
        $webPage,
        [
            '@type' => 'RealEstateListing',
            '@id' => $canonical . '#listing',
            'name' => $seoTitle,
            'description' => $fullDescription,
            'url' => $canonical,
            'datePosted' => $datePosted,
            'offers' => $offersBlock,
            'mainEntity' => ['@id' => $canonical . '#residence'],
            'provider' => ['@id' => $agent['@id']],
        ],
        $residence,
        $agent,
        [
            '@type' => 'BreadcrumbList',
            '@id' => $canonical . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Catálogo', 'item' => $baseUrl . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $im['bairro'], 'item' => $baseUrl . '/?bairro=' . rawurlencode((string) $im['bairro'])],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $seoTitle, 'item' => $canonical],
            ],
        ],
    ];

    if (!empty($faqList)) {
        $graph[] = [
            '@type' => 'FAQPage',
            '@id' => $canonical . '#faq',
            'mainEntity' => array_map(static fn($q) => [
                '@type' => 'Question',
                'name' => hz_mask_address_text((string) ($q['pergunta'] ?? '')),
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => hz_mask_address_text((string) ($q['resposta'] ?? ''))],
            ], $faqList),
        ];
    }

    return (string) json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function hz_build_unit_schema(
    string $baseUrl,
    string $unitCanonical,
    string $empCanonical,
    array $im,
    array $u,
    array $fotosRows,
    array $diferenciais,
    array $faqList,
    array $brokerCtx,
    string $unitTitle,
    string $empTitle,
    string $fullDescription
): string {
    $residenceType = (($u['tipologia'] ?? ($im['tipologia'] ?? '')) === 'casa') ? 'SingleFamilyResidence' : 'Apartment';
    $images = [];
    foreach ($fotosRows as $idx => $f) {
        $urlImg = (string) ($f['url_original'] ?? '');
        if ($urlImg === '') continue;
        $images[] = [
            '@type' => 'ImageObject',
            'url' => str_starts_with($urlImg, 'http') ? $urlImg : ($baseUrl . $urlImg),
            'caption' => hz_mask_address_text((string) ($f['alt_text'] ?? ($unitTitle . ' — Foto ' . ($idx + 1)))),
        ];
    }
    $amenities = [];
    foreach ($diferenciais as $dif) {
        $amenities[] = ['@type' => 'LocationFeatureSpecification', 'name' => $dif, 'value' => true];
    }

    $uPrice = (float) ($u['preco'] ?? $im['preco_min'] ?? 0);
    $uStatus = (string) ($u['status_unidade'] ?? 'disponivel');
    $avail = $uStatus === 'vendido'
        ? 'https://schema.org/OutOfStock'
        : ($uStatus === 'reservado' ? 'https://schema.org/LimitedAvailability' : 'https://schema.org/InStock');
    $offer = [
        '@type' => 'Offer',
        'name' => $unitTitle,
        'priceCurrency' => 'BRL',
        'availability' => $avail,
        'url' => $unitCanonical,
    ];
    if ($uPrice >= 1000) {
        $offer['price'] = number_format($uPrice, 2, '.', '');
    }

    $areaP = round((float) ($u['area_privativa'] ?? $im['area_min'] ?? 0), 2);
    $dorms = max(1, (int) ($u['dormitorios'] ?? $im['dormitorios_min'] ?? 1));
    $suites = max(1, (int) ($u['suites'] ?? $im['suites_min'] ?? 1));
    $datePosted = substr((string) ($im['criado_em'] ?? gmdate('Y-m-d')), 0, 10);

    $residence = [
        '@type' => $residenceType,
        '@id' => $unitCanonical . '#residence',
        'name' => $unitTitle,
        'url' => $unitCanonical,
        'numberOfRooms' => $dorms,
        'numberOfBedrooms' => $dorms,
        'numberOfBathroomsTotal' => $suites,
        'floorSize' => [
            '@type' => 'QuantitativeValue',
            'value' => $areaP,
            'unitCode' => 'MTK',
        ],
        'containedInPlace' => [
            '@type' => 'ApartmentComplex',
            '@id' => $empCanonical . '#residence',
            'name' => $empTitle,
            'url' => $empCanonical,
        ],
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => $im['logradouro'] ?: $im['bairro'],
            'addressLocality' => $im['cidade'],
            'addressRegion' => $im['estado'] ?: 'SP',
            'postalCode' => $im['cep'] ?: '01400-000',
            'addressCountry' => 'BR',
        ],
        'geo' => [
            '@type' => 'GeoCoordinates',
            'latitude' => (float) $im['latitude'],
            'longitude' => (float) $im['longitude'],
        ],
    ];
    if (!empty($images)) $residence['image'] = $images;
    if (!empty($amenities)) $residence['amenityFeature'] = $amenities;

    $webPage = [
        '@type' => 'WebPage',
        '@id' => $unitCanonical . '#webpage',
        'url' => $unitCanonical,
        'name' => $unitTitle . ', ' . ($im['cidade'] ?? 'São Paulo') . ' · Houzez V2',
        'description' => $fullDescription,
        'inLanguage' => 'pt-BR',
        'isPartOf' => ['@id' => $baseUrl . '/#website'],
        'mainEntity' => ['@id' => $unitCanonical . '#listing'],
        'breadcrumb' => ['@id' => $unitCanonical . '#breadcrumb'],
    ];
    if (!empty($images[0])) $webPage['primaryImageOfPage'] = $images[0];

    $agent = hz_build_agent_schema($brokerCtx, $unitCanonical, (string) ($im['cidade'] ?? 'São Paulo'));

    $graph = [
        $webPage,
        [
            '@type' => 'RealEstateListing',
            '@id' => $unitCanonical . '#listing',
            'name' => $unitTitle,
            'description' => $fullDescription,
            'url' => $unitCanonical,
            'datePosted' => $datePosted,
            'offers' => $offer,
            'mainEntity' => ['@id' => $unitCanonical . '#residence'],
            'provider' => ['@id' => $agent['@id']],
        ],
        $residence,
        $agent,
        [
            '@type' => 'BreadcrumbList',
            '@id' => $unitCanonical . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Catálogo', 'item' => $baseUrl . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $im['bairro'], 'item' => $baseUrl . '/?bairro=' . rawurlencode((string) $im['bairro'])],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $empTitle, 'item' => $empCanonical],
                ['@type' => 'ListItem', 'position' => 4, 'name' => $unitTitle, 'item' => $unitCanonical],
            ],
        ],
    ];

    if (!empty($faqList)) {
        $graph[] = [
            '@type' => 'FAQPage',
            '@id' => $unitCanonical . '#faq',
            'mainEntity' => array_map(static fn($q) => [
                '@type' => 'Question',
                'name' => hz_mask_address_text((string) ($q['pergunta'] ?? '')),
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => hz_mask_address_text((string) ($q['resposta'] ?? ''))],
            ], $faqList),
        ];
    }

    return (string) json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
