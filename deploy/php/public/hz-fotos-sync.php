<?php
declare(strict_types=1);

/**
 * Houzez V3 — Carga lenta das fotos restantes (segundo plano, sem cron).
 *
 * O importador grava 1 capa por empreendimento. Este arquivo busca as demais
 * fotos de POUCOS imóveis por requisição, com pausa entre eles, e reagenda a si
 * mesmo no fim do lote — igual ao carregamento em segundo plano do WordPress.
 * Ao terminar o catálogo a corrente para sozinha.
 *
 *   .../hz-fotos-sync.php?k=hzfotos-v3&status=1     -> só mostra a fila (nada é chamado)
 *   .../hz-fotos-sync.php?k=hzfotos-v3&inicio=1     -> (re)começa a corrente
 *   .../hz-fotos-sync.php?k=hzfotos-v3              -> um lote e reagenda
 *
 *   &lote=4      imóveis por requisição (1..10)
 *   &pausa=900   pausa em ms entre um imóvel e outro (0..5000)
 *   &paginas=2   páginas de imagens por lista, por imóvel, por hop (1..3)
 *   &max_hops=400 limite de requisições por corrente (trava de segurança)
 *
 * Cada imóvel custa poucas chamadas por hop (detalhe + até 2 páginas de imagens
 * + até 2 de plantas) para não bloquear a API. Listas longas continuam de onde
 * pararam, via cursor no Redis, num hop seguinte.
 *
 * Throttle por banco (hz_imoveis.fotos_sync_em): cada imóvel só é visitado de
 * novo depois de 6 horas. Isso faz a fila andar uma única vez e evita laço.
 */

$SYNC_TOKEN = 'hzfotos-v3';

if (!hash_equals($SYNC_TOKEN, (string) ($_GET['k'] ?? ''))) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit("Token invalido. Use ?k=hzfotos-v3\n");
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
@set_time_limit(120);
@ignore_user_abort(true);
@ini_set('output_buffering', '0');
while (ob_get_level() > 0) {
    @ob_end_flush();
}

$rt = hz_init_runtime($coreDir);
$env = $rt['env'];
$db = $rt['db'];
$redis = $rt['redis'];
$baseUrl = rtrim((string) ($env['APP_URL'] ?? 'https://v3.houzez.com.br'), '/');

/** Colunas de controle da fila (criadas na primeira execução). */
function hz_fsync_prepara(PDO $db): bool
{
    $temColuna = static function (string $col) use ($db): bool {
        try {
            $st = $db->query("SHOW COLUMNS FROM hz_imoveis LIKE " . $db->quote($col));
            return $st !== false && $st->fetch() !== false;
        } catch (Throwable) {
            return false;
        }
    };
    if (!$temColuna('fotos_sync_em')) {
        try {
            $db->exec('ALTER TABLE hz_imoveis ADD COLUMN fotos_sync_em DATETIME NULL');
        } catch (Throwable) {
        }
    }
    if (!$temColuna('fotos_total')) {
        try {
            $db->exec('ALTER TABLE hz_imoveis ADD COLUMN fotos_total SMALLINT UNSIGNED NOT NULL DEFAULT 0');
        } catch (Throwable) {
        }
    }
    return $temColuna('fotos_sync_em') && $temColuna('fotos_total');
}

if (!hz_fsync_prepara($db)) {
    echo "NAO consegui criar as colunas de fila (fotos_sync_em / fotos_total) em hz_imoveis.\n";
    echo "Rode uma vez no phpMyAdmin:\n";
    echo "  ALTER TABLE hz_imoveis ADD COLUMN fotos_sync_em DATETIME NULL;\n";
    echo "  ALTER TABLE hz_imoveis ADD COLUMN fotos_total SMALLINT UNSIGNED NOT NULL DEFAULT 0;\n";
    exit;
}

$pendentesSql = 'SELECT COUNT(*) FROM hz_imoveis WHERE ativo = 1 AND orulo_id NOT LIKE \'ORU-%\''
    . ' AND (fotos_sync_em IS NULL OR fotos_sync_em < (NOW() - INTERVAL 6 HOUR))';
$pendentes = (int) $db->query($pendentesSql)->fetchColumn();

// ---------------- modo status ----------------
if (!empty($_GET['status'])) {
    $tot = (int) $db->query('SELECT COUNT(*) FROM hz_imoveis WHERE ativo = 1')->fetchColumn();
    $soCapa = (int) $db->query('SELECT COUNT(*) FROM hz_imoveis i WHERE i.ativo = 1 AND (SELECT COUNT(*) FROM hz_fotos f WHERE f.imovel_id = i.id) <= 1')->fetchColumn();
    $completos = (int) $db->query('SELECT COUNT(*) FROM hz_imoveis i WHERE i.ativo = 1 AND (SELECT COUNT(*) FROM hz_fotos f WHERE f.imovel_id = i.id) >= 24')->fetchColumn();
    $fotos = (int) $db->query('SELECT COUNT(*) FROM hz_fotos')->fetchColumn();
    echo "== Fila de fotos Orulo ==\n";
    echo "imoveis ativos: {$tot}\n";
    echo "somente capa: {$soCapa}\n";
    echo "com 24+ fotos: {$completos}\n";
    echo "fotos no banco: {$fotos}\n";
    echo "pendentes nesta janela de 6h: {$pendentes}\n";
    if ($redis !== null) {
        try {
            echo 'corrente ativa: ' . ($redis->get('hz:fotos:runner') ? 'sim' : 'nao') . "\n";
            echo 'hops desta corrente: ' . (string) $redis->get('hz:fotos:hops') . "\n";
        } catch (Throwable) {
        }
    }
    $ultimos = $db->query('SELECT titulo, fotos_total, fotos_sync_em FROM hz_imoveis WHERE fotos_sync_em IS NOT NULL ORDER BY fotos_sync_em DESC LIMIT 5')->fetchAll() ?: [];
    foreach ($ultimos as $u) {
        echo '  - ' . $u['titulo'] . ' · ' . (int) $u['fotos_total'] . ' fotos · ' . $u['fotos_sync_em'] . "\n";
    }
    if ($pendentes === 0) {
        echo "\nFila vazia. Nada a fazer.\n";
    } else {
        echo "\nPara continuar: ?k=hzfotos-v3&inicio=1\n";
    }
    exit;
}

$tok = hz_get_orulo_token($env, $redis);
if ($tok === null) {
    echo "FALTA CREDENCIAL DA API ORULO (ORULO_CLIENT_ID / ORULO_CLIENT_SECRET no .env)\n";
    exit;
}

$lote = max(1, min(10, (int) ($_GET['lote'] ?? 4)));
$pausa = max(0, min(5000, (int) ($_GET['pausa'] ?? 900)));
$paginas = max(1, min(3, (int) ($_GET['paginas'] ?? 2)));
$maxHops = max(1, min(2000, (int) ($_GET['max_hops'] ?? 400)));

// Trava de concorrência: só uma corrente por vez.
$trancaOk = true;
if ($redis !== null) {
    try {
        if (!empty($_GET['inicio'])) {
            $redis->del('hz:fotos:hops');
        }
        $trancaOk = (bool) $redis->set('hz:fotos:runner', (string) getmypid(), ['nx', 'ex' => 180]);
        if ($trancaOk) {
            $redis->expire('hz:fotos:runner', 180);
        }
    } catch (Throwable) {
        $trancaOk = true;
    }
}
if (!$trancaOk && empty($_GET['forcar'])) {
    echo "Ja existe uma corrente de fotos rodando. Use &forcar=1 se tiver certeza.\n";
    exit;
}

$hops = 0;
if ($redis !== null) {
    try {
        $hops = (int) $redis->incr('hz:fotos:hops');
        $redis->expire('hz:fotos:hops', 7200);
    } catch (Throwable) {
        $hops = 0;
    }
}
if ($hops > $maxHops) {
    echo "Limite de {$maxHops} requisicoes por corrente atingido. Pare para descansar a API.\n";
    echo "Retome com ?k=hzfotos-v3&inicio=1\n";
    if ($redis !== null) {
        try {
            $redis->del('hz:fotos:runner', 'hz:fotos:hops');
        } catch (Throwable) {
        }
    }
    exit;
}

$fila = $db->prepare(
    'SELECT * FROM hz_imoveis WHERE ativo = 1 AND orulo_id NOT LIKE \'ORU-%\''
    . ' AND (fotos_sync_em IS NULL OR fotos_sync_em < (NOW() - INTERVAL 6 HOUR))'
    . ' ORDER BY fotos_sync_em IS NULL DESC, id ASC LIMIT ' . $lote
);
$fila->execute();
$imoveis = $fila->fetchAll() ?: [];

echo "== Fotos em segundo plano ==\n";
echo "hop {$hops} | lote {$lote} | paginas {$paginas} | pausa {$pausa}ms | pendentes {$pendentes}\n\n";

$stCount = $db->prepare('SELECT COUNT(*) FROM hz_fotos WHERE imovel_id = ?');
// Concluído nesta janela de 6h; se ainda houver páginas a ler, volta em ~1h.
$stMarca = $db->prepare('UPDATE hz_imoveis SET fotos_sync_em = NOW() - INTERVAL 5 HOUR, fotos_total = ? WHERE id = ?');
$stMarcaFim = $db->prepare('UPDATE hz_imoveis SET fotos_sync_em = NOW(), fotos_total = ? WHERE id = ?');
$ganhos = 0;
$visitados = 0;

foreach ($imoveis as $im) {
    $visitados++;
    $stCount->execute([(int) $im['id']]);
    $antes = (int) $stCount->fetchColumn();

    if ($antes >= 24) {
        $stMarcaFim->execute([$antes, (int) $im['id']]);
        echo "  [cheio] {$im['titulo']} ({$antes} fotos)\n";
        continue;
    }

    $fotos = hz_sync_building_photos($db, $redis, $env, $im, true, $paginas);
    $depois = count($fotos) > 0 ? count($fotos) : $antes;
    if ($depois > $antes) {
        $ganhos += $depois - $antes;
        if ($redis !== null) {
            try {
                $redis->del('hz:imovel:' . $im['slug'], 'hz:empreendimento:' . $im['slug']);
            } catch (Throwable) {
            }
        }
    }

    // Ainda tem página de imagem/planta guardada? Então volta antes das 6h.
    $cursorPendente = false;
    if ($redis !== null) {
        try {
            $cursorPendente = $redis->exists('hz:orulo:fotos_pg:' . $im['orulo_id'] . ':images', 'hz:orulo:fotos_pg:' . $im['orulo_id'] . ':floor_plans') > 0;
        } catch (Throwable) {
        }
    }
    $marca = $cursorPendente ? $stMarca : $stMarcaFim;
    $marca->execute([$depois, (int) $im['id']]);
    echo '  ' . ($depois > $antes ? '[+]' : '[=]') . " {$im['titulo']} — {$antes} -> {$depois} fotos" . ($cursorPendente ? ' (tem mais paginas)' : '') . "\n";

    if ($pausa > 0 && $visitados < count($imoveis)) {
        usleep($pausa * 1000);
    }
}

$restantes = (int) $db->query($pendentesSql)->fetchColumn();
echo "\nvisitaram: {$visitados} | fotos novas: {$ganhos} | pendentes agora: {$restantes}\n";

if ($restantes > 0 && $visitados > 0) {
    if (function_exists('fastcgi_finish_request')) {
        @fastcgi_finish_request();
    }
    $ok = hz_fotos_kick($baseUrl, $env, $lote, $pausa, false, $paginas);
    @flush();
    echo "proximo lote " . ($ok ? 'agendado' : 'NAO agendado') . "\n";
} else {
    echo "fila concluida\n";
    if ($redis !== null) {
        try {
            $redis->del('hz:fotos:runner', 'hz:fotos:hops');
        } catch (Throwable) {
        }
    }
}
