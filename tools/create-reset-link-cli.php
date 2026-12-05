<?php
declare(strict_types=1);

/**
 * LOCAL DEVELOPMENT ONLY. Run through PHP CLI, never as a public URL.
 * php tools/create-reset-link-cli.php stylehubtest001@example.com
 * Generates a single-use 30-minute reset link, without any mail service.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command-line access only.');
}

$email = isset($argv[1]) ? strtolower(trim($argv[1])) : '';
if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Usage: php tools/create-reset-link-cli.php customer@example.com\n");
    exit(1);
}

require_once dirname(__DIR__) . '/config/database.php';
try {
    $pdo = stylehub_db();
    $find = $pdo->prepare(
        "SELECT user_id FROM users WHERE email = :email AND role = 'customer' AND is_active = 1 LIMIT 1"
    );
    $find->execute(['email' => $email]);
    $row = $find->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        fwrite(STDERR, "No active customer account for the given email.\n");
        exit(1);
    }

    $token = bin2hex(random_bytes(32));
    $digest = hash('sha256', $token);
    $pdo->beginTransaction();
    try {
        $revoke = $pdo->prepare(
            'UPDATE password_reset_tokens SET used_at = UTC_TIMESTAMP() WHERE user_id = :uid AND used_at IS NULL'
        );
        $revoke->execute(['uid' => (int)$row['user_id']]);
        $create = $pdo->prepare(
            'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
             VALUES (:uid, :digest, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 MINUTE))'
        );
        $create->execute(['uid' => (int)$row['user_id'], 'digest' => $digest]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }

    $base = rtrim(getenv('STYLEHUB_PUBLIC_BASE_URL') ?: 'http://localhost/StyleHub', '/');
    fwrite(STDOUT, "\nStyleHub LOCAL password reset link (valid for 30 minutes):\n");
    fwrite(STDOUT, $base . '/password-reset.html?token=' . rawurlencode($token) . "\n\n");
    fwrite(STDOUT, "PRIVATE: do not post or share this URL. It grants a password reset.\n");
    fwrite(STDOUT, "After testing, remove this tools/create-reset-link-cli.php file.\n");
} catch (Throwable $exception) {
    error_log('[StyleHub Local Reset CLI] ' . $exception->getMessage());
    fwrite(STDERR, "Could not create reset link. Check MySQL connection and reset token table.\n");
    exit(1);
}
