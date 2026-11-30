<?php
declare(strict_types=1);

function carregarEnv(string $caminho): void
{
    if (!is_readable($caminho)) {
        throw new RuntimeException('Arquivo .env não encontrado ou sem permissão de leitura.');
    }

    $linhas = file($caminho, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($linhas as $linha) {
        $linha = trim($linha);
        if ($linha === '' || str_starts_with($linha, '#') || !str_contains($linha, '=')) {
            continue;
        }

        [$chave, $valor] = explode('=', $linha, 2);
        $chave = trim($chave);
        $valor = trim($valor);

        if (
            (str_starts_with($valor, '"') && str_ends_with($valor, '"')) ||
            (str_starts_with($valor, "'") && str_ends_with($valor, "'"))
        ) {
            $valor = substr($valor, 1, -1);
        }

        $_ENV[$chave] = $valor;
    }
}

function conectarBanco(): PDO
{
    carregarEnv(__DIR__ . '/.env');

    $host    = $_ENV['DB_HOST'] ?? 'localhost';
    $porta   = $_ENV['DB_PORT'] ?? '3306';
    $banco   = $_ENV['DB_DATABASE'] ?? '';
    $usuario = $_ENV['DB_USERNAME'] ?? '';
    $senha   = $_ENV['DB_PASSWORD'] ?? '';
    $charset = $_ENV['DB_CHARSET'] ?? 'utf8mb4';

    $dsn = "mysql:host={$host};port={$porta};dbname={$banco};charset={$charset}";

    return new PDO($dsn, $usuario, $senha, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}