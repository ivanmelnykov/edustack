<?php
/**
 * EduStack — /api/auth.php  (admin session authentication)
 *
 *   GET                                     -> { success, authenticated, username }
 *   POST {"action":"login","username","password"}  -> 200 | 401
 *   POST {"action":"logout"}                -> 200
 *
 * Passwords are checked with password_verify() against admins.password_hash
 * (bcrypt). On success the session id is regenerated (session fixation
 * protection). POST bodies must be application/json.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        $admin = edustack_current_admin();
        edustack_json([
            'success'       => true,
            'authenticated' => $admin !== null,
            'username'      => $admin['username'] ?? null,
        ]);
    }

    if ($method !== 'POST') {
        edustack_json_error('Method Not Allowed', 405, ['Allow' => 'GET, POST']);
    }

    $body = edustack_read_json_body(4096);
    $action = is_string($body['action'] ?? null) ? $body['action'] : '';

    if ($action === 'logout') {
        edustack_end_session();
        edustack_json(['success' => true, 'authenticated' => false, 'username' => null]);
    }

    if ($action !== 'login') {
        edustack_json_error('Unknown action (expected "login" or "logout").', 400);
    }

    $username = is_string($body['username'] ?? null) ? trim($body['username']) : '';
    $password = is_string($body['password'] ?? null) ? $body['password'] : '';
    if ($username === '' || $password === '' || mb_strlen($username) > 50 || strlen($password) > 72) {
        edustack_json_error('Username and password are required.', 400);
    }

    $pdo = edustack_config()['pdo'];
    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM admins WHERE username = ?');
    $stmt->execute([$username]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    // Always run one bcrypt verification so response time does not reveal
    // whether the username exists.
    $hash = $admin !== false
        ? (string) $admin['password_hash']
        : password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
    $valid = password_verify($password, $hash) && $admin !== false;

    if (!$valid) {
        usleep(300000); // slow down online guessing
        edustack_json_error('Invalid username or password.', 401);
    }

    edustack_start_session();
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['admin_username'] = (string) $admin['username'];
    $_SESSION['last_activity'] = time();

    edustack_json([
        'success'       => true,
        'authenticated' => true,
        'username'      => (string) $admin['username'],
    ]);
} catch (Throwable $e) {
    error_log('[EduStack] auth.php: ' . $e->getMessage());
    edustack_json_error('Internal Server Error', 500);
}
