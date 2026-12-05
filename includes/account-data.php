<?php
declare(strict_types=1);

/**
 * StyleHub Step 22: protected, database-backed account data.
 * Include at the very top of /account.php, before any HTML.
 */

require_once dirname(__DIR__) . '/auth/session.php';

// Uses the existing Step 21 session guard, which verifies the current
// customer against MySQL and redirects unauthenticated users to login.html.
$customer = stylehub_require_customer();

// The session guard has already included config/database.php.
$pdo = stylehub_db();

$profileStatement = $pdo->prepare(
    'SELECT user_id, full_name, email, phone, created_at
     FROM users
     WHERE user_id = :user_id AND role = :role AND is_active = 1
     LIMIT 1'
);
$profileStatement->execute([
    'user_id' => (int) $customer['user_id'],
    'role' => 'customer'
]);
$accountProfile = $profileStatement->fetch();

if (!is_array($accountProfile)) {
    unset($_SESSION['stylehub_user_id'], $_SESSION['stylehub_user_role']);
    header('Location: login.html', true, 302);
    exit;
}

$accountOrders = [];
$accountOrderError = false;

try {
    $ordersStatement = $pdo->prepare(
        'SELECT order_id, order_number, order_status, payment_status,
                total_amount, created_at
         FROM orders
         WHERE user_id = :user_id
         ORDER BY created_at DESC, order_id DESC
         LIMIT 20'
    );
    $ordersStatement->execute([
        'user_id' => (int) $accountProfile['user_id']
    ]);
    $accountOrders = $ordersStatement->fetchAll();
} catch (PDOException $exception) {
    error_log('[StyleHub Account Orders Error] ' . $exception->getMessage());
    $accountOrderError = true;
}

/** HTML-escape dynamic user/database text. */
function stylehub_account_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Format MySQL date for display. */
function stylehub_account_date(string $value): string
{
    $timestamp = strtotime($value);
    return $timestamp === false ? 'Not available' : date('d M Y', $timestamp);
}
