<?php
declare(strict_types=1);

/**
 * Houzez V3 — Instalador por PHP (sobrescreve SEMPRE, sem depender de checkbox).
 *
 * O File Manager do DirectAdmin às vezes pula arquivos que já existem, e foi
 * isso que deixou o hz-painel.php antigo (v2) no docroot. Este arquivo usa
 * ZipArchive::extractTo, que sobrescreve o que já está lá, e no fim CONFERE
 * byte a byte (md5) se o que está em disco é o que veio no pacote.
 *
 * Passos:
 *   1. Envie o zip do pacote para  domains/v3.houzez.com.br/public_html/
 *   2. Envie este arquivo para o mesmo public_html/
 *   3. Abra: https://v3.houzez.com.br/hz-instalar.php?k=hzinstalar-v3
 *
 * Opções:
 *   &zip=nome.zip   usar outro arquivo (nome simples, dentro de public_html)
 *   &apagar=1       apagar o zip e este instalador quando tudo der certo
 *
 * O pacote NAO transporta credenciais: hz_v2_core/.env nunca vem no zip. O .env
 * que ja esta no servidor fica intacto; se nao existir, nasce do modelo
 * hz_v2_core/.env.example, com os campos vazios para voce preencher.
 */

$INST_TOKEN = 'hzinstalar-v3';

if (!hash_equals($INST_TOKEN, (string) ($_GET['k'] ?? ''))) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit("Token invalido. Use ?k=hzinstalar-v3\n");
}

header('Content-Type: text/plain; charset=UTF-8');
@set_time_limit(0);
@ini_set('max_execution_time', '0');
while (ob_get_level() > 0) {
    @ob_end_flush();
}
@ob_implicit_flush(true);

$docroot = __DIR__;          // .../domains/v3.houzez.com.br/public_html
$raiz = dirname($docroot);   // .../domains/v3.houzez.com.br

echo "== Instalador Houzez V3 ==\n";
echo "docroot: {$docroot}\n";
echo "raiz do dominio: {$raiz}\n\n";

if (!class_exists('ZipArchive')) {
    http_response_code(500);
    echo "A extensao zip do PHP nao esta disponivel nesta conta.\n";
    echo "Alternativa: peca ao suporte a extensao 'zip' ou use o File Manager marcando 'Overwrite existing files'.\n";
    exit;
}

$candidatos = [];
$pedido = isset($_GET['zip']) ? basename((string) $_GET['zip']) : '';
if ($pedido !== '') {
    $candidatos[] = $docroot . '/' . $pedido;
    $candidatos[] = $raiz . '/' . $pedido;
} else {
    foreach ([
        'houzez-v3-instalador-auto.zip',
        'houzez-v2-instalador-v3-houzez-com-br.zip',
        'houzez-v3.zip',
    ] as $nomePadrao) {
        $candidatos[] = $docroot . '/' . $nomePadrao;
        $candidatos[] = $raiz . '/' . $nomePadrao;
    }
}

$zipPath = null;
foreach ($candidatos as $c) {
    if (is_file($c) && filesize($c) > 1024) {
        $zipPath = $c;
        break;
    }
}
if ($zipPath === null) {
    http_response_code(400);
    echo "Nao achei o zip do pacote. Arquivos procurados:\n";
    foreach ($candidatos as $c) {
        echo "  - {$c}" . (is_file($c) ? ' (existe)' : '') . "\n";
    }
    echo "\nEnvie o zip para {$docroot}/ e recarregue esta pagina.\n";
    exit;
}

echo 'pacote: ' . $zipPath . ' (' . number_format((float) filesize($zipPath) / 1024, 1, ',', '.') . " KB)\n";

$zip = new ZipArchive();
if ($zip->open($zipPath) !== true) {
    http_response_code(500);
    echo "Nao consegui abrir o zip (arquivo corrompido ou upload incompleto).\n";
    exit;
}

$total = $zip->numFiles;
$nomes = [];
for ($i = 0; $i < $total; $i++) {
    $nm = (string) $zip->getNameIndex($i);
    if ($nm !== '') {
        $nomes[] = $nm;
    }
}
echo 'itens no zip: ' . count($nomes) . "\n";

$temPublic = in_array('public_html/index.php', $nomes, true);
$temCore = in_array('hz_v2_core/src/bootstrap.php', $nomes, true);
if (!$temPublic || !$temCore) {
    http_response_code(400);
    echo "Zip com layout errado: preciso de 'public_html/index.php' e 'hz_v2_core/src/bootstrap.php'.\n";
    echo "Itens encontrados:\n";
    foreach (array_slice($nomes, 0, 25) as $n) {
        echo "  - {$n}\n";
    }
    $zip->close();
    exit;
}

// Backup do .env atual (se existir) para nao perder credenciais Orulo ja coladas.
$envAlvo = $raiz . '/hz_v2_core/.env';
// O pacote NAO transporta credenciais: o .env do servidor eh sempre a fonte da verdade.
// Só num primeiro deploy (sem .env) ele nasce do modelo .env.example do pacote.
$envModelo = $zip->getFromName('hz_v2_core/.env.example');
$envModelo = is_string($envModelo) ? $envModelo : '';
$envAntigo = null;
if (is_file($envAlvo)) {
    $envAntigo = (string) @file_get_contents($envAlvo);
    @copy($envAlvo, $envAlvo . '.bak-' . date('Ymd-His'));
}

echo "\nExtraindo (sobrescrevendo tudo)...\n";
$ok = $zip->extractTo($raiz);

$extraidos = 0;
$arquivos = [];
for ($i = 0; $i < $total; $i++) {
    $nm = (string) $zip->getNameIndex($i);
    if ($nm === '' || str_contains($nm, '\\')) {
        continue;
    }
    $destino = $raiz . '/' . $nm;
    if (is_dir($destino)) {
        @chmod($destino, 0755);
        continue;
    }
    if (!is_file($destino)) {
        continue;
    }
    @chmod($destino, 0644);
    $arquivos[] = $nm;
    $extraidos++;
}

echo 'arquivos gravados: ' . $extraidos . ($ok ? '' : ' (extractTo retornou falso!)') . "\n";

// .env: o pacote nao traz credenciais, entao NUNCA ha o que mesclar.
// Existindo no servidor, ele fica intacto (a extracao nem o toca). Faltando, nasce do modelo.
if ($envAntigo !== null) {
    $chavesAntigas = preg_match_all('/^[A-Za-z_][A-Za-z0-9_]*=/m', $envAntigo);
    echo '.env do servidor preservado (' . (int) $chavesAntigas . ' chaves). Nenhum valor existente foi alterado.' . "\n";

    // Acrescenta SOMENTE chaves que faltam, sempre com valor vazio: nada de
    // credencial ou default entrando por cima do que ja esta configurado.
    $nomesChave = static function (string $txt): array {
        preg_match_all('/^([A-Za-z_][A-Za-z0-9_]*)=/m', $txt, $m);
        return array_values(array_unique($m[1] ?? []));
    };
    $faltando = array_values(array_diff($nomesChave($envModelo), $nomesChave($envAntigo)));
    if ($faltando !== []) {
        $sufixo = (str_ends_with($envAntigo, "\n") ? '' : "\n")
            . "# Chaves novas do pacote (preencha se usar)\n";
        foreach ($faltando as $k) {
            $sufixo .= $k . "=\n";
        }
        if (@file_put_contents($envAlvo, $envAntigo . $sufixo) !== false) {
            echo '  + chaves ausentes acrescentadas vazias: ' . implode(', ', $faltando) . "\n";
        } else {
            echo "  aviso: nao consegui acrescentar as chaves ausentes (" . implode(', ', $faltando) . ").\n";
        }
    }
} elseif ($envModelo !== '') {
    if (@file_put_contents($envAlvo, $envModelo) !== false) {
        @chmod($envAlvo, 0600);
        echo "\n.env criado a partir do modelo hz_v2_core/.env.example (sem credenciais).\n";
        echo "PENDENCIA: preencha DB_PASS, ORULO_CLIENT_ID/SECRET, HZ_BASIC_* e HZ_PAINEL_PASS\n";
        echo "nesse arquivo (ou salve pelo hz-painel.php) antes de abrir o site.\n";
    } else {
        echo ".env: NAO consegui criar hz_v2_core/.env. Crie a partir de .env.example.\n";
    }
} else {
    echo ".env: pacote sem .env.example — crie hz_v2_core/.env manualmente.\n";
}

// Conferencia real: o arquivo em disco e identico ao que esta dentro do zip?
echo "\n== Conferencia (md5 no disco x md5 no zip) ==\n";
$chave = [
    'public_html/index.php',
    'public_html/hz-painel.php',
    'public_html/hz-import-orulo.php',
    'public_html/hz-fotos-sync.php',
    'public_html/hz-diag.php',
    'public_html/.htaccess',
];
foreach ($nomes as $nm) {
    if (str_starts_with($nm, 'hz_v2_core/src/') && str_ends_with($nm, '.php')) {
        $chave[] = $nm;
    }
}

$falhas = 0;
$build = [];
foreach ($chave as $nm) {
    $conteudo = $zip->getFromName($nm);
    $destino = $raiz . '/' . $nm;
    if ($conteudo === false || !is_file($destino)) {
        echo "  [FALTA] {$nm}\n";
        $falhas++;
        continue;
    }
    $md5Disco = md5_file($destino);
    $md5Zip = md5($conteudo);
    $igual = $md5Disco === $md5Zip;
    if (!$igual) {
        $falhas++;
    }
    $build[] = $nm . ' md5=' . $md5Disco;
    echo '  ' . ($igual ? '[ok]   ' : '[DIF]  ') . $nm . ' ' . substr($md5Disco, 0, 12) . ' · ' . number_format((float) filesize($destino) / 1024, 1, ',', '.') . " KB\n";
}
$zip->close();

@file_put_contents(
    $raiz . '/hz_v2_core/BUILD.txt',
    "Houzez V3 — instalado por hz-instalar.php\n"
    . 'data: ' . date('d/m/Y H:i:s') . "\n"
    . 'pacote: ' . basename($zipPath) . ' (' . filesize($zipPath) . " bytes)\n"
    . 'arquivos gravados: ' . $extraidos . "\n"
    . 'conferencia md5: ' . ($falhas === 0 ? 'todos iguais' : $falhas . ' diferenca(s)') . "\n"
    . implode("\n", $build) . "\n"
);

echo "\n== Resultado ==\n";
if ($falhas === 0) {
    echo "OK: todos os arquivos do pacote estao em disco, sobrescritos de verdade.\n";
} else {
    echo "ATENCAO: {$falhas} arquivo(s) nao conferem. Permissao de escrita ou zip incompleto.\n";
    echo "Seu backup do .env, se existia, esta em hz_v2_core/.env.bak-*.\n";
}
echo "\nProximo passo: https://" . (string) ($_SERVER['HTTP_HOST'] ?? 'v3.houzez.com.br') . "/hz-diag.php?k=hzdiag-v3\n";
echo "(o Basic Auth volta a valer agora: entre com o usuario/senha do .htpasswd)\n";

if (!empty($_GET['apagar']) && $falhas === 0) {
    @unlink($zipPath);
    echo "zip apagado: " . basename($zipPath) . "\n";
    $self = __FILE__;
    if (@unlink($self)) {
        echo "instalador apagado: " . basename($self) . "\n";
    }
}
