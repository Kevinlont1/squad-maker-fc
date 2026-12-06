<?php
declare(strict_types=1);

/**
 * Laadt .env (indien aanwezig) en geeft de configuratie terug als array.
 * Geen dependency op composer/vlucas nodig, het bestand is simpel genoeg
 * om zelf in te lezen.
 */
function load_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $envPath = __DIR__ . '/../.env';
    $env = [];
    if (is_file($envPath)) {
        foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $env[trim($key)] = trim($value);
        }
    }

    $config = [
        'db_host' => $env['DB_HOST'] ?? '127.0.0.1',
        'db_port' => $env['DB_PORT'] ?? '3306',
        'db_name' => $env['DB_NAME'] ?? 'squad_maker_fc',
        'db_user' => $env['DB_USER'] ?? 'root',
        'db_pass' => $env['DB_PASS'] ?? '',
        'anthropic_api_key' => $env['ANTHROPIC_API_KEY'] ?? '',
        'node_binary' => $env['NODE_BINARY'] ?? '',
    ];

    return $config;
}
