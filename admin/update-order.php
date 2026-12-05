<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
$admin = sh_admin_require();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$expected = sh_admin_token();
$provided = $_POST['csrf_token'] ?? '';
if (!is_string($provided) || !hash_equals($expected, $provided)) {
    http_response_code(403);
    exit('Invalid security token. Refresh and try again.');
}

$orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$newStatus = $_POST['new_status'] ?? '';
if ($orderId === false || !is_string($newStatus)) {
    http_response_code(422);
    exit('Invalid order update.');
}

// Only these changes are allowed; cancellation returns reserved stock.
$allowed = [
    'pending' => ['confirmed', 'cancelled'],
    'confirmed' => ['processing', 'cancelled'],
    'processing' => ['shipped', 'cancelled'],
    'shipped' => ['delivered'],
    'delivered' => [],
    'cancelled' => [],
];

if (!in_array($newStatus, ['confirmed', 'processing', 'shipped', 'delivered', 'cancelled'], true)) {
    http_response_code(422);
    exit('Unsupported order status.');
}

$pdo = stylehub_db();
try {
    $pdo->beginTransaction();

    // Prevent simultaneous admins from applying an update twice.
    $check = $pdo->prepare(
        'SELECT order_status, payment_status FROM orders WHERE order_id = :id FOR UPDATE'
    );
    $check->execute(['id' => $orderId]);
    $order = $check->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        throw new DomainException('not_found');
    }

    $oldStatus = (string) $order['order_status'];
    if (!in_array($newStatus, $allowed[$oldStatus] ?? [], true)) {
        throw new DomainException('invalid_transition');
    }

    if ($newStatus === 'cancelled') {
        // Paid orders require a separate, audited refund process.
        if ((string) $order['payment_status'] !== 'unpaid') {
            throw new DomainException('paid_cancellation');
        }

        // Checkout already decremented stock at placement. Restock exactly once.
        $items = $pdo->prepare(
            'SELECT variant_id, SUM(quantity) AS qty
             FROM order_items WHERE order_id = :id GROUP BY variant_id'
        );
        $items->execute(['id' => $orderId]);
        $restock = $pdo->prepare(
            'UPDATE product_variants
             SET stock_quantity = stock_quantity + :qty
             WHERE variant_id = :variant_id'
        );
        $found = false;
        foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $found = true;
            $restock->bindValue(':qty', (int) $item['qty'], PDO::PARAM_INT);
            $restock->bindValue(':variant_id', (int) $item['variant_id'], PDO::PARAM_INT);
            $restock->execute();
            if ($restock->rowCount() !== 1) {
                throw new RuntimeException('Unable to restore order stock.');
            }
        }
        if (!$found) {
            throw new RuntimeException('Order contains no items; manual review required.');
        }
    }

    $update = $pdo->prepare(
        'UPDATE orders SET order_status = :next
         WHERE order_id = :id AND order_status = :current'
    );
    $update->execute([
        'next' => $newStatus,
        'id' => $orderId,
        'current' => $oldStatus,
    ]);
    if ($update->rowCount() !== 1) {
        throw new RuntimeException('Order status changed unexpectedly.');
    }

    $log = $pdo->prepare(
        'INSERT INTO admin_activity_logs
         (admin_user_id, action_name, entity_type, entity_id, description)
         VALUES (:admin, :action, :type, :entity, :details)'
    );
    $log->execute([
        'admin' => (int) $admin['user_id'],
        'action' => 'order_status_update',
        'type' => 'order',
        'entity' => $orderId,
        'details' => $oldStatus . ' -> ' . $newStatus,
    ]);
    $pdo->commit();
    header('Location: orders.php?view=' . $orderId . '&notice=updated', true, 303);
    exit;
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $reason = $exception->getMessage();
    if (!in_array($reason, ['not_found', 'invalid_transition', 'paid_cancellation'], true)) {
        $reason = 'error';
    }
    header('Location: orders.php?view=' . $orderId . '&notice=' . $reason, true, 303);
    exit;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[StyleHub Admin Order Update] ' . $exception->getMessage());
    header('Location: orders.php?view=' . $orderId . '&notice=error', true, 303);
    exit;
}
