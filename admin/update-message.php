<?php
declare(strict_types=1);

/** StyleHub Step 30 — authenticated and CSRF-protected message status changes. */
require_once __DIR__ . '/_auth.php';
$admin = sh_admin_require();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$expected = sh_admin_token();
$provided = $_POST['csrf_token'] ?? '';
if (!is_string($provided) || !hash_equals($expected, $provided)) {
    http_response_code(403);
    exit('Invalid security token. No changes saved.');
}

$messageId = filter_var($_POST['message_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$status = $_POST['status'] ?? null;
$allowed = ['unread', 'read', 'replied', 'archived'];

if ($messageId === false || $messageId === null || !is_string($status) || !in_array($status, $allowed, true)) {
    header('Location: messages.php?notice=invalid', true, 303);
    exit;
}

$pdo = stylehub_db();
$notice = 'error';

try {
    $pdo->beginTransaction();
    $get = $pdo->prepare('SELECT status FROM contact_messages WHERE message_id = :id FOR UPDATE');
    $get->execute(['id' => $messageId]);
    $before = $get->fetchColumn();

    if ($before === false) {
        $notice = 'not_found';
    } elseif ($before === $status) {
        $notice = 'unchanged';
    } else {
        $update = $pdo->prepare('UPDATE contact_messages SET status = :status WHERE message_id = :id');
        $update->execute(['status' => $status, 'id' => $messageId]);

        $log = $pdo->prepare(
            'INSERT INTO admin_activity_logs
             (admin_user_id, action_name, entity_type, entity_id, description)
             VALUES (:admin_id, :action, :entity_type, :entity_id, :description)'
        );
        $log->execute([
            'admin_id' => (int) $admin['user_id'],
            'action' => 'contact_status_update',
            'entity_type' => 'contact_messages',
            'entity_id' => $messageId,
            'description' => 'Message #' . $messageId . ' status changed from ' . $before . ' to ' . $status
        ]);
        $notice = 'updated';
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[StyleHub Admin Message Update] ' . $exception->getMessage());
    $notice = 'error';
}

header('Location: messages.php?view=' . (int) $messageId . '&notice=' . urlencode($notice) . '#message-detail', true, 303);
exit;
