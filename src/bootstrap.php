<?php
/**
 * EduStack — shared bootstrap for all entry points (public/*, tests/*).
 *
 * - PSR-4-style autoloader: EduStack\Models\CourseModel -> src/Models/CourseModel.php
 * - Config loader returning ['pdo' => PDO, 'gemini_api_key' => string]
 * - JSON response helpers used by public/api/*
 *
 * Compatible with PHP 8.2 (XAMPP Apache) and newer.
 */

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'EduStack\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = __DIR__ . '/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

/**
 * Loads config/database.php.
 *
 * @return array{pdo: PDO, gemini_api_key: string}
 * @throws RuntimeException when the config file is missing or the DB is unreachable
 */
function edustack_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $file = dirname(__DIR__) . '/config/database.php';
    if (!is_file($file)) {
        throw new RuntimeException('Missing config/database.php (copy config/database.example.php).');
    }

    try {
        $loaded = require $file;
    } catch (PDOException $e) {
        error_log('[EduStack] Database connection failed: ' . $e->getMessage());
        throw new RuntimeException('Database connection failed.', 0, $e);
    }

    if (!is_array($loaded) || !($loaded['pdo'] ?? null) instanceof PDO) {
        throw new RuntimeException('config/database.php must return [\'pdo\' => PDO, ...].');
    }

    $loaded['gemini_api_key'] = (string) ($loaded['gemini_api_key'] ?? '');
    $config = $loaded;
    return $config;
}

/**
 * Sends a JSON response and terminates the request.
 *
 * @param array<string, mixed> $payload
 */
function edustack_json(array $payload, int $status = 200, array $headers = []): never
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
    }
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

/**
 * Sends a JSON error response: {"success": false, "error": "..."}.
 */
function edustack_json_error(string $message, int $status, array $headers = []): never
{
    edustack_json(['success' => false, 'error' => $message], $status, $headers);
}
