<?php
declare(strict_types=1);

/**
 * StyleHub Step 29 - Authenticated customer password change.
 * GET ?action=csrf: obtain a session-bound CSRF token.
 * POST application/json: current_password, new_password, confirm_password.
 * Requires the existing Step 21 auth/session.php and config/database.php.
 * Works on PHP 8.0+; uses no array_is_list().
 */

require_once dirname(__DIR__) . '/auth/session.php';
stylehub_session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function sh_password_response(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function sh_password_valid(string $password): bool
{
    // Bcrypt truncates beyond 72 bytes; keep a 12–72 byte range.
    return strlen($password) >= 12 && strlen($password) <= 72
        && strpos($password, "\0") === false;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    sh_password_response(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$userId = $_SESSION['stylehub_user_id'] ?? null;
$userRole = $_SESSION['stylehub_user_role'] ?? null;
if (!is_int($userId) || $userId < 1 || $userRole !== 'customer') {
    sh_password_response(401, ['success' => false, 'message' => 'Please sign in to your customer account.']);
}

try {
    require_once dirname(__DIR__) . '/config/database.php';
    $pdo = stylehub_db();

    // Check customer account is currently active and not an administrator.
    $check = $pdo->prepare(
        "SELECT user_id FROM users WHERE user_id = :id AND role = 'customer' AND is_active = 1 LIMIT 1"
    );
    $check->execute(['id' => $userId]);
    if (!$check->fetch(PDO::FETCH_ASSOC)) {
        unset($_SESSION['stylehub_user_id'], $_SESSION['stylehub_user_role'], $_SESSION['stylehub_user_name']);
        sh_password_response(401, ['success' => false, 'message' => 'Your account is not available.']);
    }

    if ($method === 'GET') {
        if (empty($_SESSION['stylehub_change_password_csrf'])) {
            $_SESSION['stylehub_change_password_csrf'] = bin2hex(random_bytes(32));
        }
        sh_password_response(200, [
            'success' => true,
            'csrf_token' => $_SESSION['stylehub_change_password_csrf']
        ]);
    }

    $expected = $_SESSION['stylehub_change_password_csrf'] ?? '';
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($expected) || $expected === '' || !is_string($provided)
        || !hash_equals($expected, $provided)) {
        sh_password_response(403, [
            'success' => false,
            'message' => 'Security token expired. Refresh My Account and try again.'
        ]);
    }

    $now = time();
    if ($now - (int)($_SESSION['stylehub_change_pw_window'] ?? 0) >= 900) {
        $_SESSION['stylehub_change_pw_window'] = $now;
        $_SESSION['stylehub_change_pw_attempts'] = 0;
    }
    if ((int)($_SESSION['stylehub_change_pw_attempts'] ?? 0) >= 5) {
        sh_password_response(429, [
            'success' => false,
            'message' => 'Too many attempts. Please try again later.'
        ]);
    }
    $_SESSION['stylehub_change_pw_attempts'] = (int)$_SESSION['stylehub_change_pw_attempts'] + 1;

    if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
        sh_password_response(415, ['success' => false, 'message' => 'Expected JSON request.']);
    }
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 4096) {
        sh_password_response(413, ['success' => false, 'message' => 'Request is too large.']);
    }

    try {
        $data = json_decode(file_get_contents('php://input') ?: '', true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        sh_password_response(400, ['success' => false, 'message' => 'Invalid request data.']);
    }
    if (!is_array($data)) {
        sh_password_response(400, ['success' => false, 'message' => 'Invalid request data.']);
    }
    $current = isset($data['current_password']) && is_string($data['current_password'])
        ? $data['current_password'] : '';
    $new = isset($data['new_password']) && is_string($data['new_password'])
        ? $data['new_password'] : '';
    $confirm = isset($data['confirm_password']) && is_string($data['confirm_password'])
        ? $data['confirm_password'] : '';

    if (!sh_password_valid($new)) {
        sh_password_response(422, [
            'success' => false,
            'message' => 'New password must contain 12–72 bytes and no null characters.'
        ]);
    }
    if (!hash_equals($new, $confirm)) {
        sh_password_response(422, ['success' => false, 'message' => 'New passwords do not match.']);
    }
    if ($current === '' || strlen($current) > 1024) {
        sh_password_response(422, ['success' => false, 'message' => 'Enter your current password.']);
    }

    $pdo->beginTransaction();
    try {
        // Lock row to prevent conflicting password updates.
        $load = $pdo->prepare(
            "SELECT password_hash FROM users WHERE user_id = :id AND role = 'customer' AND is_active = 1 FOR UPDATE"
        );
        $load->execute(['id' => $userId]);
        $row = $load->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !password_verify($current, (string)$row['password_hash'])) {
            $pdo->rollBack();
            sh_password_response(401, ['success' => false, 'message' => 'Current password is incorrect.']);
        }
        if (password_verify($new, (string)$row['password_hash'])) {
            $pdo->rollBack();
            sh_password_response(422, ['success' => false, 'message' => 'Choose a new password different from the current one.']);
        }

        $hash = password_hash($new, PASSWORD_DEFAULT);
        $update = $pdo->prepare(
            "UPDATE users SET password_hash = :password_hash WHERE user_id = :id AND role = 'customer' AND is_active = 1"
        );
        $update->execute(['password_hash' => $hash, 'id' => $userId]);

        // Revoke any unused password-reset links issued to this customer.
        $revoke = $pdo->prepare(
            'UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE user_id = :id AND used_at IS NULL'
        );
        $revoke->execute(['id' => $userId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    // Require a fresh login in this browser after a successful change.
    unset(
        $_SESSION['stylehub_user_id'],
        $_SESSION['stylehub_user_role'],
        $_SESSION['stylehub_user_name'],
        $_SESSION['stylehub_change_password_csrf'],
        $_SESSION['stylehub_logout_csrf'],
        $_SESSION['stylehub_profile_csrf']
    );
    session_regenerate_id(true);
    sh_password_response(200, [
        'success' => true,
        'message' => 'Password updated. Sign in again with the new password.',
        'redirect' => 'login.html?password_changed=1'
    ]);
} catch (Throwable $e) {
    error_log('[StyleHub Change Password] ' . $e->getMessage());
    sh_password_response(500, ['success' => false, 'message' => 'Unable to change the password right now.']);
}
