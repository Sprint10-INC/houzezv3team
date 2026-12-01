<?php
declare(strict_types=1);

/**
 * Houzez V3 — Importador Órulo em PHP puro (sem Python, sem cron, sem SSH).
 *
 * Uso (protegido por Basic Auth + token):
 *   https://v3.houzez.com.br/hz-import-orulo.php?k=hzimport-v3&dry=1&n=100
 *   https://v3.houzez.com.br/hz-import-orulo.php?k=hzimport-v3&n=100
 *   ...&pagina=1    (pular páginas da listagem, opcional, padrão 1)
 *   ...&dry=1       (só simula, não grava)
 *   ...&auto=0      (não dispara a carga de fotos em segundo plano)
 *
 * MIDIA — mesma estratégia do site principal em WordPress:
 *   1. Este arquivo grava APENAS 1 foto (a capa/fachada) por empreendimento.
 *      Uma chamada por imóvel, import rápido e sem martelar a API.
 *   2. As demais fotos entram depois, em segundo plano e bem devagar, pela
 *      fila de hz-fotos-sync.php, que anda sozinha até terminar o catálogo.
 *
 * Requer ORULO_CLIENT_ID e ORULO_CLIENT_SECRET no hz_v2_core/.env.
 * É idempotente: reimportar atualiza por orulo_id em vez de duplicar.
 */

$IMP_TOKEN = 'hzimport-v3';

if (!hash_equals($IMP_TOKEN, (string) ($_GET['k'] ?? ''))) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit("Token invalido. Use ?k=hzimport-v3\n");
}

$coreDir = null;
foreach ([dirname(__DIR__) . '/hz_v2_core', __DIR__ . '/hz_v2_core'] as $cand) {
    if (is_dir($cand . '/src')) {
        $coreDir = $cand;
        break;
    }
}
if ($coreDir === null) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit("Pasta hz_v2_core/src nao encontrada a partir de " . __DIR__ . "\n");
}

require_once $coreDir . '/src/bootstrap.php';
require_once $coreDir . '/src/content_helpers.php';

header('Content-Type: text/plain; charset=UTF-8');
@set_time_limit(0);
@ini_set('max_execution_time', '0');
@ini_set('output_buffering', '0');
while (ob_get_level() > 0) {
    @ob_end_flush();
}
@ob_implicit_flush(true);

$rt = hz_init_runtime($coreDir);
$env = $rt['env'];
$db = $rt['db'];
$redis = $rt['redis'];
$baseUrl = rtrim((string) ($env['APP_URL'] ?? 'https://v3.houzez.com.br'), '/');

$limite = max(1, min(200, (int) ($_GET['n'] ?? 100)));
$paginaInicial = max(1, (int) ($_GET['pagina'] ?? 1));
$dry = !empty($_GET['dry']);
$autoFotos = empty($_GET['auto']) ? true : ((string) $_GET['auto'] !== '0');
$apiBase = 'https://www.orulo.com.br/api/v2';
$perPage = 25;

$tok = hz_get_orulo_token($env, $redis);
if ($tok === null) {
    echo "FALTA CREDENCIAL DA API ORULO\n";
    echo "Preencha ORULO_CLIENT_ID e ORULO_CLIENT_SECRET em hz_v2_core/.env\n";
    echo "(no painel: hz-painel.php -> aba de credenciais Orulo).\n";
    exit;
}

echo "== Importador Orulo (PHP) ==\n";
echo 'Destino: ' . ($env['DB_NAME'] ?? '?') . " | limite: {$limite} | pagina inicial: {$paginaInicial} | dry: " . ($dry ? 'sim' : 'nao') . "\n";
echo "Midia: 1 capa por imovel agora; o resto entra depois em segundo plano (hz-fotos-sync.php).\n\n";

function hz_imp_status(string $raw): string
{
    $t = mb_strtolower($raw, 'UTF-8');
    if (str_contains($t, 'pront') || str_contains($t, 'ready') || str_contains($t, 'entreg')) {
        return 'pronto';
    }
    if (str_contains($t, 'constru') || str_contains($t, 'obra') || str_contains($t, 'construction')) {
        return 'em_construcao';
    }
    if (str_contains($t, 'usado') || str_contains($t, 'revenda')) {
        return 'usado';
    }
    return 'lancamento';
}

function hz_imp_tipologia(string $raw): string
{
    $t = mb_strtolower($raw, 'UTF-8');
    if (str_contains($t, 'cobertura')) {
        return 'cobertura';
    }
    if (str_contains($t, 'studio') || str_contains($t, 'loft') || str_contains($t, 'kitnet')) {
        return 'studio';
    }
    if (str_contains($t, 'casa') || str_contains($t, 'sobrado')) {
        return 'casa';
    }
    if (str_contains($t, 'comercial') || str_contains($t, 'sala')) {
        return 'comercial';
    }
    return 'apartamento';
}

function hz_imp_num(mixed $v): float
{
    return is_numeric($v) ? (float) $v : 0.0;
}

function hz_imp_json_decode(string $body): ?array
{
    $d = json_decode($body, true);
    return is_array($d) ? $d : null;
}

/**
 * Normaliza o JSON do Orulo para as 31 colunas de hz_imoveis.
 * Devolve tambem UMA foto de capa (a fachada) — as outras virão da fila.
 */
function hz_imp_normalize(array $b): ?array
{
    $addr = is_array($b['address'] ?? null) ? $b['address'] : [];
    $lat = $addr['latitude'] ?? null;
    $lng = $addr['longitude'] ?? null;
    if ($lat === null || $lng === null) {
        return null;
    }
    $lat = (float) $lat;
    $lng = (float) $lng;
    if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
        return null;
    }

    $oruloId = (string) ($b['id'] ?? '');
    if ($oruloId === '') {
        return null;
    }
    $nome = trim((string) ($b['name'] ?? ('Empreendimento ' . $oruloId)));
    $cidade = trim((string) ($addr['city'] ?? 'São Paulo')) ?: 'São Paulo';
    $bairro = trim((string) ($addr['area'] ?? ($addr['neighborhood'] ?? 'Centro'))) ?: 'Centro';
    $estado = strtoupper(substr(trim((string) ($addr['state'] ?? 'SP')) ?: 'SP', 0, 2));
    $slug = hz_slugify_token($nome . '-' . $bairro . '-' . $oruloId);

    $precoMin = hz_imp_num($b['min_price'] ?? 0);
    $precoMax = hz_imp_num($b['max_price'] ?? 0) ?: $precoMin;
    $areaMin = hz_imp_num($b['min_area'] ?? 0);
    $areaMax = hz_imp_num($b['max_area'] ?? 0) ?: $areaMin;
    $dormsMin = (int) hz_imp_num($b['min_bedrooms'] ?? 1);
    $dormsMax = (int) hz_imp_num($b['max_bedrooms'] ?? $dormsMin);
    $suitesMin = (int) hz_imp_num($b['min_suites'] ?? 0);
    $vagasMin = (int) hz_imp_num($b['min_parking'] ?? 0);

    // Capa: default_image; se faltar, a primeira imagem/mockup disponível.
    $capaUrl = hz_extract_img_url($b['default_image'] ?? null);
    if ($capaUrl === null) {
        foreach (array_merge((array) ($b['images'] ?? []), (array) ($b['mockups'] ?? [])) as $img) {
            $capaUrl = hz_extract_img_url($img);
            if ($capaUrl !== null) {
                break;
            }
        }
    }
    $fotos = [];
    if ($capaUrl !== null && $capaUrl !== '') {
        $fotos[] = [
            'hash' => sha1($capaUrl),
            'url' => substr($capaUrl, 0, 510),
            'alt' => mb_substr($nome . ' em ' . $bairro . ' — Fachada do empreendimento', 0, 220, 'UTF-8'),
            'tipo' => 'fachada',
            'ordem' => 0,
            'is_capa' => 1,
        ];
    }

    $feats = [];
    foreach ((array) ($b['building_features'] ?? []) as $ft) {
        if (is_string($ft) && trim($ft) !== '') {
            $feats[] = trim($ft);
        } elseif (is_array($ft)) {
            $nomeFt = trim((string) ($ft['name'] ?? ($ft['title'] ?? ($ft['label'] ?? ($ft['description'] ?? '')))));
            if ($nomeFt !== '') {
                $feats[] = $nomeFt;
            }
        }
    }
    $feats = array_slice($feats, 0, 14);
    if ($feats === []) {
        $feats = [
            'Localização estratégica em ' . $bairro,
            'Plantas inteligentes com foco em iluminação natural',
            'Áreas comuns equipadas e infraestrutura para veículos elétricos',
        ];
    }

    $resumo = sprintf(
        '%s em %s, %s: unidades a partir de %d m² com %d+ dormitórios. Projeto selecionado para quem prioriza liquidez patrimonial, mobilidade urbana e insolação natural.',
        $nome,
        $bairro,
        $cidade,
        (int) $areaMin,
        $dormsMin
    );
    $blocos = [
        'diferenciais' => $feats,
        'perfil_ideal' => 'Compradores e investidores buscando imóveis em ' . $bairro . ', ' . $cidade . ', com alta demanda de locação e revenda.',
        'contexto_urbano' => 'Inserido no eixo valorizado de ' . $bairro . ', próximo a eixos de mobilidade, serviços e áreas verdes.',
    ];
    $keywords = [
        'apartamento à venda em ' . $bairro,
        'lançamento imobiliário ' . $bairro . ' ' . $cidade,
        'imóvel ' . $dormsMin . ' dormitórios ' . $bairro,
        $nome . ' ' . $bairro,
    ];
    $faq = [
        [
            'pergunta' => 'Qual a metragem e o perfil das unidades do ' . $nome . '?',
            'resposta' => 'O ' . $nome . ' oferece plantas a partir de ' . (int) $areaMin . ' m² e configurações a partir de ' . $dormsMin . ' dormitórios em ' . $bairro . '.',
        ],
        [
            'pergunta' => 'Como agendar uma visita ao ' . $nome . ' em ' . $bairro . '?',
            'resposta' => 'O atendimento é realizado diretamente pelo WhatsApp com o consultor credenciado no CRECI responsável pelo seu atendimento.',
        ],
    ];
    $cta = 'Solicite a tabela atualizada pelo WhatsApp porque as unidades de ' . $dormsMin . ' dormitórios em ' . $bairro . ' concentram a maior procura do empreendimento.';

    $stType = trim((string) ($addr['street_type'] ?? ''));
    $stName = trim((string) ($addr['street'] ?? ($addr['street_name'] ?? ($addr['public_place'] ?? ''))));
    $stNum = trim((string) ($addr['number'] ?? ($addr['street_number'] ?? '')));
    // A Orulo às vezes já devolve o tipo dentro do nome ("Rua Teste"): não duplicar.
    $logradouro = $stName;
    if ($stType !== '' && $stName !== '' && !str_starts_with(mb_strtolower($stName, 'UTF-8'), mb_strtolower($stType, 'UTF-8'))) {
        $logradouro = trim($stType . ' ' . $stName);
    }
    if ($stNum !== '') {
        $logradouro = $logradouro !== '' ? ($logradouro . ', ' . $stNum) : $stNum;
    }

    $cep = substr(trim((string) ($addr['zip_code'] ?? '')), 0, 10);
    $cepNum = preg_replace('/\D+/', '', $cep);
    $opp = is_array($b['opportunity'] ?? null) ? $b['opportunity'] : [];
    $entrega = substr((string) ($opp['launch_date'] ?? ''), 0, 32);
    $updated = substr(str_replace('T', ' ', (string) ($b['updated_at'] ?? '')), 0, 19);

    $status = hz_imp_status((string) ($b['status'] ?? ''));
    $tipologia = hz_imp_tipologia((string) ($b['type'] ?? ''));

    $hashPayload = [
        'nome' => $nome,
        'slug' => $slug,
        'status' => $status,
        'tipologia' => $tipologia,
        'preco_min' => $precoMin,
        'preco_max' => $precoMax,
        'area_min' => $areaMin,
        'dorms_min' => $dormsMin,
        'lat' => round($lat, 7),
        'lng' => round($lng, 7),
        'capa' => $capaUrl !== null ? sha1($capaUrl) : '',
    ];
    $conteudoHash = hash('sha256', (string) json_encode($hashPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    return [
        'orulo_id' => $oruloId,
        'slug' => $slug,
        'titulo' => mb_substr($nome, 0, 200, 'UTF-8'),
        'subtitulo' => mb_substr($bairro . ' · ' . $cidade . '/' . $estado, 0, 260, 'UTF-8'),
        'status_obra' => $status,
        'tipologia' => $tipologia,
        'cidade' => mb_substr($cidade, 0, 100, 'UTF-8'),
        'estado' => $estado,
        'bairro' => mb_substr($bairro, 0, 120, 'UTF-8'),
        'logradouro' => mb_substr($logradouro, 0, 200, 'UTF-8'),
        'cep' => $cep,
        'cep_num' => $cepNum !== '' ? (int) $cepNum : null,
        'preco_min' => $precoMin,
        'preco_max' => $precoMax,
        'area_min' => $areaMin,
        'area_max' => $areaMax,
        'dormitorios_min' => $dormsMin,
        'dormitorios_max' => $dormsMax,
        'suites_min' => $suitesMin,
        'vagas_min' => $vagasMin,
        'entrega_prevista' => $entrega !== '' ? $entrega : null,
        'latitude' => $lat,
        'longitude' => $lng,
        'resumo_llm' => $resumo,
        'blocos_llm_json' => (string) json_encode($blocos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'keywords_locais_json' => (string) json_encode($keywords, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'faq_json' => (string) json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'cta_porque' => mb_substr($cta, 0, 360, 'UTF-8'),
        'orulo_updated_at' => $updated !== '' ? $updated : null,
        'conteudo_hash' => $conteudoHash,
        'fotos' => $fotos,
    ];
}

/** Limpa os caches que o catalogo/mapa/paginas realmente usam (TTL curto, mas evita tela vazia). */
function hz_imp_flush_cache(?Redis $redis): void
{
    if ($redis === null) {
        return;
    }
    foreach (['hz:busca:*', 'hz:mapa:*', 'hz:imovel:*'] as $padrao) {
        try {
            $chaves = $redis->keys($padrao);
            if (is_array($chaves) && $chaves !== []) {
                $redis->del($chaves);
            }
        } catch (Throwable) {
        }
    }
}

$sqlUpsert = 'INSERT INTO hz_imoveis (
        orulo_id, slug, titulo, subtitulo, status_obra, tipologia,
        cidade, estado, bairro, logradouro, cep, cep_num,
        preco_min, preco_max, area_min, area_max,
        dormitorios_min, dormitorios_max, suites_min, vagas_min, entrega_prevista,
        latitude, longitude, coordenadas,
        resumo_llm, blocos_llm_json, keywords_locais_json, faq_json, cta_porque,
        orulo_updated_at, conteudo_hash, ativo
    ) VALUES (
        ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?,
        ?, ?, ?, ?, ?,
        ?, ?, ST_GeomFromText(?),
        ?, ?, ?, ?, ?,
        ?, ?, 1
    ) ON DUPLICATE KEY UPDATE
        slug = VALUES(slug), titulo = VALUES(titulo), subtitulo = VALUES(subtitulo),
        status_obra = VALUES(status_obra), tipologia = VALUES(tipologia),
        cidade = VALUES(cidade), estado = VALUES(estado), bairro = VALUES(bairro),
        logradouro = VALUES(logradouro), cep = VALUES(cep), cep_num = VALUES(cep_num),
        preco_min = VALUES(preco_min), preco_max = VALUES(preco_max),
        area_min = VALUES(area_min), area_max = VALUES(area_max),
        dormitorios_min = VALUES(dormitorios_min), dormitorios_max = VALUES(dormitorios_max),
        suites_min = VALUES(suites_min), vagas_min = VALUES(vagas_min),
        entrega_prevista = VALUES(entrega_prevista),
        latitude = VALUES(latitude), longitude = VALUES(longitude),
        coordenadas = VALUES(coordenadas),
        resumo_llm = VALUES(resumo_llm), blocos_llm_json = VALUES(blocos_llm_json),
        keywords_locais_json = VALUES(keywords_locais_json), faq_json = VALUES(faq_json),
        cta_porque = VALUES(cta_porque), orulo_updated_at = VALUES(orulo_updated_at),
        conteudo_hash = VALUES(conteudo_hash), ativo = 1';

$stUpsert = null;
$stFind = null;
$stFoto = null;
$stCapaOff = null;
$stCapaOn = null;
if (!$dry) {
    $stUpsert = $db->prepare($sqlUpsert);
    $stFind = $db->prepare('SELECT id FROM hz_imoveis WHERE orulo_id = ? LIMIT 1');
    $stFoto = $db->prepare('INSERT IGNORE INTO hz_fotos (imovel_id, orulo_foto_hash, url_original, alt_text, tipo, ordem, is_capa) VALUES (?, ?, ?, ?, ?, ?, ?)');
    // Garante uma unica capa por imovel, mesmo quando a capa muda na Orulo.
    $stCapaOff = $db->prepare('UPDATE hz_fotos SET is_capa = 0 WHERE imovel_id = ? AND orulo_foto_hash <> ?');
    $stCapaOn = $db->prepare('UPDATE hz_fotos SET is_capa = 1, ordem = 0 WHERE imovel_id = ? AND orulo_foto_hash = ?');
}

$inseridos = 0;
$atualizados = 0;
$falhas = 0;
$pulados = 0;
$semFoto = 0;
$pagina = $paginaInicial;
$processados = 0;
$ultimaFalha = '';

while ($processados < $limite) {
    $qs = http_build_query(['results_per_page' => $perPage, 'page' => $pagina]);
    $res = hz_http_request('GET', $apiBase . '/buildings?' . $qs, ['Authorization: Bearer ' . $tok], null, 25);
    if ($res['code'] === 401) {
        $novo = hz_get_orulo_token($env, $redis, true);
        if ($novo !== null) {
            $tok = $novo;
            $res = hz_http_request('GET', $apiBase . '/buildings?' . $qs, ['Authorization: Bearer ' . $tok], null, 25);
        }
    }
    if ($res['code'] < 200 || $res['code'] >= 300) {
        $ultimaFalha = "listagem HTTP {$res['code']}";
        echo "ERRO na listagem (HTTP {$res['code']}): " . substr($res['body'], 0, 300) . "\n";
        break;
    }
    $payload = hz_imp_json_decode($res['body']);
    $buildings = is_array($payload['buildings'] ?? null) ? $payload['buildings'] : [];
    $totalPaginas = max(1, (int) ($payload['total_pages'] ?? 1));
    echo "Pagina {$pagina}/{$totalPaginas} — " . count($buildings) . " empreendimentos\n";
    if ($buildings === []) {
        break;
    }

    foreach ($buildings as $b) {
        if ($processados >= $limite) {
            break;
        }
        $oid = (string) ($b['id'] ?? '');
        if ($oid === '') {
            $pulados++;
            continue;
        }

        $det = hz_http_request('GET', $apiBase . '/buildings/' . rawurlencode($oid), ['Authorization: Bearer ' . $tok], null, 20);
        if ($det['code'] === 401) {
            $novo = hz_get_orulo_token($env, $redis, true);
            if ($novo !== null) {
                $tok = $novo;
                $det = hz_http_request('GET', $apiBase . '/buildings/' . rawurlencode($oid), ['Authorization: Bearer ' . $tok], null, 20);
            }
        }
        if ($det['code'] < 200 || $det['code'] >= 300) {
            echo "  [aviso] detalhe {$oid} HTTP {$det['code']} — usando resumo da lista\n";
            $detail = $b;
        } else {
            $detail = hz_imp_json_decode($det['body']) ?: $b;
        }

        $item = hz_imp_normalize($detail);
        if ($item === null) {
            echo "  [pulado] {$oid} sem coordenadas validas\n";
            $pulados++;
            $processados++;
            continue;
        }

        if ($item['fotos'] === []) {
            $semFoto++;
        }

        if ($dry) {
            $marca = $item['fotos'] === [] ? 'SEM-FOTO' : 'capa=ok';
            echo "  [dry] {$item['titulo']} ({$item['bairro']}) fotos=" . count($item['fotos']) . " {$marca}\n";
            $processados++;
            continue;
        }

        try {
            $db->beginTransaction();
            $stFind->execute([$item['orulo_id']]);
            $existente = $stFind->fetchColumn();
            $point = sprintf('POINT(%F %F)', $item['longitude'], $item['latitude']);
            $stUpsert->execute([
                $item['orulo_id'], $item['slug'], $item['titulo'], $item['subtitulo'],
                $item['status_obra'], $item['tipologia'],
                $item['cidade'], $item['estado'], $item['bairro'], $item['logradouro'],
                $item['cep'], $item['cep_num'],
                $item['preco_min'], $item['preco_max'], $item['area_min'], $item['area_max'],
                $item['dormitorios_min'], $item['dormitorios_max'], $item['suites_min'],
                $item['vagas_min'], $item['entrega_prevista'],
                $item['latitude'], $item['longitude'], $point,
                $item['resumo_llm'], $item['blocos_llm_json'], $item['keywords_locais_json'],
                $item['faq_json'], $item['cta_porque'],
                $item['orulo_updated_at'], $item['conteudo_hash'],
            ]);
            $stFind->execute([$item['orulo_id']]);
            $imovelId = (int) $stFind->fetchColumn();
            foreach ($item['fotos'] as $foto) {
                $stFoto->execute([
                    $imovelId, $foto['hash'], $foto['url'], $foto['alt'],
                    $foto['tipo'], $foto['ordem'], $foto['is_capa'],
                ]);
                $stCapaOff->execute([$imovelId, $foto['hash']]);
                $stCapaOn->execute([$imovelId, $foto['hash']]);
            }
            $db->commit();
            if ($existente) {
                $atualizados++;
            } else {
                $inseridos++;
            }
            echo "  [ok] #{$imovelId} {$item['titulo']} ({$item['bairro']}) capa=" . ($item['fotos'] === [] ? 'nao' : 'sim') . "\n";
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $falhas++;
            $ultimaFalha = $e->getMessage();
            echo "  [erro] {$oid}: " . $e->getMessage() . "\n";
        }

        $processados++;
    }

    if ($pagina >= $totalPaginas) {
        break;
    }
    $pagina++;
}

if (!$dry) {
    hz_imp_flush_cache($redis);
}

$totalDb = (int) $db->query('SELECT COUNT(*) FROM hz_imoveis WHERE ativo = 1')->fetchColumn();
$totalFotos = (int) $db->query('SELECT COUNT(*) FROM hz_fotos')->fetchColumn();
$comCapa = (int) $db->query('SELECT COUNT(*) FROM hz_imoveis i WHERE i.ativo = 1 AND EXISTS (SELECT 1 FROM hz_fotos f WHERE f.imovel_id = i.id AND f.is_capa = 1)')->fetchColumn();

echo "\n== Fim ==\n";
echo "inseridos: {$inseridos} | atualizados: {$atualizados} | pulados: {$pulados} | falhas: {$falhas} | sem capa: {$semFoto}\n";
echo "hz_imoveis ativos no banco: {$totalDb} | com capa: {$comCapa} | hz_fotos: {$totalFotos}\n";
if ($ultimaFalha !== '') {
    echo "ultimo erro: {$ultimaFalha}\n";
}
if ($dry) {
    echo "(modo dry: nada foi gravado)\n";
} else {
    echo "Veja: {$baseUrl}/\n";
    if ($autoFotos) {
        $ok = hz_fotos_kick($baseUrl, $env, 4, 900, true);
        echo "\nFila de fotos: " . ($ok ? 'disparada em segundo plano (segue sozinha)' : 'NAO conseguiu disparar') . "\n";
        echo "Acompanhe: {$baseUrl}/hz-fotos-sync.php?k=hzfotos-v3&status=1\n";
        if (trim((string) ($env['HZ_BASIC_USER'] ?? '')) === '') {
            echo "PENDENCIA: sem HZ_BASIC_USER/HZ_BASIC_PASS no .env a fila tomara 401 do Basic Auth.\n";
        }
    } else {
        echo "Fila de fotos: nao disparada (auto=0). Rode ?k=hzfotos-v3&inicio=1\n";
    }
}
