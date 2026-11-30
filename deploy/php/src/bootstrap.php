<?php
declare(strict_types=1);

/**
 * Sub-rotina: Bootstrap (.env, headers staging, MariaDB PDO, Redis RAM Shield, POIs e formatadores)
 */

function hz_load_env_file(string $envPath): array {
    $env = [];
    if (is_file($envPath)) {
        foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
            $trim = trim($l);
            if ($trim === '' || str_starts_with($trim, '#') || !str_contains($l, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $l, 2);
            $env[trim($k)] = trim($v, " \"'");
        }
    }
    return $env;
}

function hz_init_runtime(string $coreDir): array {
    $env = hz_load_env_file($coreDir . '/.env');
    if (PHP_SAPI !== 'cli' && ($env['APP_ENV'] ?? 'staging') !== 'production') {
        header('X-Robots-Tag: noindex, nofollow, noarchive');
    }

    try {
        $dsn = (!empty($env['DB_SOCKET']) && file_exists($env['DB_SOCKET']))
            ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $env['DB_SOCKET'], $env['DB_NAME'] ?? 'houzez_v2')
            : sprintf('mysql:host=127.0.0.1;dbname=%s;charset=utf8mb4', $env['DB_NAME'] ?? 'houzez_v2');
        $db = new PDO($dsn, $env['DB_USER'] ?? '', $env['DB_PASS'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (Throwable $e) {
        http_response_code(503);
        echo '<!doctype html><meta charset="utf-8"><h1>Houzez V2 em configuração</h1><p>Banco MariaDB indisponível: ' . hz_e($e->getMessage()) . '</p>';
        exit;
    }

    $redis = null;
    if (class_exists('Redis')) {
        try {
            $redis = new Redis();
            if (!empty($env['REDIS_SOCKET']) && file_exists($env['REDIS_SOCKET'])) {
                $redis->connect($env['REDIS_SOCKET']);
            } else {
                $redis->connect($env['REDIS_HOST'] ?? '127.0.0.1', (int) ($env['REDIS_PORT'] ?? 6379), 1.5);
            }
        } catch (Throwable) {
            $redis = null;
        }
    }

    $cacheRemember = static function (string $key, int $ttl, callable $loader) use ($redis): mixed {
        if ($redis) {
            try {
                $hit = $redis->get($key);
                if (is_string($hit) && $hit !== '') {
                    $decoded = json_decode($hit, true);
                    if ($decoded !== null) {
                        return $decoded;
                    }
                }
            } catch (Throwable) {}
        }
        $val = $loader();
        if ($redis && $val !== null) {
            try {
                $redis->setex($key, $ttl, json_encode($val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            } catch (Throwable) {}
        }
        return $val;
    };

    return [
        'env' => $env,
        'db' => $db,
        'redis' => $redis,
        'cacheRemember' => $cacheRemember,
        'baseUrl' => rtrim($env['APP_URL'] ?? 'https://v2.houzez.com.br', '/'),
        'pois' => hz_default_pois(),
    ];
}

function hz_default_pois(): array {
    return [
        ['id' => 'ibirapuera', 'nome' => 'Parque Ibirapuera', 'lat' => -23.5874, 'lng' => -46.6576],
        ['id' => 'oscar_freire', 'nome' => 'Metrô Oscar Freire', 'lat' => -23.5609, 'lng' => -46.6722],
        ['id' => 'faria_lima', 'nome' => 'Eixo Av. Faria Lima', 'lat' => -23.5868, 'lng' => -46.6820],
        ['id' => 'perdizes', 'nome' => 'Metrô Sumaré / Perdizes', 'lat' => -23.5506, 'lng' => -46.6778],
    ];
}

function hz_e(mixed $v): string {
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function hz_money(float $v): string {
    return $v < 1000 ? 'Sob consulta' : 'R$ ' . number_format($v, 0, ',', '.');
}

function hz_short_money(float $v): string {
    if ($v < 1000) return 'Consultar';
    if ($v >= 1000000) return 'R$ ' . number_format($v / 1000000, 1, ',', '.') . ' mi';
    return 'R$ ' . number_format($v / 1000, 0, ',', '.') . ' mil';
}

function hz_status_label(string $s): string {
    return ['lancamento' => 'Lançamento', 'em_construcao' => 'Em construção', 'pronto' => 'Pronto para morar', 'usado' => 'Revenda curada'][$s] ?? 'Lançamento';
}

function hz_tipologia_label(string $t): string {
    return ['apartamento' => 'Apartamento', 'cobertura' => 'Cobertura', 'casa' => 'Casa suspensa', 'studio' => 'Studio / Loft', 'comercial' => 'Comercial'][$t] ?? 'Apartamento';
}

function hz_dist_m(float $lat1, float $lng1, float $lat2, float $lng2): int {
    $r = 6371000.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return (int) round(2 * $r * asin(min(1.0, sqrt($a))));
}

function hz_fmt_dist(int $m): string {
    return $m < 1000 ? $m . ' m' : number_format($m / 1000, 1, ',', '.') . ' km';
}
