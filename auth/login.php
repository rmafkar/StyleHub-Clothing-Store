<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
stylehub_session_start();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET' && ($_GET['action'] ?? '') === 'csrf') {
    if (empty($_SESSION['stylehub_login_csrf'])) {
        $_SESSION['stylehub_login_csrf'] = bin2hex(random_bytes(32));
    }
    stylehub_json(200, [
        'success' => true,
        'csrf_token' => $_SESSION['stylehub_login_csrf']
    ]);
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    stylehub_json(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
if ($contentType !== 'application/json') {
    stylehub_json(415, ['success' => false, 'message' => 'Expected JSON data.']);
}

$provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$expected = $_SESSION['stylehub_login_csrf'] ?? '';
if (!is_string($provided) || !is_string($expected) || $expected === '' || !hash_equals($expected, $provided)) {
    stylehub_json(403, ['success' => false, 'message' => 'Security token expired. Refresh the page.']);
}

// Session-level protection for local development; use server-side shared
// rate limiting by IP/account before deploying to the internet.
$now = time();
if (!isset($_SESSION['stylehub_login_window']) || $now - (int)$_SESSION['stylehub_login_window'] >= 900) {
    $_SESSION['stylehub_login_window'] = $now;
    $_SESSION['stylehub_login_failures'] = 0;
}
if ((int)($_SESSION['stylehub_login_failures'] ?? 0) >= 5) {
    stylehub_json(429, ['success' => false, 'message' => 'Too many attempts. Try again later.']);
}

try {
    $payload = json_decode(file_get_contents('php://input') ?: '', true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
    stylehub_json(400, ['success' => false, 'message' => 'Invalid request data.']);
}
if (!is_array($payload)) {
    stylehub_json(400, ['success' => false, 'message' => 'Invalid request data.']);
}

$email = isset($payload['email']) && is_string($payload['email'])
    ? strtolower(trim($payload['email'])) : '';
$password = isset($payload['password']) && is_string($payload['password'])
    ? $payload['password'] : '';

if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    stylehub_json(422, ['success' => false, 'message' => 'Enter a valid email and password.']);
}

try {
    require_once dirname(__DIR__) . '/config/database.php';
    $statement = stylehub_db()->prepare(
        'SELECT user_id, full_name, email, password_hash, role, is_active
         FROM users WHERE email = :email LIMIT 1'
    );
    $statement->execute(['email' => $email]);
    $user = $statement->fetch();

    $valid = $user
        && $user['role'] === 'customer'
        && (int)$user['is_active'] === 1
        && password_verify($password, (string)$user['password_hash']);

    if (!$valid) {
        $_SESSION['stylehub_login_failures'] = (int)($_SESSION['stylehub_login_failures'] ?? 0) + 1;
        stylehub_json(401, ['success' => false, 'message' => 'Incorrect email or password.']);
    }

    session_regenerate_id(true);
    $_SESSION['stylehub_user_id'] = (int)$user['user_id'];
    $_SESSION['stylehub_user_role'] = 'customer';
    $_SESSION['stylehub_user_name'] = (string)$user['full_name'];
    $_SESSION['stylehub_logout_csrf'] = bin2hex(random_bytes(32));
    unset(
        $_SESSION['stylehub_login_csrf'],
        $_SESSION['stylehub_login_failures'],
        $_SESSION['stylehub_login_window']
    );

    stylehub_json(200, [
        'success' => true,
        'message' => 'Login successful.',
        'redirect' => 'account.php'
    ]);
} catch (Throwable $exception) {
    error_log('[StyleHub Login Error] ' . $exception->getMessage());
    stylehub_json(500, ['success' => false, 'message' => 'Login is temporarily unavailable.']);
}
