<?php
declare(strict_types=1);

/**
 * Houzez V3 — Diagnóstico somente leitura (temporário).
 * Uso: https://v3.houzez.com.br/hz-diag.php?k=hzdiag-v3
 * Apagar do servidor depois de resolver. Não imprime senhas.
 */

if (($_GET['k'] ?? '') !== 'hzdiag-v3') {
    http_response_code(404);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow, noarchive');

$root = __DIR__;
$coreDir = dirname($root) . '/hz_v2_core';

echo "== AMBIENTE ==\n";
echo 'php=' . PHP_VERSION . ' sapi=' . PHP_SAPI . "\n";
echo 'docroot=' . ($_SERVER['DOCUMENT_ROOT'] ?? '?') . "\n";
echo 'dir_arquivo=' . $root . "\n";
echo 'htaccess_docroot=' . (is_file($root . '/.htaccess') ? filesize($root . '/.htaccess') . ' bytes' : 'AUSENTE') . "\n";
echo 'htaccess_raiz_dominio=' . (is_file(dirname($root) . '/.htaccess') ? 'existe' : 'nao') . "\n";
echo 'core=' . (is_dir($coreDir) ? 'ok' : 'AUSENTE') . ' env=' . (is_file($coreDir . '/.env') ? 'ok' : 'AUSENTE') . "\n";

// Prova de que os arquivos novos chegaram ao docroot (o File Manager ja pulou
// sobrescrita uma vez e deixou o hz-painel.php antigo no lugar).
echo "\n== BUILD (prova de sobrescrita) ==\n";
foreach ([
    'public_html/index.php',
    'public_html/hz-painel.php',
    'public_html/hz-import-orulo.php',
    'public_html/hz-fotos-sync.php',
    'public_html/hz-instalar.php',
    'public_html/.htaccess',
    'hz_v2_core/src/view_catalog.php',
    'hz_v2_core/src/content_helpers.php',
] as $rel) {
    $p = dirname($root) . '/' . $rel;
    echo str_pad($rel, 38) . ' = ' . (is_file($p)
        ? (filesize($p) . ' bytes · md5 ' . substr(md5_file($p), 0, 12) . ' · ' . date('d/m/Y H:i', filemtime($p)))
        : 'AUSENTE') . "\n";
}
$buildFile = dirname($root) . '/hz_v2_core/BUILD.txt';
echo "BUILD.txt = " . (is_file($buildFile) ? "\n" . file_get_contents($buildFile) : 'AUSENTE (rode hz-instalar.php)') . "\n";

echo "\n== .ENV (valores nao secretos) ==\n";
$env = [];
if (is_file($coreDir . '/.env')) {
    foreach (file($coreDir . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
        if (str_starts_with(trim($l), '#') || !str_contains($l, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $l, 2);
        $env[trim($k)] = trim($v, " \"'");
    }
}
foreach (['APP_ENV', 'APP_URL', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'REDIS_HOST'] as $k) {
    echo $k . '=' . ($env[$k] ?? '(vazio)') . "\n";
}
echo 'DB_PASS=' . (($env['DB_PASS'] ?? '') !== '' ? 'definida(' . strlen($env['DB_PASS']) . ' chars)' : 'VAZIA') . "\n";

echo "\n== BASIC AUTH: arquivos de senha ==\n";
$alvos = [
    'docroot' => $root . '/.htpasswd',
    'home' => '/home/v3houzez/.htpasswd',
    'raiz_dominio' => dirname($root) . '/.htpasswd',
];
foreach ($alvos as $nome => $path) {
    if (!is_file($path)) {
        echo $nome . ' ' . $path . ' => AUSENTE' . (is_readable(dirname($path)) ? '' : ' (pasta ilegivel)') . "\n";
        continue;
    }
    echo $nome . ' ' . $path . ' => ' . filesize($path) . ' bytes' . (is_readable($path) ? '' : ' (SEM LEITURA') . "\n";
    $linhas = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    echo '  linhas=' . count($linhas) . "\n";
    foreach ($linhas as $i => $linha) {
        $partes = explode(':', $linha);
        $usuario = $partes[0];
        $hash = $partes[1] ?? '';
        $invertido = str_starts_with($usuario, '{') || str_starts_with($usuario, '$');
        $formato = 'desconhecido';
        foreach (['{SHA}' => 'sha1', '$apr1$' => 'apr1', '$1$' => 'md5', '$2y$' => 'bcrypt'] as $pfx => $nomeFmt) {
            if (str_starts_with($hash, $pfx)) {
                $formato = $nomeFmt;
            }
        }
        echo '  [' . $i . '] usuario=' . var_export($usuario, true) . ' formato=' . $formato
            . ' invertido=' . ($invertido ? 'SIM' : 'nao');
        echo "\n";
    }
}

echo "\n== .HTACCESS (linhas de auth) ==\n";
if (is_file($root . '/.htaccess')) {
    foreach (file($root . '/.htaccess', FILE_IGNORE_NEW_LINES) ?: [] as $n => $l) {
        if (preg_match('/AuthType|AuthUserFile|AuthName|Require|IfModule|Files|mod_auth/i', $l)) {
            echo '  ' . ($n + 1) . ': ' . trim($l) . "\n";
        }
    }
} else {
    echo "  (sem .htaccess no docroot)\n";
}

echo "\n== BANCO ==\n";
try {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? '127.0.0.1', $env['DB_NAME'] ?? '');
    $db = new PDO($dsn, $env['DB_USER'] ?? '', $env['DB_PASS'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    echo "conexao=OK\n";
    $tabelas = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) ?: [];
    echo 'tabelas(' . count($tabelas) . ')=' . implode(', ', array_slice($tabelas, 0, 40)) . "\n";
    foreach ($tabelas as $t) {
        if (preg_match('/imovel|corretor|poi|localidade|midia/i', $t)) {
            try {
                echo '  ' . $t . '=' . $db->query('SELECT COUNT(*) FROM `' . str_replace('`', '', $t) . '`')->fetchColumn() . " linhas\n";
            } catch (Throwable $e) {
                echo '  ' . $t . '=erro ' . $e->getMessage() . "\n";
            }
        }
    }

    echo "\n== FILA DE FOTOS (hz-fotos-sync.php) ==\n";
    try {
        $temCol = $db->query("SHOW COLUMNS FROM hz_imoveis LIKE 'fotos_sync_em'")->fetch() !== false;
        echo 'colunas_de_fila=' . ($temCol ? 'ok' : 'AUSENTES (nunca rodou: abra hz-fotos-sync.php?k=hzfotos-v3&inicio=1)') . "\n";
        if ($temCol) {
            $p = $db->query('SELECT COUNT(*) FROM hz_imoveis WHERE ativo = 1 AND orulo_id NOT LIKE \'ORU-%\' AND (fotos_sync_em IS NULL OR fotos_sync_em < (NOW() - INTERVAL 6 HOUR))')->fetchColumn();
            echo 'pendentes=' . (int) $p . "\n";
            $capa = $db->query('SELECT COUNT(*) FROM hz_imoveis i WHERE i.ativo = 1 AND (SELECT COUNT(*) FROM hz_fotos f WHERE f.imovel_id = i.id) <= 1')->fetchColumn();
            echo 'somente_capa=' . (int) $capa . "\n";
        }
    } catch (Throwable $e) {
        echo 'fila=erro ' . $e->getMessage() . "\n";
    }
} catch (Throwable $e) {
    echo 'conexao=FALHOU: ' . $e->getMessage() . "\n";
    $db = null;
}

echo "\n== ERRO DO CATALOGO (pagina inicial) ==\n";
if ($db) {
    foreach ([
        'bootstrap.php', 'broker_resolver.php', 'content_helpers.php', 'location_search.php',
        'llm_engine.php', 'schema_builder.php', 'routes_api.php', 'view_layout.php',
        'view_catalog.php', 'view_detail.php', 'view_map.php',
    ] as $sub) {
        $f = $coreDir . '/src/' . $sub;
        if (is_file($f)) {
            require_once $f;
        }
    }
    try {
        $env = hz_load_env_file($coreDir . '/.env');
        $baseUrl = rtrim($env['APP_URL'] ?? 'https://v3.houzez.com.br', '/');
        $cacheRemember = static fn (string $k, int $t, callable $l): mixed => $l();
        $brokerCtx = hz_resolve_broker($db, $env);
        $waHeaderUrl = 'https://wa.me/' . $brokerCtx['brokerPhone'];
        ob_start(static fn (): string => '');
        hz_render_catalog_page($db, null, $env, $cacheRemember, $baseUrl, $brokerCtx, $waHeaderUrl);
        ob_end_clean();
        echo "catalogo=OK (sem erro fatal)\n";
    } catch (Throwable $e) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        echo 'catalogo=ERRO ' . get_class($e) . ': ' . $e->getMessage() . "\n";
        echo '  em ' . $e->getFile() . ':' . $e->getLine() . "\n";
        echo '  trace: ' . substr(str_replace("\n", ' | ', $e->getTraceAsString()), 0, 1200) . "\n";
    }
}

echo "\n== ERRO DO /api/localidades ==\n";
if ($db) {
    try {
        $cacheRemember = static fn (string $k, int $t, callable $l): mixed => $l();
        ob_start(static fn (): string => '');
        hz_handle_api_localidades($db, $cacheRemember);
        ob_end_clean();
        echo "api_localidades=OK\n";
    } catch (Throwable $e) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        echo 'api_localidades=ERRO ' . get_class($e) . ': ' . $e->getMessage() . "\n";
        echo '  em ' . $e->getFile() . ':' . $e->getLine() . "\n";
    }
}

echo "\n== fim ==\n";
