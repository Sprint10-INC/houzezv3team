<?php
declare(strict_types=1);

/**
 * Sub-rotina: Resolução de Corretor por CRECI + Cookie 15 dias (HMAC-SHA256) + Corretor Master
 */

function hz_resolve_broker(PDO $db, array $env): array {
    $masterCreciRaw = trim((string) ($env['MASTER_CRECI'] ?? 'CRECI 231640-F')) ?: 'CRECI 231640-F';
    $masterCreciNorm = strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', $masterCreciRaw));
    $masterCreciNorm = preg_replace('/^CRECI(SP|RJ|MG|PR|SC|RS|BA|DF)?/', '', $masterCreciNorm) ?: '231640F';
    $masterPhone = preg_replace('/\D+/', '', (string) ($env['MASTER_WHATSAPP'] ?? '5511965765090')) ?: '5511965765090';
    $masterBroker = [
        'nome' => trim((string) ($env['MASTER_NOME'] ?? 'Ricardo José Berardinelli')) ?: 'Ricardo José Berardinelli',
        'creci_exibicao' => $masterCreciRaw,
        'creci_normalizado' => $masterCreciNorm,
        'email' => trim((string) ($env['MASTER_EMAIL'] ?? 'berardinelli@creci.org.br')) ?: 'berardinelli@creci.org.br',
        'whatsapp_e164' => $masterPhone,
        'especialidade' => 'Corretor Master · Curadoria Houzez V2',
        'is_avulso' => 1,
    ];
    $masterTelDisplay = $masterPhone === '5511965765090' ? '(11) 96576-5090' : $masterPhone;

    $secret = $env['COOKIE_HMAC_SECRET'] ?? 'houzez-v2-hmac';
    $creciReq = isset($_GET['creci']) ? strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) $_GET['creci'])) : null;
    $creciReq = $creciReq ? preg_replace('/^CRECI(SP|RJ|MG|PR|SC|RS|BA|DF)?/', '', $creciReq) : null;

    $broker = null;
    if ($creciReq && strlen($creciReq) >= 4) {
        $st = $db->prepare('SELECT * FROM hz_corretores WHERE creci_normalizado = ? AND ativo = 1 LIMIT 1');
        $st->execute([$creciReq]);
        $broker = $st->fetch() ?: null;
    }
    if (!$broker && !empty($_COOKIE['hz_broker_15d']) && str_contains($_COOKIE['hz_broker_15d'], '.')) {
        [$p64, $sig] = explode('.', $_COOKIE['hz_broker_15d'], 2);
        if (hash_equals(hash_hmac('sha256', $p64, $secret), $sig)) {
            $dec = json_decode((string) base64_decode($p64, true), true);
            $cookieCreci = strtoupper((string) ($dec['c'] ?? ''));
            if (is_array($dec) && ($dec['exp'] ?? 0) > time() && $cookieCreci !== '' && $cookieCreci !== '170332F') {
                $st = $db->prepare('SELECT * FROM hz_corretores WHERE creci_normalizado = ? AND ativo = 1 LIMIT 1');
                $st->execute([$cookieCreci]);
                $broker = $st->fetch() ?: null;
            }
        }
    }

    $brokerOrigin = 'corretor_avulso';
    if ($creciReq && $broker) {
        $brokerOrigin = 'creci_url';
    } elseif ($broker) {
        $brokerOrigin = 'cookie_15d';
    }

    if (!$broker) {
        $stMaster = $db->prepare('SELECT * FROM hz_corretores WHERE creci_normalizado = ? AND ativo = 1 LIMIT 1');
        $stMaster->execute([$masterCreciNorm]);
        $broker = $stMaster->fetch() ?: $masterBroker;
        $brokerOrigin = 'corretor_avulso';
    }

    $brokerCreciNorm = strtoupper((string) ($broker['creci_normalizado'] ?? $masterCreciNorm));
    $isAssociate = ($brokerCreciNorm !== $masterCreciNorm) && empty($broker['is_avulso']);
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        $exp = time() + 1_296_000;
        $p64 = base64_encode(json_encode(['c' => $brokerCreciNorm, 'exp' => $exp]));
        $sig = hash_hmac('sha256', $p64, $secret);
        setcookie('hz_broker_15d', "$p64.$sig", ['expires' => $exp, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    }

    $brokerName = (string) ($broker['nome'] ?? $masterBroker['nome']);
    $brokerCreci = (string) ($broker['creci_exibicao'] ?? $masterBroker['creci_exibicao']);
    $brokerEmail = trim((string) ($broker['email'] ?? ($isAssociate ? '' : $masterBroker['email'])));
    $brokerSpec = (string) ($broker['especialidade'] ?? $masterBroker['especialidade']);
    $brokerPhone = preg_replace('/\D+/', '', (string) ($broker['whatsapp_e164'] ?? $masterPhone)) ?: $masterPhone;
    $headerBrokerLabel = $isAssociate
        ? ($brokerName . ' · ' . $brokerCreci)
        : ($masterBroker['nome'] . ' · ' . $masterBroker['creci_exibicao'] . ' · ' . $masterTelDisplay);

    return [
        'masterBroker' => $masterBroker,
        'masterPhone' => $masterPhone,
        'masterTelDisplay' => $masterTelDisplay,
        'broker' => $broker,
        'brokerOrigin' => $brokerOrigin,
        'isAssociate' => $isAssociate,
        'brokerName' => $brokerName,
        'brokerCreci' => $brokerCreci,
        'brokerCreciNorm' => $brokerCreciNorm,
        'brokerEmail' => $brokerEmail,
        'brokerSpec' => $brokerSpec,
        'brokerPhone' => $brokerPhone,
        'headerBrokerLabel' => $headerBrokerLabel,
    ];
}
