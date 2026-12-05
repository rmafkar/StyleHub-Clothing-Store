<?php
declare(strict_types=1);

/** Shared session functions for StyleHub customer authentication. */
function stylehub_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

function stylehub_json(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/** Returns a currently active customer or redirects to login.html. */
function stylehub_require_customer(): array
{
    stylehub_session_start();
    header('Cache-Control: no-store, private');

    $id = $_SESSION['stylehub_user_id'] ?? null;
    $role = $_SESSION['stylehub_user_role'] ?? null;
    if (!is_int($id) || $id < 1 || $role !== 'customer') {
        header('Location: login.html', true, 302);
        exit;
    }

    // Recheck against MySQL so disabled accounts lose access immediately.
    require_once dirname(__DIR__) . '/config/database.php';
    $statement = stylehub_db()->prepare(
        "SELECT user_id, full_name, email FROM users
         WHERE user_id = :id AND role = 'customer' AND is_active = 1
         LIMIT 1"
    );
    $statement->execute(['id' => $id]);
    $user = $statement->fetch();

    if (!$user) {
        unset($_SESSION['stylehub_user_id'], $_SESSION['stylehub_user_role']);
        header('Location: login.html', true, 302);
        exit;
    }
    return $user;
}
