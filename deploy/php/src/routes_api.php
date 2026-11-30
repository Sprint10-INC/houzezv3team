<?php
declare(strict_types=1);

/**
 * Sub-rotina: Endpoints API JSON (/api/mapa com filtro territorial e Webhook HMAC-SHA256 da Órulo)
 */

function hz_handle_api_mapa(PDO $db, callable $cacheRemember, array $brokerCtx): void {
    header('Content-Type: application/json; charset=utf-8');
    $minLat = (float) ($_GET['minLat'] ?? -23.75);
    $minLng = (float) ($_GET['minLng'] ?? -46.92);
    $maxLat = (float) ($_GET['maxLat'] ?? -23.45);
    $maxLng = (float) ($_GET['maxLng'] ?? -46.42);
    $cLat = (float) ($_GET['cLat'] ?? (($minLat + $maxLat) / 2));
    $cLng = (float) ($_GET['cLng'] ?? (($minLng + $maxLng) / 2));
    $loc = hz_resolve_territorial_filters($_GET, 'i');
    $cacheKey = 'hz:mapa:' . md5(json_encode([round($minLat, 3), round($minLng, 3), round($maxLat, 3), round($maxLng, 3), round($cLat, 3), round($cLng, 3), $loc['filters']]));
    $items = $cacheRemember($cacheKey, 90, static function () use ($db, $minLat, $minLng, $maxLat, $maxLng, $cLat, $cLng, $loc): array {
        $poly = sprintf('POLYGON((%F %F,%F %F,%F %F,%F %F,%F %F))', $minLng, $minLat, $maxLng, $minLat, $maxLng, $maxLat, $minLng, $maxLat, $minLng, $minLat);
        $center = sprintf('POINT(%F %F)', $cLng, $cLat);
        $where = ['i.ativo = 1', 'MBRContains(ST_GeomFromText(?), i.coordenadas)'];
        $params = [$center, $poly];
        if (!empty($loc['where'])) {
            $where = array_merge($where, $loc['where']);
            $params = array_merge($params, $loc['params']);
        }
        $sql = 'SELECT i.id, i.slug, i.titulo, i.bairro, i.cidade, i.estado, i.cep, i.logradouro, i.preco_min, i.area_min, i.area_max, i.dormitorios_min, i.dormitorios_max, i.suites_min, i.status_obra, i.tipologia, i.latitude, i.longitude, ST_Distance_Sphere(i.coordenadas, ST_GeomFromText(?)) AS dist_m FROM hz_imoveis i WHERE ' . implode(' AND ', $where) . ' ORDER BY dist_m ASC LIMIT 60';
        $st = $db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll() ?: [];
        foreach ($rows as &$r) {
            $r['titulo_seo'] = hz_seo_title($r);
            $r['logradouro_publico'] = hz_clean_street((string) ($r['logradouro'] ?? ''));
            unset($r['logradouro']);
        }
        unset($r);
        return $rows;
    });
    echo json_encode([
        'items' => $items,
        'territorial' => [
            'summary' => $loc['summary'],
            'cep_resolution' => $loc['cep_resolution'],
        ],
        'broker' => [
            'nome' => $brokerCtx['brokerName'] ?? '',
            'creci' => $brokerCtx['brokerCreci'] ?? '',
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function hz_handle_orulo_webhook(PDO $db, ?Redis $redis, array $env): void {
    header('Content-Type: application/json; charset=utf-8');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'Method Not Allowed']);
        exit;
    }
    $whSecret = trim((string) ($env['ORULO_WEBHOOK_SECRET'] ?? ''));
    if ($whSecret === '') {
        http_response_code(503);
        echo json_encode(['ok' => false, 'error' => 'ORULO_WEBHOOK_SECRET nao configurado no .env']);
        exit;
    }
    $rawBody = (string) file_get_contents('php://input');
    $sigHeader = (string) (
        $_SERVER['HTTP_X_ORULO_SIGNATURE']
        ?? $_SERVER['HTTP_X_HUB_SIGNATURE_256']
        ?? $_SERVER['HTTP_X_SIGNATURE_256']
        ?? $_SERVER['HTTP_X_WEBHOOK_SIGNATURE']
        ?? ''
    );
    $sigClean = trim((string) preg_replace('/^sha256=/i', '', trim($sigHeader)));
    $expectedHex = hash_hmac('sha256', $rawBody, $whSecret);
    $expectedB64 = base64_encode(hash_hmac('sha256', $rawBody, $whSecret, true));
    $sigValid = ($sigClean !== '') && (
        hash_equals($expectedHex, strtolower($sigClean))
        || hash_equals($expectedB64, $sigClean)
    );
    if (!$sigValid) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Assinatura HMAC-SHA256 invalida']);
        exit;
    }
    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Payload JSON invalido']);
        exit;
    }
    $event = strtolower((string) ($payload['event'] ?? $payload['action'] ?? $payload['type'] ?? 'building.updated'));
    $oid = (string) ($payload['building_id'] ?? $payload['id'] ?? ($payload['data']['building_id'] ?? $payload['data']['id'] ?? ''));
    $actionTaken = 'accepted';
    if ($oid !== '') {
        if (str_contains($event, 'remov') || str_contains($event, 'delet') || str_contains($event, 'inactiv')) {
            $db->prepare('UPDATE hz_imoveis SET ativo = 0 WHERE orulo_id = ?')->execute([$oid]);
            $actionTaken = 'deactivated';
        } elseif ($redis) {
            try {
                $redis->rPush('hz:webhook:orulo:queue', $oid);
                $actionTaken = 'queued';
            } catch (Throwable) {}
        }
        $stSlug = $db->prepare('SELECT slug FROM hz_imoveis WHERE orulo_id = ? LIMIT 1');
        $stSlug->execute([$oid]);
        $rowSlug = (string) ($stSlug->fetchColumn() ?: '');
        if ($redis) {
            try {
                if ($rowSlug !== '') {
                    $redis->del('hz:imovel:' . $rowSlug, 'hz:empreendimento:' . $rowSlug);
                }
                foreach ($redis->keys('hz:busca:*') ?: [] as $k) {
                    $redis->del($k);
                }
                foreach ($redis->keys('hz:llm:page:*') ?: [] as $lk) {
                    $redis->del($lk);
                }
                $redis->setex('hz:webhook:orulo:last', 604800, json_encode(['event' => $event, 'orulo_id' => $oid, 'at' => gmdate('c')], JSON_UNESCAPED_SLASHES));
            } catch (Throwable) {}
        }
        if ($rowSlug !== '' && ($env['APP_ENV'] ?? 'staging') === 'production') {
            $baseUrl = rtrim((string) ($env['APP_URL'] ?? 'https://v2.houzez.com.br'), '/');
            hz_notify_indexnow($env, $baseUrl, [$baseUrl . '/empreendimento/' . rawurlencode($rowSlug)]);
        }
    }
    http_response_code(200);
    echo json_encode(['ok' => true, 'event' => $event, 'orulo_id' => $oid, 'status' => $actionTaken], JSON_UNESCAPED_UNICODE);
    exit;
}

function hz_handle_robots_txt(array $env, string $baseUrl): void {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    $base = rtrim($baseUrl, '/');
    if (($env['APP_ENV'] ?? 'staging') !== 'production') {
        echo "User-agent: *\nDisallow: /\n";
        exit;
    }
    echo "# Robots.txt — Houzez V2 ({$base})\n";
    echo "User-agent: *\n";
    echo "Allow: /\n";
    echo "Disallow: /hz-painel.php\n";
    echo "Disallow: /hz_v2_core/\n";
    echo "Disallow: /api/\n\n";
    foreach (['Bingbot', 'msnbot', 'adidxbot', 'Googlebot', 'Google-Extended', 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'PerplexityBot'] as $bot) {
        echo "User-agent: {$bot}\nAllow: /\nDisallow: /hz-painel.php\nDisallow: /api/\n\n";
    }
    echo "Sitemap: {$base}/sitemap.xml\n";
    exit;
}

function hz_handle_indexnow_key(array $env, string $reqPath): bool {
    $key = trim((string) ($env['INDEXNOW_KEY'] ?? ''));
    if ($key === '' || !preg_match('/^[a-zA-Z0-9\-]{8,128}$/', $key)) {
        return false;
    }
    if ($reqPath === '/' . $key . '.txt') {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        echo $key;
        exit;
    }
    return false;
}

function hz_notify_indexnow(array $env, string $baseUrl, array $urls): bool {
    $key = trim((string) ($env['INDEXNOW_KEY'] ?? ''));
    if ($key === '' || empty($urls) || ($env['APP_ENV'] ?? 'staging') !== 'production') {
        return false;
    }
    $host = (string) (parse_url($baseUrl, PHP_URL_HOST) ?: '');
    if ($host === '') return false;
    $payload = json_encode([
        'host' => $host,
        'key' => $key,
        'keyLocation' => rtrim($baseUrl, '/') . '/' . $key . '.txt',
        'urlList' => array_values(array_slice(array_unique($urls), 0, 100)),
    ], JSON_UNESCAPED_SLASHES);
    if (!is_string($payload)) return false;
    try {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json; charset=utf-8\r\n",
                'content' => $payload,
                'timeout' => 3,
                'ignore_errors' => true,
            ],
        ]);
        @file_get_contents('https://api.indexnow.org/indexnow', false, $ctx);
        return true;
    } catch (Throwable) {
        return false;
    }
}

function hz_fmt_sitemap_lastmod(?string $dt): string {
    $ts = $dt ? strtotime($dt) : false;
    if ($ts === false || $ts <= 0) {
        $ts = time();
    }
    return gmdate('Y-m-d\TH:i:s', $ts - 10800) . '-03:00';
}

function hz_handle_sitemap_xml(PDO $db, string $baseUrl): void {
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=1800');
    $base = rtrim($baseUrl, '/');
    $nowIso = hz_fmt_sitemap_lastmod(null);
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    echo '  <url><loc>' . hz_e($base . '/') . '</loc><lastmod>' . hz_e($nowIso) . '</lastmod><changefreq>daily</changefreq><priority>1.0</priority></url>' . "\n";
    echo '  <url><loc>' . hz_e($base . '/mapa') . '</loc><lastmod>' . hz_e($nowIso) . '</lastmod><changefreq>weekly</changefreq><priority>0.8</priority></url>' . "\n";
    try {
        $rows = $db->query('SELECT slug, atualizado_em FROM hz_imoveis WHERE ativo = 1 ORDER BY id DESC LIMIT 2000')->fetchAll() ?: [];
        foreach ($rows as $row) {
            $slug = trim((string) ($row['slug'] ?? ''));
            if ($slug === '') continue;
            $enc = rawurlencode($slug);
            $lm = hz_fmt_sitemap_lastmod((string) ($row['atualizado_em'] ?? ''));
            echo '  <url><loc>' . hz_e($base . '/empreendimento/' . $enc) . '</loc><lastmod>' . hz_e($lm) . '</lastmod><changefreq>weekly</changefreq><priority>0.9</priority></url>' . "\n";
        }
        $uRows = $db->query('SELECT u.id, u.orulo_unit_id, u.tipologia_nome, u.tipologia, u.area_privativa, u.dormitorios, u.atualizado_em, i.slug FROM hz_unidades u INNER JOIN hz_imoveis i ON i.id = u.imovel_id WHERE u.ativo = 1 AND i.ativo = 1 ORDER BY u.id DESC LIMIT 6000')->fetchAll() ?: [];
        foreach ($uRows as $ur) {
            $empSlug = trim((string) ($ur['slug'] ?? ''));
            if ($empSlug === '') continue;
            $uSlug = hz_unit_slug($ur);
            $lm = hz_fmt_sitemap_lastmod((string) ($ur['atualizado_em'] ?? ''));
            echo '  <url><loc>' . hz_e($base . '/imovel/' . rawurlencode($empSlug) . '/' . rawurlencode($uSlug)) . '</loc><lastmod>' . hz_e($lm) . '</lastmod><changefreq>weekly</changefreq><priority>0.9</priority></url>' . "\n";
        }
    } catch (Throwable) {}
    echo '</urlset>';
    exit;
}
