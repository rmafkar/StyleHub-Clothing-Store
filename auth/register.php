<?php
declare(strict_types=1);

/**
 * STYLEHUB CUSTOMER REGISTRATION
 * File: auth/register.php
 *
 * GET ?action=csrf - Generate CSRF token
 * POST JSON       - Create customer account
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_start();

/**
 * Send JSON response and stop execution.
 */
function reply(int $status, array $data): never
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
    );

    exit;
}

/**
 * Read and trim a string field.
 */
function string_field(array $input, string $key): string
{
    return isset($input[$key])
        && is_string($input[$key])
            ? trim($input[$key])
            : '';
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* ==========================================================
   01. GENERATE CSRF TOKEN
   ========================================================== */

if (
    $method === 'GET'
    && ($_GET['action'] ?? '') === 'csrf'
) {
    if (empty($_SESSION['stylehub_register_csrf'])) {
        $_SESSION['stylehub_register_csrf'] =
            bin2hex(random_bytes(32));
    }

    reply(200, [
        'success' => true,
        'csrf_token' =>
            $_SESSION['stylehub_register_csrf']
    ]);
}

/* ==========================================================
   02. ALLOW POST REQUESTS ONLY
   ========================================================== */

if ($method !== 'POST') {
    header('Allow: GET, POST');

    reply(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

$contentType = strtolower(
    trim(
        explode(
            ';',
            $_SERVER['CONTENT_TYPE'] ?? ''
        )[0]
    )
);

if ($contentType !== 'application/json') {
    reply(415, [
        'success' => false,
        'message' => 'Expected application/json.'
    ]);
}

/* ==========================================================
   03. VALIDATE CSRF TOKEN
   ========================================================== */

$expected = $_SESSION['stylehub_register_csrf'] ?? '';
$provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

if (
    !is_string($expected)
    || $expected === ''
    || !is_string($provided)
    || !hash_equals($expected, $provided)
) {
    reply(403, [
        'success' => false,
        'message' =>
            'Security token expired. Refresh and try again.'
    ]);
}

/* ==========================================================
   04. BASIC REQUEST RATE LIMIT
   ========================================================== */

$now = time();

if (
    !isset($_SESSION['register_rate_window'])
    || $now - (int) $_SESSION['register_rate_window'] >= 900
) {
    $_SESSION['register_rate_window'] = $now;
    $_SESSION['register_rate_count'] = 0;
}

if (
    (int) ($_SESSION['register_rate_count'] ?? 0) >= 6
) {
    reply(429, [
        'success' => false,
        'message' =>
            'Too many attempts. Try again later.'
    ]);
}

$_SESSION['register_rate_count']++;

/* ==========================================================
   05. RECEIVE REGISTRATION DATA
   ========================================================== */

try {
    $input = json_decode(
        file_get_contents('php://input') ?: '',
        true,
        512,
        JSON_THROW_ON_ERROR
    );

} catch (JsonException $exception) {
    reply(400, [
        'success' => false,
        'message' => 'Invalid registration data.'
    ]);
}

if (!is_array($input)) {
    reply(400, [
        'success' => false,
        'message' => 'Invalid registration data.'
    ]);
}

$name = string_field($input, 'full_name');
$email = strtolower(
    string_field($input, 'email')
);
$phone = string_field($input, 'phone');

$password = isset($input['password'])
    && is_string($input['password'])
        ? $input['password']
        : '';

$confirmPassword =
    isset($input['confirm_password'])
    && is_string($input['confirm_password'])
        ? $input['confirm_password']
        : '';

/* ==========================================================
   06. VALIDATE CUSTOMER DETAILS
   ========================================================== */

$nameLength = function_exists('mb_strlen')
    ? mb_strlen($name, 'UTF-8')
    : strlen($name);

if (
    $nameLength < 2
    || $nameLength > 120
    || preg_match('/[\p{L}\p{N}]/u', $name) !== 1
) {
    reply(422, [
        'success' => false,
        'message' =>
            'Enter a valid full name (2–120 characters).'
    ]);
}

if (
    strlen($email) > 190
    || filter_var(
        $email,
        FILTER_VALIDATE_EMAIL
    ) === false
) {
    reply(422, [
        'success' => false,
        'message' => 'Enter a valid email address.'
    ]);
}

if (
    $phone !== ''
    && preg_match(
        '/^\+?[0-9\s().-]{7,25}$/',
        $phone
    ) !== 1
) {
    reply(422, [
        'success' => false,
        'message' => 'Enter a valid phone number.'
    ]);
}

if (
    strlen($password) < 8
    || strlen($password) > 72
) {
    reply(422, [
        'success' => false,
        'message' =>
            'Password must contain 8–72 bytes.'
    ]);
}

if (!hash_equals(
    $password,
    $confirmPassword
)) {
    reply(422, [
        'success' => false,
        'message' => 'Passwords do not match.'
    ]);
}

/* ==========================================================
   07. DATABASE REGISTRATION
   ========================================================== */

try {
    require_once dirname(__DIR__)
        . '/config/database.php';

    $pdo = stylehub_db();

    /* Check duplicate email */

    $check = $pdo->prepare(
        'SELECT user_id
         FROM users
         WHERE email = :email
         LIMIT 1'
    );

    $check->execute([
        'email' => $email
    ]);

    if ($check->fetch()) {
        reply(409, [
            'success' => false,
            'message' =>
                'This email is already registered.'
        ]);
    }

    /* Hash customer password */

    $passwordHash = password_hash(
        $password,
        PASSWORD_DEFAULT
    );

    if ($passwordHash === false) {
        throw new RuntimeException(
            'Password hashing failed.'
        );
    }

    /* Insert account */

    $insert = $pdo->prepare(
        "INSERT INTO users (
            full_name,
            email,
            phone,
            password_hash,
            role,
            is_active
        )
        VALUES (
            :full_name,
            :email,
            :phone,
            :password_hash,
            'customer',
            1
        )"
    );

    $insert->execute([
        'full_name' => $name,
        'email' => $email,
        'phone' => $phone === ''
            ? null
            : $phone,
        'password_hash' => $passwordHash
    ]);

    /* Rotate CSRF token */

    $_SESSION['stylehub_register_csrf'] =
        bin2hex(random_bytes(32));

    reply(201, [
        'success' => true,
        'message' =>
            'Account created successfully. ' .
            'Sign-in functionality will be connected next.'
    ]);

} catch (PDOException $exception) {

    if ($exception->getCode() === '23000') {
        reply(409, [
            'success' => false,
            'message' =>
                'This email is already registered.'
        ]);
    }

    error_log(
        '[StyleHub Registration Database Error] '
        . $exception->getMessage()
    );

    reply(500, [
        'success' => false,
        'message' =>
            'Registration is temporarily unavailable.'
    ]);

} catch (Throwable $exception) {

    error_log(
        '[StyleHub Registration Error] '
        . $exception->getMessage()
    );

    reply(500, [
        'success' => false,
        'message' =>
            'Registration is temporarily unavailable.'
    ]);
}
