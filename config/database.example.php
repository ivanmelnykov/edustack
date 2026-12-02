<?php
/**
 * EduStack — configuration template.
 *
 * Copy this file to config/database.php (gitignored) and adjust the values.
 * Every value can also be supplied through environment variables
 * (e.g. Apache `SetEnv GEMINI_API_KEY ...` or the system environment),
 * which take precedence over the defaults below.
 *
 * Returns:
 *   [
 *     'pdo'            => PDO,     // connected to the `edustack` database
 *     'gemini_api_key' => string,  // '' disables AI search (graceful fallback)
 *   ]
 *
 * Throws PDOException when the database is unreachable; entry points catch it
 * and respond with HTTP 500 JSON / a friendly error page.
 */

declare(strict_types=1);

$env = static function (string $name, string $default = ''): string {
    $value = getenv($name);
    if ($value === false || $value === '') {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? $default;
    }
    return (string) $value;
};

$host    = $env('DB_HOST', '127.0.0.1');
$port    = $env('DB_PORT', '3306');
$dbName  = $env('DB_NAME', 'edustack');
$user    = $env('DB_USER', 'root');
$pass    = $env('DB_PASS', '');

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbName);

$pdo = new PDO($dsn, $user, $pass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
]);

return [
    'pdo'            => $pdo,
    // Put your key in the GEMINI_API_KEY environment variable,
    // or replace '' with the key in your local (gitignored) copy only.
    'gemini_api_key' => $env('GEMINI_API_KEY', ''),
];
