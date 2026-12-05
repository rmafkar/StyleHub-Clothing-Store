<?php
declare(strict_types=1);

/**
 * StyleHub Step 28 — Customer profile read/update API
 * Compatible with the existing Step 21 customer session and Step 22 schema.
 * GET:  current profile + a same-session CSRF token
 * POST: update own full_name, email, phone (JSON + X-CSRF-Token)
 * PHP 8.0+ syntax; no array_is_list() requirement.
 */

require_once dirname(__DIR__) . '/auth/session.php';
stylehub_session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function sh_profile_reply(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function sh_profile_chars(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    $matches = [];
    $result = preg_match_all('/./us', $value, $matches);
    return $result === false ? -1 : $result;
}

function sh_profile_field(array $input, string $key): string
{
    return isset($input[$key]) && is_string($input[$key])
        ? trim($input[$key]) : '';
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    sh_profile_reply(405, ['success' => false, 'message' => 'Method not allowed.']);
}

/* Never accept the user ID or role from a request body. */
$userId = $_SESSION['stylehub_user_id'] ?? null;
$userRole = $_SESSION['stylehub_user_role'] ?? null;
if (!is_int($userId) || $userId < 1 || $userRole !== 'customer') {
    sh_profile_reply(401, [
        'success' => false,
        'message' => 'Your login has expired. Please sign in again.'
    ]);
}

try {
    require_once dirname(__DIR__) . '/config/database.php';
    $pdo = stylehub_db();

    /* Reverify role and active status in MySQL on every request. */
    $load = $pdo->prepare(
        "SELECT user_id, full_name, email, phone
         FROM users
         WHERE user_id = :user_id AND role = 'customer' AND is_active = 1
         LIMIT 1"
    );
    $load->execute(['user_id' => $userId]);
    $user = $load->fetch(PDO::FETCH_ASSOC);

    if (!is_array($user)) {
        unset($_SESSION['stylehub_user_id'], $_SESSION['stylehub_user_role'], $_SESSION['stylehub_user_name']);
        sh_profile_reply(401, [
            'success' => false,
            'message' => 'Your account session is no longer valid. Please sign in.'
        ]);
    }

    if ($method === 'GET') {
        if (empty($_SESSION['stylehub_profile_csrf'])) {
            $_SESSION['stylehub_profile_csrf'] = bin2hex(random_bytes(32));
        }
        $parts = preg_split('/\s+/u', trim((string)$user['full_name']), 2) ?: [];
        sh_profile_reply(200, [
            'success' => true,
            'csrf_token' => $_SESSION['stylehub_profile_csrf'],
            'profile' => [
                'first_name' => $parts[0] ?? '',
                'last_name' => $parts[1] ?? '',
                'full_name' => (string)$user['full_name'],
                'email' => (string)$user['email'],
                'phone' => (string)($user['phone'] ?? '')
            ]
        ]);
    }

    /* POST: same-origin form CSRF token required. */
    $expected = $_SESSION['stylehub_profile_csrf'] ?? '';
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($expected) || $expected === '' ||
        !is_string($provided) || !hash_equals($expected, $provided)) {
        sh_profile_reply(403, [
            'success' => false,
            'message' => 'Security token expired. Refresh My Account and try again.'
        ]);
    }

    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($type !== 'application/json') {
        sh_profile_reply(415, [
            'success' => false,
            'message' => 'Expected JSON registration data.'
        ]);
    }
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 8192) {
        sh_profile_reply(413, ['success' => false, 'message' => 'Request is too large.']);
    }

    try {
        $input = json_decode(
            file_get_contents('php://input') ?: '',
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    } catch (JsonException $exception) {
        sh_profile_reply(400, ['success' => false, 'message' => 'Invalid request data.']);
    }
    if (!is_array($input)) {
        sh_profile_reply(400, ['success' => false, 'message' => 'Invalid request data.']);
    }

    $firstName = sh_profile_field($input, 'first_name');
    $lastName = sh_profile_field($input, 'last_name');
    $fullName = trim($firstName . ' ' . $lastName);
    $email = strtolower(sh_profile_field($input, 'email'));
    $phone = sh_profile_field($input, 'phone');

    /* Name validation accepts international names, including Tamil. */
    if (sh_profile_chars($firstName) < 2 || sh_profile_chars($firstName) > 80 ||
        sh_profile_chars($lastName) > 80 || sh_profile_chars($fullName) > 120 ||
        preg_match('/[\p{C}]/u', $fullName) !== 0) {
        sh_profile_reply(422, [
            'success' => false,
            'message' => 'Enter a valid name. First name must contain 2–80 characters.'
        ]);
    }
    if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        sh_profile_reply(422, [
            'success' => false,
            'message' => 'Enter a valid email address.'
        ]);
    }
    if ($phone !== '' && preg_match('/^\+?[0-9\s().-]{7,25}$/', $phone) !== 1) {
        sh_profile_reply(422, [
            'success' => false,
            'message' => 'Enter a valid phone number or leave it empty.'
        ]);
    }

    /* Update only permitted fields on the authenticated account. */
    $update = $pdo->prepare(
        "UPDATE users
         SET full_name = :full_name,
             email = :email,
             phone = :phone
         WHERE user_id = :user_id AND role = 'customer' AND is_active = 1"
    );
    $update->execute([
        'full_name' => $fullName,
        'email' => $email,
        'phone' => $phone === '' ? null : $phone,
        'user_id' => $userId
    ]);

    $_SESSION['stylehub_user_name'] = $fullName;
    /* Rotate token after a successful save. */
    $_SESSION['stylehub_profile_csrf'] = bin2hex(random_bytes(32));

    sh_profile_reply(200, [
        'success' => true,
        'message' => 'Your profile has been updated successfully.',
        'csrf_token' => $_SESSION['stylehub_profile_csrf'],
        'profile' => [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone
        ]
    ]);

} catch (PDOException $exception) {
    if ((string)$exception->getCode() === '23000') {
        sh_profile_reply(409, [
            'success' => false,
            'message' => 'That email address is already registered.'
        ]);
    }
    error_log('[StyleHub Profile Database Error] ' . $exception->getMessage());
    sh_profile_reply(500, [
        'success' => false,
        'message' => 'Unable to update your profile right now.'
    ]);
} catch (Throwable $exception) {
    error_log('[StyleHub Profile Error] ' . $exception->getMessage());
    sh_profile_reply(500, [
        'success' => false,
        'message' => 'Profile service is temporarily unavailable.'
    ]);
}
