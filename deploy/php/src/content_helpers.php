<?php
declare(strict_types=1);

/**
 * Sub-rotina: Conteúdo SEO, mascaramento de número/apto, FAQ completo e sincronização Órulo (fotos + unidades)
 */

function hz_clean_street(string $logradouro): string {
    $s = trim($logradouro);
    if ($s === '') {
        return '';
    }
    $s = (string) preg_replace('/(?:\s*[-–,\/]\s*|\s+)(?:apto?\.?|apartamento|ap\.?|unid(?:ade)?\.?|conj(?:unto)?\.?|cj\.?|sala|sl\.?|bloco|bl\.?|torre|lote|quadra|andar|pav(?:imento)?\.?|cobertura|loja|lj\.?)\b.*$/iu', '', $s);
    $s = (string) preg_replace('/,?\s*(?:n[º°o\.]*|num(?:ero|éro)?\.?)\s*(?:\d+[a-zA-Z0-9\-\/]*|s\/n).*$/iu', '', $s);
    $s = (string) preg_replace('/,\s*(?:\d+[a-zA-Z0-9\-\/]*|s\/n).*$/iu', '', $s);
    if (!preg_match('/^(?:Rua|R\.|Avenida|Av\.|Alameda|Al\.|Travessa|Tv\.|Praça|Praca|Largo)\s+\d+[a-zA-Z]?$/iu', $s)) {
        $s = (string) preg_replace('/\s+\d+[a-zA-Z]?$/u', '', $s);
    }
    $s = trim((string) preg_replace('/[,;\-\s]+$/u', '', $s));
    if ($s === '' || preg_match('/^(?:rua|r\.?|avenida|av\.?|alameda|al\.?|travessa|tv\.?|estrada|est\.?|praça|praca|pç\.?|largo|rodovia|rod\.?)$/iu', $s)) {
        return '';
    }
    return $s;
}

function hz_mask_address_text(string $text): string {
    $out = trim($text);
    if ($out === '') {
        return '';
    }
    $out = (string) preg_replace('/(\b(?:Rua|R\.|Avenida|Av\.|Alameda|Al\.|Travessa|Tv\.|Estrada|Est\.|Praça|Praca|Pç\.|Largo|Rodovia|Rod\.)\s+[^,.\n;]{2,65}?)\s*(?:,\s*|\s+n[º°o\.]*\s*)(?:\d+[a-zA-Z0-9\-\/]*|s\/n)(?:\s*[-–,]?\s*(?:apto?\.?|apartamento|ap\.?|unid(?:ade)?\.?|conj(?:unto)?\.?|cj\.?|bloco|bl\.?|torre)\s*[a-zA-Z0-9º°ª\-\/]*)?/iu', '$1', $out);
    $out = (string) preg_replace('/(?:,\s*|\s*[-–]\s*|\s+)?\b(?:apto?\.?|ap\.?|apartamento(?=\s+(?:n[º°\.]*\s*)?\d+\b(?!\s*(?:dorm|su[íi]te|quarto|vaga|m²|m2|metro|andar|banheiro|por\s+andar)))|unid(?:ade)?\.?|conj(?:unto)?\.?|cj\.?)\s*(?:n[º°\.]*\s*)?\d+[a-zA-Z0-9\-\/]*\b/iu', '', $out);
    $out = (string) preg_replace('/\s{2,}/u', ' ', $out);
    $out = (string) preg_replace('/\s+([,.;])/u', '$1', $out);
    return trim($out);
}

function hz_seo_title(array $im): string {
    $tipo = hz_tipologia_label((string) ($im['tipologia'] ?? 'apartamento'));
    if ($tipo === 'Comercial') {
        $tipo = 'Imóvel comercial';
    }
    $suites = (int) ($im['suites_min'] ?? 0);
    $dmin = (int) ($im['dormitorios_min'] ?? 0);
    $dmax = (int) ($im['dormitorios_max'] ?? 0);
    if ($suites >= 2) {
        $dormsPart = 'com ' . $suites . ' suítes';
    } elseif ($suites === 1 && $dmin <= 1) {
        $dormsPart = 'com 1 suíte';
    } elseif ($dmax > $dmin && $dmin > 0) {
        $dormsPart = 'com ' . $dmin . ' a ' . $dmax . ' dormitórios';
    } elseif ($dmin === 1) {
        $dormsPart = 'com 1 dormitório';
    } elseif ($dmin > 1) {
        $dormsPart = 'com ' . $dmin . '+ dormitórios';
    } else {
        $dormsPart = 'selecionado';
    }
    $amin = (int) round((float) ($im['area_min'] ?? 0));
    $amax = (int) round((float) ($im['area_max'] ?? 0));
    $areaPart = '';
    if ($amin > 0) {
        $areaPart = $amax > $amin ? " · {$amin}–{$amax} m²" : " · {$amin} m²";
    }
    $bairro = trim((string) ($im['bairro'] ?? 'São Paulo'));
    return trim("{$tipo} {$dormsPart}{$areaPart} em {$bairro}");
}

function hz_full_description(array $im, array $diferenciais = [], string $perfilIdeal = '', array $nearestPois = [], bool $compact = false): string {
    $originalTitle = trim((string) ($im['titulo'] ?? ''));
    $bairro = trim((string) ($im['bairro'] ?? ''));
    $cidade = trim((string) ($im['cidade'] ?? 'São Paulo'));
    $estado = trim((string) ($im['estado'] ?? 'SP')) ?: 'SP';
    $street = hz_clean_street((string) ($im['logradouro'] ?? ''));
    $tipoProse = ['apartamento' => 'apartamento', 'cobertura' => 'cobertura', 'casa' => 'casa suspensa', 'studio' => 'studio / loft', 'comercial' => 'conjunto comercial'][(string) ($im['tipologia'] ?? 'apartamento')] ?? 'apartamento';
    $statusProse = ['lancamento' => 'em fase de lançamento', 'em_construcao' => 'em construção', 'pronto' => 'pronto para morar', 'usado' => 'de revenda selecionada'][(string) ($im['status_obra'] ?? 'lancamento')] ?? 'selecionado';

    $amin = (int) round((float) ($im['area_min'] ?? 0));
    $amax = (int) round((float) ($im['area_max'] ?? 0));
    $areaText = $amin > 0 ? ($amax > $amin ? "{$amin} a {$amax} m² privativos" : "{$amin} m² privativos") : 'metragens amplas';

    $dmin = (int) ($im['dormitorios_min'] ?? 0);
    $dmax = (int) ($im['dormitorios_max'] ?? 0);
    $dormsText = $dmax > $dmin ? "{$dmin} a {$dmax} dormitórios" : ($dmin === 1 ? '1 dormitório' : max(1, $dmin) . '+ dormitórios');
    $suites = (int) ($im['suites_min'] ?? 0);
    $suitesText = $suites > 0 ? ", {$suites} " . ($suites === 1 ? 'suíte' : 'suítes') : '';
    $vagas = (int) ($im['vagas_min'] ?? 0);
    $vagasText = $vagas > 0 ? " e {$vagas} " . ($vagas === 1 ? 'vaga de garagem' : 'vagas de garagem') : '';
    $preco = (float) ($im['preco_min'] ?? 0);
    $priceText = $preco >= 1000 ? ', com unidades a partir de ' . hz_money($preco) : '';

    $streetClause = $street !== '' ? "na {$street}, " : '';
    $tipoCap = ucfirst($tipoProse);
    $p1 = $compact
        ? "{$tipoCap} {$statusProse} " . ($street !== '' ? "na {$street}, " : 'em ') . "{$bairro}, com {$areaText}, {$dormsText}{$suitesText}."
        : "Localizado {$streetClause}em {$bairro}, {$cidade}/{$estado}, este {$tipoProse} {$statusProse} reúne plantas de {$areaText}, com {$dormsText}{$suitesText}{$vagasText}{$priceText}.";

    $rawBase = hz_mask_address_text((string) ($im['resumo_llm'] ?? ''));
    if ($originalTitle !== '' && $rawBase !== '') {
        $qTitle = preg_quote($originalTitle, '/');
        $rawBase = (string) preg_replace('/^(?:o|a|os|as)?\s*' . $qTitle . '(?:\s+em\s+[^:]+:)?\s*(?:entrega|oferece|apresenta|reúne)?\s*/iu', '', $rawBase);
        $rawBase = (string) preg_replace('/t[íi]tulo\s+original\s+do\s+empreendimento:\s*' . $qTitle . '\.?/iu', '', $rawBase);
        $rawBase = (string) preg_replace('/refer[êe]ncia\s+original(?:\s+do\s+empreendimento)?:\s*' . $qTitle . '\.?/iu', '', $rawBase);
        $rawBase = trim((string) str_ireplace($originalTitle, 'este empreendimento', $rawBase));
    }

    $cleanDiffs = [];
    foreach (array_slice($diferenciais, 0, 5) as $d) {
        $cd = hz_mask_address_text((string) $d);
        if ($cd !== '') $cleanDiffs[] = $cd;
    }

    $parts = [$p1];
    if (!$compact) {
        if ($rawBase !== '' && strlen($rawBase) > 28 && !preg_match('/^unidades\s+a\s+partir\s+de/iu', $rawBase)) {
            $firstChar = mb_strtoupper(mb_substr($rawBase, 0, 1, 'UTF-8'), 'UTF-8');
            $restStr = mb_substr($rawBase, 1, null, 'UTF-8');
            $baseDone = $firstChar . $restStr;
            $parts[] = str_ends_with($baseDone, '.') ? $baseDone : $baseDone . '.';
        }
        if (!empty($cleanDiffs)) {
            $parts[] = 'Entre os principais diferenciais construtivos e de lazer do projeto estão: ' . implode('; ', $cleanDiffs) . '.';
        }
        $entrega = trim((string) ($im['entrega_prevista'] ?? ''));
        if ($entrega !== '' && stripos($entrega, 'pronto') === false) {
            $parts[] = "Previsão de entrega: {$entrega}.";
        }
        $perfilClean = hz_mask_address_text($perfilIdeal);
        $poiList = [];
        foreach (array_slice($nearestPois, 0, 2) as $np) {
            if (!empty($np['nome']) && isset($np['dist'])) {
                $poiList[] = trim((string) $np['nome']) . ' (' . hz_fmt_dist((int) $np['dist']) . ')';
            }
        }
        $poiText = !empty($poiList) ? ' Proximidade estratégica medida a ' . implode(' e ', $poiList) . ', unindo mobilidade urbana e liquidez patrimonial.' : '';
        if ($perfilClean !== '' || $poiText !== '') {
            $parts[] = trim($perfilClean . $poiText);
        }
    }

    if ($originalTitle !== '') {
        $parts[] = "Título original do empreendimento: {$originalTitle}.";
    }
    return trim((string) preg_replace('/\s{2,}/u', ' ', implode(' ', array_filter($parts))));
}

function hz_format_address(array $im): string {
    $parts = [];
    $street = hz_clean_street((string) ($im['logradouro'] ?? ''));
    if ($street !== '') {
        $parts[] = $street;
    }
    $bairro = trim((string) ($im['bairro'] ?? ''));
    if ($bairro !== '') {
        $parts[] = $bairro;
    }
    $cidade = trim((string) ($im['cidade'] ?? ''));
    $uf = trim((string) ($im['estado'] ?? 'SP'));
    if ($cidade !== '') {
        $parts[] = $cidade . ($uf !== '' ? '/' . $uf : '');
    }
    return implode(' · ', $parts);
}

function hz_normalize_features(mixed $raw, string $bairro): array {
    $out = [];
    if (is_array($raw)) {
        foreach ($raw as $item) {
            if (is_string($item) && trim($item) !== '') {
                $out[] = hz_mask_address_text(trim($item));
            } elseif (is_array($item)) {
                $lbl = trim((string) ($item['name'] ?? $item['title'] ?? $item['label'] ?? $item['description'] ?? ''));
                if ($lbl !== '') {
                    $out[] = hz_mask_address_text($lbl);
                }
            }
        }
    }
    $out = array_values(array_unique(array_filter($out)));
    if (empty($out)) {
        return ['Localização estratégica em ' . $bairro, 'Plantas inteligentes com boa iluminação'];
    }
    return array_slice($out, 0, 14);
}

function hz_build_complete_faq(array $im, array $existingFaq = [], array $diferenciais = [], array $nearestPois = [], array $unidades = []): array {
    $seoTitle = hz_seo_title($im);
    $bairro = trim((string) ($im['bairro'] ?? 'São Paulo'));
    $cidade = trim((string) ($im['cidade'] ?? 'São Paulo'));
    $estado = trim((string) ($im['estado'] ?? 'SP')) ?: 'SP';
    $street = hz_clean_street((string) ($im['logradouro'] ?? ''));
    $amin = (int) round((float) ($im['area_min'] ?? 0));
    $amax = (int) round((float) ($im['area_max'] ?? 0));
    $areaRange = $amax > $amin ? "{$amin} a {$amax} m²" : ($amin > 0 ? "{$amin} m²" : 'metragens variadas');
    $dmin = (int) ($im['dormitorios_min'] ?? 1);
    $dmax = (int) ($im['dormitorios_max'] ?? $dmin);
    $dormsRange = $dmax > $dmin ? "{$dmin} a {$dmax} dormitórios" : "{$dmin} " . ($dmin === 1 ? 'dormitório' : 'dormitórios');
    $suites = (int) ($im['suites_min'] ?? 0);
    $vagas = (int) ($im['vagas_min'] ?? 0);
    $pmin = (float) ($im['preco_min'] ?? 0);
    $pmax = (float) ($im['preco_max'] ?? $pmin);
    $priceStr = $pmin >= 1000
        ? ($pmax > $pmin ? 'entre ' . hz_money($pmin) . ' e ' . hz_money($pmax) : 'a partir de ' . hz_money($pmin))
        : 'mediante consulta direta da tabela vigente';
    $statusObra = (string) ($im['status_obra'] ?? 'lancamento');
    $entrega = trim((string) ($im['entrega_prevista'] ?? ''));

    $poiParts = [];
    foreach (array_slice($nearestPois, 0, 3) as $np) {
        if (!empty($np['nome']) && isset($np['dist'])) {
            $poiParts[] = trim((string) $np['nome']) . ' (' . hz_fmt_dist((int) $np['dist']) . ')';
        }
    }
    $nearestText = !empty($poiParts) ? ' Entre as referências medidas em raio urbano estão ' . implode(', ', $poiParts) . '.' : '';

    $unitCount = count($unidades);
    $unitSummary = $unitCount > 0 ? "{$unitCount} tipologias/unidades mapeadas" : 'plantas selecionadas';

    $generated = [
        [
            'pergunta' => "Quais metragens, dormitórios e vagas estão disponíveis neste imóvel em {$bairro}?",
            'resposta' => "O empreendimento conta com {$unitSummary} de {$areaRange} privativos, configuradas com {$dormsRange}, {$suites} " . ($suites === 1 ? 'suíte' : 'suítes') . " e {$vagas} " . ($vagas === 1 ? 'vaga de garagem' : 'vagas de garagem') . '.',
        ],
        [
            'pergunta' => "Qual é a faixa de valores e as condições de financiamento ou pagamento em {$bairro}?",
            'resposta' => "As unidades disponíveis possuem valores {$priceStr}, sujeitos à tabela vigente. " . ($statusObra === 'pronto'
                ? 'Por ser imóvel pronto com Habite-se, aceita financiamento bancário imediato e uso de FGTS conforme enquadramento.'
                : 'Durante o período de obras é possível estruturar fluxo parcelado direto com a incorporadora e saldo financiado na entrega.'),
        ],
        [
            'pergunta' => "Qual o estágio da obra e a previsão de entrega para \"{$seoTitle}\"?",
            'resposta' => $statusObra === 'pronto'
                ? 'O empreendimento encontra-se pronto para morar, com visitação privativa mediante agendamento com o consultor responsável.'
                : 'O empreendimento encontra-se ' . strtolower(hz_status_label($statusObra)) . ($entrega !== '' ? ", com entrega prevista para {$entrega}." : ', com cronograma atualizado diretamente pela incorporadora.'),
        ],
        [
            'pergunta' => 'Quais são os principais diferenciais construtivos e itens de lazer do condomínio?',
            'resposta' => !empty($diferenciais)
                ? 'Entre os principais diferenciais e itens de infraestrutura estão: ' . implode('; ', array_slice($diferenciais, 0, 8)) . '.'
                : "Projeto com arquitetura contemporânea, lazer equipado, portaria e infraestrutura completa em {$bairro}.",
        ],
        [
            'pergunta' => 'Onde fica o empreendimento e quais pontos de referência estão próximos?',
            'resposta' => ($street !== '' ? "Situado na região da {$street}, em {$bairro} ({$cidade}/{$estado})" : "Situado em localização nobre de {$bairro} ({$cidade}/{$estado})")
                . ", com acesso rápido a serviços, parques e mobilidade.{$nearestText} O número exato da via é fornecido exclusivamente no atendimento consultivo antes da visita.",
        ],
        [
            'pergunta' => 'Como acessar o book técnico, plantas e disponibilidade atualizada com corretor CRECI?',
            'resposta' => 'Clique no botão de WhatsApp nesta página para falar com o consultor responsável, que envia o material completo em PDF, valores atualizados por andar/tipologia e agenda sua visita.',
        ],
    ];

    $merged = [];
    $seen = [];
    $pushFaq = static function (mixed $item) use (&$merged, &$seen): void {
        if (!is_array($item)) return;
        $q = hz_mask_address_text((string) ($item['pergunta'] ?? ''));
        $a = hz_mask_address_text((string) ($item['resposta'] ?? ''));
        if ($q === '' || $a === '') return;
        $k = mb_strtolower($q, 'UTF-8');
        if (isset($seen[$k])) return;
        $seen[$k] = true;
        $merged[] = ['pergunta' => $q, 'resposta' => $a];
    };

    foreach ($existingFaq as $ex) {
        $pushFaq($ex);
    }
    foreach ($generated as $gen) {
        $pushFaq($gen);
    }

    return array_slice($merged, 0, 8);
}

function hz_slugify_token(string $v): string {
    $s = mb_strtolower(trim($v), 'UTF-8');
    $map = [
        'á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o',
        'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n','²'=>'2',
    ];
    $s = strtr($s, $map);
    $s = (string) preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim($s, '-');
    return substr($s, 0, 64);
}

function hz_unit_slug(array $u): string {
    $rawName = hz_mask_address_text((string) ($u['tipologia_nome'] ?? 'unidade'));
    $base = hz_slugify_token($rawName);
    if ($base === '') {
        $base = hz_slugify_token((string) ($u['tipologia'] ?? 'unidade')) ?: 'unidade';
    }
    $area = (int) round((float) ($u['area_privativa'] ?? 0));
    $dorms = max(1, (int) ($u['dormitorios'] ?? 1));
    $idNum = (int) ($u['id'] ?? 0);
    $suffix = $idNum > 0
        ? ('u' . $idNum)
        : substr(hz_slugify_token((string) ($u['orulo_unit_id'] ?? 'tipo')) ?: 'tipo', 0, 14);

    $parts = [$base];
    if ($area > 0 && !str_contains($base, $area . 'm2')) {
        $parts[] = $area . 'm2';
    }
    if (!str_contains($base, $dorms . '-dorm')) {
        $parts[] = $dorms . '-dorm';
    }
    $parts[] = $suffix;
    return substr(implode('-', $parts), 0, 110);
}

function hz_unit_seo_title(array $im, array $u): string {
    $rawTip = hz_mask_address_text(trim((string) ($u['tipologia_nome'] ?? '')));
    $tipo = $rawTip !== '' ? $rawTip : hz_tipologia_label((string) ($u['tipologia'] ?? ($im['tipologia'] ?? 'apartamento')));
    $area = (int) round((float) ($u['area_privativa'] ?? 0));
    $dorms = max(1, (int) ($u['dormitorios'] ?? 1));
    $suites = max(0, (int) ($u['suites'] ?? 0));
    $vagas = max(0, (int) ($u['vagas'] ?? 0));
    $bairro = trim((string) ($im['bairro'] ?? 'São Paulo'));

    $areaPart = $area > 0 ? " de {$area} m²" : '';
    $dormsPart = $suites >= 2
        ? " com {$suites} suítes"
        : ($suites === 1 && $dorms <= 1
            ? ' com 1 suíte'
            : ($dorms === 1 ? ' com 1 dormitório' : " com {$dorms} dormitórios"));
    $vagasPart = $vagas > 0 ? ' e ' . $vagas . ($vagas === 1 ? ' vaga' : ' vagas') : '';
    return trim("{$tipo}{$areaPart}{$dormsPart}{$vagasPart} em {$bairro}");
}

function hz_unit_full_description(
    array $im,
    array $u,
    array $diferenciais = [],
    string $perfilIdeal = '',
    array $nearestPois = [],
    bool $compact = false
): string {
    $bairro = trim((string) ($im['bairro'] ?? 'São Paulo'));
    $cidade = trim((string) ($im['cidade'] ?? 'São Paulo'));
    $estado = trim((string) ($im['estado'] ?? 'SP')) ?: 'SP';
    $street = hz_clean_street((string) ($im['logradouro'] ?? ''));
    $area = (int) round((float) ($u['area_privativa'] ?? 0));
    $areaTot = (int) round((float) ($u['area_total'] ?? 0));
    $dorms = max(1, (int) ($u['dormitorios'] ?? 1));
    $suites = max(0, (int) ($u['suites'] ?? 0));
    $vagas = max(0, (int) ($u['vagas'] ?? 0));
    $preco = (float) ($u['preco'] ?? 0);
    $unitName = hz_mask_address_text(trim((string) ($u['tipologia_nome'] ?? 'Unidade selecionada')));
    $statusProse = ['lancamento' => 'em fase de lançamento', 'em_construcao' => 'em construção', 'pronto' => 'pronto para morar', 'usado' => 'de revenda selecionada'][(string) ($im['status_obra'] ?? 'lancamento')] ?? 'selecionado';

    $areaText = $area > 0
        ? ($areaTot > $area ? "{$area} m² privativos ({$areaTot} m² totais)" : "{$area} m² privativos")
        : 'metragem ampla';
    $dormsText = $dorms === 1 ? '1 dormitório' : "{$dorms} dormitórios";
    $suitesText = $suites > 0 ? ", {$suites} " . ($suites === 1 ? 'suíte' : 'suítes') : '';
    $vagasText = $vagas > 0 ? " e {$vagas} " . ($vagas === 1 ? 'vaga de garagem' : 'vagas de garagem') : '';
    $priceSqm = ($preco >= 1000 && $area > 0) ? round($preco / $area) : 0;
    $priceText = $preco >= 1000
        ? ', ofertada por ' . hz_money($preco) . ($priceSqm > 0 ? ' (' . hz_money((float) $priceSqm) . '/m²)' : '')
        : ', com tabela sob consulta direta';

    $streetClause = $street !== '' ? "na {$street}, " : '';
    $p1 = $compact
        ? "{$unitName} {$statusProse} em {$bairro} com {$areaText}, {$dormsText}{$suitesText}{$vagasText}{$priceText}."
        : "Unidade {$unitName} ({$statusProse}) localizada {$streetClause}em {$bairro}, {$cidade}/{$estado}, com {$areaText}, {$dormsText}{$suitesText}{$vagasText}{$priceText}.";

    $parts = [$p1];
    if (!$compact) {
        $cleanDiffs = array_slice(array_values(array_filter(array_map('hz_mask_address_text', $diferenciais))), 0, 5);
        if (!empty($cleanDiffs)) {
            $parts[] = 'O condomínio oferece infraestrutura completa: ' . implode('; ', $cleanDiffs) . '.';
        }
        $entrega = trim((string) ($im['entrega_prevista'] ?? ''));
        if ($entrega !== '' && stripos($entrega, 'pronto') === false) {
            $parts[] = "Previsão de entrega do empreendimento: {$entrega}.";
        }
        $poiList = [];
        foreach (array_slice($nearestPois, 0, 2) as $np) {
            if (!empty($np['nome']) && isset($np['dist'])) {
                $poiList[] = trim((string) $np['nome']) . ' (' . hz_fmt_dist((int) $np['dist']) . ')';
            }
        }
        if (!empty($poiList)) {
            $parts[] = 'Proximidade estratégica medida via ST_Distance_Sphere a ' . implode(' e ', $poiList) . '.';
        }
        $perfilClean = hz_mask_address_text($perfilIdeal);
        if ($perfilClean !== '') {
            $parts[] = $perfilClean;
        }
    }
    $originalTitle = trim((string) ($im['titulo'] ?? ''));
    if ($originalTitle !== '') {
        $parts[] = "Parte do empreendimento {$originalTitle}.";
    }
    return trim((string) preg_replace('/\s{2,}/u', ' ', implode(' ', array_filter($parts))));
}

function hz_build_complete_unit_faq(array $im, array $u, array $diferenciais = [], array $nearestPois = [], int $totalUnits = 1): array {
    $unitTitle = hz_unit_seo_title($im, $u);
    $bairro = trim((string) ($im['bairro'] ?? 'São Paulo'));
    $cidade = trim((string) ($im['cidade'] ?? 'São Paulo'));
    $estado = trim((string) ($im['estado'] ?? 'SP')) ?: 'SP';
    $street = hz_clean_street((string) ($im['logradouro'] ?? ''));
    $area = (int) round((float) ($u['area_privativa'] ?? 0));
    $areaTot = (int) round((float) ($u['area_total'] ?? 0));
    $dorms = max(1, (int) ($u['dormitorios'] ?? 1));
    $suites = max(0, (int) ($u['suites'] ?? 0));
    $vagas = max(0, (int) ($u['vagas'] ?? 0));
    $preco = (float) ($u['preco'] ?? 0);
    $priceSqm = ($preco >= 1000 && $area > 0) ? round($preco / $area) : 0;
    $statusObra = (string) ($im['status_obra'] ?? 'lancamento');
    $entrega = trim((string) ($im['entrega_prevista'] ?? ''));
    $uStatus = (string) ($u['status_unidade'] ?? 'disponivel');
    $statusUnidadeTxt = $uStatus === 'vendido' ? 'vendida' : ($uStatus === 'reservado' ? 'sob reserva' : 'disponível para negociação');

    $poiParts = [];
    foreach (array_slice($nearestPois, 0, 3) as $np) {
        if (!empty($np['nome']) && isset($np['dist'])) {
            $poiParts[] = trim((string) $np['nome']) . ' (' . hz_fmt_dist((int) $np['dist']) . ')';
        }
    }
    $nearestText = !empty($poiParts) ? ' Referências medidas: ' . implode(', ', $poiParts) . '.' : '';

    return [
        [
            'pergunta' => "Quais são as dimensões exatas, dormitórios e vagas desta unidade de {$area} m² em {$bairro}?",
            'resposta' => "Esta unidade possui {$area} m² privativos" . ($areaTot > $area ? " ({$areaTot} m² de área total)" : '') . ", distribuídos em {$dorms} " . ($dorms === 1 ? 'dormitório' : 'dormitórios') . ", {$suites} " . ($suites === 1 ? 'suíte' : 'suítes') . " e {$vagas} " . ($vagas === 1 ? 'vaga de garagem' : 'vagas de garagem') . ", encontrando-se atualmente {$statusUnidadeTxt}.",
        ],
        [
            'pergunta' => "Qual é o valor de venda e o preço por metro quadrado desta planta de {$area} m²?",
            'resposta' => $preco >= 1000
                ? 'O valor de referência desta configuração é ' . hz_money($preco) . ($priceSqm > 0 ? ', equivalente a ' . hz_money((float) $priceSqm) . '/m² privativo' : '') . '. ' . ($statusObra === 'pronto' ? 'Aceita financiamento bancário imediato.' : 'Permite fluxo parcelado durante a obra e saldo financiado na entrega.')
                : 'O valor desta planta está sob consulta direta da tabela vigente, com simulação de fluxo de obra ou financiamento bancário pelo consultor CRECI.',
        ],
        [
            'pergunta' => "Qual o estágio da obra e previsão de entrega para \"{$unitTitle}\"?",
            'resposta' => $statusObra === 'pronto'
                ? 'O empreendimento já está pronto para morar, com visitação agendada mediante contato prévio com o corretor responsável.'
                : 'O empreendimento encontra-se ' . strtolower(hz_status_label($statusObra)) . ($entrega !== '' ? ", com entrega prevista para {$entrega}." : ', com cronograma oficial fornecido pela incorporadora.'),
        ],
        [
            'pergunta' => 'Quais áreas de lazer e diferenciais do condomínio acompanham esta unidade?',
            'resposta' => !empty($diferenciais)
                ? 'Esta unidade integra um condomínio equipado com: ' . implode('; ', array_slice($diferenciais, 0, 8)) . '.'
                : "Condomínio completo com lazer equipado, portaria e infraestrutura de alto padrão em {$bairro}.",
        ],
        [
            'pergunta' => "Onde fica localizada esta unidade em {$bairro} e quais pontos estão próximos?",
            'resposta' => ($street !== '' ? "Situada na região da {$street}, em {$bairro} ({$cidade}/{$estado})" : "Situada em região valorizada de {$bairro} ({$cidade}/{$estado})") . ".{$nearestText} Por privacidade comercial, o número exato da via e a identificação interna da unidade são informados no atendimento consultivo.",
        ],
        [
            'pergunta' => 'Existem outras metragens ou plantas disponíveis no mesmo empreendimento?',
            'resposta' => $totalUnits > 1
                ? "Sim. O empreendimento conta com {$totalUnits} unidades/tipologias publicadas, todas com páginas individuais interligadas e comparativo completo na página principal do empreendimento."
                : 'Consulte o corretor responsável no WhatsApp para confirmar opções de andares, posição solar e disponibilidade atualizada.',
        ],
    ];
}

function hz_extract_img_url(mixed $img): ?string {
    if (is_string($img) && str_starts_with($img, 'http')) {
        return $img;
    }
    if (!is_array($img)) {
        return null;
    }
    foreach (['2280x1800', '1024x1024', '2000x1500', '1000x1000', 'original', 'url', '520x280', 'large', 'medium', '200x140'] as $k) {
        if (isset($img[$k])) {
            $nested = hz_extract_img_url($img[$k]);
            if ($nested !== null) {
                return $nested;
            }
        }
    }
    foreach ($img as $val) {
        $nested = hz_extract_img_url($val);
        if ($nested !== null) {
            return $nested;
        }
    }
    return null;
}

function hz_http_request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 7): array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => $code, 'body' => is_string($resp) ? $resp : ''];
    }
    $opts = ['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'timeout' => $timeout, 'ignore_errors' => true]];
    if ($body !== null) {
        $opts['http']['content'] = $body;
    }
    $ctx = stream_context_create($opts);
    $resp = @file_get_contents($url, false, $ctx);
    $code = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $hm)) {
        $code = (int) $hm[1];
    }
    return ['code' => $code, 'body' => is_string($resp) ? $resp : ''];
}

function hz_get_orulo_token(array $env, ?Redis $redis, bool $refresh = false): ?string {
    if (!$refresh && $redis) {
        try {
            $cached = $redis->get('hz:orulo:oauth_token');
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        } catch (Throwable) {}
    }
    $cid = trim((string) ($env['ORULO_CLIENT_ID'] ?? ''));
    $csec = trim((string) ($env['ORULO_CLIENT_SECRET'] ?? ''));
    if ($cid === '' || $csec === '') {
        return null;
    }
    $res = hz_http_request('POST', 'https://www.orulo.com.br/oauth/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
        'client_id' => $cid,
        'client_secret' => $csec,
        'grant_type' => 'client_credentials',
    ]), 8);
    if ($res['code'] >= 200 && $res['code'] < 300) {
        $td = json_decode($res['body'], true);
        if (is_array($td) && !empty($td['access_token'])) {
            $tok = (string) $td['access_token'];
            if ($redis) {
                try {
                    $ttl = max(60, (int) ($td['expires_in'] ?? 3600) - 120);
                    $redis->setex('hz:orulo:oauth_token', $ttl, $tok);
                } catch (Throwable) {}
            }
            return $tok;
        }
    }
    return null;
}

/**
 * Dispara a fila de fotos (hz-fotos-sync.php) sem esperar a resposta.
 *
 * Única implementação: o importador e a própria fila usam esta função, então
 * cabeçalho, Basic Auth, timeout curto e fallback sem cURL não se repetem.
 */
function hz_fotos_kick(string $baseUrl, array $env, int $lote = 4, int $pausa = 900, bool $inicio = false, int $paginas = 2): bool
{
    $url = $baseUrl . '/hz-fotos-sync.php?k=hzfotos-v3&lote=' . max(1, min(10, $lote))
        . '&pausa=' . max(0, min(5000, $pausa)) . '&paginas=' . max(1, min(3, $paginas))
        . ($inicio ? '&inicio=1' : '');
    $host = (string) (parse_url($url, PHP_URL_HOST) ?: '');
    $path = (string) (parse_url($url, PHP_URL_PATH) ?: '/') . '?' . (string) (parse_url($url, PHP_URL_QUERY) ?: '');
    $headers = ['Host: ' . $host];
    $user = trim((string) ($env['HZ_BASIC_USER'] ?? ''));
    if ($user !== '') {
        $headers[] = 'Authorization: Basic ' . base64_encode($user . ':' . (string) ($env['HZ_BASIC_PASS'] ?? ''));
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT_MS => 900,
            CURLOPT_CONNECTTIMEOUT_MS => 700,
            CURLOPT_NOSIGNAL => true,
        ]);
        curl_exec($ch);
        curl_close($ch);
        return true;
    }
    $port = (int) (parse_url($url, PHP_URL_PORT) ?: 443);
    $fp = @fsockopen('ssl://' . $host, $port, $errno, $errstr, 1.0);
    if (!$fp) {
        return false;
    }
    fwrite($fp, "GET {$path} HTTP/1.0\r\n" . implode("\r\n", $headers) . "\r\nConnection: Close\r\n\r\n");
    fclose($fp);
    return true;
}

/**
 * Lista de mídia da Orulo com paginação LIMITADA.
 *
 * Cada chamada pede no máximo $maxPages páginas (padrão 2), em vez de varrer
 * até 15 — o objetivo é não bloquear a API. Quando $cursorKey é informado e há
 * Redis, a próxima página fica guardada ali, então uma lista longa avança um
 * pouco a cada rodada em vez de recomeçar sempre da página 1.
 *
 * @return array<int, mixed> itens já concatenados das páginas lidas
 */
function hz_fetch_orulo_media(array $env, ?Redis $redis, string &$tok, string $baseUrl, string $listKey, int $maxPages = 2, string $cursorKey = ''): array {
    $maxPages = max(1, min(5, $maxPages));
    $teto = 15; // trava antiga: nunca passar disso, mesmo se total_pages mentir

    $startPage = 1;
    if ($cursorKey !== '' && $redis !== null) {
        try {
            $startPage = max(1, (int) $redis->get($cursorKey));
        } catch (Throwable) {
        }
    }

    $activeQs = '';
    $firstData = null;
    if ($startPage === 1) {
        // Só na primeira página vale negociar dimensões (as seguintes herdam).
        foreach (['dimensions[]=2280x1800&dimensions[]=1024x1024&dimensions[]=520x280', 'dimensions[]=1024x1024&dimensions[]=520x280', ''] as $qs) {
            $url = $qs !== '' ? ($baseUrl . '?' . $qs) : $baseUrl;
            $res = hz_http_request('GET', $url, ['Authorization: Bearer ' . $tok], null, 8);
            if ($res['code'] === 401) {
                $newTok = hz_get_orulo_token($env, $redis, true);
                if ($newTok) {
                    $tok = $newTok;
                    $res = hz_http_request('GET', $url, ['Authorization: Bearer ' . $tok], null, 8);
                }
            }
            if ($res['code'] >= 200 && $res['code'] < 300) {
                $decoded = json_decode($res['body'], true);
                if (is_array($decoded)) {
                    $activeQs = $qs;
                    $firstData = $decoded;
                    break;
                }
            }
            if (!in_array($res['code'], [400, 422], true)) {
                break;
            }
        }
    } else {
        // Retomada: sem parâmetros de dimensão (só a página).
        $res = hz_http_request('GET', $baseUrl . '?page=' . $startPage, ['Authorization: Bearer ' . $tok], null, 8);
        if ($res['code'] === 401) {
            $newTok = hz_get_orulo_token($env, $redis, true);
            if ($newTok) {
                $tok = $newTok;
                $res = hz_http_request('GET', $baseUrl . '?page=' . $startPage, ['Authorization: Bearer ' . $tok], null, 8);
            }
        }
        if ($res['code'] >= 200 && $res['code'] < 300) {
            $decoded = json_decode($res['body'], true);
            if (is_array($decoded)) {
                $firstData = $decoded;
            }
        }
    }
    if (!is_array($firstData)) {
        return [];
    }

    $extrai = static function (array $data) use ($listKey): array {
        return is_array($data[$listKey] ?? null) ? $data[$listKey] : (array_is_list($data) ? $data : []);
    };
    $items = $extrai($firstData);
    $totalPg = max(1, min($teto, (int) ($firstData['total_pages'] ?? 1)));
    $seenU = [];
    foreach ($items as $it) {
        $u = hz_extract_img_url($it);
        if ($u !== null) {
            $seenU[$u] = true;
        }
    }

    $lastPage = $startPage;
    $esgotou = false;
    for ($pg = $startPage + 1; $pg <= min($totalPg, $startPage + $maxPages - 1); $pg++) {
        $qs = $activeQs !== '' ? ($activeQs . '&page=' . $pg) : ('page=' . $pg);
        $res = hz_http_request('GET', $baseUrl . '?' . $qs, ['Authorization: Bearer ' . $tok], null, 8);
        if ($res['code'] < 200 || $res['code'] >= 300) {
            $esgotou = true;
            break;
        }
        $pdata = json_decode($res['body'], true);
        if (!is_array($pdata)) {
            $esgotou = true;
            break;
        }
        $pItems = $extrai($pdata);
        if ($pItems === []) {
            $esgotou = true;
            break;
        }
        $addedNew = 0;
        foreach ($pItems as $it) {
            $u = hz_extract_img_url($it);
            if ($u !== null && !isset($seenU[$u])) {
                $seenU[$u] = true;
                $addedNew++;
            }
            $items[] = $it;
        }
        $lastPage = $pg;
        if ($addedNew === 0) {
            // Página repetida: a lista acabou de verdade, não insistir.
            $esgotou = true;
            break;
        }
    }

    if ($cursorKey !== '' && $redis !== null) {
        try {
            $prox = $lastPage + 1;
            if (!$esgotou && $prox <= $totalPg) {
                $redis->setex($cursorKey, 604800, (string) $prox);
            } else {
                $redis->del($cursorKey);
            }
        } catch (Throwable) {
        }
    }

    return $items;
}

/**
 * Sincroniza fotos de um empreendimento lendo NO MÁXIMO $maxPages páginas de
 * cada lista (imagens e plantas) por chamada — nunca as 15 de antes.
 *
 * @param int $maxPages páginas por lista nesta rodada (1..3)
 */
function hz_sync_building_photos(PDO $db, ?Redis $redis, array $env, array $im, bool $force = false, int $maxPages = 2): array {
    $oid = trim((string) ($im['orulo_id'] ?? ''));
    if ($oid === '' || str_starts_with($oid, 'ORU-')) {
        return [];
    }
    if (!$force && $redis) {
        try {
            if ($redis->get('hz:orulo:fotos_try:' . $oid)) {
                return [];
            }
        } catch (Throwable) {}
    }
    $tok = hz_get_orulo_token($env, $redis, false);
    if (!$tok) {
        return [];
    }
    $res = hz_http_request('GET', 'https://www.orulo.com.br/api/v2/buildings/' . rawurlencode($oid), ['Authorization: Bearer ' . $tok], null, 8);
    if ($res['code'] === 401) {
        $tok = hz_get_orulo_token($env, $redis, true);
        if ($tok) {
            $res = hz_http_request('GET', 'https://www.orulo.com.br/api/v2/buildings/' . rawurlencode($oid), ['Authorization: Bearer ' . $tok], null, 8);
        }
    }
    if ($res['code'] < 200 || $res['code'] >= 300) {
        return [];
    }
    $det = json_decode($res['body'], true);
    if (!is_array($det)) {
        return [];
    }
    $collected = [];
    $seen = [];
    $addPhoto = static function (?string $url, string $tipo) use (&$collected, &$seen): void {
        if ($url !== null && !isset($seen[$url])) {
            $seen[$url] = true;
            $collected[] = ['url' => $url, 'tipo' => $tipo];
        }
    };
    $addPhoto(hz_extract_img_url($det['default_image'] ?? null), 'fachada');
    foreach ((array) ($det['images'] ?? []) as $img) {
        $addPhoto(hz_extract_img_url($img), empty($collected) ? 'fachada' : 'outro');
    }
    foreach ((array) ($det['mockups'] ?? []) as $img) {
        $addPhoto(hz_extract_img_url($img), 'outro');
    }
    foreach ((array) ($det['floor_plans'] ?? []) as $fp) {
        $addPhoto(hz_extract_img_url($fp), 'planta');
    }
    // Listas paginadas: no máximo algumas páginas por chamada, com cursor.
    foreach (['images' => 'outro', 'floor_plans' => 'planta'] as $lista => $tipoLista) {
        $urlLista = 'https://www.orulo.com.br/api/v2/buildings/' . rawurlencode($oid) . '/' . $lista;
        $cursor = 'hz:orulo:fotos_pg:' . $oid . ':' . $lista;
        foreach (hz_fetch_orulo_media($env, $redis, $tok, $urlLista, $lista, $maxPages, $cursor) as $midia) {
            $addPhoto(hz_extract_img_url($midia), empty($collected) ? 'fachada' : $tipoLista);
        }
    }
    if ($redis) {
        try {
            $redis->setex('hz:orulo:fotos_try:' . $oid, count($collected) > 1 ? 3600 : 120, '1');
        } catch (Throwable) {}
    }
    if (empty($collected)) {
        return [];
    }
    $ins = $db->prepare('INSERT IGNORE INTO hz_fotos (imovel_id, orulo_foto_hash, url_original, alt_text, tipo, ordem, is_capa) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $titulo = (string) ($im['titulo'] ?? 'Empreendimento');
    // Continua a numeração das fotos já existentes (o import gravou a capa em 0).
    $baseOrdem = 0;
    try {
        $stMax = $db->prepare('SELECT COALESCE(MAX(ordem), -1) + 1 FROM hz_fotos WHERE imovel_id = ?');
        $stMax->execute([(int) $im['id']]);
        $baseOrdem = (int) $stMax->fetchColumn();
    } catch (Throwable) {
    }
    foreach ($collected as $idx => $entry) {
        $u = substr($entry['url'], 0, 510);
        $ins->execute([(int) $im['id'], sha1($u), $u, substr($titulo . ' — Foto ' . ($baseOrdem + $idx + 1), 0, 220), $entry['tipo'], $baseOrdem + $idx, 0]);
    }
    // Uma única capa por imóvel: aqui, e não em cada chamador.
    try {
        $stCapa = $db->prepare('SELECT id FROM hz_fotos WHERE imovel_id = ? ORDER BY is_capa DESC, ordem ASC, id ASC LIMIT 1');
        $stCapa->execute([(int) $im['id']]);
        $capaId = (int) $stCapa->fetchColumn();
        if ($capaId > 0) {
            $db->prepare('UPDATE hz_fotos SET is_capa = (id = ?) WHERE imovel_id = ?')->execute([$capaId, (int) $im['id']]);
        }
    } catch (Throwable) {
    }
    $fst = $db->prepare('SELECT * FROM hz_fotos WHERE imovel_id = ? ORDER BY is_capa DESC, ordem ASC');
    $fst->execute([(int) $im['id']]);
    return $fst->fetchAll() ?: [];
}

function hz_sync_building_units(PDO $db, ?Redis $redis, array $env, array $im, bool $force = false): array {
    $oid = trim((string) ($im['orulo_id'] ?? ''));
    if ($oid === '' || str_starts_with($oid, 'ORU-')) {
        return [];
    }
    if (!$force && $redis) {
        try {
            if ($redis->get('hz:orulo:units_try:' . $oid)) {
                return [];
            }
            $redis->setex('hz:orulo:units_try:' . $oid, 1800, '1');
        } catch (Throwable) {}
    }
    $tok = hz_get_orulo_token($env, $redis, false);
    if (!$tok) {
        return [];
    }

    $units = [];
    $uRes = hz_http_request('GET', 'https://www.orulo.com.br/api/v2/buildings/' . rawurlencode($oid) . '/units', ['Authorization: Bearer ' . $tok], null, 8);
    if ($uRes['code'] >= 200 && $uRes['code'] < 300) {
        $ud = json_decode($uRes['body'], true);
        $rawList = is_array($ud) ? ($ud['units'] ?? $ud) : [];
        if (is_array($rawList)) {
            foreach ($rawList as $idx => $u) {
                if (!is_array($u)) continue;
                $uid = (string) ($u['id'] ?? $u['reference'] ?? ('u-' . ($idx + 1)));
                $areaP = (float) ($u['private_area'] ?? $u['area'] ?? $im['area_min'] ?? 0);
                $areaT = (float) ($u['total_area'] ?? $areaP);
                $dorms = (int) ($u['bedrooms'] ?? $im['dormitorios_min'] ?? 1);
                $suites = (int) ($u['suites'] ?? $im['suites_min'] ?? 0);
                $vagas = (int) ($u['parking_spaces'] ?? $u['parking'] ?? $im['vagas_min'] ?? 0);
                $preco = (float) ($u['price'] ?? $u['min_price'] ?? $im['preco_min'] ?? 0);
                $statusRaw = strtolower((string) ($u['status'] ?? 'disponivel'));
                $statusUnit = str_contains($statusRaw, 'vend') || str_contains($statusRaw, 'sold')
                    ? 'vendido'
                    : (str_contains($statusRaw, 'reserv') ? 'reservado' : 'disponivel');
                $codInt = trim((string) ($u['reference'] ?? $u['unit_number'] ?? $u['name'] ?? ''));
                $tipNome = trim((string) ($u['typology_name'] ?? $u['type'] ?? ('Planta ' . ($areaP > 0 ? round($areaP) . ' m² · ' : '') . $dorms . ' dorm.')));
                $units[] = [
                    'orulo_unit_id' => substr($uid, 0, 64),
                    'tipologia_nome' => substr(hz_mask_address_text($tipNome) ?: 'Planta selecionada', 0, 180),
                    'codigo_interno' => substr($codInt, 0, 80),
                    'status_unidade' => $statusUnit,
                    'tipologia' => (string) ($im['tipologia'] ?? 'apartamento'),
                    'area_privativa' => $areaP,
                    'area_total' => $areaT,
                    'dormitorios' => max(1, $dorms),
                    'suites' => max(0, $suites),
                    'vagas' => max(0, $vagas),
                    'andar' => isset($u['floor']) ? (int) $u['floor'] : null,
                    'preco' => $preco,
                ];
            }
        }
    }

    if (empty($units)) {
        $tRes = hz_http_request('GET', 'https://www.orulo.com.br/api/v2/buildings/' . rawurlencode($oid) . '/typologies', ['Authorization: Bearer ' . $tok], null, 8);
        if ($tRes['code'] >= 200 && $tRes['code'] < 300) {
            $td = json_decode($tRes['body'], true);
            $rawT = is_array($td) ? ($td['typologies'] ?? $td) : [];
            if (is_array($rawT)) {
                foreach ($rawT as $idx => $t) {
                    if (!is_array($t)) continue;
                    $tid = (string) ($t['id'] ?? ('t-' . ($idx + 1)));
                    $areaP = (float) ($t['private_area'] ?? $t['area'] ?? $im['area_min'] ?? 0);
                    $areaT = (float) ($t['total_area'] ?? $areaP);
                    $dorms = (int) ($t['bedrooms'] ?? $im['dormitorios_min'] ?? 1);
                    $suites = (int) ($t['suites'] ?? $im['suites_min'] ?? 0);
                    $vagas = (int) ($t['parking_spaces'] ?? $t['parking'] ?? $im['vagas_min'] ?? 0);
                    $preco = (float) ($t['min_price'] ?? $t['price'] ?? $im['preco_min'] ?? 0);
                    $tName = trim((string) ($t['name'] ?? $t['type'] ?? ('Tipologia ' . round($areaP) . ' m² · ' . $dorms . ' dorm.')));
                    $units[] = [
                        'orulo_unit_id' => substr('typ-' . $tid, 0, 64),
                        'tipologia_nome' => substr(hz_mask_address_text($tName) ?: 'Tipologia selecionada', 0, 180),
                        'codigo_interno' => '',
                        'status_unidade' => 'disponivel',
                        'tipologia' => (string) ($im['tipologia'] ?? 'apartamento'),
                        'area_privativa' => $areaP,
                        'area_total' => $areaT,
                        'dormitorios' => max(1, $dorms),
                        'suites' => max(0, $suites),
                        'vagas' => max(0, $vagas),
                        'andar' => null,
                        'preco' => $preco,
                    ];
                }
            }
        }
    }

    if (empty($units)) {
        return [];
    }

    try {
        $ins = $db->prepare('INSERT INTO hz_unidades (imovel_id, orulo_unit_id, tipologia_nome, codigo_interno, status_unidade, tipologia, area_privativa, area_total, dormitorios, suites, vagas, andar, preco, ativo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1) ON DUPLICATE KEY UPDATE tipologia_nome=VALUES(tipologia_nome), codigo_interno=VALUES(codigo_interno), status_unidade=VALUES(status_unidade), area_privativa=VALUES(area_privativa), area_total=VALUES(area_total), dormitorios=VALUES(dormitorios), suites=VALUES(suites), vagas=VALUES(vagas), andar=VALUES(andar), preco=VALUES(preco), ativo=1');
        foreach (array_slice($units, 0, 40) as $u) {
            $ins->execute([
                (int) $im['id'],
                $u['orulo_unit_id'],
                $u['tipologia_nome'],
                $u['codigo_interno'],
                $u['status_unidade'],
                $u['tipologia'],
                $u['area_privativa'],
                $u['area_total'],
                $u['dormitorios'],
                $u['suites'],
                $u['vagas'],
                $u['andar'],
                $u['preco'],
            ]);
        }
        $ust = $db->prepare('SELECT * FROM hz_unidades WHERE imovel_id = ? AND ativo = 1 ORDER BY preco ASC, area_privativa ASC');
        $ust->execute([(int) $im['id']]);
        return $ust->fetchAll() ?: [];
    } catch (Throwable) {
        return [];
    }
}
