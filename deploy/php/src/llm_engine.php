<?php
declare(strict_types=1);

/**
 * Sub-rotina: Motor LLM por página (/ Catálogo, /mapa POS, /imovel/{slug}, /empreendimento/{slug})
 * - Verifica cache Redis (hz:llm:page:*) e tabela MariaDB (hz_llm_pages).
 * - Quando LLM_API_KEY está configurada (Gemini ou OpenAI), enriquece via API e persiste no banco.
 * - Mantém síntese determinística imediata como fallback garantido (nunca trava o SSR).
 */

function hz_llm_deterministic(string $route, array $ctx): array {
    if ($route === 'unit') {
        $im = $ctx['imovel'] ?? [];
        $u = $ctx['unidade'] ?? [];
        $unitTitle = hz_unit_seo_title($im, $u);
        $bairro = (string) ($im['bairro'] ?? 'São Paulo');
        $cidade = (string) ($im['cidade'] ?? 'São Paulo');
        $area = (int) round((float) ($u['area_privativa'] ?? $im['area_min'] ?? 0));
        $dorms = max(1, (int) ($u['dormitorios'] ?? $im['dormitorios_min'] ?? 1));
        $suites = max(0, (int) ($u['suites'] ?? $im['suites_min'] ?? 0));
        $vagas = max(0, (int) ($u['vagas'] ?? $im['vagas_min'] ?? 0));
        $preco = (float) ($u['preco'] ?? $im['preco_min'] ?? 0);
        $priceSqm = ($preco >= 1000 && $area > 0) ? round($preco / $area) : 0;
        $pois = $ctx['nearestPois'] ?? [];
        $poiTxt = '';
        if (!empty($pois)) {
            $top = array_map(static fn($n) => ($n['nome'] ?? '') . ' a ' . hz_fmt_dist((int) ($n['dist'] ?? 0)), array_slice($pois, 0, 2));
            $poiTxt = ' Referências medidas via ST_Distance_Sphere: ' . implode(' e ', $top) . '.';
        }
        $priceInsight = $preco >= 1000
            ? 'Unidade individual de ' . $area . ' m² ofertada por ' . hz_money($preco) . ($priceSqm > 0 ? ' (' . hz_money((float) $priceSqm) . '/m²)' : '') . ", com {$dorms} dorm., {$suites} " . ($suites === 1 ? 'suíte' : 'suítes') . " e {$vagas} " . ($vagas === 1 ? 'vaga' : 'vagas') . " em {$bairro}."
            : "Unidade individual de {$area} m² com {$dorms} dorm., {$suites} suítes e {$vagas} vagas em {$bairro} (tabela sob consulta).";
        return [
            'eyebrow' => "Síntese Editorial LLM · Página Individual do Imóvel ({$area} m²)",
            'headline' => "{$unitTitle} — Ficha técnica e valor por m²",
            'summary' => trim("Planta dedicada de {$area} m² privativos em {$bairro}, {$cidade}, com foco em metragem real, insolação e liquidez patrimonial.{$poiTxt}"),
            'market_insight' => $priceInsight,
            'cta_text' => "Solicite o espelho de disponibilidade e planta humanizada desta unidade de {$area} m² em {$bairro} no WhatsApp.",
            'keywords' => [
                "imóvel {$area} m² em {$bairro}",
                "{$dorms} dormitórios {$suites} suítes {$bairro}",
                "valor m² {$bairro} {$cidade}",
            ],
            'provider' => 'deterministic',
            'model' => 'hz-v2-editorial',
        ];
    }

    if ($route === 'property' || $route === 'empreendimento') {
        $im = $ctx['imovel'] ?? [];
        $seoTitle = hz_seo_title($im);
        $bairro = (string) ($im['bairro'] ?? 'São Paulo');
        $cidade = (string) ($im['cidade'] ?? 'São Paulo');
        $amin = (int) round((float) ($im['area_min'] ?? 0));
        $amax = (int) round((float) ($im['area_max'] ?? 0));
        $pmin = (float) ($im['preco_min'] ?? 0);
        $pmax = (float) ($im['preco_max'] ?? $pmin);
        $units = $ctx['unidades'] ?? [];
        $unitCount = max(1, count($units));
        $blocos = $ctx['blocos'] ?? [];
        $perfil = hz_mask_address_text((string) ($blocos['perfil_ideal'] ?? "Compradores exigentes e investidores em {$bairro}, {$cidade}."));
        $pois = $ctx['nearestPois'] ?? [];
        $poiTxt = '';
        if (!empty($pois)) {
            $top = array_map(static fn($n) => ($n['nome'] ?? '') . ' a ' . hz_fmt_dist((int) ($n['dist'] ?? 0)), array_slice($pois, 0, 2));
            $poiTxt = ' Distâncias geográficas reais via ST_Distance_Sphere: ' . implode(' e ', $top) . '.';
        }
        $priceInsight = $pmin >= 1000
            ? 'Faixa entre ' . hz_money($pmin) . ' e ' . hz_money(max($pmin, $pmax)) . ", com {$unitCount} configurações de planta de {$amin}" . ($amax > $amin ? " a {$amax}" : '') . " m² em {$bairro}."
            : "Tabela sob consulta com {$unitCount} configurações de planta mapeadas em {$bairro}.";

        return [
            'eyebrow' => "Síntese Editorial LLM · Página do Empreendimento ({$unitCount} " . ($unitCount === 1 ? 'tipologia' : 'tipologias') . ')',
            'headline' => "{$seoTitle} com análise técnica e espelho de unidades",
            'summary' => trim($perfil . $poiTxt),
            'market_insight' => $priceInsight,
            'cta_text' => hz_mask_address_text((string) ($im['cta_porque'] ?? "Solicite a disponibilidade atualizada em {$bairro} no WhatsApp.")),
            'keywords' => $ctx['keywords'] ?? [],
            'provider' => 'deterministic',
            'model' => 'hz-v2-editorial',
        ];
    }

    if ($route === 'map') {
        $total = (int) ($ctx['totalImoveis'] ?? 0);
        $poiNome = (string) ($ctx['poiNome'] ?? 'pontos estratégicos de São Paulo');
        return [
            'eyebrow' => 'Curadoria Espacial LLM · Rota /mapa',
            'headline' => "Leitura georreferenciada no Mapa POS a partir de {$poiNome}",
            'summary' => "O índice espacial MBRContains + ST_Distance_Sphere ordena em tempo real {$total} imóveis ativos em São Paulo pela menor distância em metros, preservando o sigilo do número da rua até o atendimento CRECI.",
            'market_insight' => 'A proximidade a eixos de metrô, parques e corredores corporativos sustenta liquidez de locação e valorização patrimonial.',
            'cta_text' => 'Selecione qualquer pino no mapa para inspecionar o empreendimento e receber a tabela pelo WhatsApp.',
            'keywords' => ['mapa de imóveis por distância em metros', 'busca espacial São Paulo', 'imóveis próximos a ' . $poiNome],
            'provider' => 'deterministic',
            'model' => 'hz-v2-editorial',
        ];
    }

    $total = (int) ($ctx['totalImoveis'] ?? 0);
    $bairro = (string) ($ctx['bairro'] ?? 'todos');
    $hasBairro = $bairro !== '' && $bairro !== 'todos';
    return [
        'eyebrow' => $hasBairro ? "Curadoria LLM da Página · Bairro {$bairro}" : 'Curadoria LLM da Página · Catálogo Principal (/)',
        'headline' => $hasBairro
            ? "Seleção de {$total} empreendimentos com unidades disponíveis em {$bairro}"
            : "Portfólio editorial com {$total} empreendimentos e plantas selecionadas",
        'summary' => $hasBairro
            ? "Panorama atualizado para busca em {$bairro} com foco em metragem útil, número de suítes, vagas determinadas e privacidade de endereço até o atendimento consultivo CRECI."
            : 'Catálogo paginado em lotes de 12 imóveis com cache em RAM via Redis, comparativo de unidades por empreendimento e dados estruturados (@graph) completos em cada página.',
        'market_insight' => 'Cada página de empreendimento agrupa as tipologias e metragens disponíveis com atendimento direto por CRECI.',
        'cta_text' => 'Abra qualquer ficha de empreendimento para comparar as unidades disponíveis e falar com o consultor no WhatsApp.',
        'keywords' => [
            $hasBairro ? "apartamentos e lançamentos em {$bairro}" : 'imóveis selecionados São Paulo',
            'empreendimentos com unidades e plantas detalhadas',
            'atendimento imobiliário direto CRECI',
        ],
        'provider' => 'deterministic',
        'model' => 'hz-v2-editorial',
    ];
}

function hz_llm_call_remote(array $env, string $route, array $ctx, array $fallback): ?array {
    $apiKey = trim((string) ($env['LLM_API_KEY'] ?? ''));
    if ($apiKey === '') {
        return null;
    }
    $provider = strtolower(trim((string) ($env['LLM_PROVIDER'] ?? 'gemini')));
    $model = trim((string) ($env['LLM_MODEL'] ?? ($provider === 'openai' ? 'gpt-4o-mini' : 'gemini-2.5-flash')));

    $promptData = [
        'rota' => $route,
        'titulo_base' => $fallback['headline'],
        'resumo_base' => $fallback['summary'],
        'insight_base' => $fallback['market_insight'],
        'regra' => 'Responda exclusivamente em JSON válido com as chaves headline, summary, market_insight, cta_text e keywords (array de 3 strings). Nunca inclua número de rua nem número de apartamento/unidade.',
    ];
    $prompt = "Você é um editor sênior de mercado imobiliário brasileiro para o portal Houzez V2.\n"
        . "Aprimore e torne mais útil e natural o texto SEO/LLM desta página em português do Brasil sem inventar preços ou números de rua/apto:\n"
        . json_encode($promptData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $rawJson = '';
    if ($provider === 'openai') {
        $url = 'https://api.openai.com/v1/chat/completions';
        $payload = json_encode([
            'model' => $model,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => 'Responda apenas com JSON válido em português do Brasil.'],
                ['role' => 'user', 'content' => $prompt],
            ],
            'temperature' => 0.4,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $res = hz_http_request('POST', $url, ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey], $payload ?: '{}', 7);
        if ($res['code'] >= 200 && $res['code'] < 300) {
            $body = json_decode($res['body'], true);
            $rawJson = (string) ($body['choices'][0]['message']['content'] ?? '');
        }
    } else {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);
        $payload = json_encode([
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => ['temperature' => 0.4, 'responseMimeType' => 'application/json'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $res = hz_http_request('POST', $url, ['Content-Type: application/json'], $payload ?: '{}', 7);
        if ($res['code'] >= 200 && $res['code'] < 300) {
            $body = json_decode($res['body'], true);
            $rawJson = (string) ($body['candidates'][0]['content']['parts'][0]['text'] ?? '');
        }
    }

    if ($rawJson === '') {
        return null;
    }
    $clean = trim((string) preg_replace('/^\x60{3}(?:json)?|\x60{3}$/m', '', trim($rawJson)));
    $parsed = json_decode($clean, true);
    if (!is_array($parsed) || empty($parsed['summary'])) {
        return null;
    }

    return [
        'eyebrow' => $fallback['eyebrow'],
        'headline' => hz_mask_address_text((string) ($parsed['headline'] ?? $fallback['headline'])),
        'summary' => hz_mask_address_text((string) ($parsed['summary'] ?? $fallback['summary'])),
        'market_insight' => hz_mask_address_text((string) ($parsed['market_insight'] ?? $fallback['market_insight'])),
        'cta_text' => hz_mask_address_text((string) ($parsed['cta_text'] ?? $fallback['cta_text'])),
        'keywords' => is_array($parsed['keywords'] ?? null) ? array_slice(array_map('strval', $parsed['keywords']), 0, 5) : $fallback['keywords'],
        'provider' => $provider,
        'model' => $model,
    ];
}

function hz_llm_for_page(PDO $db, ?Redis $redis, array $env, string $route, string $pageKey, array $ctx = [], bool $allowLiveCall = false): array {
    $redisKey = 'hz:llm:page:' . md5($pageKey);
    if ($redis) {
        try {
            $hit = $redis->get($redisKey);
            if (is_string($hit) && $hit !== '') {
                $dec = json_decode($hit, true);
                if (is_array($dec) && !empty($dec['summary'])) {
                    return $dec;
                }
            }
        } catch (Throwable) {}
    }

    try {
        $st = $db->prepare('SELECT conteudo_json FROM hz_llm_pages WHERE page_key = ? LIMIT 1');
        $st->execute([$pageKey]);
        $rowJson = $st->fetchColumn();
        if (is_string($rowJson) && $rowJson !== '') {
            $dec = json_decode($rowJson, true);
            if (is_array($dec) && !empty($dec['summary'])) {
                if ($redis) {
                    try {
                        $redis->setex($redisKey, 21600, $rowJson);
                    } catch (Throwable) {}
                }
                return $dec;
            }
        }
    } catch (Throwable) {}

    $fallback = hz_llm_deterministic($route, $ctx);
    $result = $fallback;
    if ($allowLiveCall && !empty($env['LLM_API_KEY'])) {
        $live = hz_llm_call_remote($env, $route, $ctx, $fallback);
        if (is_array($live)) {
            $result = $live;
        }
    }

    $encoded = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    try {
        $up = $db->prepare('INSERT INTO hz_llm_pages (page_key, route_type, referencia_id, conteudo_json, provider, model) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE conteudo_json=VALUES(conteudo_json), provider=VALUES(provider), model=VALUES(model)');
        $up->execute([
            substr($pageKey, 0, 180),
            substr($route, 0, 40),
            isset($ctx['imovel']['id']) ? (int) $ctx['imovel']['id'] : null,
            $encoded,
            substr((string) ($result['provider'] ?? 'deterministic'), 0, 40),
            substr((string) ($result['model'] ?? 'hz-v2-editorial'), 0, 80),
        ]);
    } catch (Throwable) {}

    if ($redis) {
        try {
            $redis->setex($redisKey, 21600, $encoded);
        } catch (Throwable) {}
    }
    return $result;
}
