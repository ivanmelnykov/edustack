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

// ----------------------------------------------------------------------
// Admin session (used by public/api/auth.php and public/api/admin_courses.php)
// ----------------------------------------------------------------------

/** Admin session expires after this many seconds of inactivity. */
const EDUSTACK_SESSION_IDLE_TIMEOUT = 7200;

/**
 * Bcrypt hash of a discarded random string, verified at login when the username
 * does not exist, so both cases cost exactly one password_verify(). Its cost (12)
 * must match the cost of the hashes stored in admins.password_hash.
 */
const DUMMY_BCRYPT_HASH = '$2y$12$/eYn816kqkDmNF/G0prjfujOVcEk7Jvrl4zQgeUg.GNoVHK5IVe6i';

/**
 * Starts the PHP session with hardened cookie settings
 * (HttpOnly, SameSite=Lax, Secure on HTTPS, strict mode).
 */
function edustack_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('EDUSTACKSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Returns the logged-in admin or null. Enforces the idle timeout and
 * refreshes the activity timestamp.
 *
 * @return array{id: int, username: string}|null
 */
function edustack_current_admin(): ?array
{
    edustack_start_session();

    $id = $_SESSION['admin_id'] ?? null;
    if (!is_int($id)) {
        return null;
    }

    $last = (int) ($_SESSION['last_activity'] ?? 0);
    if (time() - $last > EDUSTACK_SESSION_IDLE_TIMEOUT) {
        edustack_end_session();
        return null;
    }
    $_SESSION['last_activity'] = time();

    return ['id' => $id, 'username' => (string) ($_SESSION['admin_username'] ?? '')];
}

/** Clears the session data, deletes the cookie and destroys the session. */
function edustack_end_session(): void
{
    edustack_start_session();
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 3600,
        'path'     => $params['path'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?: 'Lax',
    ]);
    session_destroy();
}

/**
 * Reads a JSON object request body. Requires Content-Type: application/json,
 * which also blocks classic cross-site form CSRF (browsers cannot send this
 * content type cross-origin without a CORS preflight, which we never allow).
 *
 * @return array<string, mixed>
 */
function edustack_read_json_body(int $maxBytes = 65536): array
{
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (!str_starts_with($contentType, 'application/json')) {
        edustack_json_error('Content-Type must be application/json.', 415);
    }

    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false || strlen($raw) > $maxBytes) {
        edustack_json_error('Request body is too large.', 413);
    }

    try {
        $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        edustack_json_error('Malformed JSON body.', 400);
    }
    if (!is_array($data) || (array_is_list($data) && $data !== [])) {
        edustack_json_error('JSON body must be an object.', 400);
    }

    return $data;
}
