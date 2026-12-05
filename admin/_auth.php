<?php
declare(strict_types=1);

/**
 * StyleHub Step 27 – protected admin routes.
 * Compatible with Step 24 / Step 25 function names and PHP 8.0+.
 */
require_once dirname(__DIR__) . '/auth/session.php';
require_once dirname(__DIR__) . '/config/database.php';

function sh_admin_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sh_admin_token(): string
{
    stylehub_session_start();

    if (!isset($_SESSION['stylehub_admin_csrf'])
        || !is_string($_SESSION['stylehub_admin_csrf'])
        || strlen($_SESSION['stylehub_admin_csrf']) !== 64) {
        $_SESSION['stylehub_admin_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['stylehub_admin_csrf'];
}

/** Require a signed-in, currently active administrator in MySQL. */
function sh_admin_require(): array
{
    stylehub_session_start();
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'; form-action 'self'");

    $id = $_SESSION['stylehub_user_id'] ?? null;
    $role = $_SESSION['stylehub_user_role'] ?? null;

    if (!is_int($id) || $id < 1 || $role !== 'admin') {
        // A customer visiting an admin URL must not lose their customer login.
        sh_admin_end_access(false);
    }

    $now = time();
    $lastSeen = isset($_SESSION['stylehub_admin_last_seen'])
        ? (int) $_SESSION['stylehub_admin_last_seen']
        : $now;
    $loggedAt = isset($_SESSION['stylehub_admin_logged_at'])
        ? (int) $_SESSION['stylehub_admin_logged_at']
        : $now;

    // Idle timeout: 30 minutes. Absolute maximum session: 8 hours.
    if ($lastSeen > $now || $loggedAt > $now
        || $now - $lastSeen > 1800
        || $now - $loggedAt > 28800) {
        sh_admin_end_access(true);
    }

    try {
        $statement = stylehub_db()->prepare(
            "SELECT user_id, full_name, email
             FROM users
             WHERE user_id = :id AND role = 'admin' AND is_active = 1
             LIMIT 1"
        );
        $statement->execute(['id' => $id]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $exception) {
        error_log('[StyleHub Admin Security] ' . $exception->getMessage());
        http_response_code(503);
        exit('Admin service is temporarily unavailable.');
    }

    if (!is_array($user)) {
        sh_admin_end_access(true);
    }

    $_SESSION['stylehub_admin_logged_at'] = $loggedAt;
    $_SESSION['stylehub_admin_last_seen'] = $now;

    // Rotate the authenticated session ID periodically.
    $lastRotate = isset($_SESSION['stylehub_admin_rotated_at'])
        ? (int) $_SESSION['stylehub_admin_rotated_at']
        : $now;
    if ($now - $lastRotate >= 900 || $lastRotate > $now) {
        session_regenerate_id(true);
        $_SESSION['stylehub_admin_rotated_at'] = $now;
    } elseif (!isset($_SESSION['stylehub_admin_rotated_at'])) {
        $_SESSION['stylehub_admin_rotated_at'] = $now;
    }

    return $user;
}

/** Deny unauthorized requests before application data is accessed. */
function sh_admin_end_access(bool $clearAdminSession = true): void
{
    if ($clearAdminSession) {
        unset(
            $_SESSION['stylehub_user_id'],
            $_SESSION['stylehub_user_role'],
            $_SESSION['stylehub_user_name'],
            $_SESSION['stylehub_admin_csrf'],
            $_SESSION['stylehub_admin_logout_csrf'],
            $_SESSION['stylehub_admin_last_seen'],
            $_SESSION['stylehub_admin_logged_at'],
            $_SESSION['stylehub_admin_rotated_at']
        );
    }

    // POST submissions must not redirect into an HTML login page.
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        http_response_code(403);
        exit('Admin login required. No changes were saved.');
    }

    header('Location: login.php', true, 302);
    exit;
}
