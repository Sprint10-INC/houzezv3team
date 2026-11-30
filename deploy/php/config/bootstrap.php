<?php
declare(strict_types=1);

namespace HouzezV2;

use PDO;
use Redis;

require_once __DIR__ . '/../src/RedisCache.php';
require_once __DIR__ . '/../src/BrokerResolver.php';
require_once __DIR__ . '/../src/GeoRepository.php';
require_once __DIR__ . '/../src/SchemaBuilder.php';
require_once __DIR__ . '/../src/RedirectMiddleware.php';

final class Bootstrap
{
    private static ?PDO $pdo = null;
    private static ?Redis $redis = null;

    public static function env(string $key, string $default = ''): string
    {
        $val = $_ENV[$key] ?? getenv($key);
        return ($val !== false && $val !== '') ? (string) $val : $default;
    }

    public static function isStaging(): bool
    {
        return self::env('APP_ENV', 'staging') !== 'production';
    }

    public static function db(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $socket = self::env('DB_SOCKET', '/var/lib/mysql/mysql.sock');
        $dbName = self::env('DB_NAME', 'houzez_v2');
        $dsn = file_exists($socket)
            ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $socket, $dbName)
            : sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                self::env('DB_HOST', '127.0.0.1'),
                self::env('DB_PORT', '3306'),
                $dbName
            );

        self::$pdo = new PDO($dsn, self::env('DB_USER', 'houzez_user'), self::env('DB_PASS', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
        ]);

        return self::$pdo;
    }

    public static function redis(): Redis
    {
        if (self::$redis instanceof Redis) {
            return self::$redis;
        }

        $redis = new Redis();
        $socket = self::env('REDIS_SOCKET', '');
        if ($socket !== '' && file_exists($socket)) {
            $redis->connect($socket);
        } else {
            $redis->connect(self::env('REDIS_HOST', '127.0.0.1'), (int) self::env('REDIS_PORT', '6379'), 1.5);
        }

        $pass = self::env('REDIS_PASSWORD');
        if ($pass !== '') {
            $redis->auth($pass);
        }

        $redis->setOption(Redis::OPT_SERIALIZER, Redis::SERIALIZER_JSON);
        self::$redis = $redis;
        return self::$redis;
    }
}
