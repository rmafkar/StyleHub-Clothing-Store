<?php
declare(strict_types=1);

/**
 * StyleHub login status endpoint.
 * Uses the same server-side session created by auth/login.php.
 * Does not accept a user ID, email, or role from the browser.
 */
require_once __DIR__ . '/session.php';
stylehub_session_start();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    stylehub_json(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

$userId = $_SESSION['stylehub_user_id'] ?? null;
$userRole = $_SESSION['stylehub_user_role'] ?? null;

if (!is_int($userId) || $userId < 1 || $userRole !== 'customer') {
    stylehub_json(200, [
        'success' => true,
        'authenticated' => false
    ]);
}

try {
    require_once dirname(__DIR__) . '/config/database.php';

    $statement = stylehub_db()->prepare(
        "SELECT user_id, full_name, email, phone
         FROM users
         WHERE user_id = :user_id
           AND role = 'customer'
           AND is_active = 1
         LIMIT 1"
    );
    $statement->execute(['user_id' => $userId]);
    $customer = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$customer) {
        unset(
            $_SESSION['stylehub_user_id'],
            $_SESSION['stylehub_user_role'],
            $_SESSION['stylehub_user_name']
        );

        stylehub_json(200, [
            'success' => true,
            'authenticated' => false
        ]);
    }

    stylehub_json(200, [
        'success' => true,
        'authenticated' => true,
        'customer' => [
            'full_name' => (string) $customer['full_name'],
            'email' => (string) $customer['email'],
            'phone' => (string) ($customer['phone'] ?? '')
        ]
    ]);
} catch (Throwable $exception) {
    error_log('[StyleHub Auth Status] ' . $exception->getMessage());
    stylehub_json(503, [
        'success' => false,
        'message' => 'Unable to check login status.'
    ]);
}
