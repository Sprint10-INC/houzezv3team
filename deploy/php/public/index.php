<?php
declare(strict_types=1);

/**
 * Houzez V2 — Rotina Principal (Front Controller PHP 8.5)
 * Carrega sub-rotinas modulares de ../hz_v2_core/src/*.php para facilitar manutenção.
 */

// Localiza a hz_v2_core tanto um nivel acima do docroot (padrao)
// quanto dentro do proprio docroot (pacotes extraidos no lugar errado).
$coreDir = is_dir(dirname(__DIR__) . '/hz_v2_core/src')
    ? dirname(__DIR__) . '/hz_v2_core'
    : __DIR__ . '/hz_v2_core';
$srcDir = $coreDir . '/src';

foreach ([
    'bootstrap.php',
    'broker_resolver.php',
    'content_helpers.php',
    'location_search.php',
    'llm_engine.php',
    'schema_builder.php',
    'routes_api.php',
    'view_layout.php',
    'view_catalog.php',
    'view_detail.php',
    'view_map.php',
] as $subroutine) {
    $subFile = $srcDir . '/' . $subroutine;
    if (!is_file($subFile)) {
        http_response_code(503);
        echo '<!doctype html><meta charset="utf-8"><h1>Houzez V2 · Sub-rotina ausente</h1><p>Publique o portal na Aba 3 do hz-painel.php para gravar ' . htmlspecialchars($subroutine, ENT_QUOTES, 'UTF-8') . '.</p>';
        exit;
    }
    require_once $subFile;
}

// 1. Inicialização do Runtime (.env, MariaDB 10.11, Redis RAM Shield)
$rt = hz_init_runtime($coreDir);
$env = $rt['env'];
$db = $rt['db'];
$redis = $rt['redis'];
$cacheRemember = $rt['cacheRemember'];
$baseUrl = $rt['baseUrl'];
$pois = $rt['pois'];

// 2. Normalização canônica de barra final (301 evita duplicidade no Bing/Google) + 301 em RAM (Redis Hash hz:301)
$rawReqPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if ($rawReqPath !== '/' && str_ends_with($rawReqPath, '/')) {
    $cleanTarget = rtrim($rawReqPath, '/');
    $rawQs = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY) ?: '');
    header('Location: ' . $cleanTarget . ($rawQs !== '' ? '?' . $rawQs : ''), true, 301);
    exit;
}
$reqPath = '/' . trim($rawReqPath, '/');
if ($reqPath !== '/' && $redis) {
    try {
        $redir = $redis->rawCommand('HGET', 'hz:301', $reqPath);
        if (is_string($redir) && $redir !== '') {
            header('Location: ' . $redir, true, 301);
            exit;
        }
    } catch (Throwable) {}
}

// 3. Resolução de Corretor (CRECI URL -> Cookie HMAC 15 dias -> Fallback Corretor Master)
$brokerCtx = hz_resolve_broker($db, $env);
$waHeaderUrl = 'https://wa.me/' . $brokerCtx['brokerPhone'] . '?text=' . rawurlencode(
    "Olá {$brokerCtx['brokerName']} ({$brokerCtx['brokerCreci']}), gostaria de consultar imóveis selecionados no Houzez V2 ({$baseUrl}/)."
);

// 4. Despacho de Rotas para as Sub-rotinas Especializadas
if ($reqPath === '/robots.txt') { hz_handle_robots_txt($env, $baseUrl); }
if (hz_handle_indexnow_key($env, $reqPath)) { exit; }
if ($reqPath === '/sitemap.xml') { hz_handle_sitemap_xml($db, $baseUrl); }
if ($reqPath === '/api/localidades') { hz_handle_api_localidades($db, $cacheRemember); }
if ($reqPath === '/api/mapa') { hz_handle_api_mapa($db, $cacheRemember, $brokerCtx); }
if ($reqPath === '/api/webhook/orulo' || $reqPath === '/wp-json/orulo/v1/webhook') { hz_handle_orulo_webhook($db, $redis, $env); }
if ($reqPath === '/mapa') { hz_render_map_page($db, $redis, $env, $baseUrl, $pois, $brokerCtx, $waHeaderUrl); exit; }
if (preg_match('#^/(?:imovel|empreendimento)/([a-z0-9\-]+)/(?:unidade/)?([a-z0-9\-]+)$#', $reqPath, $m)) {
    hz_render_unit_detail_page($db, $redis, $env, $cacheRemember, $baseUrl, $pois, $brokerCtx, $waHeaderUrl, $m[1], $m[2]);
    exit;
}
if (preg_match('#^/(imovel|empreendimento)/([a-z0-9\-]+)$#', $reqPath, $m)) {
    hz_render_detail_page($db, $redis, $env, $cacheRemember, $baseUrl, $pois, $brokerCtx, $waHeaderUrl, $m[1], $m[2]);
    exit;
}

hz_render_catalog_page($db, $redis, $env, $cacheRemember, $baseUrl, $brokerCtx, $waHeaderUrl);
