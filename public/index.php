<?php
/**
 * EduStack — main entry point.
 *
 * Checks database connectivity, sends security headers and renders
 * views/home.php. All data is loaded afterwards by public/assets/js/app.js
 * through the JSON API (no page reloads).
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$dbError = null;
try {
    edustack_config();
} catch (Throwable $e) {
    error_log('[EduStack] index.php: ' . $e->getMessage());
    $dbError = 'Nie można połączyć się z bazą danych. Sprawdź config/database.php. / '
             . 'Cannot connect to the database. Check config/database.php.';
    http_response_code(503);
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header(
    "Content-Security-Policy: default-src 'self'; "
    . "script-src 'self' https://cdn.tailwindcss.com; "
    . "style-src 'self' 'unsafe-inline'; "
    . "img-src 'self' data:; "
    . "connect-src 'self'; "
    . "base-uri 'self'; form-action 'self'; frame-ancestors 'none'"
);

require __DIR__ . '/../views/home.php';
