<?php
declare(strict_types=1);

/**
 * StyleHub Step 30 — customer/guest contact form API (PHP 8.0+).
 * GET  ?action=csrf  returns a form token.
 * POST JSON          validates and stores a new contact message.
 * Uses the existing stylehub_db.contact_messages table.
 * This endpoint does NOT send email.
 */
require_once dirname(__DIR__) . '/auth/session.php';
require_once dirname(__DIR__) . '/config/database.php';

stylehub_session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function sh_contact_reply(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function sh_contact_string(array $data, string $key): string
{
    return isset($data[$key]) && is_string($data[$key]) ? trim($data[$key]) : '';
}

function sh_contact_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET' && ($_GET['action'] ?? '') === 'csrf') {
    if (!isset($_SESSION['stylehub_contact_csrf']) || !is_string($_SESSION['stylehub_contact_csrf'])) {
        $_SESSION['stylehub_contact_csrf'] = bin2hex(random_bytes(32));
    }
    sh_contact_reply(200, ['success' => true, 'csrf_token' => $_SESSION['stylehub_contact_csrf']]);
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    sh_contact_reply(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
if ($contentType !== 'application/json') {
    sh_contact_reply(415, ['success' => false, 'message' => 'Expected application/json.']);
}

$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$expected = $_SESSION['stylehub_contact_csrf'] ?? '';
if (!is_string($token) || !is_string($expected) || $expected === '' || !hash_equals($expected, $token)) {
    sh_contact_reply(403, ['success' => false, 'message' => 'Security token expired. Refresh the page.']);
}

// Per-session rate limit: 5 successfully submitted messages in 15 minutes.
// Additional IP/network-level abuse controls are needed for public deployment.
$now = time();
$recent = $_SESSION['stylehub_contact_times'] ?? [];
if (!is_array($recent)) {
    $recent = [];
}
$recent = array_values(array_filter($recent, static function ($timestamp) use ($now): bool {
    return is_int($timestamp) && $timestamp <= $now && $timestamp > $now - 900;
}));
$_SESSION['stylehub_contact_times'] = $recent;
if (count($recent) >= 5) {
    sh_contact_reply(429, ['success' => false, 'message' => 'Too many messages. Please try again later.']);
}

try {
    $data = json_decode(file_get_contents('php://input') ?: '', true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
    sh_contact_reply(400, ['success' => false, 'message' => 'Invalid form data.']);
}
if (!is_array($data)) {
    sh_contact_reply(400, ['success' => false, 'message' => 'Invalid form data.']);
}

// Hidden honeypot: bots may fill it; do not add this value to MySQL.
if (sh_contact_string($data, 'website') !== '') {
    sh_contact_reply(200, ['success' => true, 'message' => 'Message received.']);
}

$name = sh_contact_string($data, 'sender_name');
$email = strtolower(sh_contact_string($data, 'sender_email'));
$subject = sh_contact_string($data, 'subject');
$message = sh_contact_string($data, 'message');

if (sh_contact_length($name) < 2 || sh_contact_length($name) > 120 || preg_match('/[\x00-\x1F\x7F]/u', $name)) {
    sh_contact_reply(422, ['success' => false, 'message' => 'Enter a valid name (2–120 characters).']);
}
if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sh_contact_reply(422, ['success' => false, 'message' => 'Enter a valid email address.']);
}
if (sh_contact_length($subject) < 3 || sh_contact_length($subject) > 180 || preg_match('/[\x00-\x1F\x7F]/u', $subject)) {
    sh_contact_reply(422, ['success' => false, 'message' => 'Enter a valid subject (3–180 characters).']);
}
if (sh_contact_length($message) < 10 || sh_contact_length($message) > 3000 || strlen($message) > 12000) {
    sh_contact_reply(422, ['success' => false, 'message' => 'Message must contain 10–3000 characters.']);
}
if (strpos($message, "\0") !== false) {
    sh_contact_reply(422, ['success' => false, 'message' => 'Invalid message content.']);
}

try {
    $pdo = stylehub_db();

    // Associate with the signed-in customer only if still active in the database.
    $userId = null;
    $sessionUserId = $_SESSION['stylehub_user_id'] ?? null;
    if (is_int($sessionUserId) && $sessionUserId > 0 && ($_SESSION['stylehub_user_role'] ?? '') === 'customer') {
        $check = $pdo->prepare(
            "SELECT user_id FROM users WHERE user_id=:id AND role='customer' AND is_active=1 LIMIT 1"
        );
        $check->execute(['id' => $sessionUserId]);
        if ($check->fetchColumn() !== false) {
            $userId = $sessionUserId;
        }
    }

    $stmt = $pdo->prepare(
        "INSERT INTO contact_messages
          (user_id, sender_name, sender_email, subject, message, status)
         VALUES (:user_id, :sender_name, :sender_email, :subject, :message, 'unread')"
    );
    $stmt->bindValue(':user_id', $userId, $userId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmt->bindValue(':sender_name', $name);
    $stmt->bindValue(':sender_email', $email);
    $stmt->bindValue(':subject', $subject);
    $stmt->bindValue(':message', $message);
    $stmt->execute();

    $recent[] = $now;
    $_SESSION['stylehub_contact_times'] = $recent;
    $_SESSION['stylehub_contact_csrf'] = bin2hex(random_bytes(32));

    sh_contact_reply(201, [
        'success' => true,
        'message' => 'Your message was saved. Our team can review it in Admin Messages.',
        'csrf_token' => $_SESSION['stylehub_contact_csrf']
    ]);
} catch (Throwable $exception) {
    error_log('[StyleHub Contact] ' . $exception->getMessage());
    sh_contact_reply(500, ['success' => false, 'message' => 'Unable to save your message right now. Please try again.']);
}
