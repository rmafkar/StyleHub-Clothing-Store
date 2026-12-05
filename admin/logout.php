<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
stylehub_session_start();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}
$expected = $_SESSION['stylehub_admin_logout_csrf'] ?? '';
$provided = $_POST['csrf_token'] ?? '';
if (!is_string($expected) || !is_string($provided) || $expected === '' || !hash_equals($expected, $provided)) {
    http_response_code(403);
    exit('Invalid security token.');
}
if (($_SESSION['stylehub_user_role'] ?? null) !== 'admin') {
    http_response_code(403);
    exit('Access denied.');
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}
session_destroy();
header('Cache-Control: no-store, private');
header('Location: login.php?logged_out=1', true, 303);
exit;
