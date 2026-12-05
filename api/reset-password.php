<?php
declare(strict_types=1);

/**
 * StyleHub Step 29: Forgot-password request and one-time password reset.
 * GET  ?action=csrf     -> session CSRF token for the public reset page.
 * POST {action:request,email} -> requires configured email delivery.
 * POST {action:reset,token,new_password,confirm_password} -> consume token.
 *
 * Local XAMPP without email: test with tools/create-reset-link-cli.php.
 * Never expose reset tokens from the public request endpoint.
 */

require_once dirname(__DIR__) . '/auth/session.php';
stylehub_session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function sh_reset_reply(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET' && ($_GET['action'] ?? '') === 'csrf') {
    if (empty($_SESSION['stylehub_reset_csrf'])) {
        $_SESSION['stylehub_reset_csrf'] = bin2hex(random_bytes(32));
    }
    sh_reset_reply(200, ['success' => true, 'csrf_token' => $_SESSION['stylehub_reset_csrf']]);
}
if ($method !== 'POST') {
    header('Allow: GET, POST');
    sh_reset_reply(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$expected = $_SESSION['stylehub_reset_csrf'] ?? '';
$provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($expected) || $expected === '' || !is_string($provided)
    || !hash_equals($expected, $provided)) {
    sh_reset_reply(403, ['success' => false, 'message' => 'Security token expired. Refresh the page.']);
}
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    sh_reset_reply(415, ['success' => false, 'message' => 'Expected JSON request.']);
}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 4096) {
    sh_reset_reply(413, ['success' => false, 'message' => 'Request is too large.']);
}
try {
    $data = json_decode(file_get_contents('php://input') ?: '', true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
    sh_reset_reply(400, ['success' => false, 'message' => 'Invalid request data.']);
}
if (!is_array($data)) {
    sh_reset_reply(400, ['success' => false, 'message' => 'Invalid request data.']);
}
$action = isset($data['action']) && is_string($data['action']) ? $data['action'] : '';
if ($action !== 'request' && $action !== 'reset') {
    sh_reset_reply(422, ['success' => false, 'message' => 'Invalid action.']);
}

// Session-level throttling is only a local-development safeguard.
$now = time();
$key = $action === 'request' ? 'sh_reset_request' : 'sh_reset_attempt';
$limit = $action === 'request' ? 3 : 6;
if ($now - (int)($_SESSION[$key . '_window'] ?? 0) >= 900) {
    $_SESSION[$key . '_window'] = $now;
    $_SESSION[$key . '_count'] = 0;
}
if ((int)($_SESSION[$key . '_count'] ?? 0) >= $limit) {
    sh_reset_reply(429, ['success' => false, 'message' => 'Too many attempts. Try again later.']);
}
$_SESSION[$key . '_count'] = (int)$_SESSION[$key . '_count'] + 1;

if ($action === 'request') {
    // No email service is configured in stock XAMPP. Never pretend mail was sent.
    if (getenv('STYLEHUB_RESET_EMAIL_ENABLED') !== '1') {
        sh_reset_reply(503, [
            'success' => false,
            'message' => 'Reset emails are not configured on this local server. For testing, the site owner can generate a one-time reset link with the CLI tool.'
        ]);
    }
    $from = getenv('STYLEHUB_RESET_FROM_EMAIL') ?: '';
    $base = rtrim(getenv('STYLEHUB_PUBLIC_BASE_URL') ?: '', '/');
    if (!filter_var($from, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $from)
        || !filter_var($base, FILTER_VALIDATE_URL)
        || (stripos($base, 'https://') !== 0 && stripos($base, 'http://localhost') !== 0)) {
        sh_reset_reply(503, ['success' => false, 'message' => 'Password reset email configuration is incomplete.']);
    }

    $email = isset($data['email']) && is_string($data['email'])
        ? strtolower(trim($data['email'])) : '';
    if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sh_reset_reply(422, ['success' => false, 'message' => 'Enter a valid email address.']);
    }

    try {
        require_once dirname(__DIR__) . '/config/database.php';
        $pdo = stylehub_db();
        $find = $pdo->prepare(
            "SELECT user_id FROM users WHERE email = :email AND role = 'customer' AND is_active = 1 LIMIT 1"
        );
        $find->execute(['email' => $email]);
        $row = $find->fetch(PDO::FETCH_ASSOC);

        // Same generic response for existing and nonexisting email addresses.
        $generic = 'If this address has an active customer account, a reset email will be sent.';
        if (!is_array($row)) {
            sh_reset_reply(200, ['success' => true, 'message' => $generic]);
        }

        $uid = (int)$row['user_id'];
        $rawToken = bin2hex(random_bytes(32));
        $hash = hash('sha256', $rawToken);
        $pdo->beginTransaction();
        try {
            $revoke = $pdo->prepare(
                'UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE user_id = :uid AND used_at IS NULL'
            );
            $revoke->execute(['uid' => $uid]);
            $insert = $pdo->prepare(
                'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
                 VALUES (:uid, :token_hash, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 MINUTE))'
            );
            $insert->execute(['uid' => $uid, 'token_hash' => $hash]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        // Never derive a password-reset link from an untrusted HTTP Host header.
        $url = $base . '/password-reset.html?token=' . rawurlencode($rawToken);
        $subject = 'StyleHub password reset';
        $body = "Someone requested a password reset for your StyleHub customer account.\n\n"
              . "Use this one-time link within 30 minutes:\n" . $url . "\n\n"
              . "If you didn't request this, ignore this email.\n";
        $headers = 'From: ' . $from . "\r\n" . 'Content-Type: text/plain; charset=UTF-8';

        // mail() works only when the web server has a working mail transport.
        if (!mail($email, $subject, $body, $headers)) {
            $invalidate = $pdo->prepare(
                'UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP()
                 WHERE user_id = :uid AND token_hash = :token_hash AND used_at IS NULL'
            );
            $invalidate->execute(['uid' => $uid, 'token_hash' => $hash]);
            error_log('[StyleHub Reset] mail() delivery submission failed');
            sh_reset_reply(503, ['success' => false, 'message' => 'Password reset email service is unavailable.']);
        }

        sh_reset_reply(200, ['success' => true, 'message' => $generic]);
    } catch (Throwable $exception) {
        error_log('[StyleHub Forgot Password] ' . $exception->getMessage());
        sh_reset_reply(500, ['success' => false, 'message' => 'Password reset service is temporarily unavailable.']);
    }
}

// Reset action: require a bearer token and a fresh strong password.
$token = isset($data['token']) && is_string($data['token']) ? $data['token'] : '';
$new = isset($data['new_password']) && is_string($data['new_password']) ? $data['new_password'] : '';
$confirm = isset($data['confirm_password']) && is_string($data['confirm_password']) ? $data['confirm_password'] : '';
if (preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
    sh_reset_reply(422, ['success' => false, 'message' => 'Invalid or expired reset link.']);
}
if (strlen($new) < 12 || strlen($new) > 72 || strpos($new, "\0") !== false) {
    sh_reset_reply(422, ['success' => false, 'message' => 'Password must contain 12–72 bytes.']);
}
if (!hash_equals($new, $confirm)) {
    sh_reset_reply(422, ['success' => false, 'message' => 'Passwords do not match.']);
}

try {
    require_once dirname(__DIR__) . '/config/database.php';
    $pdo = stylehub_db();
    $pdo->beginTransaction();
    try {
        // The token is never stored in plaintext. Use UTC for both expiry and verification.
        $lookup = $pdo->prepare(
            "SELECT pr.reset_id, pr.user_id, u.password_hash
             FROM password_reset_tokens pr
             INNER JOIN users u ON u.user_id = pr.user_id
             WHERE pr.token_hash = :token_hash
               AND pr.used_at IS NULL
               AND pr.expires_at > UTC_TIMESTAMP()
               AND u.role = 'customer' AND u.is_active = 1
             LIMIT 1 FOR UPDATE"
        );
        $lookup->execute(['token_hash' => hash('sha256', $token)]);
        $row = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            $pdo->rollBack();
            sh_reset_reply(422, ['success' => false, 'message' => 'Invalid, expired or already used reset link.']);
        }
        if (password_verify($new, (string)$row['password_hash'])) {
            $pdo->rollBack();
            sh_reset_reply(422, ['success' => false, 'message' => 'Choose a password different from the current one.']);
        }

        $newHash = password_hash($new, PASSWORD_DEFAULT);
        $save = $pdo->prepare(
            "UPDATE users SET password_hash = :hash WHERE user_id = :uid AND role = 'customer' AND is_active = 1"
        );
        $save->execute(['hash' => $newHash, 'uid' => (int)$row['user_id']]);
        $revoke = $pdo->prepare(
            'UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP()
             WHERE user_id = :uid AND used_at IS NULL'
        );
        $revoke->execute(['uid' => (int)$row['user_id']]);
        $pdo->commit();

        // Remove only an authenticated customer session in this browser.
        if (($_SESSION['stylehub_user_role'] ?? null) === 'customer'
            && ($_SESSION['stylehub_user_id'] ?? null) === (int)$row['user_id']) {
            unset($_SESSION['stylehub_user_id'], $_SESSION['stylehub_user_role'],
                  $_SESSION['stylehub_user_name'], $_SESSION['stylehub_logout_csrf']);
            session_regenerate_id(true);
        }
        sh_reset_reply(200, [
            'success' => true,
            'message' => 'Password reset successfully. Sign in with your new password.',
            'redirect' => 'login.html?password_reset=1'
        ]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
} catch (Throwable $exception) {
    error_log('[StyleHub Reset Password] ' . $exception->getMessage());
    sh_reset_reply(500, ['success' => false, 'message' => 'Unable to reset the password right now.']);
}
